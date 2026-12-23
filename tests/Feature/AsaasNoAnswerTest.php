<?php

namespace Tests\Feature;

use App\Models\Feature;
use App\Models\Payment;
use App\Models\ReferralReward;
use App\Models\Subscription;
use App\Models\User;
use App\Services\Billing\BillingService;
use App\Services\Billing\Referrals;
use App\Services\FeatureManager;
use App\Services\Support\SupportTools;
use App\Support\Dates;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\Concerns\BillsWithAsaas;
use Tests\Support\FakeAsaas;
use Tests\TestCase;

/**
 * O Asaas não respondeu: isso nunca é recusa nem confirmação. O que foi pedido fica aqui, é conferido pela referência antes
 * de criar outro, e nada é cobrado duas vezes.
 */
class AsaasNoAnswerTest extends TestCase
{
    use BillsWithAsaas;

    protected User $team;

    protected function setUp(): void
    {
        parent::setUp();
        $this->billing();
        $this->team = User::factory()->superadmin()->create();
    }

    // ---------------------------------------------------------------- contratação online

    public function test_an_order_created_without_an_answer_is_found_right_away(): void
    {
        foreach (['pix' => 'order.pix.payload', 'boleto' => 'order.boleto.line'] as $method => $shown) {
            $admin = $this->customer();
            $before = $this->asaas->count('POST /subscriptions');
            $this->asaas->fail['POST /subscriptions'] = [FakeAsaas::LOST];

            $this->order($admin, 'Team', $method)->assertOk()->assertJsonPath('order.state', 'awaiting')->assertJsonPath('order.confirming', false)->assertJsonPath($shown, fn ($v) => (bool) $v);

            $this->assertSame(1, $this->asaas->count('POST /subscriptions') - $before, $method);
            $this->assertSame(1, Subscription::where('account_id', $admin->account_id)->count());
        }
    }

    public function test_an_order_still_without_an_answer_waits_and_is_never_created_twice(): void
    {
        $admin = $this->customer();
        // A criação se perde e a conferência também não responde.
        $this->asaas->fail = ['POST /subscriptions' => [FakeAsaas::LOST], 'GET /subscriptions' => [FakeAsaas::DOWN, 503, 503, null]];

        $order = $this->order($admin, 'Team')->assertOk()->assertJsonPath('order.state', 'awaiting')->assertJsonPath('order.confirming', true)->assertJsonPath('order.pix', null)->json('order');
        // Tentar de novo, trocar de forma ou cancelar esperam a resposta, com um texto que não fala de cartão.
        $this->order($admin, 'Business', 'credit_card')->assertStatus(422)->assertJsonPath('message', 'O sistema de pagamentos ainda não respondeu ao seu pedido. Aguarde um minuto e tente de novo: nada é cobrado duas vezes.');
        $this->actingAs($admin->fresh())->post(route('settings.plan.cancel'))->assertSessionHas('error', fn ($m) => str_contains($m, 'ainda não respondeu'));
        $this->assertSame(1, $this->asaas->count('POST /subscriptions'));

        // A página, que consulta sozinha, mostra o Pix assim que o Asaas responde; pago, o plano vale.
        $this->orderStatus($admin, $order['id'])->assertJsonPath('order.confirming', false)->assertJsonPath('order.pix.payload', 'PIX-'.$this->firstCharge($order['id']));
        $this->asaas->pay($this->firstCharge($order['id']));
        $this->deliver();
        $this->nextDay(9);
        $account = $admin->account->fresh();
        $this->assertSame(['Team', 'active'], [$account->plan->name, $account->status], 'conta em dia');
        $this->assertCount(1, $this->asaas->charging());
    }

    public function test_an_order_that_never_reached_the_asaas_is_dropped_after_a_few_minutes(): void
    {
        $admin = $this->customer();
        $this->asaas->fail['POST /subscriptions'] = [FakeAsaas::DOWN];
        $order = $this->order($admin, 'Team')->assertOk()->assertJsonPath('order.confirming', true)->json('order');

        $this->travel(4)->minutes();
        $this->orderStatus($admin, $order['id'])->assertJsonPath('order.state', 'canceled');
        $this->order($admin, 'Team')->assertOk()->assertJsonPath('order.confirming', false);
        $this->assertCount(1, $this->asaas->charging());
    }

