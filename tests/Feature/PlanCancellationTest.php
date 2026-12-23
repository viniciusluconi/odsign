<?php

namespace Tests\Feature;

use App\Mail\EnvelopeNotification;
use App\Models\Account;
use App\Models\ActivityLog;
use App\Models\Payment;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\User;
use App\Models\UserNotification;
use App\Services\Billing\BillingService;
use App\Services\Billing\PlanCancellation;
use App\Services\Notifications\NotificationCatalog;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\TestPlans;
use Tests\TestCase;

/**
 * Cancelar o plano em Configurações › Plano e cobrança: no Asaas a assinatura fica inativa e as cobranças em aberto dela
 * saem; o plano segue até o vencimento já pago e o cancelamento pode ser desfeito até lá (a mesma assinatura volta a
 * ativa). No dia seguinte ao último, a conta fica suspensa até contratar.
 */
class PlanCancellationTest extends TestCase
{
    use TestPlans;

    protected Plan $firma;

    protected Plan $firmaAnual;

    /** Asaas falso: situação da sub_1 e cobranças em aberto dela (id => situação). */
    protected array $remote = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->testPlans();
        Carbon::setTestNow('2026-11-20 15:00:00');
        config(['services.asaas.key' => '$aact_TESTE', 'services.asaas.environment' => 'sandbox', 'services.asaas.webhook_token' => 'tok-123', 'services.asaas.overdue_days' => 0]);
        $this->firma = Plan::where('name', 'Team')->firstOrFail();
        $this->firmaAnual = Plan::where('name', 'Team Anual')->firstOrFail();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    /**
     * Conta no Team (mensal) paga em 13/11, com a assinatura sub_1 no Asaas: a mensalidade paga (pay_0), a seguinte já
     * gerada (pay_1, vence em 13/12) e uma cobrança avulsa (pay_9) que aqui também fica ligada à assinatura.
     *
     * @return array{0: User, 1: Subscription}
     */
    protected function subscribed(array $sub = [], array $account = []): array
    {
        $acc = Account::factory()->create(['plan_id' => $this->firma->id, 'asaas_customer_id' => 'cus_1'] + $account);
        $admin = User::factory()->create(['account_id' => $acc->id, 'name' => 'Marta Gomes', 'phone_verified_at' => now()]);
        $s = Subscription::create($sub + [
            'account_id' => $acc->id, 'plan_id' => $this->firma->id, 'status' => 'active', 'value' => 89.9, 'discount' => 0, 'courtesy' => false,
            'billing_type' => 'CREDIT_CARD', 'next_due_date' => '2026-12-13', 'asaas_subscription_id' => 'sub_1',
        ]);
        Payment::create(['account_id' => $acc->id, 'subscription_id' => $s->id, 'value' => 89.9, 'due_date' => '2026-11-13', 'status' => 'received', 'paid_at' => now()->subWeek(), 'asaas_payment_id' => 'pay_0', 'description' => 'Plano Team']);
        Payment::create(['account_id' => $acc->id, 'subscription_id' => $s->id, 'value' => 89.9, 'due_date' => '2026-12-13', 'status' => 'pending', 'asaas_payment_id' => 'pay_1', 'description' => 'Plano Team']);
        Payment::create(['account_id' => $acc->id, 'subscription_id' => $s->id, 'value' => 150, 'due_date' => '2026-11-30', 'status' => 'pending', 'asaas_payment_id' => 'pay_9', 'asaas_reference' => 'pay:9', 'description' => 'Treinamento']);

        return [$admin, $s];
    }

