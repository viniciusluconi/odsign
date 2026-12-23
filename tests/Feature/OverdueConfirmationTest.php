<?php

namespace Tests\Feature;

use App\Models\Payment;
use App\Models\User;
use App\Models\UserNotification;
use App\Services\Notifications\NotificationCatalog;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Event;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\BillsWithAsaas;
use Tests\Support\FakeAsaas;
use Tests\TestCase;

/**
 * O aviso do pagamento pode não chegar: a conta só é suspensa por atraso pelo que o Asaas confirma que segue em aberto, e a
 * equipe fica sabendo quando ele não responde ou quando os avisos dele são recusados.
 */
class OverdueConfirmationTest extends TestCase
{
    use BillsWithAsaas;

    protected User $team;

    protected function setUp(): void
    {
        parent::setUp();
        $this->billing();
        $this->team = User::factory()->superadmin()->create();
    }

    /** Contas com a mensalidade de janeiro vencida, na véspera da suspensão (29/01/2027). @return list<User> */
    protected function late(string ...$names): array
    {
        $admins = array_map(fn (string $name) => $this->customer(account: ['name' => $name]), $names);
        foreach ($admins as $admin) {
            $this->contract($admin, 'Team', 'credit_card');
        }
        Carbon::setTestNow('2027-01-23 12:00:00');
        $this->asaas->day();
        $this->deliver();
        // O aviso de que os envios vão parar sai 3 dias antes.
        Carbon::setTestNow('2027-01-27 03:00:00');
        $this->schedule(['billing:suspend-overdue']);
        Carbon::setTestNow('2027-01-29 12:00:00');
        foreach ($admins as $admin) {
            $this->assertSame(['active', 'overdue'], [$admin->account->fresh()->status, $this->fee($admin)->status]);
        }

        return $admins;
    }

    protected function fee(User $admin): Payment
    {
        return Payment::where('account_id', $admin->account_id)->whereDate('due_date', '2027-01-22')->sole();
    }

    /** Paga no Asaas, e o aviso não chega. */
    protected function paySilently(User $admin): void
    {
        $this->asaas->pay($this->fee($admin)->asaas_payment_id);
        $this->asaas->events = [];
    }

    /** Os avisos da equipe sobre o Asaas, como ela lê. @return list<array{0: string, 1: string}> */
    protected function warnings(): array
    {
        return UserNotification::where('user_id', $this->team->id)->where('type', 'platform.asaas')->orderBy('id')->get()
            ->map(fn (UserNotification $n) => [($p = NotificationCatalog::present($n))['title'], $p['body']])->all();
    }

    // ---------------------------------------------------------------- antes de suspender

    public function test_who_paid_is_not_suspended_when_the_notice_never_arrived(): void
    {
        [$paid, $owes] = $this->late('Padaria Aurora', 'Mercado Sol');
        $this->paySilently($paid);
        $this->nextDay();

        $fee = $this->fee($paid);
        $this->assertSame(['active', 'received', '2027-01-29', 'active'], [$paid->account->fresh()->status, $fee->status, $fee->paid_at?->toDateString(), $fee->subscription->status], 'pago como se o aviso tivesse chegado');
        $this->assertContains('billing.payment_confirmed', $this->bell($paid));
        $this->assertSame(['suspended', 'overdue'], [$owes->account->fresh()->status, $this->fee($owes)->status], 'em aberto lá: suspende como sempre');
        $this->assertSame([], $this->warnings());
    }

