<?php

namespace Tests\Feature;

use App\Models\ActivityLog;
use App\Models\MarketingEvent;
use App\Models\Payment;
use App\Models\Subscription;
use App\Models\User;
use App\Models\UserNotification;
use App\Services\Notifications\NotificationCatalog;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\Concerns\BillsWithAsaas;
use Tests\Support\FakeAsaas;
use Tests\TestCase;

/**
 * Pagamento feito sempre vale: ativa o plano, uma vez só, ou gera um aviso para a equipe devolver. E o webhook repetido,
 * fora de ordem ou interrompido no meio chega ao mesmo resultado.
 */
class PaymentAlwaysCountsTest extends TestCase
{
    use BillsWithAsaas;

    protected User $team;

    protected User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->billing();
        $this->team = User::factory()->superadmin()->create();
        $this->admin = $this->customer(account: ['name' => 'Padaria Aurora']);
    }

    /** Pedido feito, com os eventos da criação já entregues. */
    protected function ordered(string $plan, string $method = 'pix'): Subscription
    {
        $id = $this->order($this->admin, $plan, $method)->assertOk()->json('order.id');
        $this->deliver();

        return Subscription::findOrFail($id);
    }

    protected function cancelOrder()
    {
        return $this->actingAs($this->admin->fresh())->post(route('settings.plan.cancel'));
    }

    protected function plan(): string
    {
        return $this->admin->account->fresh()->plan->name;
    }

    /** O aviso do tipo, como a pessoa lê. @return array<string, mixed> */
    protected function notice(User $user, string $type): array
    {
        return NotificationCatalog::present(UserNotification::where('user_id', $user->id)->where('type', $type)->latest('id')->firstOrFail());
    }

    // ---------------------------------------------------------------- já pago, com o webhook atrasado

    public function test_a_paid_pix_is_never_followed_by_another_charge(): void
    {
        $order = $this->ordered('Team');
        $this->asaas->pay($this->firstCharge($order->id));

        // O webhook ainda não chegou e a pessoa tenta no cartão: a página mostra que já está pago.
        $this->order($this->admin, 'Team', 'credit_card')->assertOk()->assertJsonPath('order.id', $order->id)->assertJsonPath('order.state', 'paid');
        $this->deliver();

        $this->assertSame([29.9, 'Team'], [$this->asaas->received(), $this->plan()]);
        $this->assertCount(1, $this->asaas->charging());
        $this->assertSame(['billing.plan_activated'], $this->bell($this->admin));
    }

    public function test_changing_to_another_plan_after_paying_says_which_one_is_active(): void
    {
        $this->asaas->pay($this->firstCharge($this->ordered('Team', 'boleto')->id));

        $this->order($this->admin, 'Business', 'credit_card')->assertStatus(422)->assertJsonPath('message', 'O pagamento anterior foi aprovado e o plano Team já está ativo.');
        $this->assertSame([29.9, 'Team'], [$this->asaas->received(), $this->plan()]);
    }

    public function test_canceling_a_paid_order_activates_the_plan_instead(): void
    {
        $this->asaas->pay($this->firstCharge($this->ordered('Team')->id));

        $this->cancelOrder()->assertSessionHas('success', 'O pagamento foi aprovado e o plano Team já está ativo.');
        $this->deliver();
        $this->assertSame('Team', $this->plan());
        $this->assertCount(1, $this->asaas->charging());
    }

    public function test_an_order_is_not_replaced_while_the_asaas_cannot_tell_if_it_was_paid(): void
    {
        $order = $this->ordered('Team');
        $this->asaas->fail['GET /subscriptions/{id}/payments'] = [FakeAsaas::DOWN];

        $this->order($this->admin, 'Business', 'credit_card')->assertStatus(422)->assertJsonPath('message', 'Não conseguimos conferir agora se o pedido anterior já foi pago. Tente de novo em alguns minutos: nada é cobrado duas vezes.');
        $this->assertSame('pending', $order->fresh()->status);
    }

    public function test_the_current_plan_is_not_canceled_when_the_next_one_was_just_paid(): void
    {
        $this->contract($this->admin, 'Team');
        $this->asaas->pay($this->firstCharge($this->ordered('Business')->id));

        $this->actingAs($this->admin->fresh())->post(route('settings.plan.cancel-subscription'))->assertSessionHas('error', 'O pagamento do plano Business acabou de ser aprovado, e ele já está ativo no lugar do anterior. Confira antes de cancelar.');
        $this->deliver();
        $this->assertSame(['Business', null], [$this->plan(), $this->admin->account->fresh()->subscription->canceled_at]);
    }

    // ---------------------------------------------------------------- pago depois de cancelado ou trocado

    public function test_a_boleto_paid_after_the_card_goes_to_the_team(): void
    {
        $boleto = $this->firstCharge($this->ordered('Team', 'boleto')->id);
        $this->nextDay();
        $this->order($this->admin, 'Team', 'credit_card')->assertOk()->assertJsonPath('order.state', 'paid');
        $this->deliver();
        $this->assertCount(1, $this->asaas->charging());

        // O boleto já tinha sido pago no banco e compensa agora.
        $this->asaas->pay($boleto);
        $this->deliver();
        $this->deliver();

        $this->assertSame('Team', $this->plan());
        $notice = $this->notice($this->team, 'platform.payment_review');
        $this->assertSame(['Padaria Aurora pagou R$ 29,90 do plano Team, já cancelado', 'O pagamento não mudou nada na conta, que está no plano Team. Devolva o valor no Asaas ou acerte com o cliente.'], [$notice['title'], $notice['body']]);
        $this->assertStringContainsString('tab=billing', $notice['url']);
        $this->assertCount(1, array_keys($this->bell($this->team), 'platform.payment_review', true), 'um aviso por pagamento');
        $this->assertSame(1, ActivityLog::where('account_id', $this->admin->account_id)->where('action', 'checkout_paid_after_cancel')->count());
        $this->assertCount(1, $this->asaas->charging());
    }

    public function test_a_boleto_of_a_replaced_order_gives_the_plan_for_the_paid_month(): void
    {
        $team = $this->ordered('Team', 'boleto');
        $boleto = $this->firstCharge($team->id);
        $this->nextDay();
        $pix = $this->ordered('Team');

        $this->asaas->pay($boleto);
        $this->deliver();

        // Vale um mês a partir do pagamento, sem renovação (a assinatura saiu do Asaas), e a pessoa sabe. O Pix do mesmo
        // plano não precisa mais ser pago.
        $this->assertSame(['Team', 'canceled'], [$this->plan(), $pix->fresh()->status]);
        $this->assertSame('2027-01-25', $team->fresh()->ends_at->toDateString());
        $this->assertSame([[], []], [$this->asaas->charging(), $this->asaas->open()]);
        $notice = $this->notice($this->admin, 'billing.plan_activated');
        $this->assertSame(['Plano Team ativado', 'O pagamento do pedido cancelado foi confirmado, e o plano vale até 25/01/2027, sem renovação. Para continuar com ele, use Desfazer cancelamento em Plano e cobrança.'], [$notice['title'], $notice['body']]);
        $this->assertNotContains('platform.payment_review', $this->bell($this->team));

        // Quem quer continuar desfaz o cancelamento: entra uma assinatura, com a próxima cobrança no fim do mês pago.
        $this->actingAs($this->admin->fresh())->post(route('settings.plan.resume'))->assertSessionHas('success', fn ($m) => str_contains($m, 'vence em 25/01/2027'));
        $this->deliver();
        $this->assertSame([$team->fresh()->asaas_subscription_id], $this->asaas->charging());
        $this->assertCount(1, $this->asaas->open());
    }

    public function test_the_order_made_last_wins_in_any_order_of_payments(): void
    {
        foreach ([[0, 1], [1, 0]] as $sequence) {
            $this->admin = $this->customer(account: ['name' => 'Padaria Aurora']);
            $team = $this->ordered('Team', 'boleto');
            $business = $this->ordered('Business');
            $charges = [$this->firstCharge($team->id), $this->firstCharge($business->id)];
            foreach ($sequence as $i) {
                $this->asaas->pay($charges[$i]);
                $this->deliver();
            }

            $this->assertSame(['Business', 'canceled', 'active', null], [$this->plan(), $team->fresh()->status, $business->fresh()->status, $business->fresh()->canceled_at], implode(',', $sequence));
            $this->assertSame([$business->fresh()->asaas_subscription_id], $this->asaas->charging());
            $this->asaas->subscriptions = [];
        }
    }

    public function test_the_payment_counts_even_when_the_asaas_still_marks_the_charge_as_deleted(): void
    {
        $order = $this->ordered('Team', 'boleto');
        $charge = $this->firstCharge($order->id);
        $this->cancelOrder()->assertSessionHas('success', 'Pedido cancelado. Seu plano atual continua o mesmo.');
        $this->deliver();

        $this->hook('PAYMENT_RECEIVED', ['status' => 'RECEIVED', 'deleted' => true, 'paymentDate' => '2026-12-22'] + $this->asaas->payments[$charge])->assertOk();
        $this->assertSame(['Team', 'received'], [$this->plan(), Payment::where('asaas_payment_id', $charge)->value('status')]);
    }

    public function test_money_for_what_was_not_owed_always_reaches_the_team(): void
    {
        // A mensalidade do plano trocado, paga depois da troca.
        $team = $this->contract($this->admin, 'Team', 'boleto');
        $this->nextDay();
        $fee = Payment::where('subscription_id', $team->id)->where('status', 'pending')->value('asaas_payment_id');
        $this->contract($this->admin, 'Business');
        $this->asaas->pay($fee);
        // Uma avulsa cancelada pela equipe, paga no banco.
        $this->actingAs($this->team)->post(route('superadmin.billing.one-off'), ['account_id' => $this->admin->account_id, 'value' => 80, 'due_date' => '2026-12-30', 'description' => 'Consultoria', 'billing_type' => 'BOLETO'])->assertSessionHas('success');
        $oneOff = Payment::where('description', 'Consultoria')->sole();
        $this->post(route('superadmin.billing.cancel', $oneOff))->assertSessionHas('success');
        $this->hook('PAYMENT_RECEIVED', ['status' => 'RECEIVED'] + $this->asaas->payments[$oneOff->asaas_payment_id])->assertOk();
        // E a de um pedido que não existe mais aqui.
        $this->hook('PAYMENT_RECEIVED', ['id' => 'pay_antiga', 'status' => 'RECEIVED', 'customer' => $this->admin->account->fresh()->asaas_customer_id, 'subscription' => 'sub_antiga', 'externalReference' => 'sub:999999', 'value' => 29.9, 'dueDate' => '2026-12-20'])->assertOk();
        $this->deliver();

        $titles = UserNotification::where('user_id', $this->team->id)->where('type', 'platform.payment_review')->orderBy('id')->get()->map(fn ($n) => NotificationCatalog::present($n)['title'])->all();
        $this->assertEqualsCanonicalizing([
            'Padaria Aurora pagou R$ 29,90 do plano Team, já cancelado',
            'Padaria Aurora pagou R$ 80,00 de uma cobrança já cancelada',
            'Padaria Aurora pagou R$ 29,90 de um pedido que não existe mais',
        ], $titles);
        $this->assertSame('Business', $this->plan());

        // A equipe devolve: a situação da cobrança acompanha.
        $orphan = Payment::where('asaas_payment_id', 'pay_antiga')->sole();
        $this->hook('PAYMENT_REFUNDED', ['id' => 'pay_antiga', 'status' => 'REFUNDED', 'customer' => $this->admin->account->fresh()->asaas_customer_id, 'subscription' => 'sub_antiga', 'externalReference' => 'sub:999999', 'value' => 29.9, 'dueDate' => '2026-12-20'])->assertOk();
        $this->assertSame('refunded', $orphan->fresh()->status);
    }

    public function test_a_canceled_order_never_shows_a_new_charge_here(): void
    {
        $order = $this->ordered('Team');
        // Cancelado, com o Asaas fora do ar: até sair de lá, ele ainda gera a cobrança seguinte.
        $this->asaas->fail['DELETE /subscriptions/{id}'] = FakeAsaas::DOWN;
        $this->cancelOrder();
        $before = Payment::count();
        $this->nextDay(3);

        $this->assertGreaterThan($before, count($this->asaas->payments));
        $this->assertSame([$before, 0], [Payment::count(), Payment::whereIn('status', ['pending', 'overdue'])->count()]);
        $this->assertSame('canceled', $order->fresh()->status);
    }

    public function test_expected_payments_are_not_flagged_for_the_team(): void
    {
        // Cartão: confirmado na hora e recebido um mês depois, quando a pessoa já mudou de plano.
        $team = $this->contract($this->admin, 'Team', 'credit_card');
        $this->actingAs($this->team)->post(route('superadmin.billing.one-off'), ['account_id' => $this->admin->account_id, 'value' => 80, 'due_date' => '2026-12-30', 'description' => 'Consultoria', 'billing_type' => 'PIX']);
        $this->nextDay();
        $this->contract($this->admin, 'Business');
        $this->asaas->pay($this->firstCharge($team->id));
        // A avulsa em aberto continua devida depois da troca.
        $this->asaas->pay(Payment::where('description', 'Consultoria')->value('asaas_payment_id'));
        $this->deliver();

        $this->assertNotContains('platform.payment_review', $this->bell($this->team));
        $this->assertSame('Business', $this->plan());
    }

    // ---------------------------------------------------------------- pago no meio de outra operação

    public function test_a_fee_paid_while_the_plan_is_canceled_counts_for_its_month(): void
    {
        $team = $this->contract($this->admin, 'Team', 'boleto');
        $this->nextDay(20);
        $fee = Payment::where('subscription_id', $team->id)->where('status', 'pending')->orderBy('due_date')->first();
        $this->assertSame('2027-01-25', $fee->due_date->toDateString());

        // O aviso do pagamento chega enquanto o Asaas para a assinatura.
        $this->asaas->during['PUT /subscriptions/{id}'] = function () use ($fee) {
            $this->asaas->pay($fee->asaas_payment_id);
            $event = array_pop($this->asaas->events);
            $this->hook(...array_values($event))->assertOk();
        };
        $this->actingAs($this->admin->fresh())->post(route('settings.plan.cancel-subscription'))->assertSessionHas('success', fn ($m) => str_contains($m, '25/02/2027'));
        $this->assertSame(['active', '2027-02-25', 'received'], [$team->fresh()->status, $team->fresh()->ends_at->toDateString(), $fee->fresh()->status]);
    }

    // ---------------------------------------------------------------- repetido, fora de ordem, interrompido

    public function test_repeated_and_out_of_order_events_end_the_same(): void
    {
        $this->nextDay();
        foreach ([[0, 1], [1, 0], [1, 1, 0], [2, 1, 0, 2, 1], [1, 2, 2, 0]] as $sequence) {
            $this->admin = $this->customer();
            $order = Subscription::findOrFail($this->order($this->admin, 'Team')->assertOk()->json('order.id'));
            $charge = $this->firstCharge($order->id);
            $created = $this->asaas->payments[$charge];
            $this->asaas->pay($charge);
            $paid = $this->asaas->payments[$charge];
            $this->asaas->events = [];
            $events = [['PAYMENT_CREATED', $created], ['PAYMENT_RECEIVED', $paid], ['PAYMENT_OVERDUE', ['status' => 'OVERDUE'] + $created]];
            foreach ($sequence as $i) {
                $this->hook(...$events[$i])->assertOk();
            }
            $this->work();
            $account = $this->admin->account->fresh();
            $this->assertSame(['active', 'Team', 'active', '2027-01-23', 'received', 1, ['billing.plan_activated']], [
                $account->status, $account->plan->name, $order->fresh()->status, $order->fresh()->next_due_date->toDateString(),
                Payment::where('asaas_payment_id', $charge)->sole()->status, Subscription::where('account_id', $account->id)->count(),
                array_values(array_diff($this->bell($this->admin), ['billing.payment_overdue'])),
            ], implode(',', $sequence));
        }
    }

    public function test_an_activation_interrupted_in_the_middle_is_done_by_the_next_delivery(): void
    {
        $previous = $this->contract($this->admin, 'Team');
        $order = $this->ordered('Business');
        $charge = $this->firstCharge($order->id);
        $this->asaas->pay($charge);

        // O processo cai depois de gravar o pagamento e antes de trocar o plano da conta: nada fica pela metade.
        $broken = true;
        $this->admin->account::updating(function () use (&$broken) {
            if ($broken) {
                throw new \RuntimeException('processo interrompido');
            }
        });
        $event = array_pop($this->asaas->events);
        $this->hook(...array_values($event))->assertStatus(500);
        $this->assertSame(['pending', 'pending', 'active', 'Team'], [Payment::where('asaas_payment_id', $charge)->value('status'), $order->fresh()->status, $previous->fresh()->status, $this->plan()]);
        $this->work();
        $this->assertCount(2, $this->asaas->charging(), 'a assinatura anterior continua valendo lá também');

        $broken = false;
        $this->hook(...array_values($event))->assertOk();
        $this->work();
        $this->assertSame(['received', 'active', 'canceled', 'Business'], [Payment::where('asaas_payment_id', $charge)->value('status'), $order->fresh()->status, $previous->fresh()->status, $this->plan()]);
        $this->assertSame([$order->fresh()->asaas_subscription_id], $this->asaas->charging());
    }

    public function test_a_payment_recorded_without_its_plan_is_finished_by_the_webhook_or_by_the_page(): void
    {
        foreach (['webhook', 'page'] as $how) {
            $this->admin = $this->customer();
            $order = $this->ordered('Team');
            $charge = $this->firstCharge($order->id);
            $this->asaas->pay($charge);
            // Como ficava quando o processo caía no meio: pago aqui, com o pedido ainda em aberto.
            Payment::where('asaas_payment_id', $charge)->update(['status' => 'received', 'paid_at' => now()]);
            $how === 'webhook' ? $this->deliver() : $this->orderStatus($this->admin, $order->id)->assertJsonPath('order.state', 'paid');

            $this->assertSame(['active', 'Team'], [$order->fresh()->status, $this->plan()], $how);
            $this->assertContains('billing.plan_activated', $this->bell($this->admin));
        }
    }

    public function test_a_failure_in_the_alerts_or_in_the_statistics_never_undoes_the_payment(): void
    {
        $order = $this->ordered('Team');
        $this->asaas->pay($this->firstCharge($order->id));
        MarketingEvent::creating(fn () => DB::statement('select coluna_que_nao_existe from marketing_events'));
        UserNotification::creating(fn () => DB::statement('select coluna_que_nao_existe from user_notifications'));

        $this->deliver();
        $this->assertSame(['active', 'Team'], [$order->fresh()->status, $this->plan()]);
        $this->assertSame([0, []], [MarketingEvent::where('event', 'pagamento_1')->count(), $this->bell($this->admin)]);
    }

    // ---------------------------------------------------------------- o que a conta deve depois de ativar

    public function test_the_months_before_the_plan_are_not_a_debt(): void
    {
        $order = $this->ordered('Team');
        // O Asaas não responde às conferências, e o pedido fica em aberto por mais de um mês.
        $this->asaas->fail['GET /subscriptions/{id}/payments'] = FakeAsaas::DOWN;
        $this->nextDay(35);
        $charges = fn () => $order->payments()->orderBy('due_date')->get()->map(fn ($p) => $p->due_date->format('d/m').' '.$p->status)->all();
        $this->assertSame(['22/12 overdue', '22/01 overdue', '22/02 pending'], $charges());

        $this->asaas->pay($this->firstCharge($order->id));
        $this->deliver();
        $this->assertSame(['22/12 received', '22/01 canceled', '22/02 pending'], $charges());
        $this->assertSame(['Team', '2027-02-22'], [$this->plan(), $order->fresh()->next_due_date->toDateString()]);
        $this->assertCount(1, $this->asaas->open(), 'a de janeiro também saiu do Asaas');

        $this->nextDay(10);
        $this->assertSame(['active', 'active'], [$this->admin->account->fresh()->status, $order->fresh()->status]);
    }

    /** Pago no dia, com todos os avisos perdidos: dois meses depois a rotina acha o pagamento, e os meses sem o plano não são dívida. */
    #[TestWith([false])]
    #[TestWith([true])]
    public function test_an_order_paid_long_ago_is_found_without_leaving_a_debt(bool $newestFirst): void
    {
        $order = $this->ordered('Team');
        $this->asaas->pay($this->firstCharge($order->id));
        for ($day = 0; $day < 63; $day++) {
            $this->travel(1)->days();
            $this->asaas->day();
            $this->asaas->events = [];
        }
        $this->asaas->payments = $newestFirst ? array_reverse($this->asaas->payments, true) : $this->asaas->payments;

        $this->schedule(['billing:pending-orders']);
        $this->assertSame(['Team', 0], [$this->plan(), Payment::where('status', 'overdue')->count()]);
        $this->nextDay(2);
        $this->assertSame('active', $this->admin->account->fresh()->status, 'quem pagou nunca é suspenso');
        $this->assertCount(1, $this->asaas->open(), 'só a próxima mensalidade');
    }

    public function test_one_off_charges_sent_before_the_reference_existed_are_still_owed(): void
    {
        $team = $this->contract($this->admin, 'Team');
        $charge = fn (string $id, ?string $description, string $status) => Payment::create(['account_id' => $this->admin->account_id, 'subscription_id' => $team->id, 'value' => 80,
            'due_date' => '2026-12-20', 'status' => $status, 'description' => $description, 'asaas_payment_id' => $id]);
        $oneOff = $charge('pay_a', 'Consultoria', 'overdue');
        $fee = $charge('pay_b', 'Plano Team (20% de desconto)', 'overdue');
        $bare = $charge('pay_d', null, 'overdue');
        $paid = $charge('pay_c', 'Treinamento', 'received');

        $migration = require database_path('migrations/2026_12_23_200001_add_asaas_reference_to_payments.php');
        $migration->down();
        $migration->up();
        $this->assertSame(['pay:'.$oneOff->id, null, null, null], array_map(fn (Payment $p) => $p->fresh()->asaas_reference, [$oneOff, $fee, $bare, $paid]));

        $team->update(['status' => 'canceled']);
        $this->assertSame([true, false], [$oneOff->isOwed(), $fee->isOwed()]);
    }
}