    /**
     * Asaas falso com estado. `$fail` troca a resposta de uma operação ("PUT", "DELETE pay_1", "POST"...) por uma de erro,
     * e `$after` diz se, mesmo com o erro, a operação aconteceu lá (para a conferência).
     */
    protected function fakeAsaas(array $open = ['pay_1' => 'PENDING'], array $fail = []): void
    {
        $this->remote = ['status' => 'ACTIVE', 'deleted' => false, 'open' => $open, 'next' => null];
        Http::preventStrayRequests();
        Http::fake(function (HttpRequest $r) use ($fail) {
            $url = $r->url();
            $path = parse_url($url, PHP_URL_PATH);
            $method = $r->method();
            $error = function (string $key) use ($fail) {
                if (! isset($fail[$key])) {
                    return null;
                }
                [$status, $applies] = $fail[$key] + [1 => false];

                return [Http::response(['errors' => [['description' => 'falha simulada']]], $status), $applies];
            };
            if (str_ends_with($path, '/subscriptions/sub_1/payments')) {
                parse_str((string) parse_url($url, PHP_URL_QUERY), $q);
                $data = collect($this->remote['open'])->filter(fn ($st) => $st === ($q['status'] ?? $st))->map(fn ($st, $id) => ['id' => $id, 'status' => $st, 'subscription' => 'sub_1'])->values()->all();

                return Http::response(['data' => $data]);
            }
            if (preg_match('#/payments/(pay_\w+)$#', $path, $m)) {
                if ($method === 'DELETE') {
                    if ($e = $error('DELETE '.$m[1])) {
                        if ($e[1]) {
                            unset($this->remote['open'][$m[1]]);
                        }

                        return $e[0];
                    }
                    unset($this->remote['open'][$m[1]]);

                    return Http::response(['deleted' => true, 'id' => $m[1]]);
                }

                return Http::response(['id' => $m[1], 'deleted' => ! isset($this->remote['open'][$m[1]])]);
            }
            if (str_ends_with($path, '/subscriptions/sub_1')) {
                if ($method === 'PUT') {
                    $status = $r->data()['status'] ?? null;
                    if ($e = $error('PUT '.$status)) {
                        if ($e[1]) {
                            $this->remote['status'] = $status;
                        }

                        return $e[0];
                    }
                    $this->remote['status'] = $status;
                    $this->remote['next'] = $r->data()['nextDueDate'] ?? null;
                    if ($status === 'ACTIVE' && $this->remote['next']) {
                        // Reativada: o Asaas gera a mensalidade do vencimento na hora (40 dias antes).
                        $this->remote['open']['pay_new'] = 'PENDING';
                    }

                    return Http::response(['id' => 'sub_1', 'status' => $status, 'deleted' => false]);
                }
                if ($method === 'DELETE') {
                    $this->remote['deleted'] = true;

                    return Http::response(['deleted' => true, 'id' => 'sub_1']);
                }

                return Http::response(['id' => 'sub_1', 'status' => $this->remote['status'], 'deleted' => $this->remote['deleted']]);
            }
            if ($method === 'POST' && str_ends_with($path, '/subscriptions')) {
                if ($e = $error('POST')) {
                    return $e[0];
                }

                return Http::response(['id' => 'sub_2', 'status' => 'ACTIVE']);
            }
            if ($method === 'GET' && str_ends_with($path, '/subscriptions')) {
                return Http::response(['data' => []]);
            }

            return Http::response(['errors' => [['description' => 'inesperado: '.$method.' '.$path]]], 500);
        });
    }

    protected function cancel(User $admin): TestResponse
    {
        return $this->actingAs($admin->fresh())->post(route('settings.plan.cancel-subscription'));
    }