    public function test_the_webhook_that_arrives_before_the_answer_keeps_the_asaas_id(): void
    {
        $admin = $this->customer();
        // O Asaas cria a assinatura, cobra o cartão e avisa pelo webhook; a resposta da criação é que se perde.
        $this->asaas->fail['POST /subscriptions'] = [FakeAsaas::LOST];
        $this->asaas->whenLost = function () {
            foreach ($this->asaas->events as $event) {
                app(BillingService::class)->handleWebhook($event);
            }
            $this->asaas->events = [];
        };

        $this->order($admin, 'Team', 'credit_card')->assertOk()->assertJsonPath('order.state', 'paid');
        $sub = Subscription::sole();
        $this->assertSame($this->asaas->charging()[0], $sub->asaas_subscription_id);

        // Com o id, a renovação anda e cancelar para mesmo a cobrança.
        $this->nextDay(32);
        $this->assertSame('2027-02-22', $sub->fresh()->next_due_date->toDateString());
        $this->actingAs($admin->fresh())->post(route('settings.plan.cancel-subscription'))->assertSessionHas('success', fn ($m) => str_contains($m, 'já foi cancelada'));
        $this->assertSame([], $this->asaas->charging());
    }

    public function test_no_order_is_created_when_not_even_the_customer_answers(): void
    {
        $this->asaas->fail['POST /customers'] = [FakeAsaas::DOWN];
        $this->order($this->customer(), 'Team')->assertStatus(422)->assertJsonPath('message', 'Não foi possível processar o pagamento agora. Tente de novo em alguns minutos.');
        $this->assertSame(0, Subscription::count());
    }

    public function test_the_order_made_by_the_support_chat_waits_for_the_answer_too(): void
    {
        $admin = $this->customer();
        $this->asaas->fail = ['POST /subscriptions' => [FakeAsaas::LOST], 'GET /subscriptions' => [FakeAsaas::DOWN]];

        app(SupportTools::class)->run('odsign_alterar_plano', $admin->fresh(), ['plano_id' => (string) $this->plans['Team']->id, 'forma_de_pagamento' => 'pix'], 'conversa-1', 'm1');
        $answer = app(SupportTools::class)->run('odsign_confirmar', $admin->fresh(), [], 'conversa-1', 'm2');
        $this->assertTrue($answer['feito']);
        $this->assertStringContainsString('Não faça outro pedido', $answer['orientacao']);
        $this->orderStatus($admin, Subscription::sole()->id)->assertJsonPath('order.pix.payload', fn ($v) => (bool) $v);
        $this->assertCount(1, $this->asaas->charging());
    }

    // ---------------------------------------------------------------- cancelar e desfazer

    public function test_a_plan_without_the_asaas_id_is_only_canceled_after_the_asaas_is_consulted(): void
    {
        $admin = $this->customer();
        $sub = $this->contract($admin, 'Team', 'credit_card');
        $sub->update(['asaas_subscription_id' => null]);
        $cancel = fn () => $this->actingAs($admin->fresh())->post(route('settings.plan.cancel-subscription'));

        $this->asaas->fail['GET /subscriptions'] = [FakeAsaas::DOWN];
        $cancel()->assertSessionHas('error', 'Não foi possível falar com o sistema de pagamentos agora. Nada foi alterado: tente de novo em alguns minutos.');
        $this->assertNull($sub->fresh()->canceled_at);

        $cancel()->assertSessionHas('success');
        $this->assertSame([[], []], [$this->asaas->charging(), $this->asaas->open()]);
    }

