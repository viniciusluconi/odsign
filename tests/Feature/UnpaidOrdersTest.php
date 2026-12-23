<?php

namespace Tests\Feature;

use App\Models\ActivityLog;
use App\Models\Integration;
use App\Models\Payment;
use App\Models\SmsAction;
use App\Models\SmsMessage;
use App\Models\Subscription;
use App\Models\User;
use App\Services\Billing\BillingReminders;
use App\Services\IntegrationConfigurator;
use App\Services\Sms\SmsService;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Carbon;
use Tests\Concerns\BillsWithAsaas;
use Tests\Support\FakeAsaas;
use Tests\TestCase;

/** Pedido de plano que não foi pago termina sozinho, aqui e no Asaas, sem virar cobrança, lembrete nem suspensão. */
class UnpaidOrdersTest extends TestCase
{
    use BillsWithAsaas;

    protected User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->billing();
        $this->admin = $this->customer(user: ['name' => 'Rita Souza', 'phone' => '5511987650001']);
    }

    protected function ordered(string $method = 'pix'): Subscription
    {
        $id = $this->order($this->admin, 'Team', $method)->assertOk()->json('order.id');
        $this->deliver();

        return Subscription::findOrFail($id);
    }

    public function test_an_unpaid_order_ends_a_week_after_its_due_date(): void
    {
        // O Pix vence hoje; o boleto, em 3 dias.
        foreach (['pix' => 7, 'boleto' => 10] as $method => $days) {
            $this->admin = $this->customer();
            $order = $this->ordered($method);
            $this->nextDay($days);
            $this->assertSame('pending', $order->fresh()->status, $method);
            $this->order($this->admin, 'Team', $method)->assertOk()->assertJsonPath('order.id', $order->id);

            $this->nextDay();
            $this->assertSame('canceled', $order->fresh()->status, $method);
            $this->assertSame([[], []], [$this->asaas->charging(), $this->asaas->open()], $method);
            $this->assertSame(1, ActivityLog::where('account_id', $this->admin->account_id)->where('action', 'checkout_expired')->count());
        }

        // Meses depois, nada foi cobrado de quem desistiu.
        $this->nextDay(60);
        $this->assertSame([], Payment::whereIn('status', ['pending', 'overdue'])->get()->all());
        $this->assertSame(['active', 'Starter', []], [$this->admin->account->fresh()->status, $this->admin->account->fresh()->plan->name, $this->bell($this->admin)]);
    }

    public function test_the_order_is_always_checked_before_it_ends(): void
    {
        $order = $this->ordered();
        // Pago, e o aviso do Asaas nunca chegou.
        $this->asaas->pay($this->firstCharge($order->id));
        $this->asaas->events = [];
        $this->asaas->fail['GET /subscriptions/{id}/payments'] = FakeAsaas::DOWN;
        $this->nextDay(9);
        $this->assertSame('pending', $order->fresh()->status, 'sem resposta do Asaas, nada é cancelado');

        $this->asaas->fail = [];
        $this->schedule(['billing:pending-orders']);
        $this->assertSame(['active', 'Team'], [$order->fresh()->status, $this->admin->account->fresh()->plan->name]);
        $this->assertCount(1, $this->asaas->charging());
    }

    /** Pago no boleto, e o aviso do Asaas nunca chegou: o plano entra em vigor no dia seguinte ao vencimento, sem a pessoa abrir a página. */
    public function test_a_paid_order_without_the_notice_is_found_when_it_is_due(): void
    {
        $order = $this->ordered('boleto');
        $this->nextDay(2);
        $this->asaas->pay($this->firstCharge($order->id));
        $this->asaas->events = [];
        $this->nextDay(2);
        $this->assertSame(['active', 'Team'], [$order->fresh()->status, $this->admin->account->fresh()->plan->name]);
    }

    /** A assinatura do pedido foi apagada no painel do Asaas: não há resposta a esperar, e a pessoa pede outro plano na hora. */
    public function test_an_order_that_no_longer_exists_in_the_asaas_does_not_hold_the_next_one(): void
    {
        $order = $this->ordered();
        $this->asaas->fail = ['GET /subscriptions/{id}/payments' => 404];
        $new = $this->order($this->admin, 'Business')->assertOk()->json('order.id');
        $this->assertNotSame($order->id, $new);
        $this->assertSame(['canceled', 'pending'], [$order->fresh()->status, Subscription::find($new)->status]);
    }

    public function test_coming_back_later_starts_a_new_order_and_paying_it_keeps_the_account_active(): void
    {
        $old = $this->ordered();
        // A rotina ainda não passou (o Asaas fora do ar, por exemplo), e o pedido antigo segue em aberto.
        for ($i = 0; $i < 70; $i++) {
            Carbon::setTestNow(Carbon::now()->addDay());
            $this->asaas->day();
            $this->deliver();
        }
        $new = $this->ordered();
        $this->assertNotSame($old->id, $new->id);
        $this->assertSame('canceled', $old->fresh()->status);

        $this->asaas->pay($this->firstCharge($new->id));
        $this->deliver();
        $this->nextDay(20);
        $this->assertSame(['active', 'Team', 'active'], [$this->admin->account->fresh()->status, $this->admin->account->fresh()->plan->name, $new->fresh()->status]);
        $this->assertCount(1, $this->asaas->charging());
    }

    public function test_nobody_is_reminded_of_what_the_account_does_not_owe(): void
    {
        Integration::create(['type' => 'smsmais', 'active' => true, 'credentials' => ['token' => 'tokenDaSmsMais0123456789abcdefABCDEF', 'long_sms' => true, 'webhook_token' => 'TokenDoWebhookSms1234567890abcdefghij']]);
        app(IntegrationConfigurator::class)->apply();
        config(['services.asaas.key' => '$aact_TESTE', 'services.asaas.webhook_token' => 'tok-123', 'services.asaas.overdue_days' => 7]);
        foreach (['billing_reminder', 'billing_overdue'] as $action) {
            SmsAction::create(['action' => $action, 'active' => true]);
        }
        app(SmsService::class)->forget();
        // Um pedido não pago, uma avulsa que o Asaas não confirmou e uma avulsa de verdade, que vence em 3 dias.
        $this->ordered();
        $team = User::factory()->superadmin()->create();
        $oneOff = fn (string $description) => $this->actingAs($team)->post(route('superadmin.billing.one-off'), ['account_id' => $this->admin->account_id, 'value' => 80, 'due_date' => '2026-12-26', 'description' => $description, 'billing_type' => 'PIX']);
        $this->asaas->fail = ['POST /payments' => [FakeAsaas::DOWN], 'GET /payments' => FakeAsaas::DOWN];
        $oneOff('Sem resposta')->assertSessionHas('error');
        $oneOff('Consultoria')->assertSessionHas('success');

        for ($i = 0; $i < 6; $i++) {
            $this->nextDay();
            app(BillingReminders::class)->run();
        }
        $this->assertSame(['Consultoria before:3', 'Consultoria before:1', 'Consultoria overdue:1'], $this->reminders());

        // Quem paga o plano no cartão, cobrado sozinho, também é lembrado da avulsa.
        $this->contract($this->admin, 'Team', 'credit_card');
        $this->asaas->fail = [];
        $this->actingAs($team)->post(route('superadmin.billing.one-off'), ['account_id' => $this->admin->account_id, 'value' => 80, 'due_date' => '2026-12-31', 'description' => 'Treinamento', 'billing_type' => 'BOLETO'])->assertSessionHas('success');
        app(BillingReminders::class)->run();
        $this->assertContains('Treinamento before:3', $this->reminders());
    }

    /** @return list<string> os SMS de cobrança, com a descrição da cobrança e a etapa */
    protected function reminders(): array
    {
        return SmsMessage::orderBy('id')->get()->map(fn ($m) => Payment::find($m->payment_id)->description.' '.$m->reference)->all();
    }

    public function test_what_was_left_without_an_answer_is_found_within_the_hour(): void
    {
        // O Asaas criou o pedido e a avulsa, mas as respostas se perderam e as conferências também.
        $lost = ['GET /subscriptions' => FakeAsaas::DOWN, 'GET /payments' => FakeAsaas::DOWN];
        $this->asaas->fail = ['POST /subscriptions' => [FakeAsaas::LOST], 'POST /payments' => [FakeAsaas::LOST]] + $lost;
        $order = $this->order($this->admin, 'Team', 'boleto')->assertOk()->json('order.id');
        $this->actingAs(User::factory()->superadmin()->create())->post(route('superadmin.billing.one-off'), ['account_id' => $this->admin->account_id, 'value' => 80, 'due_date' => '2026-12-30', 'description' => 'Consultoria', 'billing_type' => 'PIX'])->assertSessionHas('error');
        // E um pedido que nem chegou lá.
        $other = $this->customer();
        $this->asaas->fail = ['POST /subscriptions' => [FakeAsaas::DOWN]] + $lost;
        $never = $this->order($other, 'Business')->assertOk()->json('order.id');
        $this->asaas->events = [];

        Carbon::setTestNow(Carbon::now()->addHour());
        $this->schedule(['billing:pending-orders']);
        $this->assertSame(['pending', null], [Subscription::find($never)->status, Subscription::find($order)->asaas_subscription_id], 'sem resposta, tudo espera');

        $this->asaas->fail = [];
        $this->schedule(['billing:pending-orders']);
        $found = Subscription::find($order);
        $this->assertSame(['pending', $this->asaas->charging()[0]], [$found->status, $found->asaas_subscription_id]);
        $this->assertSame('pending', $found->payments()->sole()->status);
        $this->assertNotNull(Payment::where('description', 'Consultoria')->sole()->asaas_payment_id);
        $this->assertSame('canceled', Subscription::find($never)->status, 'não chegou ao Asaas: sai');
        $this->assertSame([1, 1], [count($this->asaas->subscriptions), count(array_filter($this->asaas->payments, fn ($p) => ($p['description'] ?? '') === 'Consultoria'))]);
    }

    public function test_the_routine_runs_every_hour(): void
    {
        $this->artisan('schedule:list')->assertSuccessful();
        $event = collect(app(Schedule::class)->events())->first(fn ($e) => str_contains((string) $e->command, 'billing:pending-orders'));
        $this->assertSame(['25 * * * *', true], [$event->expression, $event->withoutOverlapping]);
    }
}