    public function test_admin_cancels_the_plan_and_keeps_it_until_the_paid_due_date(): void
    {
        [$admin, $sub] = $this->subscribed();
        $other = User::factory()->create(['account_id' => $admin->account_id, 'name' => 'Rui Prado']);
        $team = User::factory()->superadmin()->create();
        $this->fakeAsaas();

        $this->actingAs($admin)->get(route('settings.plan'))->assertInertia(fn (Assert $p) => $p
            ->where('cancellation.ends_at', '2026-12-13')->where('cancellation.unpaid', false)->where('cancellation.fallback', null)->where('canceled', null));

        $this->cancel($admin)
            ->assertRedirect(route('settings.plan'))
            ->assertSessionHas('success', 'Plano Team cancelado. A cobrança recorrente já foi cancelada e você continua com acesso ao plano até 13/12/2026.');

        // No Asaas: inativa (para de gerar cobranças) e a mensalidade seguinte, já gerada, sai.
        Http::assertSent(fn (HttpRequest $r) => $r->method() === 'PUT' && str_ends_with($r->url(), '/subscriptions/sub_1') && $r->data() === ['status' => 'INACTIVE']);
        Http::assertSent(fn (HttpRequest $r) => $r->method() === 'DELETE' && str_ends_with($r->url(), '/payments/pay_1'));
        Http::assertNotSent(fn (HttpRequest $r) => $r->method() === 'DELETE' && str_contains($r->url(), '/subscriptions/'));
        $this->assertSame(['INACTIVE', []], [$this->remote['status'], $this->remote['open']]);
        $sub->refresh();
        $this->assertSame(['active', '2026-12-13'], [$sub->status, $sub->ends_at?->toDateString()], 'segue em vigor até o vencimento pago');
        $this->assertNotNull($sub->canceled_at);
        $this->assertSame($this->firma->id, $admin->account->fresh()->plan_id);
        $this->assertSame('canceled', Payment::where('asaas_payment_id', 'pay_1')->value('status'));
        $this->assertSame('pending', Payment::where('asaas_payment_id', 'pay_9')->value('status'), 'a avulsa continua valendo');
        $this->assertSame('received', Payment::where('asaas_payment_id', 'pay_0')->value('status'));
        $this->assertTrue(ActivityLog::where('action', 'plan_canceled')->where('user_id', $admin->id)->exists());

        // A página sempre diz que foi cancelado, até quando vale e como desfazer; o botão de cancelar some.
        $this->actingAs($admin->fresh())->get(route('settings.plan'))->assertInertia(fn (Assert $p) => $p
            ->where('cancellation', null)->where('canceled.plan', 'Team')->where('canceled.until', '2026-12-13')->where('canceled.fallback', null)
            ->where('canceled.resumable', true)->where('canceled.resume_due', '2026-12-13')->where('canceled.value', 89.9));

        // Avisos: o sino de quem cancelou fica quieto (ele já viu a confirmação); o outro administrador e a equipe sabem.
        $this->assertSame(0, UserNotification::where('user_id', $admin->id)->where('type', 'billing.plan_canceled')->count());
        $notice = NotificationCatalog::present(UserNotification::where('user_id', $other->id)->where('type', 'billing.plan_canceled')->firstOrFail());
        $this->assertSame(['O plano Team foi cancelado', 'Marta Gomes cancelou. A cobrança recorrente já foi cancelada e a conta continua com o plano até 13/12/2026.'], [$notice['title'], $notice['body']]);
        $this->assertTrue(NotificationCatalog::definition('billing.plan_canceled')['locked'], 'aviso obrigatório');
        $platform = NotificationCatalog::present(UserNotification::where('user_id', $team->id)->where('type', 'platform.plan_canceled')->firstOrFail());
        $this->assertSame([$admin->account->name.' cancelou o plano Team', 'A renovação foi cancelada; o plano segue até 13/12/2026.'], [$platform['title'], $platform['body']]);
        // E-mail para todos os administradores, quem cancelou inclusive (comprovante).
        foreach ([$admin, $other] as $u) {
            Mail::assertQueued(EnvelopeNotification::class, fn ($m) => $m->hasTo($u->email) && $m->mailSubject === 'Plano Team cancelado: acesso até 13/12/2026');
        }

        // Cancelar de novo não faz nada no Asaas.
        $this->cancel($admin)->assertSessionHas('error', 'Não há um plano pago com renovação para cancelar.');
        Http::assertSentCount(4);
    }

    public function test_nothing_changes_when_the_payment_system_does_not_cancel(): void
    {
        [$admin, $sub] = $this->subscribed();
        $this->fakeAsaas(fail: ['PUT INACTIVE' => [503]]);

        $this->cancel($admin)
            ->assertSessionHas('error', 'Não foi possível cancelar a cobrança recorrente agora. Nada foi alterado: tente de novo em alguns minutos.');

        $this->assertNull($sub->fresh()->canceled_at);
        $this->assertSame(['ACTIVE', ['pay_1' => 'PENDING']], [$this->remote['status'], $this->remote['open']], 'nenhuma cobrança saiu');
        $this->assertSame('pending', Payment::where('asaas_payment_id', 'pay_1')->value('status'));
        $this->assertFalse(ActivityLog::where('action', 'plan_canceled')->exists());
    }

    public function test_inactivation_that_went_through_without_an_answer_is_confirmed_by_the_lookup(): void
    {
        [$admin, $sub] = $this->subscribed();
        $this->fakeAsaas(fail: ['PUT INACTIVE' => [504, true]]);

        $this->cancel($admin)->assertSessionHas('success');

        $this->assertNotNull($sub->fresh()->canceled_at);
        $this->assertSame([], $this->remote['open']);
    }