    public function test_the_account_follows_what_the_asaas_says_about_the_charge(): void
    {
        [$deleted, $postponed, $disputed, $sent, $other] = $this->late('Excluída lá', 'Vencimento novo', 'Contestada', 'Em cobrança', 'Resposta trocada');
        $change = fn (User $admin, array $data) => $this->asaas->payments[$this->fee($admin)->asaas_payment_id] = $data + $this->asaas->payments[$this->fee($admin)->asaas_payment_id];
        $change($deleted, ['deleted' => true]);
        $change($postponed, ['status' => 'PENDING', 'dueDate' => '2027-02-05']);
        $change($disputed, ['status' => 'CHARGEBACK_REQUESTED']);
        $change($sent, ['status' => 'DUNNING_REQUESTED']);
        $change($other, ['id' => 'pay_outra']);
        $postponedId = $this->fee($postponed)->id;
        $this->asaas->events = [];
        $this->schedule(['billing:suspend-overdue']);
        $this->travel(1)->days();
        $this->schedule(['billing:suspend-overdue']);

        $this->assertSame(['active', 'canceled'], [$deleted->account->fresh()->status, $this->fee($deleted)->status]);
        $this->assertSame(['active', 'pending', '2027-02-05'], [$postponed->account->fresh()->status, Payment::find($postponedId)->status, Payment::find($postponedId)->due_date->toDateString()]);
        $this->assertSame('active', $disputed->account->fresh()->status, 'foi paga: a contestação não é atraso');
        $this->assertSame('suspended', $sent->account->fresh()->status);
        $this->assertSame(['active', 'overdue'], [$other->account->fresh()->status, $this->fee($other)->status], 'a resposta não diz nada desta cobrança');
    }

    public function test_every_late_charge_of_the_account_is_checked(): void
    {
        [$admin] = $this->late('Padaria Aurora');
        foreach (['Treinamento' => '2027-01-29', 'Consultoria' => '2027-01-29', 'Suporte' => '2027-02-01'] as $description => $due) {
            $this->actingAs($this->team)->post(route('superadmin.billing.one-off'), ['account_id' => $admin->account_id, 'value' => 80, 'due_date' => $due, 'description' => $description, 'billing_type' => 'BOLETO'])->assertSessionHas('success');
        }
        $this->deliver();
        $this->paySilently($admin);
        $charge = fn (string $description) => Payment::where('description', $description)->sole();
        $this->nextDay(7);
        $this->assertSame(['active', 'received', 'overdue', 'overdue', 'overdue'], [$admin->account->fresh()->status, $this->fee($admin)->status, $charge('Treinamento')->status, $charge('Consultoria')->status, $charge('Suporte')->status], 'a mensalidade foi paga, e as avulsas ainda têm prazo');

        // Duas avulsas são pagas sem aviso, a que suspenderia e a que venceu há poucos dias, e uma segue em aberto.
        foreach (['Treinamento', 'Suporte'] as $description) {
            $this->asaas->pay($charge($description)->asaas_payment_id);
        }
        $this->asaas->events = [];
        $this->nextDay();
        $this->assertSame(['suspended', 'received', 'overdue', 'received'], [$admin->account->fresh()->status, $charge('Treinamento')->status, $charge('Consultoria')->status, $charge('Suporte')->status]);

        // Tudo o que foi pago já está aqui: quitar a última traz a conta de volta na hora.
        $this->asaas->pay($charge('Consultoria')->asaas_payment_id);
        $this->deliver();
        $this->assertSame('active', $admin->account->fresh()->status);
    }

    public function test_who_pays_after_the_suspension_comes_back_even_without_the_notice(): void
    {
        [$pays, $owes, $byTeam] = $this->late('Padaria Aurora', 'Mercado Sol', 'Suspensa pela equipe');
        $this->nextDay();
        $this->assertSame(['suspended', 'suspended'], [$pays->account->fresh()->status, $owes->account->fresh()->status]);
        $byTeam->account->fresh()->setStatusByTeam(true);
        $byTeam->account->fresh()->setStatusByTeam(false);
        $this->paySilently($pays);
        $this->paySilently($byTeam);
        // Desligar a suspensão automática não prende quem já estava suspenso e pagou.
        config(['services.asaas.overdue_days' => 0]);
        $this->nextDay();

        $this->assertSame(['active', 'received'], [$pays->account->fresh()->status, $this->fee($pays)->status]);
        $this->assertSame('suspended', $owes->account->fresh()->status);
        $this->assertSame('suspended', $byTeam->account->fresh()->status, 'só a equipe desfaz a dela');
    }

