<?php

namespace Tests\Feature;

use App\Mail\EnvelopeNotification;
use App\Models\Account;
use App\Models\ApiToken;
use App\Models\Plan;
use App\Models\User;
use App\Models\UserNotification;
use App\Services\Billing\BillingService;
use App\Services\Billing\FreePlanService;
use App\Services\Billing\PlanCatalog;
use App\Services\Billing\TrialService;
use App\Services\Notifications\NotificationCatalog;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\TestPlans;
use Tests\TestCase;

/**
 * Plano gratuito de entrada (o Starter, "Experimente grátis"; decisão de 13/11/2026): só no cadastro, uma vez por conta,
 * pelos dias do plano (30 por padrão). No fim, ou a conta já contratou um plano pago ou é suspensa até contratar: o
 * administrador entra só para contratar e, ao pagar, a conta reativa; com o Starter ela não volta.
 */
class FreePlanPeriodTest extends TestCase
{
    use TestPlans;

    protected Plan $free;

    protected Plan $firma;

    protected function setUp(): void
    {
        parent::setUp();
        $this->testPlans();
        Carbon::setTestNow('2026-11-13 15:00:00');
        // As datas destes testes contam 30 dias grátis (o catálogo à venda dá um ano desde 30/11/2026; FreePlanEmailOnlyTest).
        $this->free = tap(Plan::where('name', 'Starter')->firstOrFail())->update(['trial_days' => 30]);
        $this->firma = Plan::where('name', 'Team')->firstOrFail();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    protected function admin(?Plan $plan = null): User
    {
        return User::factory()->create(['account_id' => Account::factory()->create(['plan_id' => ($plan ?? $this->free)->id])->id, 'phone_verified_at' => now()]);
    }

    protected function presented(User $u, string $type): array
    {
        return NotificationCatalog::present(UserNotification::where('user_id', $u->id)->where('type', $type)->latest('id')->firstOrFail());
    }

    public function test_free_plan_lasts_its_days_and_then_the_account_is_suspended_until_it_contracts_a_plan(): void
    {
        $this->free->update(['trial_days' => 30]);
        $admin = $this->admin();
        $sender = User::factory()->role('sender')->create(['account_id' => $admin->account_id, 'phone_verified_at' => now()]);
        $plain = ApiToken::issue($admin, 'integração')[1];
        $account = $admin->account;
        $this->assertSame('2026-12-12', $account->free_until->toDateString(), '30 dias contando o do cadastro');
        $this->assertSame([30, false, 5], [$account->freeDaysLeft(), $account->freeEnded(), $account->limit('max_envelopes_month')]);
        $this->actingAs($admin)->get(route('settings.plan'))->assertInertia(fn (Assert $p) => $p->where('freePeriod.until', '2026-12-12')->where('freePeriod.days_left', 30)->where('awaitingPlan', null));

        $sweep = app(FreePlanService::class);
        Carbon::setTestNow('2026-12-10 12:00:00'); // faltam 3 dias: 10, 11 e 12
        $this->assertSame(['reminded' => 1, 'ended' => 0], $sweep->sweep());
        $this->assertSame(['reminded' => 0, 'ended' => 0], $sweep->sweep(), 'o aviso sai uma vez');
        $this->assertSame('Seus dias grátis vão até 12/12/2026', $this->presented($admin, 'billing.free_ending')['title']);
        Mail::assertQueued(EnvelopeNotification::class, fn ($m) => $m->hasTo($admin->email) && $m->mailSubject === 'Seu período grátis no '.config('app.name').' vai até 12/12/2026');

        Carbon::setTestNow('2026-12-13 02:00:00'); // 23h do dia 12 em Brasília: ainda é o último dia
        $this->assertSame(['reminded' => 0, 'ended' => 0], $sweep->sweep());
        $this->assertSame('active', $account->fresh()->status);

        // Antes do agendador, a conta vencida já não envia nada.
        Carbon::setTestNow('2026-12-13 05:00:00');
        $this->assertSame([true, 0], [$account->fresh()->freeEnded(), $account->fresh()->limit('max_envelopes_month')]);

        Carbon::setTestNow('2026-12-13 12:00:00');
        $this->assertSame(['reminded' => 0, 'ended' => 1], $sweep->sweep());
        $this->assertSame(['reminded' => 0, 'ended' => 0], $sweep->sweep(), 'suspende e avisa uma vez');
        $account = $account->fresh();
        $this->assertSame(['suspended', true], [$account->status, $account->awaitingPlan()]);
        $this->assertSame('Sua conta foi suspensa', $this->presented($admin, 'billing.free_ended')['title']);
        Mail::assertQueued(EnvelopeNotification::class, fn ($m) => $m->hasTo($admin->email) && $m->mailSubject === 'Sua conta no '.config('app.name').' foi suspensa');

        // O administrador continua entrando, mas só para contratar: o resto leva a Plano e cobrança.
        $this->actingAs($admin->fresh())->get(route('home'))->assertRedirect(route('settings.plan'))->assertSessionHas('error');
        $this->get(route('envelopes.index'))->assertRedirect(route('settings.plan'));
        $this->get(route('settings.plan'))->assertOk()->assertInertia(fn (Assert $p) => $p->where('awaitingPlan.reason', 'free')->where('awaitingPlan.plan', 'Starter')->where('trialAvailable', false));
        $this->getJson(route('notifications.summary'))->assertOk();
        // Teste grátis e o próprio gratuito não reativam.
        $this->firma->update(['trial_days' => 14]);
        $this->post(route('settings.plan.trial'), ['plan_id' => $this->firma->id])->assertSessionHas('error', 'A conta está suspensa: contrate um plano pago para reativá-la.');
        app(BillingService::class)->subscribe($account, $this->free);
        $this->assertTrue($account->fresh()->awaitingPlan(), 'o gratuito não reativa a conta');
        $this->assertSame('2026-12-12', $account->fresh()->free_until->toDateString(), 'e não renova os dias grátis');

        // A API não aceita o token da conta suspensa, e os outros usuários não entram.
        $this->getJson('/api/v1/envelopes', ['Authorization' => 'Bearer '.$plain])->assertUnauthorized();
        $this->actingAs($sender->fresh())->get(route('home'))->assertRedirect();
        $this->assertGuest();

        // Contratar um plano pago reativa na hora.
        app(BillingService::class)->subscribe($account->fresh(), $this->firma);
        $account = $account->fresh();
        $this->assertSame(['active', false, false], [$account->status, $account->awaitingPlan(), $account->mustSubscribe()]);
        $this->assertSame(40, $account->limit('max_envelopes_month'));
        $this->actingAs($admin->fresh())->get(route('home'))->assertOk();

        // Voltar ao gratuito depois (pelo Superadmin, por exemplo) não dá dias novos: o agendador suspende de novo, sem
        // repetir o aviso.
        app(BillingService::class)->subscribe($account, $this->free);
        $this->assertSame(['reminded' => 0, 'ended' => 1], $sweep->sweep());
        $this->assertTrue($account->fresh()->awaitingPlan());
        $this->assertSame(1, UserNotification::where('user_id', $admin->id)->where('type', 'billing.free_ended')->count());
    }

    public function test_paying_for_a_plan_reactivates_the_suspended_account(): void
    {
        $admin = $this->admin();
        $account = $admin->account;
        Carbon::setTestNow('2026-12-20 12:00:00');
        app(FreePlanService::class)->sweep();
        $this->assertTrue($account->fresh()->awaitingPlan());

        config(['services.asaas.key' => '$aact_TESTE', 'services.asaas.environment' => 'sandbox', 'services.asaas.webhook_token' => 'tok-123']);
        Http::preventStrayRequests();
        Http::fake([
            '*/customers' => Http::response(['id' => 'cus_1']),
            '*/subscriptions/sub_1/payments' => Http::response(['data' => [[
                'id' => 'pay_1', 'status' => 'PENDING', 'value' => 29.9, 'dueDate' => '2026-12-20', 'subscription' => 'sub_1', 'customer' => 'cus_1', 'billingType' => 'PIX',
            ]]]),
            '*/subscriptions' => Http::response(['id' => 'sub_1']),
            '*/payments/pay_1/pixQrCode' => Http::response(['encodedImage' => 'iVBORw0KGgo=', 'payload' => '00020126PIXCOPIAECOLA', 'expirationDate' => '2026-12-20 23:59:59']),
        ]);
        $account->update(['document' => '529.982.247-25']);
        $this->actingAs($admin->fresh())->get(route('settings.plan.payment', ['plano' => $this->firma->id]))->assertOk();
        $this->postJson(route('settings.plan.checkout'), ['plan_id' => $this->firma->id, 'method' => 'pix'])->assertOk()->assertJsonPath('order.state', 'awaiting');
        $this->assertTrue($account->fresh()->awaitingPlan(), 'até pagar, continua suspensa');

        $this->postJson(route('webhooks.asaas'), ['event' => 'PAYMENT_RECEIVED', 'payment' => ['id' => 'pay_1', 'status' => 'RECEIVED', 'value' => 29.9, 'subscription' => 'sub_1', 'customer' => 'cus_1', 'paymentDate' => '2026-12-20']], ['asaas-access-token' => 'tok-123'])->assertOk();
        $account = $account->fresh();
        $this->assertSame(['active', $this->firma->id, false], [$account->status, $account->plan_id, $account->awaitingPlan()]);
    }

    public function test_operator_courtesy_and_internal_accounts_are_out_of_the_free_days_rule(): void
    {
        $internal = Plan::where('name', 'Interno')->first() ?? Plan::factory()->create(['name' => 'Interno', 'price' => 0, 'active' => false]);
        $this->assertNull($this->admin($internal)->account->free_until, 'o Interno não conta');

        $operator = User::factory()->superadmin()->create(['account_id' => Account::factory()->create(['plan_id' => $this->free->id])->id]);
        $courtesy = $this->admin();
        app(BillingService::class)->subscribe($courtesy->account, $this->free, ['courtesy' => true]);
        $regular = $this->admin();

        Carbon::setTestNow('2027-01-20 12:00:00');
        $this->assertSame(1, app(FreePlanService::class)->sweep()['ended'], 'só a conta comum é suspensa');
        $this->assertSame(['active', 'active', 'suspended'], [$operator->account->fresh()->status, $courtesy->account->fresh()->status, $regular->account->fresh()->status]);
        $this->assertNull($this->admin($this->firma)->account->free_until, 'quem nunca esteve no gratuito não tem dias grátis');
    }

    public function test_trial_returns_to_the_free_plan_only_while_its_days_last_and_otherwise_suspends(): void
    {
        $this->firma->update(['trial_days' => 14]);
        $trials = app(TrialService::class);

        $early = $this->admin(); // dias grátis até 12/12
        $trials->start($early->account, $this->firma); // 13/11 a 26/11
        Carbon::setTestNow('2026-11-27 12:00:00');
        $this->assertSame(1, $trials->sweep()['ended']);
        $this->assertSame([$this->free->id, 'active'], [$early->account->fresh()->plan_id, $early->account->fresh()->status], 'voltou ao gratuito, que ainda vale');

        Carbon::setTestNow('2026-12-05 12:00:00');
        $late = $this->admin();
        $late->account->forceFill(['free_until' => '2026-12-10'])->save();
        $sub = $trials->start($late->account->fresh(), $this->firma); // 05/12 a 18/12
        $this->assertNull($trials->fallbackPlan($sub));
        Carbon::setTestNow('2026-12-19 12:00:00');
        $this->assertSame(1, $trials->sweep()['ended']);
        $lateAccount = $late->account->fresh();
        $this->assertSame([$this->firma->id, 'suspended', 'trial'], [$lateAccount->plan_id, $lateAccount->status, $lateAccount->setting('awaiting_plan.reason')]);
        $this->assertSame('A conta foi suspensa até contratar um plano em Plano e cobrança.', $this->presented($late, 'billing.trial_ended')['body']);
    }

    public function test_site_data_signup_and_superadmin_show_the_free_days(): void
    {
        $this->free->update(['trial_days' => 30]);
        $offer = collect(app(PlanCatalog::class)->offers())->firstWhere('name', 'Starter');
        $this->assertSame([true, 30], [$offer['free'], $offer['free_days']]);

        $sa = User::factory()->superadmin()->create();
        $fields = ['name' => 'Starter', 'price' => 0, 'cycle' => 'monthly', 'active' => true];
        $this->actingAs($sa)->put(route('superadmin.plans.update', $this->free), $fields + ['trial_days' => 0])->assertSessionHasErrors(['trial_days' => 'Informe por quantos dias o plano gratuito vale (de 1 a 365).']);
        $this->put(route('superadmin.plans.update', $this->free), $fields + ['trial_days' => 45, 'discount_pct' => 10])->assertSessionHasErrors(['discount_pct' => 'Plano gratuito não tem desconto.']);
        $this->put(route('superadmin.plans.update', $this->free), $fields + ['trial_days' => 45])->assertSessionHasNoErrors();
        $this->assertSame(45, $this->free->fresh()->freeDays());
        $this->get(route('superadmin.plans.index'))->assertInertia(fn (Assert $p) => $p->where('plans', fn ($plans) => collect($plans)->firstWhere('id', $this->free->id)['free_days'] === 45));

        // O site (fora do app) monta os cartões e o comparativo com os dados de /api/public/site.
        $site = $this->getJson('/api/public/site')->assertOk()->assertJsonPath('free_plan.days', 45);
        $this->assertSame(45, collect($site->json('plans.offers'))->firstWhere('name', 'Starter')['free_days']);
    }
}