    public function test_charge_that_was_not_deleted_is_cleaned_by_the_daily_sweep(): void
    {
        [$admin, $sub] = $this->subscribed();
        $this->fakeAsaas(fail: ['DELETE pay_1' => [500]]);

        $this->cancel($admin)->assertSessionHas('success');
        $this->assertSame('pending', Payment::where('asaas_payment_id', 'pay_1')->value('status'), 'ainda no Asaas');
        $this->assertSame(['pay_1' => 'PENDING'], $this->remote['open']);

        // No dia seguinte, o Asaas volta a responder: a limpeza do agendador exclui a cobrança antes do vencimento dela.
        Http::fake();
        $this->fakeAsaas(['pay_1' => 'PENDING']);
        $this->remote['status'] = 'INACTIVE';
        Carbon::setTestNow('2026-11-21 12:00:00');
        app(PlanCancellation::class)->sweep();

        $this->assertSame([], $this->remote['open']);
        $this->assertSame('canceled', Payment::where('asaas_payment_id', 'pay_1')->value('status'));
    }

    public function test_unpaid_month_ends_the_access_today_and_the_open_charge_goes_with_it(): void
    {
        [$admin, $sub] = $this->subscribed(['status' => 'overdue', 'next_due_date' => '2026-11-13']);
        Payment::where('asaas_payment_id', 'pay_0')->update(['due_date' => '2026-10-13']);
        Payment::where('asaas_payment_id', 'pay_1')->update(['status' => 'overdue', 'due_date' => '2026-11-13']);
        $this->fakeAsaas(['pay_1' => 'OVERDUE']);

        $this->actingAs($admin)->get(route('settings.plan'))->assertInertia(fn (Assert $p) => $p->where('cancellation.ends_at', '2026-11-20')->where('cancellation.unpaid', true));
        $this->cancel($admin)
            ->assertSessionHas('success', 'Plano Team cancelado. A cobrança recorrente já foi cancelada e você continua com acesso ao plano até 20/11/2026.');

        $sub->refresh();
        $this->assertSame(['active', '2026-11-20'], [$sub->status, $sub->ends_at?->toDateString()], 'sem a mensalidade vencida, volta a ativa até hoje');
        $this->assertSame('canceled', Payment::where('asaas_payment_id', 'pay_1')->value('status'));
    }

    public function test_admin_undoes_the_cancellation_and_the_same_subscription_renews(): void
    {
        [$admin, $sub] = $this->subscribed();
        $other = User::factory()->create(['account_id' => $admin->account_id, 'name' => 'Rui Prado']);
        $team = User::factory()->superadmin()->create();
        $this->fakeAsaas();
        $this->cancel($admin);

        Carbon::setTestNow('2026-11-25 10:00:00');
        $this->actingAs($admin->fresh())->post(route('settings.plan.resume'))
            ->assertRedirect(route('settings.plan'))
            ->assertSessionHas('success', 'Cancelamento desfeito. O plano Team volta a renovar automaticamente: a próxima cobrança, de R$ 89,90, vence em 13/12/2026.');

        // A mesma assinatura (e o cartão dela) volta a ativa, com a próxima cobrança no vencimento de sempre.
        Http::assertSent(fn (HttpRequest $r) => $r->method() === 'PUT' && $r->data() === ['status' => 'ACTIVE', 'nextDueDate' => '2026-12-13']);
        Http::assertNotSent(fn (HttpRequest $r) => $r->method() === 'POST');
        $this->assertSame('ACTIVE', $this->remote['status']);
        $sub->refresh();
        $this->assertSame([null, null, '2026-12-13', 'sub_1', 'CREDIT_CARD'], [$sub->canceled_at, $sub->ends_at, $sub->next_due_date?->toDateString(), $sub->asaas_subscription_id, $sub->billing_type]);
        $this->assertTrue(ActivityLog::where('action', 'plan_resumed')->where('user_id', $admin->id)->exists());
        $this->actingAs($admin->fresh())->get(route('settings.plan'))->assertInertia(fn (Assert $p) => $p->where('canceled', null)->where('cancellation.ends_at', '2026-12-13'));

        $resumed = NotificationCatalog::present(UserNotification::where('user_id', $other->id)->where('type', 'billing.plan_resumed')->firstOrFail());
        $this->assertSame(['A renovação do plano Team voltou', 'Marta Gomes desfez o cancelamento. A próxima cobrança vence em 13/12/2026.'], [$resumed['title'], $resumed['body']]);
        $this->assertSame($admin->account->name.' desfez o cancelamento do plano Team', NotificationCatalog::present(UserNotification::where('user_id', $team->id)->where('type', 'platform.plan_resumed')->firstOrFail())['title']);
        Mail::assertQueued(EnvelopeNotification::class, fn ($m) => $m->hasTo($admin->email) && $m->mailSubject === 'Renovação do plano Team de volta: próxima cobrança em 13/12/2026');

        // Cancelar de novo avisa de novo (um aviso por cancelamento).
        $this->cancel($admin)->assertSessionHas('success');
        $this->assertSame(2, UserNotification::where('user_id', $other->id)->where('type', 'billing.plan_canceled')->count());
        $this->assertSame('INACTIVE', $this->remote['status']);
        $this->assertArrayNotHasKey('pay_new', $this->remote['open'], 'a mensalidade gerada na reativação sai no novo cancelamento');
    }