    /** Suspensa por uma cobrança que deixou de ser devida, sem outro aviso do Asaas: volta na noite seguinte. */
    public function test_an_account_suspended_for_what_it_no_longer_owes_comes_back(): void
    {
        [$canceledOrder, $courtesy, $owes] = $this->late('Pedido cancelado', 'Cortesia da equipe', 'Mercado Sol');
        $this->nextDay();
        $this->assertSame('suspended', $canceledOrder->account->fresh()->status);
        $canceledOrder->account->fresh()->subscription->update(['status' => 'canceled']);
        $this->actingAs($this->team)->post(route('superadmin.billing.subscribe'), ['account_id' => $courtesy->account_id, 'plan_id' => $this->plans['Business']->id, 'courtesy' => true, 'billing_type' => 'PIX', 'next_due_date' => '2027-02-22'])->assertSessionHas('success');
        $this->asaas->events = [];

        $this->schedule(['billing:suspend-overdue']);
        $this->assertSame(['active', 'active', 'suspended'], array_map(fn (User $u) => $u->account->fresh()->status, [$canceledOrder, $courtesy, $owes]));
    }

    public function test_an_account_waiting_for_a_plan_comes_back_even_without_the_notice(): void
    {
        $pays = $this->customer();
        $owes = $this->customer();
        foreach ([$pays, $owes] as $admin) {
            $admin->account->forceFill(['free_until' => '2026-12-21'])->save();
        }
        $this->schedule(['billing:free-plans --end-only']);
        $orders = array_map(fn (User $admin) => $this->order($admin, 'Team', 'boleto')->assertOk()->json('order.id'), [$pays, $owes]);
        $this->deliver();
        $this->asaas->pay($this->firstCharge($orders[0]));
        $this->asaas->events = [];

        // De hora em hora, sem esperar o pedido vencer.
        $this->schedule(['billing:pending-orders']);
        $this->assertSame(['active', 'Team'], [$pays->account->fresh()->status, $pays->account->fresh()->plan->name]);
        $this->assertSame(['suspended', 'pending'], [$owes->account->fresh()->status, $owes->account->fresh()->pendingSubscription->status]);
    }

    public function test_a_plan_already_paid_counts_when_the_free_days_the_trial_or_the_old_plan_end(): void
    {
        $this->plans['Corporate']->update(['trial_days' => 7]);
        $free = $this->customer();
        $trial = $this->customer();
        $canceled = $this->customer();
        foreach ([$free, $trial, $canceled] as $admin) {
            $admin->account->forceFill(['free_until' => '2027-01-22'])->save();
        }
        $this->contract($canceled, 'Team');
        $this->actingAs($canceled->fresh())->post(route('settings.plan.cancel-subscription'))->assertSessionHas('success');
        $this->nextDay(25);
        $this->actingAs($trial->fresh())->post(route('settings.plan.trial'), ['plan_id' => $this->plans['Corporate']->id])->assertSessionHas('success');
        // Nos últimos dias, os três pedem o Business no boleto e pagam, e o aviso do pagamento se perde.
        $this->nextDay(4);
        $orders = array_map(fn (User $admin) => $this->order($admin, 'Business', 'boleto')->assertOk()->json('order.id'), [$free, $trial, $canceled]);
        $unpaid = $this->customer();
        $unpaid->account->forceFill(['free_until' => '2027-01-22'])->save();
        $this->order($unpaid, 'Business', 'boleto')->assertOk();
        $this->deliver();
        array_map(fn (int $order) => $this->asaas->pay($this->firstCharge($order)), $orders);
        $this->asaas->events = [];
        $state = fn () => array_map(fn (User $u) => $u->account->fresh()->status.' '.$u->account->fresh()->plan->name, [$free, $trial, $canceled, $unpaid]);

        // Sem resposta do Asaas, a conta fica para o dia seguinte. Sem os dias grátis ou o plano, ela já não envia.
        $this->asaas->fail['GET /subscriptions/{id}/payments'] = FakeAsaas::DOWN;
        $this->nextDay(3);
        $this->assertSame('2027-01-23', now()->toDateString());
        $this->assertSame(['active Starter', 'active Corporate', 'active Team', 'active Starter'], $state());
        $this->assertSame([0, 0, 0], array_map(fn (User $u) => $u->account->fresh()->limit('max_envelopes_month'), [$free, $canceled, $unpaid]));

        $this->asaas->fail = [];
        $this->nextDay();
        $this->assertSame(['active Business', 'active Business', 'active Business', 'suspended Starter'], $state());
    }

