<?php

namespace Tests\Concerns;

use App\Models\Account;
use App\Models\Payment;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\User;
use App\Models\UserNotification;
use Illuminate\Support\Carbon;
use Illuminate\Testing\TestResponse;
use Tests\Support\FakeAsaas;

/**
 * Contratar e pagar pelas telas de verdade, com o Asaas de mentira (FakeAsaas), a fila no banco, como na produção, e os
 * dias passando: as rotinas do agendador, os eventos do Asaas e a fila rodam na ordem de cada dia.
 */
trait BillsWithAsaas
{
    use TestPlans;

    protected FakeAsaas $asaas;

    /** @var array<string, Plan> */
    protected array $plans = [];

    protected function billing(string $now = '2026-12-22 15:00:00'): void
    {
        Carbon::setTestNow($now);
        $this->beforeApplicationDestroyed(fn () => Carbon::setTestNow());
        $this->plans = $this->testPlans();
        config(['services.asaas.overdue_days' => 7, 'queue.default' => 'database']);
        $this->asaas = FakeAsaas::install();
    }

    /** Administrador de uma conta no plano informado, com CPF. */
    protected function customer(string $plan = 'Starter', array $account = [], array $user = []): User
    {
        $acc = Account::factory()->create($account + ['plan_id' => $this->plans[$plan]->id, 'document' => '529.982.247-25']);

        return User::factory()->create($user + ['account_id' => $acc->id, 'phone_verified_at' => now()]);
    }

    /** Pede o plano na página de pagamento. */
    protected function order(User $admin, string $plan, string $method = 'pix', array $extra = []): TestResponse
    {
        return $this->actingAs($admin->fresh())->postJson(route('settings.plan.checkout'), $extra + ['plan_id' => $this->plans[$plan]->id, 'method' => $method] + ($method === 'credit_card' ? self::card() : []));
    }

    /** A consulta que a página de pagamento faz sozinha enquanto espera. */
    protected function orderStatus(User $admin, int $order): TestResponse
    {
        return $this->actingAs($admin->fresh())->getJson(route('settings.plan.payment.status', ['pedido' => $order]));
    }

    /** Pede e paga: o plano fica ativo. */
    protected function contract(User $admin, string $plan, string $method = 'pix'): Subscription
    {
        $order = $this->order($admin, $plan, $method)->assertOk()->json('order');
        if ($method !== 'credit_card') {
            $this->asaas->pay($this->firstCharge($order['id']));
        }
        $this->deliver();
        $this->assertSame($plan, $admin->account->fresh()->plan->name);

        return Subscription::findOrFail($order['id']);
    }

    /** Id no Asaas da 1ª cobrança do pedido. */
    protected function firstCharge(int $order): string
    {
        return (string) Payment::where('subscription_id', $order)->orderBy('id')->value('asaas_payment_id');
    }

    /** Entrega os eventos que o Asaas tem na fila e roda a nossa. */
    protected function deliver(): void
    {
        while ($this->asaas->events) {
            $event = array_shift($this->asaas->events);
            $this->hook($event['event'], $event['payment'])->assertOk();
        }
        $this->work();
    }

    protected function hook(string $event, array $payment): TestResponse
    {
        return $this->postJson(route('webhooks.asaas'), ['event' => $event, 'payment' => $payment], ['asaas-access-token' => 'tok-123']);
    }

    /** Os jobs que já podem rodar. Sem o limite de memória do worker: aqui ele divide o processo com a suíte inteira. */
    protected function work(): void
    {
        $this->artisan('queue:work', ['--queue' => 'codes,default,slow,webhooks', '--stop-when-empty' => true, '--sleep' => 0, '--memory' => 4096]);
    }

    /** Passa um ou mais dias: 0h de Brasília, com as rotinas da virada, e 9h, com o dia do Asaas e as rotinas da manhã. */
    protected function nextDay(int $days = 1): void
    {
        for ($i = 0; $i < $days; $i++) {
            Carbon::setTestNow(Carbon::now()->addDay()->setTime(3, 0));
            $this->schedule(['billing:suspend-overdue', 'billing:plan-changes', 'billing:trials --end-only', 'billing:free-plans --end-only', 'billing:canceled-plans --end-only']);
            $this->work();
            Carbon::setTestNow(Carbon::now()->setTime(12, 0));
            $this->asaas->day();
            $this->deliver();
            $this->schedule(['billing:pending-orders', 'billing:trials', 'billing:free-plans', 'billing:canceled-plans']);
            $this->deliver();
        }
    }

    /** @param  list<string>  $commands */
    protected function schedule(array $commands): void
    {
        foreach ($commands as $command) {
            $this->artisan($command)->assertSuccessful();
        }
    }

    /** Avisos do sino da pessoa, do mais antigo ao mais novo. @return list<string> */
    protected function bell(User $user): array
    {
        return UserNotification::where('user_id', $user->id)->where('type', '<>', 'platform.security')->orderBy('id')->pluck('type')->all();
    }

    /** @return array<string, string> */
    protected static function card(): array
    {
        return ['card_number' => '4111 1111 1111 1111', 'card_expiry' => '12/30', 'card_cvv' => '123', 'card_name' => 'MARIA SILVA', 'holder_document' => '529.982.247-25',
            'holder_postal_code' => '01310-100', 'holder_address_number' => '100', 'holder_phone' => '(11) 99234-5678'];
    }
}