    public function test_undo_refused_by_the_asaas_creates_a_new_subscription_paid_by_link(): void
    {
        [$admin, $sub] = $this->subscribed();
        $this->fakeAsaas(fail: ['PUT ACTIVE' => [400]]);
        $this->cancel($admin);

        $this->actingAs($admin->fresh())->post(route('settings.plan.resume'))
            ->assertSessionHas('success', 'Cancelamento desfeito. O plano Team volta a renovar automaticamente: a próxima cobrança, de R$ 89,90, vence em 13/12/2026 e chega com um link para pagar (cartão, Pix ou boleto).');

        Http::assertSent(fn (HttpRequest $r) => $r->method() === 'POST' && str_ends_with($r->url(), '/subscriptions') && $r['billingType'] === 'UNDEFINED'
            && $r['value'] === 89.9 && $r['nextDueDate'] === '2026-12-13' && $r['cycle'] === 'MONTHLY' && $r['externalReference'] === 'sub:'.$sub->id && $r['customer'] === 'cus_1');
        $this->assertTrue($this->remote['deleted'], 'a antiga, inativa, sai do Asaas');
        $sub->refresh();
        $this->assertSame(['sub_2', 'UNDEFINED', null], [$sub->asaas_subscription_id, $sub->billing_type, $sub->canceled_at]);
    }

    public function test_undo_without_an_answer_changes_nothing(): void
    {
        [$admin, $sub] = $this->subscribed();
        $this->fakeAsaas(fail: ['PUT ACTIVE' => [503]]);
        $this->cancel($admin);

        $this->actingAs($admin->fresh())->post(route('settings.plan.resume'))
            ->assertSessionHas('error', 'Não foi possível desfazer o cancelamento agora. Nada foi alterado: tente de novo em alguns minutos.');

        Http::assertNotSent(fn (HttpRequest $r) => $r->method() === 'POST');
        $this->assertNotNull($sub->fresh()->canceled_at);
        $this->assertSame('INACTIVE', $this->remote['status']);
    }

    public function test_cancellation_can_be_undone_only_until_the_last_day(): void
    {
        [$admin, $sub] = $this->subscribed();
        $this->fakeAsaas();
        $this->cancel($admin);

        Carbon::setTestNow('2026-12-14 08:00:00');
        $this->actingAs($admin->fresh())->get(route('settings.plan'))->assertInertia(fn (Assert $p) => $p->where('canceled.resumable', false));
        $this->actingAs($admin->fresh())->post(route('settings.plan.resume'))->assertSessionHas('error', 'Não há um cancelamento para desfazer.');
        $this->assertNotNull($sub->fresh()->canceled_at);
    }

    public function test_only_paid_plans_with_renewal_can_be_canceled_by_an_admin(): void
    {
        [$admin, $sub] = $this->subscribed();
        $sender = User::factory()->role('sender')->create(['account_id' => $admin->account_id, 'phone_verified_at' => now()]);
        $this->fakeAsaas();

        $this->actingAs($sender)->post(route('settings.plan.cancel-subscription'))->assertForbidden();
        $this->actingAs($sender)->post(route('settings.plan.resume'))->assertForbidden();

        // "Acessar como": cancelar e desfazer são decisões do próprio cliente.
        $impersonator = User::factory()->superadmin()->create()->id;
        $this->actingAs($admin)->withSession(['impersonator_id' => $impersonator])
            ->post(route('settings.plan.cancel-subscription'))->assertForbidden();
        $this->actingAs($admin)->withSession(['impersonator_id' => $impersonator])
            ->post(route('settings.plan.resume'))->assertForbidden();
        $this->assertNull($sub->fresh()->canceled_at);
        Http::assertNothingSent();

        foreach ([['courtesy' => true, 'status' => 'courtesy'], ['status' => 'trial', 'value' => 0, 'trial_ends_at' => '2026-11-30']] as $state) {
            $sub->update($state);
            $this->assertNull(app(PlanCancellation::class)->cancelable($admin->account->fresh()));
        }
    }