    public function test_undoing_twice_after_a_lost_answer_leaves_one_subscription(): void
    {
        $admin = $this->customer();
        $this->contract($admin, 'Team', 'credit_card');
        $this->actingAs($admin->fresh())->post(route('settings.plan.cancel-subscription'))->assertSessionHas('success');
        // Sem a tokenização, o Asaas recusa mudar o vencimento da assinatura no cartão: entra outra no lugar.
        $this->asaas->fail = ['PUT /subscriptions/{id}' => [400, 400], 'POST /subscriptions' => [FakeAsaas::LOST], 'GET /subscriptions' => [null, FakeAsaas::DOWN]];
        $resume = fn () => $this->actingAs($admin->fresh())->post(route('settings.plan.resume'));

        $resume()->assertSessionHas('error', 'O sistema de pagamentos não respondeu, e o plano segue cancelado. Tente desfazer de novo em alguns minutos: nada é cobrado duas vezes.');
        $this->assertNotNull(Subscription::sole()->canceled_at);
        $resume()->assertSessionHas('success');
        $this->deliver();

        $this->assertSame(2, $this->asaas->count('POST /subscriptions'), 'a contratação e uma só no lugar dela');
        $this->assertSame([Subscription::sole()->asaas_subscription_id], $this->asaas->charging());
        $this->nextDay(30);
        $this->assertCount(2, $this->asaas->open(), 'as mensalidades de janeiro e fevereiro, uma de cada');
    }

    /** No cartão, desfazer cria outra assinatura: a cobrança dela aparece em Plano e cobrança, mesmo que o aviso chegue antes da resposta. */
    public function test_the_charge_of_an_undone_cancellation_always_shows(): void
    {
        $admin = $this->customer();
        $this->contract($admin, 'Team', 'credit_card');
        $this->nextDay();
        $this->actingAs($admin->fresh())->post(route('settings.plan.cancel-subscription'))->assertSessionHas('success');
        $this->deliver();
        $this->asaas->fail['PUT /subscriptions/{id}'] = 400;
        $this->asaas->during['POST /subscriptions'] = function () {
            while ($event = array_shift($this->asaas->events)) {
                $this->hook($event['event'], $event['payment'])->assertOk();
            }
        };
        $this->actingAs($admin->fresh())->post(route('settings.plan.resume'))->assertSessionHas('success');

        $open = $this->asaas->open();
        $this->assertCount(1, $open);
        $this->assertSame(['pending', '2027-01-22'], [($fee = Payment::where('asaas_payment_id', $open[0])->sole())->status, $fee->due_date->toDateString()]);
    }

    /** Desfazer sem resposta, e a pessoa paga a cobrança que o Asaas mandou: o plano segue cancelado, e a equipe devolve ou acerta. */
    public function test_money_for_an_undo_that_did_not_happen_reaches_the_team(): void
    {
        $admin = $this->customer();
        $this->contract($admin, 'Team', 'credit_card');
        $this->nextDay();
        $this->actingAs($admin->fresh())->post(route('settings.plan.cancel-subscription'))->assertSessionHas('success');
        $this->deliver();
        $this->asaas->fail = ['PUT /subscriptions/{id}' => 400, 'POST /subscriptions' => [FakeAsaas::LOST], 'GET /subscriptions' => [null, FakeAsaas::DOWN]];
        $this->actingAs($admin->fresh())->post(route('settings.plan.resume'))->assertSessionHas('error');
        $this->asaas->fail = [];
        $this->asaas->pay($this->asaas->open()[0]);
        $this->deliver();

        $this->assertNotNull(Subscription::sole()->canceled_at);
        $this->assertContains('platform.payment_review', $this->bell($this->team));
    }

