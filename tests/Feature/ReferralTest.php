<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Models\Feature;
use App\Models\Payment;
use App\Models\Plan;
use App\Models\Referral;
use App\Models\ReferralReward;
use App\Models\Subscription;
use App\Models\User;
use App\Services\Billing\Referrals;
use App\Services\FeatureManager;
use App\Support\Dates;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\LoginHelpers;
use Tests\Concerns\TestPlans;
use Tests\TestCase;

/**
 * Indique e ganhe (02/12/2026): o link da conta, a ligação no cadastro, o mês grátis para os dois lados no primeiro
 * pagamento do indicado (mensal: a próxima mensalidade excluída no Asaas; anual: um mês descontado da anuidade), a espera
 * de quem não tem plano pago, a antifraude, o estorno e a funcionalidade desligada por padrão.
 */
class ReferralTest extends TestCase
{
    use LoginHelpers;
    use TestPlans;

    protected Plan $free;

    protected Plan $team;

    protected Plan $teamYearly;

    /** Asaas falso: cobranças em aberto de cada assinatura (id => lista) e as chamadas recebidas. */
    protected array $open = [];

    protected bool $failDeletes = false;

    protected function setUp(): void
    {
        parent::setUp();
        $plans = $this->testPlans();
        Carbon::setTestNow('2026-12-02 15:00:00');
        config(['services.asaas.key' => null, 'services.asaas.webhook_token' => 'tok-123', 'services.asaas.overdue_days' => 0, 'site.domain' => 'odsign.com.br']);
        [$this->free, $this->team, $this->teamYearly] = [$plans['Starter'], $plans['Team'], $plans['Team Anual']];
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    protected function enable(bool $on = true): void
    {
        Feature::where('key', 'referral')->update(['default_enabled' => $on]);
        app(FeatureManager::class)->flush();
    }

    protected function fakeAsaas(): void
    {
        config(['services.asaas.key' => '$aact_TESTE', 'services.asaas.environment' => 'sandbox']);
        Http::preventStrayRequests();
        Http::fake(function (HttpRequest $r) {
            $path = (string) parse_url($r->url(), PHP_URL_PATH);
            if (preg_match('#/subscriptions/(sub_\w+)/payments$#', $path, $m)) {
                return Http::response(['data' => $this->open[$m[1]] ?? []]);
            }
            if ($r->method() === 'DELETE' && preg_match('#/payments/(pay_\w+)$#', $path, $m)) {
                return $this->failDeletes ? Http::response(['errors' => [['description' => 'fora do ar']]], 503) : Http::response(['deleted' => true, 'id' => $m[1]]);
            }
            if ($r->method() === 'PUT' && preg_match('#/payments/(pay_\w+)$#', $path, $m)) {
                return Http::response(['id' => $m[1]] + $r->data());
            }

            return Http::response(['errors' => [['description' => 'inesperado: '.$r->method().' '.$path]]], 500);
        });
    }

    /** @return list<string> "MÉTODO caminho" das chamadas ao Asaas */
    protected function calls(): array
    {
        return collect(Http::recorded())->map(fn ($pair) => $pair[0]->method().' '.parse_url($pair[0]->url(), PHP_URL_PATH))
            ->reject(fn ($c) => str_starts_with($c, 'GET'))->values()->all();
    }

    /** Conta com administrador (e-mail, domínio e celular próprios) no plano dado. */
    protected function account(string $slug, ?Plan $plan = null, array $attributes = []): Account
    {
        $account = Account::factory()->create($attributes + ['name' => ucfirst($slug), 'email' => "financeiro@{$slug}.test", 'plan_id' => ($plan ?? $this->free)->id,
            'document' => null, 'asaas_customer_id' => 'cus_'.$slug]);
        User::factory()->create(['account_id' => $account->id, 'email' => "dono@{$slug}.test", 'phone' => '55119'.str_pad((string) crc32($slug) % 100000000, 8, '0', STR_PAD_LEFT), 'phone_verified_at' => now()]);

        return $account;
    }

    /** Assinatura paga em vigor com a próxima mensalidade já gerada no Asaas (e espelhada aqui). */
    protected function paying(Account $account, Plan $plan, string $sub): Payment
    {
        $s = Subscription::create(['account_id' => $account->id, 'plan_id' => $plan->id, 'status' => 'active', 'value' => $plan->price, 'discount' => 0, 'billing_type' => 'PIX',
            'next_due_date' => '2026-12-20', 'asaas_subscription_id' => $sub]);
        $account->update(['plan_id' => $plan->id]);
        $this->open[$sub] = [['id' => 'pay_'.$sub.'_next', 'status' => 'PENDING', 'value' => (float) $plan->price, 'dueDate' => '2026-12-20', 'subscription' => $sub,
            'customer' => $account->asaas_customer_id, 'billingType' => 'PIX', 'description' => 'Plano '.$plan->name]];

        return Payment::create(['account_id' => $account->id, 'subscription_id' => $s->id, 'value' => $plan->price, 'due_date' => '2026-12-20', 'status' => 'pending',
            'billing_type' => 'PIX', 'asaas_payment_id' => 'pay_'.$sub.'_next', 'description' => 'Plano '.$plan->name]);
    }

    /** Pedido da contratação online da conta indicada, com a 1ª cobrança em aberto e a 2ª que o Asaas gera depois. */
    protected function order(Account $account, Plan $plan, string $sub): Payment
    {
        $s = Subscription::create(['account_id' => $account->id, 'plan_id' => $plan->id, 'status' => 'pending', 'value' => $plan->price, 'discount' => 0, 'billing_type' => 'PIX',
            'next_due_date' => Dates::today(), 'asaas_subscription_id' => $sub]);
        $this->open[$sub] = [['id' => 'pay_'.$sub.'_2', 'status' => 'PENDING', 'value' => (float) $plan->price, 'dueDate' => '2027-01-02', 'subscription' => $sub,
            'customer' => $account->asaas_customer_id, 'billingType' => 'PIX', 'description' => 'Plano '.$plan->name]];

        return Payment::create(['account_id' => $account->id, 'subscription_id' => $s->id, 'value' => $plan->price, 'due_date' => Dates::today(), 'status' => 'pending',
            'billing_type' => 'PIX', 'asaas_payment_id' => 'pay_'.$sub.'_1']);
    }

    protected function webhook(string $event, Payment $payment, string $status): void
    {
        $this->postJson(route('webhooks.asaas'), ['event' => $event, 'payment' => [
            'id' => $payment->asaas_payment_id, 'status' => $status, 'value' => (float) $payment->value, 'subscription' => $payment->subscription->asaas_subscription_id,
            'customer' => $payment->account->asaas_customer_id, 'paymentDate' => Dates::today(), 'dueDate' => $payment->due_date->toDateString(),
        ]], ['asaas-access-token' => 'tok-123'])->assertOk();
    }

    protected function refer(Account $referrer, Account $referred): Referral
    {
        return app(Referrals::class)->attach($referred, ['referral' => app(Referrals::class)->codeFor($referrer)]);
    }

    // ---------------------------------------------------------------- funcionalidade e tela

    public function test_feature_starts_off_hiding_the_page_and_ignoring_the_link(): void
    {
        $this->assertFalse((bool) Feature::where('key', 'referral')->value('default_enabled'));
        $referrer = $this->account('acme');
        $admin = $referrer->users()->sole();
        $this->actingAs($admin)->get(route('settings.referral'))->assertForbidden();

        $referrer->forceFill(['referral_code' => 'ACME2026'])->save();
        $this->assertNull(app(Referrals::class)->attach($this->account('beta'), ['referral' => 'ACME2026']));
        $this->assertSame(0, Referral::count());
    }

    public function test_admin_sees_the_link_the_counts_and_the_rewards(): void
    {
        $this->enable();
        $referrer = $this->account('acme');
        $admin = $referrer->users()->sole();

        $this->actingAs($admin)->get(route('settings.referral'))->assertOk()->assertInertia(fn (Assert $p) => $p->component('Settings/Referral')
            ->where('signups', 0)->where('paid', 0)->where('earned', 0)->where('paidPlan', false)->where('rewards', [])
            ->where('link', fn ($link) => $link === 'https://odsign.com.br/?indicacao='.$referrer->fresh()->referral_code));
        $code = $referrer->fresh()->referral_code;
        $this->assertMatchesRegularExpression('/^['.Referrals::ALPHABET.']{8}$/', $code);
        // O código não muda depois de criado.
        $this->get(route('settings.referral'))->assertInertia(fn (Assert $p) => $p->where('code', $code));

        $this->refer($referrer, $this->account('beta'));
        $this->refer($referrer, $this->account('gama'))->update(['status' => 'qualified']);
        // A mesma empresa não conta como cadastro.
        $this->refer($referrer, $this->account('acme2', null, ['email' => 'compras@acme.test']));
        $this->get(route('settings.referral'))->assertInertia(fn (Assert $p) => $p->where('signups', 2)->where('paid', 1));

        // Só administradores.
        $sender = User::factory()->create(['account_id' => $referrer->id, 'role' => 'sender', 'email' => 'envio@acme.test']);
        $this->actingAs($sender)->get(route('settings.referral'))->assertForbidden();
    }

    public function test_signup_through_the_referral_link_links_the_accounts_and_shows_the_welcome(): void
    {
        Carbon::setTestNow('2026-12-02 15:00:00');
        $this->signupReady();
        $this->enable();
        $referrer = $this->account('acme');
        $code = app(Referrals::class)->codeFor($referrer);

        $this->get($this->appUrl('/cadastro', ['indicacao' => strtolower($code)]))->assertOk();
        $this->inertiaPost(route('signup.start'), ['email' => 'nova@contabil.test']);
        $this->inertiaPost(route('signup.details'), ['first_name' => 'Nova', 'last_name' => 'Cliente', 'company' => 'Contábil Nova', 'phone' => '(11) 98765-4339', 'password' => '123456']);
        $this->entered($this->inertiaPost(route('signup.verify'), ['code' => $this->lastSmsCode()]));

        $user = User::where('email', 'nova@contabil.test')->sole();
        $referral = Referral::sole();
        $this->assertSame([$referrer->id, $user->account_id, $code, 'signed_up', null], [$referral->referrer_account_id, $referral->referred_account_id, $referral->code, $referral->status, $referral->reason]);
        $this->actingAs($user)->get(route('settings.plan'))->assertInertia(fn (Assert $p) => $p->component('Settings/Plan')->where('referralWelcome', true));
        $this->actingAs($referrer->users()->sole())->get(route('settings.plan'))->assertInertia(fn (Assert $p) => $p->where('referralWelcome', false));
    }

    // ---------------------------------------------------------------- recompensa

    public function test_first_payment_gives_both_accounts_the_next_monthly_fee_for_free(): void
    {
        $this->enable();
        $this->fakeAsaas();
        $referrer = $this->account('acme');
        $referrerNext = $this->paying($referrer, $this->team, 'sub_acme');
        $referred = $this->account('beta');
        $this->refer($referrer, $referred);
        $first = $this->order($referred, $this->team, 'sub_beta');

        $this->webhook('PAYMENT_RECEIVED', $first, 'RECEIVED');

        $this->assertSame('active', $first->subscription->fresh()->status, 'o plano ativa como sempre');
        $referral = Referral::sole();
        $this->assertSame(['qualified', $first->id], [$referral->status, $referral->payment_id]);
        $rewards = ReferralReward::orderBy('id')->get();
        $this->assertSame([['referrer', $referrer->id, 'applied'], ['referred', $referred->id, 'applied']], $rewards->map(fn ($r) => [$r->role, $r->account_id, $r->status])->all());
        // A próxima mensalidade de cada uma foi excluída no Asaas e o vencimento passou para o ciclo seguinte.
        $this->assertEqualsCanonicalizing(['DELETE /v3/payments/pay_sub_acme_next', 'DELETE /v3/payments/pay_sub_beta_2'], $this->calls());
        $this->assertSame(['canceled', 29.9], [$referrerNext->fresh()->status, (float) $rewards[0]->amount]);
        $this->assertSame('2027-01-20', $referrerNext->subscription->fresh()->next_due_date->toDateString());
        $referredNext = Payment::where('asaas_payment_id', 'pay_sub_beta_2')->sole();
        $this->assertSame(['canceled', $referredNext->id], [$referredNext->status, $rewards[1]->payment_id]);
        $this->assertSame('2027-02-02', $first->subscription->fresh()->next_due_date->toDateString());

        // Uma recompensa por indicado: outra cobrança paga depois não concede nada.
        $this->open = [];
        $again = Payment::create(['account_id' => $referred->id, 'subscription_id' => $first->subscription_id, 'value' => 29.9, 'due_date' => '2027-02-02', 'status' => 'pending', 'asaas_payment_id' => 'pay_sub_beta_3']);
        $this->webhook('PAYMENT_RECEIVED', $again, 'RECEIVED');
        $this->assertSame(2, ReferralReward::count());

        $this->actingAs($referrer->users()->sole())->get(route('settings.referral'))->assertInertia(fn (Assert $p) => $p->where('earned', 1)->where('paid', 1)->where('paidPlan', true)
            ->where('rewards.0.status', 'applied')->where('rewards.0.due_date', '2026-12-20')->where('rewards.0.role', 'referrer'));
    }

    public function test_yearly_plan_gets_one_month_off_the_next_annual_fee(): void
    {
        $this->enable();
        $this->fakeAsaas();
        $referrer = $this->account('acme');
        $next = $this->paying($referrer, $this->teamYearly, 'sub_acme');
        $referred = $this->account('beta');
        $this->refer($referrer, $referred);
        $this->webhook('PAYMENT_RECEIVED', $this->order($referred, $this->team, 'sub_beta'), 'RECEIVED');

        $put = collect(Http::recorded())->map(fn ($pair) => $pair[0])->first(fn (HttpRequest $r) => $r->method() === 'PUT');
        $this->assertSame(['value' => 274.08, 'description' => 'Plano Team Anual (1 mês grátis pela indicação)'], $put->data());
        $this->assertSame(['pending', 274.08], [$next->fresh()->status, (float) $next->fresh()->value]);
        $this->assertSame(24.92, (float) ReferralReward::where('role', 'referrer')->value('amount'));
    }

    public function test_referrer_on_the_free_plan_gets_the_month_when_a_paid_plan_starts(): void
    {
        $this->enable();
        $this->fakeAsaas();
        $referrer = $this->account('acme');
        $referred = $this->account('beta');
        $this->refer($referrer, $referred);
        $this->webhook('PAYMENT_RECEIVED', $this->order($referred, $this->team, 'sub_beta'), 'RECEIVED');

        $reward = ReferralReward::where('role', 'referrer')->sole();
        $this->assertSame('pending', $reward->status);
        $this->actingAs($referrer->users()->sole())->get(route('settings.referral'))->assertInertia(fn (Assert $p) => $p->where('earned', 1)->where('paidPlan', false)->where('rewards.0.status', 'pending'));

        // Assinou depois: a mensalidade seguinte chega pelo webhook e sai grátis.
        $next = $this->paying($referrer, $this->team, 'sub_acme');
        $next->update(['asaas_payment_id' => 'pay_sub_acme_novo']);
        $this->open['sub_acme'] = [];
        $this->postJson(route('webhooks.asaas'), ['event' => 'PAYMENT_CREATED', 'payment' => [
            'id' => 'pay_sub_acme_next', 'status' => 'PENDING', 'value' => 29.9, 'subscription' => 'sub_acme', 'customer' => 'cus_acme', 'dueDate' => '2027-01-20',
        ]], ['asaas-access-token' => 'tok-123'])->assertOk();

        $this->assertSame('applied', $reward->fresh()->status);
        $this->assertSame('2026-12-20', $reward->fresh()->payment->due_date->toDateString(), 'a mais próxima em aberto');
    }

    // ---------------------------------------------------------------- antifraude, estorno e falhas

    public function test_same_person_or_company_never_counts(): void
    {
        $this->enable();
        $r = app(Referrals::class);
        $acme = $this->account('acme', null, ['document' => '529.982.247-25']);

        $this->assertSame('same_account', $r->sameOwner($acme, $acme));
        $this->assertSame('document', $r->sameOwner($acme, $this->account('a1', null, ['document' => '52998224725'])));
        $this->assertSame('domain', $r->sameOwner($acme, $this->account('a2', null, ['email' => 'outro@acme.test'])));
        $gmail = $this->account('g1', null, ['email' => 'joao.silva@gmail.com']);
        $this->assertSame('email', $r->sameOwner($gmail, $this->account('g2', null, ['email' => 'JoaoSilva+odsign@googlemail.com'])));
        // Provedor pessoal não diz que é a mesma empresa.
        $this->assertNull($r->sameOwner($gmail, $this->account('g3', null, ['email' => 'maria@gmail.com'])));
        $phone = $this->account('p1');
        User::factory()->create(['account_id' => $phone->id, 'email' => 'socio@p1.test', 'phone' => $acme->users()->value('phone')]);
        $this->assertSame('phone', $r->sameOwner($acme, $phone));

        // Ligada no cadastro como "não vale"; e o CPF ou CNPJ informado na contratação também barra no pagamento.
        $this->assertSame(['blocked', 'domain'], [($b = $this->refer($acme, $this->account('a3', null, ['email' => 'x@acme.test'])))->status, $b->reason]);
        $later = $this->account('later');
        $this->refer($acme, $later);
        $later->update(['document' => '529.982.247-25']);
        $this->webhook('PAYMENT_RECEIVED', $this->order($later, $this->team, 'sub_later'), 'RECEIVED');
        $this->assertSame(['blocked', 'document'], [Referral::where('referred_account_id', $later->id)->value('status'), Referral::where('referred_account_id', $later->id)->value('reason')]);
        $this->assertSame(0, ReferralReward::count());
    }

    public function test_refund_of_the_first_payment_cancels_unused_rewards_and_nothing_counts_again(): void
    {
        $this->enable();
        $referrer = $this->account('acme');
        $referred = $this->account('beta');
        $this->refer($referrer, $referred);
        $first = $this->order($referred, $this->team, 'sub_beta');
        $this->webhook('PAYMENT_RECEIVED', $first, 'RECEIVED');
        $this->assertSame(['pending', 'pending'], ReferralReward::pluck('status')->all(), 'sem o Asaas, nada para aplicar ainda');

        $this->webhook('PAYMENT_REFUNDED', $first->fresh(), 'REFUNDED');
        $this->assertSame('revoked', Referral::sole()->status);
        $this->assertSame(['revoked', 'revoked'], ReferralReward::pluck('status')->all());

        $second = Payment::create(['account_id' => $referred->id, 'subscription_id' => $first->subscription_id, 'value' => 29.9, 'due_date' => '2027-01-02', 'status' => 'pending', 'asaas_payment_id' => 'pay_sub_beta_9']);
        $this->webhook('PAYMENT_RECEIVED', $second, 'RECEIVED');
        $this->assertSame(['revoked', 'revoked'], ReferralReward::pluck('status')->all());
    }

    public function test_program_turned_off_before_the_payment_grants_nothing(): void
    {
        $this->enable();
        $referrer = $this->account('acme');
        $referred = $this->account('beta');
        $this->refer($referrer, $referred);
        $this->enable(false);
        $this->webhook('PAYMENT_RECEIVED', $this->order($referred, $this->team, 'sub_beta'), 'RECEIVED');

        $this->assertSame('signed_up', Referral::sole()->status);
        $this->assertSame(0, ReferralReward::count());
    }

    public function test_asaas_failure_never_interrupts_the_payment_and_the_reward_waits(): void
    {
        $this->enable();
        $this->fakeAsaas();
        $this->failDeletes = true;
        $referrer = $this->account('acme');
        $this->paying($referrer, $this->team, 'sub_acme');
        $referred = $this->account('beta');
        $this->refer($referrer, $referred);
        $first = $this->order($referred, $this->team, 'sub_beta');

        $this->webhook('PAYMENT_RECEIVED', $first, 'RECEIVED');

        $this->assertSame(['received', 'active'], [$first->fresh()->status, $first->subscription->fresh()->status]);
        $this->assertSame('qualified', Referral::sole()->status);
        $this->assertSame(0, ReferralReward::where('status', 'applied')->count());

        // A fila tenta de novo: com o Asaas de volta, aplica.
        $this->failDeletes = false;
        ReferralReward::pluck('id')->each(fn ($id) => app(Referrals::class)->apply(ReferralReward::find($id)));
        $this->assertSame(2, ReferralReward::where('status', 'applied')->count());
    }
}