    public function test_subscription_without_asaas_is_canceled_and_resumed_locally(): void
    {
        [$admin, $sub] = $this->subscribed(['asaas_subscription_id' => null]);
        $admin->account->update(['asaas_customer_id' => null]);
        Http::preventStrayRequests();
        Http::fake();

        $this->cancel($admin)->assertSessionHas('success');
        $this->assertSame('2026-12-13', $sub->fresh()->ends_at?->toDateString());
        $this->actingAs($admin->fresh())->post(route('settings.plan.resume'))->assertSessionHas('success');

        Http::assertNothingSent();
        $this->assertNull($sub->fresh()->canceled_at);
    }

    public function test_canceled_plan_reminds_and_then_ends_with_the_account_awaiting_a_plan(): void
    {
        [$admin, $sub] = $this->subscribed();
        $this->fakeAsaas();
        $this->cancel($admin);
        $cancellation = app(PlanCancellation::class);

        // No dia do cancelamento não há lembrete (a confirmação acabou de sair), mesmo dentro dos 3 dias.
        $this->assertSame(['reminded' => 0, 'ended' => 0], $cancellation->sweep());

        Carbon::setTestNow('2026-12-11 12:00:00');
        $this->assertSame(['reminded' => 1, 'ended' => 0], $cancellation->sweep());
        $ending = NotificationCatalog::present(UserNotification::where('user_id', $admin->id)->where('type', 'billing.plan_ending')->firstOrFail());
        $this->assertSame('Seu plano Team vai até 13/12/2026', $ending['title']);
        $this->assertSame('O plano foi cancelado e não é renovado. Depois, o envio de envelopes para até contratar um plano. Para continuar com ele, desfaça o cancelamento em Plano e cobrança.', $ending['body']);
        $this->assertSame(['reminded' => 0, 'ended' => 0], $cancellation->sweep(), 'o lembrete sai uma vez');

        // Último dia: ainda com o plano e enviando.
        Carbon::setTestNow('2026-12-13 20:00:00');
        $this->assertSame(['reminded' => 0, 'ended' => 0], $cancellation->sweep());
        $this->assertFalse($admin->account->fresh()->mustSubscribe());

        // Passou do último dia: nada novo sai antes mesmo do agendador; ele encerra, remove a assinatura do Asaas e suspende.
        Carbon::setTestNow('2026-12-14 08:00:00');
        $this->assertTrue($admin->account->fresh()->canceledPlanEnded());
        $this->assertSame(0, $admin->account->fresh()->limit('max_envelopes_month'));
        Carbon::setTestNow('2026-12-14 12:00:00');
        $this->assertSame(['reminded' => 0, 'ended' => 1], $cancellation->sweep());
        $this->assertTrue($this->remote['deleted']);
        $account = $admin->account->fresh();
        $this->assertSame('canceled', $sub->fresh()->status);
        $this->assertTrue($account->awaitingPlan());
        $this->assertSame('canceled', $account->setting(Account::AWAITING_PLAN.'.reason'));
        $ended = NotificationCatalog::present(UserNotification::where('user_id', $admin->id)->where('type', 'billing.plan_ended')->firstOrFail());
        $this->assertSame(['O plano Team terminou', 'O período pago do plano cancelado acabou, e o envio de envelopes está parado até contratar um plano em Plano e cobrança.'], [$ended['title'], $ended['body']]);
        Mail::assertQueued(EnvelopeNotification::class, fn ($m) => $m->hasTo($admin->email) && $m->mailSubject === 'Seu plano no '.config('app.name').' terminou');

        // O administrador ainda entra para contratar; a página explica o motivo.
        $this->actingAs($admin->fresh())->get(route('settings.plan'))->assertInertia(fn (Assert $p) => $p->where('awaitingPlan.reason', 'canceled')->where('awaitingPlan.plan', 'Team'));
    }