    /** O mês grátis da indicação espera o Asaas responder: se o plano muda ou é cancelado e desfeito nesse meio tempo, ele sai na mensalidade que vale. */
    #[TestWith(['troca de plano'])]
    #[TestWith(['cancelar e desfazer'])]
    public function test_the_free_month_follows_the_plan_in_force(string $case): void
    {
        Feature::where('key', 'referral')->update(['default_enabled' => true]);
        app(FeatureManager::class)->flush();
        $company = fn (string $name, string $document) => $this->customer(account: ['name' => $name, 'email' => "financeiro@{$name}.test", 'document' => $document], user: ['email' => "dono@{$name}.test"]);
        $referrer = $company('acme', '529.982.247-25');
        $referred = $company('beta', '11.222.333/0001-81');
        app(Referrals::class)->attach($referred->account, ['referral' => app(Referrals::class)->codeFor($referrer->account)]);
        $this->contract($referrer, 'Team');
        $this->nextDay();
        $this->asaas->fail = ['DELETE /payments/{id}' => [503, 503, 503]];
        $this->contract($referred, 'Team');
        $reward = ReferralReward::where('account_id', $referrer->account_id)->sole();
        $this->assertSame('pending', $reward->status);
        $this->asaas->fail = [];

        if ($case === 'troca de plano') {
            $this->contract($referrer, 'Business');
        } else {
            $this->actingAs($referrer->fresh())->post(route('settings.plan.cancel-subscription'))->assertSessionHas('success');
            $this->nextDay();
            $this->actingAs($referrer->fresh())->post(route('settings.plan.resume'))->assertSessionHas('success');
        }
        $this->nextDay(2);

        $this->assertSame('applied', $reward->fresh()->status);
        $this->assertSame($referrer->account->fresh()->subscription->id, $reward->fresh()->payment->subscription_id);
        $fees = Payment::where('account_id', $referrer->account_id)->whereDate('due_date', '>', '2027-01-01')->where('status', 'pending')->count();
        $this->assertSame(0, $fees, 'nenhuma mensalidade de janeiro a pagar');
    }

    public function test_a_plan_whose_subscription_no_longer_exists_in_the_asaas_can_be_canceled(): void
    {
        $admin = $this->customer();
        $sub = $this->contract($admin, 'Team', 'credit_card');
        unset($this->asaas->subscriptions[$sub->asaas_subscription_id]);

        $this->actingAs($admin->fresh())->post(route('settings.plan.cancel-subscription'))->assertSessionHas('success');
        $this->assertNotNull($sub->fresh()->canceled_at);
    }

    public function test_the_replaced_plan_stops_charging_even_when_its_removal_gets_no_answer(): void
    {
        $admin = $this->customer();
        $this->contract($admin, 'Team');
        $this->asaas->fail['DELETE /subscriptions/{id}'] = [FakeAsaas::DOWN, 500];
        $this->contract($admin, 'Business');
        $this->assertCount(2, $this->asaas->charging(), 'ainda sem resposta');

        $this->nextDay(2);
        $this->assertSame([$admin->account->fresh()->subscription->asaas_subscription_id], $this->asaas->charging());
        $this->assertSame(0, DB::table('failed_jobs')->count());
    }

    public function test_a_canceled_order_says_when_the_asaas_has_not_answered_and_leaves_no_debt(): void
    {
        $admin = $this->customer();
        $cancel = fn () => $this->actingAs($admin->fresh())->post(route('settings.plan.cancel'));
        $this->order($admin, 'Team')->assertOk();
        $cancel()->assertSessionHas('success', 'Pedido cancelado. Seu plano atual continua o mesmo.');
        $this->assertSame([], $this->asaas->charging());

        $this->order($admin, 'Team')->assertOk();
        $this->asaas->fail['DELETE /subscriptions/{id}'] = [FakeAsaas::DOWN];
        $cancel()->assertSessionHas('success', 'Pedido cancelado. Seu plano atual continua o mesmo. O sistema de pagamentos não respondeu agora, e a cobrança sai de lá assim que ele voltar: se ela ainda chegar, não precisa pagar.');
        $this->deliver();
        $this->nextDay(41);

        $this->assertSame([[], []], [$this->asaas->charging(), $this->asaas->open()]);
        $this->assertSame(['active', []], [$admin->account->fresh()->status, $this->bell($admin)], 'conta gratuita, sem dever nada');
    }

