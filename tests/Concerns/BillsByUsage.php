<?php

namespace Tests\Concerns;

use App\Models\Envelope;
use App\Models\FeatureOverride;
use App\Models\Plan;
use App\Models\SavedCard;
use App\Models\UsageInvoice;
use App\Models\UsageRecord;
use App\Models\User;
use App\Services\Billing\SavedCards;
use App\Services\Billing\UsageBilling;
use App\Services\Billing\UsagePlan;
use App\Services\FeatureManager;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/** Contas no Pague pelo uso e com excedente, com o cartão guardado no Asaas de mentira, e o relógio de Brasília no dia 1º. */
trait BillsByUsage
{
    use BillsWithAsaas;

    /** O Asaas de mentira e os planos de teste, com o Pague pelo uso no lugar dele, em 10 de dezembro de 2026. */
    protected function usageBilling(): void
    {
        $usage = Plan::where('usage_based', true)->sole()->getAttributes();
        $this->billing('2026-12-10 15:00:00');
        $this->plans['Uso'] = (new Plan)->forceFill(Arr::except($usage, 'id'));
        $this->plans['Uso']->save();
        $this->asaas->strictDue = true;
    }

    protected function offer(User $user, string ...$features): void
    {
        foreach ($features ?: [UsageBilling::USAGE, UsageBilling::OVERAGE] as $feature) {
            FeatureOverride::updateOrCreate(['feature_key' => $feature, 'scope' => 'account', 'scope_id' => $user->account_id], ['enabled' => true]);
        }
        app(FeatureManager::class)->flush();
    }

    protected function saveCard(User $user, string $number = '4111111111111111'): SavedCard
    {
        return app(SavedCards::class)->save($user->account->fresh(), [
            'creditCard' => ['holderName' => 'MARIA', 'number' => $number, 'expiryMonth' => '12', 'expiryYear' => '2030', 'ccv' => '123'],
            'creditCardHolderInfo' => ['name' => 'MARIA', 'email' => 'maria@teste.test', 'cpfCnpj' => '52998224725', 'postalCode' => '01310100', 'addressNumber' => '100', 'phone' => '11992345678'],
        ], '203.0.113.9');
    }

    /** Conta no Pague pelo uso, com cartão, desde agora. */
    protected function onUsage(string $from = 'Starter'): User
    {
        $user = $this->customer($from);
        $this->offer($user);
        $this->saveCard($user);
        app(UsagePlan::class)->activate($user->account->fresh(), $user);

        return $user;
    }

    /** $n envelopes enviados agora. */
    protected function sends(User $user, int $n, string $kind = UsageRecord::USAGE): void
    {
        for ($i = 0; $i < $n; $i++) {
            UsageRecord::create(['account_id' => $user->account_id, 'envelope_id' => (string) Str::uuid(), 'kind' => $kind, 'month' => UsageBilling::monthOf(now()), 'sent_at' => now()]);
        }
    }

    /** $n envelopes de verdade na conta, enviados agora, sem registro para cobrar. */
    protected function envelopes(User $user, int $n): void
    {
        for ($i = 0; $i < $n; $i++) {
            Envelope::withoutEvents(fn () => (new Envelope)->forceFill(['id' => (string) Str::uuid(), 'account_id' => $user->account_id, 'sender_id' => $user->id, 'subject' => 'Contrato', 'status' => 'sent', 'sent_at' => now()])->save());
        }
    }

    protected function at(string $brasilia): void
    {
        Carbon::setTestNow(Carbon::parse($brasilia, 'America/Sao_Paulo')->utc());
    }

    /** As rotinas do uso, a fila e os eventos do Asaas neste instante. */
    protected function tick(): void
    {
        $this->schedule(['billing:usage-close', 'billing:usage-charge']);
        $this->deliver();
    }

    /** O dia 1º: fecha à 0h05 e cobra às 9h. */
    protected function firstDay(string $day = '2027-01-01'): void
    {
        $this->at("{$day} 00:05");
        $this->tick();
        $this->at("{$day} 09:00");
        $this->asaas->day();
        $this->tick();
    }

    protected function invoice(User $user): UsageInvoice
    {
        return UsageInvoice::where('account_id', $user->account_id)->latest('id')->firstOrFail();
    }
}
