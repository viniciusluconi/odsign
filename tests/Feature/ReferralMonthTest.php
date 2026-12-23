<?php

namespace Tests\Feature;

use App\Models\Feature;
use App\Models\MarketingEvent;
use App\Models\Payment;
use App\Models\ReferralReward;
use App\Models\User;
use App\Services\Billing\Referrals;
use App\Services\FeatureManager;
use Illuminate\Support\Carbon;
use Tests\Concerns\BillsWithAsaas;
use Tests\Support\FakeAsaas;
use Tests\TestCase;

/** O mês grátis da indicação vale para a mensalidade do plano, uma por recompensa. */
class ReferralMonthTest extends TestCase
{
    use BillsWithAsaas;

    protected User $referrer;

    protected function setUp(): void
    {
        parent::setUp();
        $this->billing();
        Feature::where('key', 'referral')->update(['default_enabled' => true]);
        app(FeatureManager::class)->flush();
        $this->referrer = $this->company('acme', '529.982.247-25');
    }

    protected function company(string $slug, string $document): User
    {
        return $this->customer(account: ['name' => $slug, 'email' => "financeiro@{$slug}.test", 'document' => $document], user: ['email' => "dono@{$slug}.test"]);
    }

    /** Uma empresa chega pela indicação e faz o primeiro pagamento. */
    protected function refer(string $slug, string $document = '11.222.333/0001-81'): User
    {
        $referred = $this->company($slug, $document);
        app(Referrals::class)->attach($referred->account, ['referral' => app(Referrals::class)->codeFor($this->referrer->account)]);
        $this->contract($referred, 'Team');

        return $referred;
    }

    /** Cobranças do plano de quem indicou, com a situação e o valor. @return list<string> */
    protected function fees(): array
    {
        return Payment::where('account_id', $this->referrer->account_id)->whereNull('asaas_reference')->orderBy('due_date')->get()
            ->map(fn ($p) => $p->due_date->format('d/m/Y').' '.$p->status.' '.$p->value)->all();
    }

    public function test_the_free_month_never_takes_a_one_off_charge(): void
    {
        $this->contract($this->referrer, 'Team');
        $this->nextDay();
        $this->actingAs(User::factory()->superadmin()->create())->post(route('superadmin.billing.one-off'), ['account_id' => $this->referrer->account_id, 'value' => 500, 'due_date' => '2026-12-30', 'description' => 'Treinamento da equipe', 'billing_type' => 'PIX'])->assertSessionHas('success');
        $this->refer('beta');

        $this->assertSame('pending', Payment::where('description', 'Treinamento da equipe')->sole()->status);
        $this->assertSame(['22/12/2026 received 29.90', '22/01/2027 canceled 29.90'], $this->fees());
        $reward = ReferralReward::where('account_id', $this->referrer->account_id)->sole();
        $this->assertSame(['applied', 29.9, '2027-01-22'], [$reward->status, (float) $reward->amount, $reward->payment->due_date->toDateString()]);
    }

    /** Assinatura antiga, sem o número do Asaas: o mês grátis espera, e a avulsa em aberto continua sendo cobrada. */
    public function test_without_the_number_of_the_subscription_the_one_off_charge_is_still_owed(): void
    {
        $this->contract($this->referrer, 'Team')->update(['asaas_subscription_id' => null]);
        $this->actingAs(User::factory()->superadmin()->create())->post(route('superadmin.billing.one-off'), ['account_id' => $this->referrer->account_id, 'value' => 500, 'due_date' => '2026-12-30', 'description' => 'Treinamento', 'billing_type' => 'BOLETO'])->assertSessionHas('success');
        $this->refer('beta');

        $this->assertSame('pending', Payment::where('description', 'Treinamento')->sole()->status);
        $this->assertSame('pending', ReferralReward::where('account_id', $this->referrer->account_id)->sole()->status);
    }