    public function test_a_subscription_that_is_not_valid_here_is_removed_at_its_next_charge(): void
    {
        $admin = $this->customer();
        $order = Subscription::findOrFail($this->order($admin, 'Team')->assertOk()->json('order.id'));
        $this->deliver();
        // Cancelada aqui e viva no Asaas, sem nada na fila; e outra de um pedido que não existe mais aqui.
        $order->update(['status' => 'canceled']);
        Payment::where('subscription_id', $order->id)->update(['status' => 'canceled']);
        $customer = $admin->account->fresh()->asaas_customer_id;
        $subscribe = fn (?string $reference) => Http::post('https://api-sandbox.asaas.com/v3/subscriptions', ['customer' => $customer, 'value' => 29.9, 'cycle' => 'MONTHLY', 'billingType' => 'PIX', 'nextDueDate' => Dates::today(), 'externalReference' => $reference, 'description' => 'Plano Team'])->json('id');
        $orphan = $subscribe('sub:999999');
        // A criada à mão no painel do Asaas, sem a nossa referência, não é daqui para tirar.
        $byHand = $subscribe(null);

        $this->nextDay(2);

        $this->assertSame([$byHand], $this->asaas->charging());
        $this->assertSame([], array_intersect($this->asaas->chargesOf($orphan), $this->asaas->open()));
        $this->assertSame(0, Payment::whereNotNull('subscription_id')->where('status', '<>', 'canceled')->count());
        $this->assertSame(['active', 'Starter'], [$admin->account->fresh()->status, $admin->account->fresh()->plan->name]);
    }

    public function test_a_repeated_subscription_there_is_removed_and_its_charges_are_not_fees_here(): void
    {
        $admin = $this->customer();
        $team = $this->contract($admin, 'Team');
        // O Asaas tem duas assinaturas com a mesma referência, e só uma é a daqui.
        Http::post('https://api-sandbox.asaas.com/v3/subscriptions', ['customer' => $admin->account->fresh()->asaas_customer_id, 'value' => 29.9, 'cycle' => 'MONTHLY', 'billingType' => 'PIX', 'nextDueDate' => Dates::today(), 'externalReference' => 'sub:'.$team->id, 'description' => 'Plano Team']);
        $copy = array_values(array_diff($this->asaas->charging(), [$team->asaas_subscription_id]))[0];
        $this->deliver();
        $this->assertSame(1, Payment::where('subscription_id', $team->id)->count(), 'nada a mais a pagar aqui');

        // Paga antes de sair de lá: a equipe devolve, e o vencimento do plano não muda.
        $this->asaas->pay($this->asaas->chargesOf($copy)[0]);
        $this->deliver();
        $this->assertSame(['2027-01-22', 'active'], [$team->fresh()->next_due_date->toDateString(), $team->fresh()->status]);
        $this->assertContains('platform.payment_review', $this->bell($this->team));

        $this->nextDay(2);
        $this->assertSame([$team->asaas_subscription_id], $this->asaas->charging());
    }

    public function test_a_one_off_charge_is_still_owed_after_the_plan_changes_and_the_old_fees_are_not(): void
    {
        config(['services.asaas.overdue_days' => 3]);
        $admin = $this->customer();
        $team = $this->contract($admin, 'Team');
        $this->actingAs($this->team)->post(route('superadmin.billing.one-off'), ['account_id' => $admin->account_id, 'value' => 500, 'due_date' => '2026-12-24', 'description' => 'Treinamento', 'billing_type' => 'BOLETO'])->assertSessionHas('success');
        $this->nextDay();
        $this->contract($admin, 'Business');
        // Uma mensalidade do plano trocado que tenha sobrado vencida aqui não é dívida.
        $left = $admin->account->payments()->create(['subscription_id' => $team->id, 'asaas_payment_id' => 'pay_sobra', 'description' => 'Plano Team', 'value' => 23.8, 'billing_type' => 'PIX', 'status' => 'overdue', 'due_date' => '2026-12-01']);
        $this->assertFalse($left->isOwed());
        $this->nextDay();
        $this->assertSame('active', $admin->account->fresh()->status);

        $this->nextDay(6);
        $this->assertSame('suspended', $admin->account->fresh()->status, 'o treinamento venceu e não foi pago');
        $this->assertContains('billing.payment_overdue', $this->bell($admin), 'e o cliente foi avisado');
        $this->asaas->pay(Payment::where('description', 'Treinamento')->value('asaas_payment_id'));
        $this->deliver();
        $this->assertSame('active', $admin->account->fresh()->status);
    }