    public function test_what_only_exists_here_follows_the_rule_of_always(): void
    {
        $admin = $this->customer('Team');
        $local = Payment::create(['account_id' => $admin->account_id, 'value' => 80, 'due_date' => '2026-12-22', 'status' => 'pending', 'description' => 'Consultoria']);
        // Marcada como paga pela equipe: não é mais atraso, com o Asaas ligado ou não.
        $settled = $this->customer('Team');
        $byHand = Payment::create(['account_id' => $settled->account_id, 'value' => 80, 'due_date' => '2026-12-22', 'status' => 'pending', 'description' => 'Treinamento']);
        $this->nextDay(5);
        $this->actingAs($this->team)->post(route('superadmin.billing.paid', $byHand))->assertSessionHas('success');
        $this->nextDay(3);

        $this->assertSame(['suspended', 'overdue'], [$admin->account->fresh()->status, $local->fresh()->status]);
        $this->assertSame('active', $settled->account->fresh()->status);
        $this->assertSame(0, $this->asaas->count('GET /payments/{id}'), 'o Asaas não a conhece');
    }

    // ---------------------------------------------------------------- sem resposta

    public function test_without_an_answer_nobody_is_suspended_and_the_team_hears_if_it_lasts(): void
    {
        [$admin] = $this->late('Padaria Aurora');
        $this->asaas->fail['GET /payments/{id}'] = FakeAsaas::DOWN;
        $this->nextDay();
        $this->assertSame(['active', []], [$admin->account->fresh()->status, $this->warnings()], 'uma noite sem resposta passa sozinha');

        $this->nextDay();
        $this->assertSame('active', $admin->account->fresh()->status);
        $this->assertSame([['Padaria Aurora está em atraso, e o Asaas não confirma', 'Desde 30/01/2027 não dá para saber se a conta pagou, e nada muda nela até ele responder. Ele não está respondendo: use Testar conexão em Integrações › Asaas.']], $this->warnings());
        $this->nextDay(6);
        $this->assertCount(1, $this->warnings(), 'o mesmo aviso não se repete todo dia');
        $this->nextDay();
        $this->assertCount(2, $this->warnings(), 'uma vez por semana enquanto durar');

        // Voltou, e ela segue em aberto. A falta de resposta seguinte começa a contar de novo.
        $this->asaas->fail = [];
        $this->nextDay();
        $this->assertSame('suspended', $admin->account->fresh()->status);
        $this->asaas->fail['GET /payments/{id}'] = 503;
        $this->nextDay();
        $this->assertCount(2, $this->warnings());
        $this->nextDay();
        $this->assertCount(3, $this->warnings());
    }

    public function test_the_notice_says_how_many_accounts_wait_and_what_to_do(): void
    {
        [$admin] = $this->late('Padaria Aurora', 'Mercado Sol', 'Oficina Lua');
        // A chave trocada só de um lado.
        $this->asaas->fail['GET /payments/{id}'] = 401;
        $this->nextDay(2);
        $this->assertSame([['3 contas em atraso sem confirmação do Asaas', 'Desde 30/01/2027 não dá para saber se elas pagaram, e nada muda nelas até ele responder. A chave da API foi recusada: confira em Integrações › Asaas.']], $this->warnings());

        // Uma cobrança que não existe lá não prende as outras contas.
        $this->asaas->fail = [];
        unset($this->asaas->payments[$this->fee($admin)->asaas_payment_id]);
        $this->nextDay();
        $this->assertSame('active', $admin->account->fresh()->status);
        $this->assertSame(2, Payment::whereHas('account', fn ($q) => $q->where('status', 'suspended'))->distinct()->count('account_id'));
        $this->nextDay(7);
        $this->assertSame(['Padaria Aurora está em atraso, e o Asaas não confirma', 'Desde 30/01/2027 não dá para saber se a conta pagou, e nada muda nela até ele responder. A cobrança não existe lá: se ela não é devida, cancele em Cobranças.'], $this->warnings()[1]);
    }