    /** Direito de arrependimento: nos 7 dias da contratação, a janela Cancelar plano diz que dá para receber o valor de volta e onde pedir. */
    public function test_in_the_first_seven_days_the_window_tells_how_to_get_the_money_back(): void
    {
        config(['site.domain' => 'odsign.test']);
        [$admin, $sub] = $this->subscribed();
        $refund = fn () => $this->actingAs($admin->fresh())->get(route('settings.plan'))->viewData('page')['props']['cancellation']['refund'];
        Payment::where('asaas_payment_id', 'pay_0')->update(['paid_at' => '2026-11-14 01:00:00']); // 13/11 em Brasília

        Carbon::setTestNow('2026-11-16 12:00:00');
        $this->assertSame(['until' => '2026-11-20', 'url' => 'https://odsign.test/contato?assunto=cobranca'], $refund());
        Carbon::setTestNow('2026-11-21 02:00:00'); // 20/11 em Brasília: ainda é o 7º dia
        $this->assertNotNull($refund());
        Carbon::setTestNow('2026-11-21 12:00:00');
        $this->assertNull($refund());
        // A renovação não reabre o prazo.
        Payment::where('asaas_payment_id', 'pay_1')->update(['status' => 'received', 'paid_at' => '2026-12-13 12:00:00']);
        Carbon::setTestNow('2026-12-14 12:00:00');
        $this->assertNull($refund());
    }

    public function test_free_days_still_valid_send_the_account_back_to_the_free_plan(): void
    {
        [$admin, $sub] = $this->subscribed(['next_due_date' => '2026-11-25'], ['free_until' => '2026-12-10']);
        $this->fakeAsaas();
        $this->cancel($admin);
        $free = Plan::where('active', true)->where('price', '<=', 0)->get()->first(fn (Plan $p) => $p->freeLimited());

        Carbon::setTestNow('2026-11-26 12:00:00');
        app(PlanCancellation::class)->sweep();

        $account = $admin->account->fresh();
        $this->assertSame($free->id, $account->plan_id);
        $this->assertSame('active', $account->status);
    }

    public function test_payment_received_after_the_cancellation_extends_the_access(): void
    {
        [$admin, $sub] = $this->subscribed();
        $this->fakeAsaas();
        $this->cancel($admin);

        // O cartão foi cobrado no instante do cancelamento: a mensalidade de 13/12 chega paga.
        app(BillingService::class)->handleWebhook(['event' => 'PAYMENT_RECEIVED', 'payment' => [
            'id' => 'pay_2', 'status' => 'RECEIVED', 'value' => 89.9, 'dueDate' => '2026-12-13', 'subscription' => 'sub_1', 'customer' => 'cus_1', 'billingType' => 'CREDIT_CARD',
        ]]);

        $this->assertSame('2027-01-13', $sub->fresh()->ends_at?->toDateString());
    }

    public function test_same_plan_cannot_be_bought_again_before_the_end_but_another_can(): void
    {
        [$admin] = $this->subscribed();
        $this->fakeAsaas();
        $this->cancel($admin);

        $this->actingAs($admin->fresh())->get(route('settings.plan.payment', ['plano' => $this->firma->id]))
            ->assertRedirect(route('settings.plan'))
            ->assertSessionHas('error', 'O plano Team continua com você até 13/12/2026, sem renovação. Para continuar com ele, desfaça o cancelamento em Plano e cobrança.');
        $this->actingAs($admin->fresh())->get(route('settings.plan.payment', ['plano' => $this->firmaAnual->id]))->assertOk();
    }

    public function test_pending_order_is_canceled_together(): void
    {
        [$admin, $sub] = $this->subscribed();
        $order = Subscription::create(['account_id' => $admin->account_id, 'plan_id' => $this->firmaAnual->id, 'status' => 'pending', 'value' => 899, 'billing_type' => 'PIX', 'next_due_date' => '2026-11-20']);
        $this->fakeAsaas();

        $this->actingAs($admin)->get(route('settings.plan'))->assertInertia(fn (Assert $p) => $p->where('cancellation.pending', 'Team Anual'));
        $this->cancel($admin)->assertSessionHas('success');

        $this->assertSame('canceled', $order->fresh()->status);
        $this->assertNotNull($sub->fresh()->canceled_at);
    }
}