    public function test_paying_a_one_off_charge_never_brings_back_the_plan_it_was_linked_to(): void
    {
        // Um plano definido pela equipe que o cliente nunca pagou, trocado depois pelo gratuito.
        $admin = $this->customer();
        $define = fn (string $plan) => $this->actingAs($this->team)->post(route('superadmin.billing.subscribe'), ['account_id' => $admin->account_id, 'plan_id' => $this->plans[$plan]->id, 'discount' => 0, 'courtesy' => false, 'billing_type' => 'BOLETO', 'next_due_date' => '2026-12-30'])->assertSessionHas('success');
        $define('Team');
        $this->actingAs($this->team)->post(route('superadmin.billing.one-off'), ['account_id' => $admin->account_id, 'value' => 500, 'due_date' => '2026-12-30', 'description' => 'Treinamento', 'billing_type' => 'BOLETO'])->assertSessionHas('success');
        $define('Starter');
        $this->deliver();

        $this->asaas->pay(Payment::where('description', 'Treinamento')->value('asaas_payment_id'));
        $this->deliver();
        $this->assertSame(['Starter', 'received'], [$admin->account->fresh()->plan->name, Payment::where('description', 'Treinamento')->value('status')]);
        $this->assertNotContains('platform.payment_review', $this->bell($this->team));
    }

    // ---------------------------------------------------------------- pelo painel

    public function test_one_off_charge_is_never_created_twice(): void
    {
        $admin = $this->customer('Team');
        $form = ['account_id' => $admin->account_id, 'value' => 500, 'due_date' => '2026-12-30', 'description' => 'Treinamento', 'billing_type' => 'BOLETO'];
        $create = fn () => $this->actingAs($this->team)->post(route('superadmin.billing.one-off'), $form);
        $this->asaas->fail = ['POST /payments' => [FakeAsaas::LOST], 'GET /payments' => [FakeAsaas::DOWN, FakeAsaas::DOWN]];

        $create()->assertSessionHas('error', 'Não tivemos resposta do Asaas. Confira em Cobranças antes de tentar de novo.');
        // Em Cobranças ela aparece como ainda sem resposta, e não dá para cancelar nem dar baixa às cegas.
        $payment = Payment::sole();
        $this->get(route('superadmin.billing.index'))->assertInertia(fn ($p) => $p->where('payments.data.0.unconfirmed', true));
        $this->post(route('superadmin.billing.cancel', $payment))->assertSessionHas('error', fn ($m) => str_contains($m, 'Não tivemos resposta'));
        $this->assertSame('pending', $payment->fresh()->status);

        $create()->assertSessionHas('success', 'Cobrança criada.');
        $this->assertCount(1, $this->asaas->payments);
        $this->assertSame([1, array_key_first($this->asaas->payments)], [Payment::count(), $payment->fresh()->asaas_payment_id]);
        $this->assertNotNull($payment->fresh()->invoice_url);

        // Outra igual, pedida depois de a primeira ter dado certo, é outra cobrança.
        $create()->assertSessionHas('success');
        $this->assertCount(2, $this->asaas->payments);

        // Sem resposta de novo, mas o aviso do Asaas ou a rotina a confirma antes de a equipe repetir: é a mesma.
        foreach (['aviso', 'rotina'] as $i => $how) {
            $form['value'] = 700 + $i;
            $this->asaas->fail = ['POST /payments' => [FakeAsaas::LOST], 'GET /payments' => [FakeAsaas::DOWN]];
            $create()->assertSessionHas('error');
            if ($how === 'rotina') {
                $this->asaas->events = [];
                $this->artisan('billing:pending-orders')->assertSuccessful();
            } else {
                $this->deliver();
            }
            $create()->assertSessionHas('success', 'Cobrança criada.');
            $this->assertCount(3 + $i, $this->asaas->payments, $how);
            $this->assertSame(3 + $i, Payment::count(), $how);
        }
    }