    public function test_with_the_asaas_down_the_routine_does_not_wait_for_every_account(): void
    {
        $admins = $this->late('A', 'B', 'C', 'D', 'E', 'F');
        $before = $this->asaas->count('GET /payments/{id}');
        $this->asaas->fail['GET /payments/{id}'] = FakeAsaas::DOWN;
        $this->nextDay();
        $this->assertSame(3, $this->asaas->count('GET /payments/{id}') - $before);
        $this->assertSame(array_fill(0, 6, 'active'), array_map(fn (User $u) => $u->account->fresh()->status, $admins));

        // Falhas soltas não param a rotina: as outras contas são conferidas.
        $this->asaas->fail['GET /payments/{id}'] = [FakeAsaas::DOWN, null, 503, 503, null, FakeAsaas::DOWN];
        $this->schedule(['billing:suspend-overdue']);
        $this->assertSame(['active', 'suspended', 'active', 'active', 'suspended', 'active'], array_map(fn (User $u) => $u->account->fresh()->status, $admins));
    }

    public function test_with_the_integration_off_only_the_charges_from_here_suspend(): void
    {
        [$there, $here] = $this->late('Padaria Aurora', 'Mercado Sol');
        Payment::create(['account_id' => $here->account_id, 'value' => 80, 'due_date' => '2027-01-20', 'status' => 'pending', 'description' => 'Consultoria']);
        config(['services.asaas.key' => null]);
        $this->travel(1)->days();
        $this->schedule(['billing:suspend-overdue']);
        $this->travel(3)->days(); // a que só existe aqui também é avisada antes
        $this->schedule(['billing:suspend-overdue']);

        $this->assertSame(['active', 'suspended'], [$there->account->fresh()->status, $here->account->fresh()->status]);
        $this->assertSame([['Padaria Aurora está em atraso, e o Asaas não confirma', 'Desde 30/01/2027 não dá para saber se a conta pagou, e nada muda nela até ele responder. A integração está desligada: ligue em Integrações › Asaas.']], $this->warnings());
    }

    /** O teste grátis com um pedido em aberto espera o Asaas dizer se ele foi pago, mas nada novo é enviado depois do último dia. */
    public function test_with_the_integration_off_a_finished_trial_does_not_keep_sending(): void
    {
        $this->plans['Corporate']->update(['trial_days' => 7]);
        $admin = $this->customer();
        $this->actingAs($admin->fresh())->post(route('settings.plan.trial'), ['plan_id' => $this->plans['Corporate']->id])->assertSessionHas('success');
        $this->order($admin, 'Business', 'boleto')->assertOk();
        $this->deliver();
        config(['services.asaas.key' => null]);
        $limit = fn () => $admin->account->fresh()->limit('max_envelopes_month');
        $open = $limit();
        $this->nextDay(6);
        $this->assertSame($open, $limit(), 'até o último dia');
        $this->nextDay();

        $this->assertNotSame(0, $open);
        $this->assertSame(['active', 0, 'o teste grátis terminou'], [$admin->account->fresh()->status, $limit(), $admin->account->fresh()->planEndReason()]);
    }

    /** Cancelar plano sem resposta nenhuma: a pessoa lê que nada mudou, mas a renovação parou lá. A equipe confere. */
    public function test_the_team_checks_a_cancellation_that_was_never_answered(): void
    {
        $admin = $this->customer(account: ['name' => 'Padaria Aurora']);
        $sub = $this->contract($admin, 'Team');
        $cancel = fn () => $this->actingAs($admin->fresh())->post(route('settings.plan.cancel-subscription'));
        // Com a conferência dizendo que ela segue ativa, não há o que conferir.
        $this->asaas->fail = ['PUT /subscriptions/{id}' => [FakeAsaas::DOWN]];
        $cancel()->assertSessionHas('error');
        $this->assertSame([], $this->warnings());

        $this->asaas->fail = ['PUT /subscriptions/{id}' => [FakeAsaas::LOST], 'GET /subscriptions/{id}' => [FakeAsaas::DOWN]];
        $cancel()->assertSessionHas('error');
        $this->assertSame(['active', 'INACTIVE'], [$sub->fresh()->status, $this->asaas->subscriptions[$sub->asaas_subscription_id]['status']]);
        $this->assertSame([['Padaria Aurora tentou cancelar o plano, e o Asaas não respondeu', 'A tela pediu para tentar de novo, mas a renovação pode ter parado lá. Confira a assinatura no painel do Asaas: inativa, ela não cobra mais, e o plano segue valendo aqui.']], $this->warnings());
    }