    public function test_only_the_first_fee_of_the_plan_grants_the_month(): void
    {
        $this->contract($this->referrer, 'Team');
        $referred = $this->company('beta', '11.222.333/0001-81');
        app(Referrals::class)->attach($referred->account, ['referral' => app(Referrals::class)->codeFor($this->referrer->account)]);
        // Uma cobrança avulsa paga antes de contratar não concede o mês nem gasta a vez da primeira mensalidade.
        $this->actingAs(User::factory()->superadmin()->create())->post(route('superadmin.billing.one-off'), ['account_id' => $referred->account_id, 'value' => 500, 'due_date' => '2026-12-30', 'description' => 'Consultoria', 'billing_type' => 'PIX'])->assertSessionHas('success');
        $this->asaas->pay(Payment::where('description', 'Consultoria')->value('asaas_payment_id'));
        $this->deliver();
        $this->assertSame(0, ReferralReward::count());

        $this->contract($referred, 'Team');
        $this->nextDay();
        $this->assertSame(['applied', 'applied'], ReferralReward::orderBy('id')->pluck('status')->all());
        // No relatório Origem, a avulsa paga depois também não é renovação do plano.
        $this->actingAs(User::factory()->superadmin()->create())->post(route('superadmin.billing.one-off'), ['account_id' => $referred->account_id, 'value' => 80, 'due_date' => '2026-12-30', 'description' => 'Treinamento', 'billing_type' => 'PIX'])->assertSessionHas('success');
        $training = Payment::where('description', 'Treinamento')->sole();
        $this->asaas->pay($training->asaas_payment_id);
        $this->deliver();
        $this->assertSame('received', $training->fresh()->status);
        $this->assertFalse(MarketingEvent::where('event', 'renovacao')->where('reference', 'pay:'.$training->id)->exists());
    }

    public function test_a_lost_answer_never_gives_a_second_month(): void
    {
        $this->contract($this->referrer, 'Team');
        $this->nextDay(24);
        $this->assertSame(['22/12/2026 received 29.90', '22/01/2027 pending 29.90', '22/02/2027 pending 29.90'], $this->fees());

        // O Asaas exclui a de janeiro, mas a resposta se perde, e a conferência também.
        $this->asaas->fail = ['DELETE /payments/{id}' => [FakeAsaas::LOST], 'GET /payments/{id}' => [FakeAsaas::DOWN]];
        $this->refer('beta');
        $reward = ReferralReward::where('account_id', $this->referrer->account_id)->sole();
        $this->assertSame('pending', $reward->status);

        Carbon::setTestNow(Carbon::now()->addHour());
        $this->deliver();
        $this->assertSame(['applied', '2027-01-22'], [$reward->fresh()->status, $reward->fresh()->payment->due_date->toDateString()]);
        $this->assertSame(['22/12/2026 received 29.90', '22/01/2027 canceled 29.90', '22/02/2027 pending 29.90'], $this->fees());
    }

    public function test_each_reward_takes_its_own_month(): void
    {
        $this->contract($this->referrer, 'Team');
        $this->nextDay(24);
        $this->refer('beta');
        $this->refer('gama', '45.723.174/0001-10');

        $this->assertSame(['22/12/2026 received 29.90', '22/01/2027 canceled 29.90', '22/02/2027 canceled 29.90'], $this->fees());
        $this->assertSame(2, ReferralReward::where('account_id', $this->referrer->account_id)->where('status', 'applied')->distinct()->count('payment_id'));
    }

    public function test_the_yearly_discount_is_given_once_even_without_the_answer(): void
    {
        $this->contract($this->referrer, 'Team Anual');
        $this->refer('beta');
        Carbon::setTestNow('2027-11-20 12:00:00');
        $this->asaas->fail = ['PUT /payments/{id}' => [FakeAsaas::LOST]];
        $this->asaas->day();
        $this->deliver();
        $next = Payment::where('account_id', $this->referrer->account_id)->whereDate('due_date', '2027-12-22')->sole();
        $this->asaas->event('PAYMENT_UPDATED', $next->asaas_payment_id);
        $this->deliver();

        Carbon::setTestNow(Carbon::now()->addHour());
        $this->deliver();
        $price = (float) $this->plans['Team Anual']->price;
        $discounted = round($price - round($price / 12, 2), 2);
        $this->assertSame([$discounted, $discounted, 'applied'], [(float) $next->fresh()->value, (float) $this->asaas->payments[$next->asaas_payment_id]['value'], ReferralReward::where('account_id', $this->referrer->account_id)->value('status')]);
    }
}