    public function test_one_off_charge_that_never_reached_the_asaas_is_sent_again_with_the_same_reference(): void
    {
        $admin = $this->customer('Team');
        $create = fn () => $this->actingAs($this->team)->post(route('superadmin.billing.one-off'), ['account_id' => $admin->account_id, 'value' => 80.5, 'due_date' => '2026-12-30', 'description' => 'Consultoria', 'billing_type' => 'PIX']);
        $this->asaas->fail['POST /payments'] = [FakeAsaas::DOWN];

        $create()->assertSessionHas('error');
        $create()->assertSessionHas('error', 'O Asaas ainda não confirmou esta cobrança. Aguarde alguns minutos e tente de novo.');
        $this->travel(4)->minutes();
        $create()->assertSessionHas('success');

        $payment = Payment::sole();
        $this->assertSame(['pay:'.$payment->id, 80.5], [$this->asaas->payments[$payment->asaas_payment_id]['externalReference'], $this->asaas->payments[$payment->asaas_payment_id]['value']]);
    }

    public function test_a_one_off_charge_without_an_answer_never_suspends_the_account(): void
    {
        $admin = $this->customer('Team');
        $this->asaas->fail['POST /payments'] = [FakeAsaas::DOWN];
        $this->actingAs($this->team)->post(route('superadmin.billing.one-off'), ['account_id' => $admin->account_id, 'value' => 500, 'due_date' => Dates::today(), 'description' => 'Treinamento', 'billing_type' => 'BOLETO'])->assertSessionHas('error');

        $this->nextDay(10);
        $this->assertSame('active', $admin->account->fresh()->status, 'o cliente nunca recebeu essa cobrança');
    }

    public function test_subscription_set_by_the_team_without_an_answer_leaves_one_charging(): void
    {
        $admin = $this->customer();
        $current = $this->contract($admin, 'Business');
        $this->travel(1)->minutes();
        $form = ['account_id' => $admin->account_id, 'plan_id' => $this->plans['Corporate']->id, 'discount' => 0, 'courtesy' => false, 'billing_type' => 'BOLETO', 'next_due_date' => '2026-12-30'];
        $define = fn () => $this->actingAs($this->team)->post(route('superadmin.billing.subscribe'), $form);
        $this->asaas->fail = ['POST /subscriptions' => [FakeAsaas::LOST, null], 'GET /subscriptions' => [FakeAsaas::DOWN, FakeAsaas::DOWN]];

        // Sem resposta: nada muda na conta, e a tentativa fica à vista em Cobranças.
        $define()->assertSessionHas('error', 'Não tivemos resposta do Asaas. Confira em Cobranças antes de tentar de novo.');
        $this->assertSame(['active', 'Business'], [$current->fresh()->status, $admin->account->fresh()->plan->name]);
        $this->get(route('superadmin.billing.index', ['tab' => 'subscriptions']))->assertInertia(fn ($p) => $p->where('subscriptions.data.0.unconfirmed', true)->where('subscriptions.data.0.status', 'pending'));
        $define()->assertSessionHas('error', 'Não tivemos resposta do Asaas. Confira em Cobranças antes de tentar de novo.');
        $this->assertSame(2, $this->asaas->count('POST /subscriptions'), 'a do Business e a primeira tentativa');

        $define()->assertSessionHas('success');
        $this->deliver();
        $account = $admin->account->fresh();
        $this->assertSame('Corporate', $account->plan->name);
        $this->assertSame([$account->subscription->asaas_subscription_id], $this->asaas->charging());
    }
}