    // ---------------------------------------------------------------- avisos do Asaas recusados

    /** @param  array<string, mixed>  $payload */
    protected function refused(array $payload, ?string $token): TestResponse
    {
        return $this->postJson(route('webhooks.asaas'), $payload, $token === null ? [] : ['asaas-access-token' => $token])->assertUnauthorized();
    }

    /** As linhas do log a partir daqui. @return \ArrayObject<int, string> */
    protected function logged(): \ArrayObject
    {
        $lines = new \ArrayObject;
        Event::listen(MessageLogged::class, fn (MessageLogged $m) => $lines[] = $m->level.' '.$m->message.' '.json_encode($m->context));

        return $lines;
    }

    public function test_the_team_is_told_once_a_day_when_the_asaas_is_refused(): void
    {
        $admin = $this->customer(account: ['name' => 'Padaria Aurora']);
        $sub = $this->contract($admin, 'Team');
        $log = $this->logged();
        // O token foi trocado só aqui: o Asaas segue mandando o antigo.
        config(['services.asaas.webhook_token' => 'token-novo-daqui']);
        $payment = $this->asaas->payments[$this->firstCharge($sub->id)];
        foreach (range(1, 20) as $i) {
            $this->refused(['event' => 'PAYMENT_RECEIVED', 'payment' => $payment], 'tok-123');
        }

        $this->assertSame([['O Asaas não consegue avisar os pagamentos', 'Um aviso de pagamento foi recusado: o token do webhook daqui é diferente do que está no Asaas. Deixe os dois iguais e, no painel do Asaas, reative a fila de webhooks se ela tiver parado.']], $this->warnings());
        $this->assertCount(1, $log);
        $this->assertStringStartsWith('warning Webhook do Asaas recusado', $log[0]);
        $this->assertStringNotContainsString('tok-123', $log[0]);
        $this->assertStringNotContainsString('token-novo-daqui', $log[0]);

        $this->travel(25)->hours();
        $this->refused(['event' => 'PAYMENT_RECEIVED', 'payment' => $payment], 'tok-123');
        $this->assertSame([2, 2], [count($this->warnings()), count($log)], 'no dia seguinte, de novo');
    }

    public function test_the_charge_is_recognized_by_the_subscription_or_the_customer(): void
    {
        $admin = $this->customer();
        $sub = $this->contract($admin, 'Team');
        config(['services.asaas.webhook_token' => null]);
        // A mensalidade nova, que ainda não existe aqui: pela assinatura e, sem ela, pelo cliente.
        foreach (['subscription' => $sub->asaas_subscription_id, 'customer' => $admin->account->fresh()->asaas_customer_id] as $key => $id) {
            $before = count($this->warnings());
            $this->refused(['event' => 'PAYMENT_CREATED', 'payment' => ['id' => 'pay_nova_'.$key, $key => $id]], 'tok-123');
            $this->assertCount($before + 1, $this->warnings(), $key);
            $this->travel(2)->days();
        }
        $this->assertSame('Um aviso de pagamento foi recusado: a integração está desligada ou sem o token do webhook, e nenhum pagamento entra. Depois de ligar, reative a fila de webhooks no painel do Asaas se ela tiver parado.', $this->warnings()[0][1]);
    }

    public function test_a_stranger_leaves_no_notice_and_no_log(): void
    {
        $this->contract($this->customer(), 'Team');
        $log = $this->logged();
        foreach ([null, '', 'qualquer', 'tok-1234'] as $token) {
            foreach ([[], ['event' => 'PAYMENT_RECEIVED'], ['event' => 'PAYMENT_RECEIVED', 'payment' => 'texto'], ['payment' => ['id' => ['x'], 'customer' => 1]], ['payment' => ['customer' => 'cus_x']],
                ['event' => 'PAYMENT_RECEIVED', 'payment' => ['id' => 'pay_inventado', 'customer' => 'cus_inventado', 'subscription' => 'sub_inventado', 'value' => 10]]] as $payload) {
                $this->refused($payload, $token);
            }
        }

        $this->assertSame([[], 0], [$this->warnings(), count($log)]);
    }
}
