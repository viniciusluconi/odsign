<?php

namespace Tests\Feature;

use App\Models\Payment;
use App\Models\Subscription;
use App\Models\User;
use App\Services\Billing\BillingReminders;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\BillsWithAsaas;
use Tests\Support\FakeAsaas;
use Tests\TestCase;

/** Trocar o cartão ou a forma de pagamento sem mudar de plano: a mesma assinatura, o mesmo valor e o mesmo vencimento. */
class PaymentMethodChangeTest extends TestCase
{
    use BillsWithAsaas;

    protected User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->billing();
        $this->admin = $this->customer();
    }

    protected function subscribed(string $method): Subscription
    {
        $sub = $this->contract($this->admin, 'Team', $method);
        $this->nextDay(3);

        return $sub->fresh();
    }

    protected function to(string $method, array $extra = []): TestResponse
    {
        return $this->actingAs($this->admin->fresh())->post(route('settings.plan.method'), ['method' => $method] + $extra);
    }

    protected function fee(Subscription $sub): Payment
    {
        return $sub->openFees()->orderBy('due_date')->firstOrFail();
    }

    public function test_from_the_card_to_pix_keeps_the_subscription_and_the_due_date(): void
    {
        $sub = $this->subscribed('credit_card');
        $fee = $this->fee($sub);
        $this->assertTrue(BillingReminders::automatic($fee));
        $before = [$sub->asaas_subscription_id, $sub->paidUntil(), $sub->effectiveValue()];
        $props = $this->actingAs($this->admin->fresh())->get(route('settings.plan'))->viewData('page')['props'];
        $this->assertSame(['credit_card', '2027-01-22'], [$props['subscription']['method'], $props['methodChange']['card_fee']['due_date']]);

        $this->to('pix')->assertRedirect(route('settings.plan'))->assertSessionHas('success', 'Pronto: as próximas cobranças saem por Pix.');
        $this->deliver();
        $sub->refresh();
        $this->assertSame([...$before, 'PIX'], [$sub->asaas_subscription_id, $sub->paidUntil(), $sub->effectiveValue(), $sub->billing_type]);
        $this->assertSame(['PIX', 'PIX'], [$this->asaas->subscriptions[$sub->asaas_subscription_id]['billingType'], $this->asaas->payments[$fee->asaas_payment_id]['billingType']]);
        $this->assertFalse(BillingReminders::automatic($fee->fresh()), 'volta a receber o lembrete');
        $this->assertCount(1, $this->asaas->charging());
    }

    public function test_the_card_is_given_only_on_the_asaas_page(): void
    {
        $sub = $this->subscribed('pix');
        $fee = $this->fee($sub);
        // Nada do cartão passa por aqui, nem que venha no pedido.
        $this->to('credit_card', self::card())->assertRedirect($fee->invoice_url);
        $this->assertStringNotContainsString('4111', json_encode($this->asaas->subscriptions).json_encode($sub->fresh()->toArray()));
        $this->assertSame(['PIX', 'CREDIT_CARD'], [$sub->fresh()->billing_type, $sub->fresh()->next_billing_type]);

        // Só depois de pagar com ele é que as próximas saem sozinhas.
        $this->asaas->pay($fee->asaas_payment_id, 'PAYMENT_CONFIRMED');
        $this->deliver();
        $this->assertSame(['CREDIT_CARD', null], [$sub->fresh()->billing_type, $sub->fresh()->next_billing_type]);

        // Outro cartão, depois: a página da cobrança seguinte, sem mexer em nada lá.
        $this->to('credit_card')->assertSessionHas('error', 'A próxima cobrança ainda não foi gerada. Ela sai até 40 dias antes do vencimento, e aí dá para trocar o cartão.');
        $this->nextDay(20);
        $puts = $this->asaas->count('PUT /subscriptions/{id}');
        $this->to('credit_card')->assertRedirect($this->fee($sub->fresh())->invoice_url);
        $this->assertSame($puts, $this->asaas->count('PUT /subscriptions/{id}'));
    }

    public function test_who_is_late_can_pay_the_overdue_fee_another_way(): void
    {
        $sub = $this->subscribed('credit_card');
        $this->nextDay(30); // a mensalidade de 22/01 venceu: o cartão foi recusado
        $fee = $this->fee($sub);
        $this->assertSame(['overdue', 'overdue'], [$fee->status, $sub->fresh()->status]);

        $this->to('boleto')->assertSessionHas('success', 'Pronto: as próximas cobranças saem por boleto.');
        $this->assertSame(['BOLETO', 'BOLETO'], [$fee->fresh()->billing_type, $this->asaas->payments[$fee->asaas_payment_id]['billingType']]);
    }

    public function test_without_an_answer_nothing_changes(): void
    {
        $sub = $this->subscribed('credit_card');
        $this->asaas->fail['PUT /subscriptions/{id}'] = FakeAsaas::DOWN;
        $this->to('pix')->assertSessionHas('error', 'Não foi possível trocar a forma de pagamento agora. Nada foi alterado: tente de novo em alguns minutos.');
        $this->assertSame('CREDIT_CARD', $sub->fresh()->billing_type);
        $this->asaas->fail['PUT /subscriptions/{id}'] = FakeAsaas::LOST;
        $this->to('pix')->assertSessionHas('success');
        $this->assertSame('PIX', $sub->fresh()->billing_type);
    }

    public function test_only_who_pays_a_subscription_can_change_it(): void
    {
        $this->to('pix')->assertSessionHas('error', 'Não há uma assinatura paga em que trocar a forma de pagamento.');
        $this->assertNull($this->actingAs($this->admin->fresh())->get(route('settings.plan'))->viewData('page')['props']['methodChange']);
        $this->subscribed('pix');
        $sender = User::factory()->role('sender')->create(['account_id' => $this->admin->account_id, 'phone_verified_at' => now()]);
        $this->actingAs($sender)->post(route('settings.plan.method'), ['method' => 'boleto'])->assertForbidden();
        // Plano cancelado não tem o que trocar.
        $this->actingAs($this->admin->fresh())->post(route('settings.plan.cancel-subscription'))->assertSessionHas('success');
        $this->to('boleto')->assertSessionHas('error');
    }
}
