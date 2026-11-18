<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Models\ActivityLog;
use App\Models\Coupon;
use App\Models\CouponRedemption;
use App\Models\FeatureOverride;
use App\Models\Payment;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\SupportConversation;
use App\Models\User;
use App\Models\UserNotification;
use App\Services\Billing\PlanCancellation;
use App\Services\Billing\TrialService;
use App\Services\Docs\DocsRepository;
use App\Services\Docs\ProductReference;
use App\Services\FeatureManager;
use App\Services\Notifications\NotificationCatalog;
use App\Services\Site\PlanCatalog;
use App\Services\Verification\EmailCodes;
use App\Services\WhatsApp\SupportTools;
use App\Services\WhatsApp\WhatsAppChat;
use App\Support\Dates;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\TestPlans;
use Tests\TestCase;

/**
 * Cupons de desconto da contratação online (Superadmin › Planos › Cupons): o cadastro, a conferência na página de
 * pagamento (código, ativo, vigência, uma vez por conta, plano, ciclo, limite e valor mínimo), o valor com o desconto do
 * plano e o do cupom no Asaas em todas as renovações, o uso só com o pagamento confirmado e a vaga segura pelo pedido.
 */
class CouponTest extends TestCase
{
    use TestPlans;

    protected Plan $free;

    protected Plan $firma;

    protected Plan $firmaAnual;

    protected Plan $selo;

    protected Plan $seloAnual;

    /** Asaas falso: assinaturas criadas (id => dados enviados), clientes, cartão recusado e um tratador que responde antes. */
    protected array $asaas = ['subs' => [], 'customers' => 0, 'refuse' => false, 'handler' => null];

    protected function setUp(): void
    {
        parent::setUp();
        $this->testPlans();
        Carbon::setTestNow('2026-11-20 15:00:00');
        config(['services.asaas.key' => null, 'services.asaas.environment' => 'sandbox', 'services.asaas.webhook_token' => 'tok-123', 'services.asaas.overdue_days' => 0]);
        $this->free = Plan::where('name', 'Starter')->firstOrFail();
        $this->firma = Plan::where('name', 'Team')->firstOrFail();
        $this->firmaAnual = Plan::where('name', 'Team Anual')->firstOrFail();
        $this->selo = Plan::where('name', 'Business')->firstOrFail();
        $this->seloAnual = Plan::where('name', 'Business Anual')->firstOrFail();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    protected function admin(): User
    {
        $account = Account::factory()->create(['plan_id' => $this->free->id, 'document' => '529.982.247-25']);

        return User::factory()->create(['account_id' => $account->id, 'phone_verified_at' => now()]);
    }

    protected function coupon(array $attributes = []): Coupon
    {
        return Coupon::create($attributes + ['code' => 'BEMVINDO10', 'discount_pct' => 10, 'active' => true]);
    }

    /**
     * Asaas falso com estado: cada assinatura criada ganha sub_N, com a 1ª cobrança pay_N no valor enviado (aprovada na
     * hora no cartão). Com `refuse`, o cartão é recusado; `handler` responde antes (o Http::fake seguinte não substituiria este).
     */
    protected function fakeAsaas(): void
    {
        config(['services.asaas.key' => '$aact_TESTE']);
        Http::preventStrayRequests();
        Http::fake(function (HttpRequest $r) {
            if ($this->asaas['handler'] && ($answer = ($this->asaas['handler'])($r))) {
                return $answer;
            }
            $path = (string) parse_url($r->url(), PHP_URL_PATH);
            $method = $r->method();
            if ($method === 'POST' && str_ends_with($path, '/customers')) {
                return Http::response(['id' => 'cus_'.(++$this->asaas['customers'])]);
            }
            if ($method === 'POST' && str_ends_with($path, '/subscriptions')) {
                if ($this->asaas['refuse']) {
                    return Http::response(['errors' => [['code' => 'invalid_creditCard', 'description' => 'Transação não autorizada.']]], 400);
                }
                $id = 'sub_'.(count($this->asaas['subs']) + 1);
                $this->asaas['subs'][$id] = $r->data();

                return Http::response(['id' => $id]);
            }
            if (preg_match('#/subscriptions/(sub_\d+)/payments$#', $path, $m) && isset($this->asaas['subs'][$m[1]])) {
                $s = $this->asaas['subs'][$m[1]];

                return Http::response(['data' => [[
                    'id' => 'pay_'.substr($m[1], 4), 'status' => $s['billingType'] === 'CREDIT_CARD' ? 'CONFIRMED' : 'PENDING', 'value' => $s['value'],
                    'dueDate' => $s['nextDueDate'], 'subscription' => $m[1], 'customer' => $s['customer'], 'billingType' => $s['billingType'], 'description' => $s['description'],
                ]]]);
            }
            if ($method === 'DELETE' && preg_match('#/subscriptions/(sub_\d+)$#', $path, $m)) {
                return Http::response(['deleted' => true, 'id' => $m[1]]);
            }
            if (preg_match('#/payments/pay_\d+/(pixQrCode|identificationField)$#', $path)) {
                return Http::response(['encodedImage' => 'iVBORw0KGgo=', 'payload' => '00020126PIX', 'expirationDate' => '2026-11-20 23:59:59', 'identificationField' => '34191.79001']);
            }
            if (preg_match('#/payments/pay_\d+$#', $path)) {
                return Http::response(['id' => basename($path), 'bankSlipUrl' => 'https://www.asaas.com/b/pdf/'.basename($path)]);
            }

            return Http::response(['errors' => [['description' => 'inesperado: '.$method.' '.$path]]], 500);
        });
    }

    protected function checkout(User $admin, Plan $plan, ?string $coupon, string $method = 'pix', array $extra = []): TestResponse
    {
        return $this->actingAs($admin->fresh())->postJson(route('settings.plan.checkout'), array_filter(['plan_id' => $plan->id, 'method' => $method, 'coupon' => $coupon]) + $extra);
    }

    protected function check(User $admin, Plan $plan, string $code): TestResponse
    {
        return $this->actingAs($admin->fresh())->postJson(route('settings.plan.coupon'), ['code' => $code, 'plan_id' => $plan->id]);
    }

    /** Webhook do Asaas: a 1ª cobrança da assinatura foi paga. */
    protected function paid(string $sub): void
    {
        $s = $this->asaas['subs'][$sub];
        $this->postJson(route('webhooks.asaas'), ['event' => 'PAYMENT_RECEIVED', 'payment' => [
            'id' => 'pay_'.substr($sub, 4), 'status' => 'RECEIVED', 'value' => $s['value'], 'subscription' => $sub, 'customer' => $s['customer'], 'paymentDate' => Dates::today(),
        ]], ['asaas-access-token' => 'tok-123'])->assertOk();
    }

    /** Cartão de teste válido e titular. */
    protected function card(): array
    {
        return [
            'card_number' => '4111 1111 1111 1111', 'card_expiry' => '12/'.substr((string) (now()->year + 3), 2), 'card_cvv' => '123', 'card_name' => 'MARIA SILVA',
            'holder_document' => '529.982.247-25', 'holder_postal_code' => '01310-100', 'holder_address_number' => '100', 'holder_phone' => '(11) 99234-5678',
        ];
    }

    protected function superadminList(): array
    {
        $rows = [];
        $this->actingAs(User::factory()->superadmin()->create())->get(route('superadmin.coupons.index'))
            ->assertInertia(function (Assert $p) use (&$rows) {
                $p->component('Superadmin/Coupons/Index');
                $rows = collect($p->toArray()['props']['coupons'])->keyBy('code')->all();
            });

        return $rows;
    }

    // ---------------------------------------------------------------- Superadmin

    public function test_superadmin_creates_edits_and_deletes_coupons_in_the_plans_tab(): void
    {
        Plan::factory()->create(['name' => 'Interno', 'price' => 10]);
        $monthlyOnly = Plan::factory()->create(['name' => 'Avulso', 'price' => 19.9, 'cycle' => 'monthly']);
        $sa = User::factory()->superadmin()->create();

        $this->actingAs($sa)->get(route('superadmin.coupons.index'))->assertOk()->assertInertia(fn (Assert $p) => $p->component('Superadmin/Coupons/Index')
            ->where('coupons', [])
            ->where('maxPct', 95)
            // Só os pagos, sem o Interno, um item por plano base com o preço de cada ciclo (o anual vai junto do mensal).
            ->where('plans', fn ($plans) => collect($plans)->pluck('name')->sort()->values()->all() === ['Avulso', 'Business', 'Corporate', 'Team']
                && collect($plans)->firstWhere('name', 'Team')['prices'] == ['monthly' => 29.9, 'yearly' => 299]));

        // Validações: formato do código, desconto de 1 a 95%, fim depois do início e planos/ciclos que combinem.
        $this->post(route('superadmin.coupons.store'), ['code' => 'a b', 'discount_pct' => 96])->assertSessionHasErrors(['code', 'discount_pct']);
        $this->post(route('superadmin.coupons.store'), ['code' => 'OK', 'discount_pct' => 0])->assertSessionHasErrors(['code', 'discount_pct']);
        $this->post(route('superadmin.coupons.store'), ['code' => 'DATAS', 'discount_pct' => 10, 'starts_at' => '2026-12-10T10:00', 'ends_at' => '2026-12-01T10:00'])->assertSessionHasErrors('ends_at');
        $this->post(route('superadmin.coupons.store'), ['code' => 'SOANUAL', 'discount_pct' => 10, 'plan_ids' => [$monthlyOnly->id], 'cycles' => ['yearly']])
            ->assertSessionHasErrors(['cycles' => 'Nenhum plano combina com os planos e ciclos marcados.']);
        $this->post(route('superadmin.coupons.store'), ['code' => 'GRATIS', 'discount_pct' => 10, 'plan_ids' => [$this->free->id]])->assertSessionHasErrors('plan_ids.0');
        $this->assertSame(0, Coupon::count());

        $this->post(route('superadmin.coupons.store'), [
            'code' => ' bemvindo-10 ', 'discount_pct' => 10, 'description' => 'Oferecer a quem achar o preço alto.', 'starts_at' => '2026-11-20T00:00', 'ends_at' => '2026-12-31T23:59',
            'max_redemptions' => 5, 'plan_ids' => [$this->firma->id], 'cycles' => [], 'assistant' => true, 'active' => true,
        ])->assertSessionHasNoErrors()->assertSessionHas('success', 'Cupom BEMVINDO-10 criado.');
        $coupon = Coupon::sole();
        $this->assertSame(['BEMVINDO-10', 10, 5, [$this->firma->id], null, true, true, $sa->id], [$coupon->code, $coupon->discount_pct, $coupon->max_redemptions, $coupon->plan_ids, $coupon->cycles, $coupon->assistant, $coupon->active, $coupon->created_by]);
        // Horário de Brasília (GMT-3), com o minuto final inteiro.
        $this->assertSame(['2026-11-20 03:00:00', '2027-01-01 02:59:59'], [$coupon->starts_at->utc()->toDateTimeString(), $coupon->ends_at->utc()->toDateTimeString()]);
        $this->post(route('superadmin.coupons.store'), ['code' => 'BemVindo-10', 'discount_pct' => 20])->assertSessionHasErrors(['code' => 'Já existe um cupom com este código (confira também a lixeira).']);

        // Código e desconto não mudam; o resto sim. Desativar pelo menu manda só "active".
        $this->put(route('superadmin.coupons.update', $coupon), ['code' => 'OUTRO', 'discount_pct' => 50, 'description' => 'Parceiros', 'max_redemptions' => null, 'cycles' => ['yearly']])->assertSessionHasNoErrors();
        $coupon->refresh();
        $this->assertSame(['BEMVINDO-10', 10, 'Parceiros', null, ['yearly']], [$coupon->code, $coupon->discount_pct, $coupon->description, $coupon->max_redemptions, $coupon->cycles]);
        $this->put(route('superadmin.coupons.update', $coupon), ['active' => false])->assertSessionHasNoErrors();
        $this->assertSame([false, ['yearly'], [$this->firma->id]], [$coupon->fresh()->active, $coupon->fresh()->cycles, $coupon->fresh()->plan_ids]);
        $this->assertSame('inactive', $this->superadminList()['BEMVINDO-10']['status']);

        // Excluir vai para a lixeira com Desfazer; o código continua reservado.
        $this->actingAs($sa)->delete(route('superadmin.coupons.destroy', $coupon))->assertSessionHas('undo', ['url' => route('superadmin.coupons.restore', $coupon->id), 'label' => 'Desfazer']);
        $this->assertSoftDeleted($coupon);
        $this->post(route('superadmin.coupons.store'), ['code' => 'bemvindo-10', 'discount_pct' => 10])->assertSessionHasErrors('code');
        $this->get(route('superadmin.coupons.index', ['view' => 'deleted']))->assertInertia(fn (Assert $p) => $p->where('coupons.0.status', 'deleted')->where('counts.deleted', 1));
        $this->post(route('superadmin.coupons.restore', $coupon->id))->assertSessionHas('success', 'Cupom BEMVINDO-10 restaurado.');
        $this->assertNotSoftDeleted($coupon);
        $actions = ActivityLog::where('target_type', 'Coupon')->orderBy('id')->pluck('action')->all();
        $this->assertSame(['created', 'restored'], [$actions[0], end($actions)]);
        $this->assertContains('deleted', $actions);
        $this->assertSame(['active' => false], ActivityLog::where('target_type', 'Coupon')->where('action', 'updated')->get()->pluck('changes')->first(fn ($c) => array_key_exists('active', (array) $c)));

        // Mesma permissão de Planos: sem o módulo, nada de cupons.
        $noPlans = User::factory()->superadmin()->create();
        FeatureOverride::create(['feature_key' => 'superadmin.plans', 'scope' => 'user', 'scope_id' => $noPlans->id, 'enabled' => false]);
        app(FeatureManager::class)->flush();
        $this->actingAs($noPlans)->get(route('superadmin.coupons.index'))->assertForbidden();
        $this->actingAs($noPlans)->post(route('superadmin.coupons.store'), ['code' => 'NOVO', 'discount_pct' => 10])->assertForbidden();
        $this->actingAs(User::factory()->create(['phone_verified_at' => now()]))->get(route('superadmin.coupons.index'))->assertForbidden();
    }

    // ---------------------------------------------------------------- conferência na página de pagamento

    public function test_payment_page_checks_each_coupon_rule_on_the_spot(): void
    {
        $this->fakeAsaas();
        $this->firmaAnual->update(['discount_pct' => 20]);
        $admin = $this->admin();
        $refused = fn (string $code, Plan $plan, string $message) => $this->check($admin, $plan, $code)->assertStatus(422)->assertJsonPath('errors.coupon.0', $message);

        $refused('NAOEXISTE', $this->firmaAnual, 'Cupom não encontrado. Confira o código.');
        $refused('com espaço', $this->firmaAnual, 'Cupom não encontrado. Confira o código.');
        $this->coupon(['code' => 'DESLIGADO', 'active' => false]);
        $refused('DESLIGADO', $this->firmaAnual, 'Este cupom não está disponível.');
        $this->coupon(['code' => 'DEZEMBRO', 'starts_at' => Carbon::parse('2026-12-01 03:00:00')]);
        $refused('dezembro', $this->firmaAnual, 'Este cupom vale a partir de 01/12/2026 às 00:00.');
        $this->coupon(['code' => 'ONTEM', 'ends_at' => Carbon::parse('2026-11-20 02:59:59')]);
        $refused('ONTEM', $this->firmaAnual, 'Este cupom expirou em 19/11/2026 às 23:59.');
        $this->coupon(['code' => 'SOSELO', 'plan_ids' => [$this->selo->id]]);
        $refused('SOSELO', $this->firmaAnual, 'Este cupom não vale para o plano Team Anual.');
        $this->coupon(['code' => 'SOMENSAL', 'cycles' => ['monthly']]);
        $refused('SOMENSAL', $this->firmaAnual, 'Este cupom vale só no plano mensal.');
        // 95% no Team mensal (R$ 29,90) daria R$ 1,50 por cobrança: abaixo do mínimo.
        $this->coupon(['code' => 'QUASEGRATIS', 'discount_pct' => 95]);
        $refused('QUASEGRATIS', $this->firma, 'Com este cupom, a cobrança ficaria abaixo de R$ 5,00, o mínimo da contratação online.');
        $deleted = $this->coupon(['code' => 'APAGADO']);
        $deleted->delete();
        $refused('APAGADO', $this->firmaAnual, 'Cupom não encontrado. Confira o código.');

        // Válido, digitado em minúsculas: o cupom incide sobre o preço já com o desconto do plano (299 − 20% = 239,20; − 10%).
        $this->coupon();
        $this->check($admin, $this->firmaAnual, ' bemvindo10 ')->assertOk()->assertJsonPath('coupon', [
            'code' => 'BEMVINDO10', 'pct' => 10, 'plan_id' => $this->firmaAnual->id, 'list_value' => 299, 'plan_discount' => 59.8, 'discount' => 23.92, 'value' => 215.28,
        ]);
        $this->check($admin, $this->free, 'BEMVINDO10')->assertStatus(422)->assertJsonPath('message', 'Escolha um dos planos para contratar.');

        // Uma vez por conta.
        CouponRedemption::create(['coupon_id' => Coupon::where('code', 'BEMVINDO10')->value('id'), 'account_id' => $admin->account_id, 'discount' => 1, 'value' => 1, 'redeemed_at' => now()]);
        $refused('BEMVINDO10', $this->firmaAnual, 'Sua conta já usou este cupom.');

        // O link com ?cupom= leva o código até a página de pagamento, que confere e aplica ao abrir.
        $this->actingAs($admin)->get(route('checkout.start', ['plan' => $this->firmaAnual->id, 'cupom' => 'promo-1']))->assertRedirect(route('settings.plan', ['plano' => $this->firmaAnual->id, 'cupom' => 'PROMO-1']));
        $this->get(route('settings.plan', ['plano' => $this->firmaAnual->id, 'cupom' => 'promo-1']))->assertInertia(fn (Assert $p) => $p->where('coupon', 'PROMO-1'));
        $this->get(route('settings.plan.payment', ['plano' => $this->firmaAnual->id, 'cupom' => 'promo-1']))->assertInertia(fn (Assert $p) => $p->component('Settings/Checkout')->where('couponCode', 'PROMO-1'));
        $this->get(route('settings.plan.payment', ['plano' => $this->firmaAnual->id, 'cupom' => '<script>']))->assertInertia(fn (Assert $p) => $p->where('couponCode', null));
    }

    // ---------------------------------------------------------------- aplicação, uso e renovações

    public function test_coupon_goes_to_the_asaas_on_every_renewal_and_counts_only_after_payment(): void
    {
        $this->fakeAsaas();
        $this->firmaAnual->update(['discount_pct' => 20]);
        $team = User::factory()->superadmin()->create();
        $coupon = $this->coupon(['max_redemptions' => 2]);
        $admin = $this->admin();

        $order = $this->checkout($admin, $this->firmaAnual, 'bemvindo10')->assertOk()
            ->assertJsonPath('order.value', 215.28)->assertJsonPath('order.list_value', 299)->assertJsonPath('order.discount', 83.72)
            ->assertJsonPath('order.coupon', ['code' => 'BEMVINDO10', 'pct' => 10, 'discount' => 23.92])
            ->json('order');
        // O Asaas recebe o valor final (desconto do plano e do cupom), que vale para todas as renovações da assinatura.
        Http::assertSent(fn (HttpRequest $r) => $r->method() === 'POST' && str_ends_with($r->url(), '/subscriptions') && $r['value'] === 215.28
            && $r['cycle'] === 'YEARLY' && $r['description'] === 'Plano Team Anual (20% de desconto, cupom BEMVINDO10 de 10%)');
        $pending = Subscription::find($order['id']);
        $this->assertSame([299.0, 83.72, $coupon->id, 23.92, 215.28], [(float) $pending->value, (float) $pending->discount, $pending->coupon_id, (float) $pending->coupon_discount, $pending->effectiveValue()]);
        $this->assertSame(0, CouponRedemption::count(), 'o uso só conta com o pagamento');
        $this->assertSame(['used' => 0, 'held' => 1], array_intersect_key($this->superadminList()['BEMVINDO10'], ['used' => 1, 'held' => 1]));
        $this->actingAs($admin->fresh())->get(route('settings.plan'))->assertInertia(fn (Assert $p) => $p->where('pending.coupon.code', 'BEMVINDO10')->where('pending.value', 215.28));
        $this->assertSame('BEMVINDO10', ActivityLog::where('action', 'checkout_started')->sole()->changes['coupon']);

        $this->paid('sub_1');
        $account = $admin->account->fresh();
        $this->assertSame($this->firmaAnual->id, $account->plan_id);
        $redemption = CouponRedemption::sole();
        $this->assertSame([$coupon->id, $account->id, $pending->id, $this->firmaAnual->id, 23.92, 215.28], [$redemption->coupon_id, $redemption->account_id, $redemption->subscription_id, $redemption->plan_id, (float) $redemption->discount, (float) $redemption->value]);
        $this->assertSame('Cupom BEMVINDO10 (10%) usado na contratação do plano Team Anual', ActivityLog::where('action', 'coupon_redeemed')->sole()->description);
        $notice = UserNotification::where('user_id', $team->id)->where('type', 'platform.checkout_paid')->sole();
        $this->assertSame('Pagamento confirmado: R$ 215,28, com o cupom BEMVINDO10.', NotificationCatalog::present($notice)['body']);
        $this->assertSame(['used' => 1, 'held' => 0], array_intersect_key($this->superadminList()['BEMVINDO10'], ['used' => 1, 'held' => 1]));
        $this->actingAs($admin->fresh())->get(route('settings.plan'))
            ->assertInertia(fn (Assert $p) => $p->where('subscription.coupon', ['code' => 'BEMVINDO10', 'pct' => 10, 'discount' => 23.92])->where('plan.price', 215.28));

        // Renovação do ano seguinte, gerada pelo Asaas com o mesmo valor: a assinatura segue com o cupom.
        $this->postJson(route('webhooks.asaas'), ['event' => 'PAYMENT_CREATED', 'payment' => [
            'id' => 'pay_r2', 'status' => 'PENDING', 'value' => 215.28, 'dueDate' => '2027-11-20', 'subscription' => 'sub_1', 'customer' => 'cus_1', 'billingType' => 'PIX', 'description' => 'Plano Team Anual (20% de desconto, cupom BEMVINDO10 de 10%)',
        ]], ['asaas-access-token' => 'tok-123'])->assertOk();
        $this->assertSame([215.28, $pending->id], [(float) Payment::where('asaas_payment_id', 'pay_r2')->value('value'), (int) Payment::where('asaas_payment_id', 'pay_r2')->value('subscription_id')]);
        $this->assertSame([$coupon->id, 215.28, '2027-11-20'], [$account->subscription->coupon_id, $account->subscription->effectiveValue(), $account->subscription->fresh()->next_due_date->toDateString()]);

        // Desativar ou excluir o cupom depois não muda quem já assina; e a conta não usa o mesmo cupom de novo.
        $coupon->update(['active' => false]);
        $coupon->delete();
        $this->assertSame(215.28, $account->subscription()->first()->effectiveValue());
        $coupon->restore();
        $coupon->update(['active' => true]);
        $this->check($admin, $this->seloAnual, 'BEMVINDO10')->assertStatus(422)->assertJsonPath('errors.coupon.0', 'Sua conta já usou este cupom.');
    }

    public function test_usage_limit_counts_orders_awaiting_payment_and_frees_the_slot_when_canceled(): void
    {
        $this->fakeAsaas();
        $sa = User::factory()->superadmin()->create();
        $noPlans = User::factory()->superadmin()->create();
        FeatureOverride::create(['feature_key' => 'superadmin.plans', 'scope' => 'user', 'scope_id' => $noPlans->id, 'enabled' => false]);
        app(FeatureManager::class)->flush();
        $coupon = $this->coupon(['code' => 'UNICO', 'max_redemptions' => 1]);
        [$ana, $bruno, $carla] = [$this->admin(), $this->admin(), $this->admin()];

        // O pedido da Ana, aguardando o Pix, segura a única vaga.
        $this->checkout($ana, $this->firma, 'UNICO')->assertOk();
        $this->check($bruno, $this->firma, 'UNICO')->assertStatus(422)->assertJsonPath('errors.coupon.0', 'Este cupom atingiu o limite de usos.');
        $this->checkout($bruno, $this->firma, 'UNICO')->assertStatus(422)->assertJsonPath('errors.coupon.0', 'Este cupom atingiu o limite de usos.');
        $this->assertNull($bruno->account->fresh()->pendingSubscription);
        // A própria Ana pode trocar o pedido (boleto no lugar do Pix) com o mesmo cupom: o dela é substituído.
        $this->checkout($ana, $this->firma, 'UNICO', 'boleto')->assertOk()->assertJsonPath('order.coupon.code', 'UNICO');
        $this->assertSame(1, Subscription::where('coupon_id', $coupon->id)->where('status', 'pending')->count());

        // Ana desiste do pedido: a vaga volta e o Bruno contrata.
        $this->actingAs($ana->fresh())->post(route('settings.plan.cancel'))->assertRedirect(route('settings.plan'));
        $this->check($bruno, $this->firma, 'UNICO')->assertOk();
        $this->checkout($bruno, $this->firma, 'UNICO')->assertOk();
        $this->check($carla, $this->firma, 'UNICO')->assertStatus(422);

        // Um pedido parado há mais de 7 dias não segura mais a vaga.
        $this->travel(8)->days();
        $this->check($carla, $this->firma, 'UNICO')->assertOk();
        $this->checkout($carla, $this->firma, 'UNICO')->assertOk();

        // O Bruno paga: o uso fecha o limite e a equipe com o módulo Planos é avisada uma vez.
        $this->paid((string) $bruno->account->fresh()->pendingSubscription->asaas_subscription_id);
        $this->assertSame(1, CouponRedemption::count());
        $notice = UserNotification::where('user_id', $sa->id)->where('type', 'platform.coupon_exhausted')->sole();
        $presented = NotificationCatalog::present($notice);
        $this->assertSame('O cupom UNICO esgotou', $presented['title']);
        $this->assertSame('O único uso do limite foi confirmado; ele não vale mais para novas contratações. Para continuar, aumente o limite em Planos › Cupons.', $presented['body']);
        $this->assertSame(route('superadmin.coupons.index', [], false), $presented['url']);
        $this->assertSame(0, UserNotification::where('user_id', $noPlans->id)->where('type', 'platform.coupon_exhausted')->count(), 'sem o módulo Planos');
        $this->assertSame('exhausted', $this->superadminList()['UNICO']['status']);
        $this->check($ana, $this->firma, 'UNICO')->assertStatus(422)->assertJsonPath('errors.coupon.0', 'Este cupom atingiu o limite de usos.');

        // O pedido da Carla, gerado quando a vaga estava livre, é honrado se ela pagar (ela já paga o valor com desconto).
        $this->paid((string) $carla->account->fresh()->pendingSubscription->asaas_subscription_id);
        $this->assertSame(2, CouponRedemption::count());
        $this->assertSame(1, UserNotification::where('user_id', $sa->id)->where('type', 'platform.coupon_exhausted')->count(), 'um aviso por limite');
    }

    // ---------------------------------------------------------------- recusas

    public function test_coupon_refused_at_payment_creates_nothing_and_keeps_the_open_order(): void
    {
        $this->fakeAsaas();
        $coupon = $this->coupon();
        $admin = $this->admin();
        $this->checkout($admin, $this->firmaAnual, null)->assertOk()->assertJsonPath('order.coupon', null)->assertJsonPath('order.value', 299);
        $open = $admin->account->fresh()->pendingSubscription;

        // Aplicado na página e desligado antes de pagar: a cobrança não sai, e o pedido em aberto continua.
        $this->check($admin, $this->firmaAnual, 'BEMVINDO10')->assertOk();
        $coupon->update(['active' => false]);
        $this->checkout($admin, $this->firmaAnual, 'BEMVINDO10', 'boleto')->assertStatus(422)->assertJsonPath('errors.coupon.0', 'Este cupom não está disponível.');
        $this->assertSame('pending', $open->fresh()->status);
        $this->assertSame(1, Subscription::count());
        Http::assertSentCount(4); // cliente, assinatura, cobranças e QR Code do primeiro pedido: nada mais

        // Cartão recusado com cupom: nada fica, nenhum uso conta e o pedido anterior é o que foi substituído (como sem cupom).
        $coupon->update(['active' => true]);
        $this->asaas['refuse'] = true;
        $this->checkout($admin, $this->firmaAnual, 'BEMVINDO10', 'credit_card', $this->card())->assertStatus(422)
            ->assertJsonPath('message', fn ($m) => str_starts_with($m, 'Transação não autorizada'));
        $this->assertSame(0, Subscription::where('coupon_id', $coupon->id)->count());
        $this->assertSame(0, CouponRedemption::count());

        // Cartão aprovado com cupom: ativa na hora e o uso conta.
        $this->asaas['refuse'] = false;
        $this->checkout($admin, $this->firmaAnual, 'BEMVINDO10', 'credit_card', $this->card())->assertOk()->assertJsonPath('order.state', 'paid')->assertJsonPath('order.value', 269.1);
        $this->assertSame(1, CouponRedemption::where('account_id', $admin->account_id)->count());
        $this->assertSame([$this->firmaAnual->id, $coupon->id], [$admin->account->fresh()->plan_id, $admin->account->fresh()->subscription->coupon_id]);
    }

    // ---------------------------------------------------------------- teste grátis, cancelar e desfazer, trocar de plano

    public function test_paying_during_the_trial_accepts_a_coupon_and_ends_the_trial(): void
    {
        $this->fakeAsaas();
        $this->firma->update(['trial_days' => 14]);
        $this->coupon(['code' => 'TESTE20', 'discount_pct' => 20]);
        $admin = $this->admin();
        $trial = app(TrialService::class)->start($admin->account, $this->firma);

        $this->checkout($admin, $this->firma, 'teste20')->assertOk()->assertJsonPath('order.value', 23.92);
        $this->assertSame('trial', $trial->fresh()->status, 'até pagar, o teste continua');
        $this->paid('sub_1');
        $account = $admin->account->fresh();
        $this->assertSame(['canceled', 'active', 23.92], [$trial->fresh()->status, $account->subscription->status, $account->subscription->effectiveValue()]);
        $this->assertSame(1, CouponRedemption::count());
        // O cupom não conta como teste nem o teste como uso: um novo teste segue bloqueado por já ter assinatura paga.
        $this->assertNotNull(app(TrialService::class)->accountBlocker($account));
    }

    public function test_coupon_stays_through_cancel_and_undo_but_not_on_a_new_plan(): void
    {
        $this->fakeAsaas();
        $coupon = $this->coupon();
        $admin = $this->admin();
        $this->checkout($admin, $this->firmaAnual, 'BEMVINDO10', 'credit_card', $this->card())->assertOk()->assertJsonPath('order.state', 'paid');
        $sub = $admin->account->fresh()->subscription;
        $this->assertSame(269.1, $sub->effectiveValue());

        // Cancelar e desfazer: a mesma assinatura, com o desconto. Recusada a reativação no Asaas (cartão), a nova assinatura
        // entra com o mesmo valor, com o cupom.
        $posted = [];
        $this->asaas['handler'] = function (HttpRequest $r) use (&$posted) {
            $path = (string) parse_url($r->url(), PHP_URL_PATH);

            return match (true) {
                str_contains($path, '/subscriptions/sub_1/payments') => Http::response(['data' => []]),
                $r->method() === 'PUT' && str_ends_with($path, '/subscriptions/sub_1') => ($r->data()['status'] ?? null) === 'ACTIVE'
                    ? Http::response(['errors' => [['description' => 'Para alterar o vencimento, habilite a tokenização.']]], 400)
                    : Http::response(['id' => 'sub_1', 'status' => 'INACTIVE']),
                $r->method() === 'GET' && str_ends_with($path, '/subscriptions/sub_1') => Http::response(['id' => 'sub_1', 'status' => 'INACTIVE', 'deleted' => false]),
                $r->method() === 'POST' && str_ends_with($path, '/subscriptions') => (function () use ($r, &$posted) {
                    $posted[] = $r->data();

                    return Http::response(['id' => 'sub_9']);
                })(),
                $r->method() === 'DELETE' => Http::response(['deleted' => true]),
                default => Http::response(['errors' => [['description' => 'inesperado']]], 500),
            };
        };
        app(PlanCancellation::class)->cancel($admin->account->fresh(), $admin);
        [$resumed, $viaLink] = app(PlanCancellation::class)->resume($admin->account->fresh(), $admin);
        $this->assertTrue($viaLink);
        $this->assertSame([269.1, 'YEARLY', 'UNDEFINED'], [$posted[0]['value'], $posted[0]['cycle'], $posted[0]['billingType']]);
        $this->assertSame([$sub->id, $coupon->id, 'sub_9', 269.1], [$resumed->id, $resumed->coupon_id, $resumed->asaas_subscription_id, $resumed->effectiveValue()]);

        // Trocar de plano é uma contratação nova: sem o cupom (que já foi usado pela conta).
        $this->asaas['handler'] = null;
        $this->checkout($admin, $this->seloAnual, null)->assertOk()->assertJsonPath('order.coupon', null)->assertJsonPath('order.value', 699);
        $this->checkout($admin, $this->seloAnual, 'BEMVINDO10')->assertStatus(422)->assertJsonPath('errors.coupon.0', 'Sua conta já usou este cupom.');
        $this->assertSame(1, CouponRedemption::count());
    }

    // ---------------------------------------------------------------- assistente de IA

    public function test_assistant_offers_only_the_coupons_released_to_it(): void
    {
        $this->coupon(['code' => 'ANUAL15', 'discount_pct' => 15, 'assistant' => true, 'cycles' => ['yearly'], 'plan_ids' => [$this->firma->id], 'description' => 'Só para quem achar o preço alto.', 'ends_at' => Carbon::parse('2027-01-01 02:59:59')]);
        $this->coupon(['code' => 'INTERNO', 'assistant' => false]);
        $this->coupon(['code' => 'VENCIDO', 'assistant' => true, 'ends_at' => now()->subDay()]);
        $full = $this->coupon(['code' => 'CHEIO', 'assistant' => true, 'max_redemptions' => 1]);
        CouponRedemption::create(['coupon_id' => $full->id, 'account_id' => Account::factory()->create()->id, 'discount' => 1, 'value' => 1, 'redeemed_at' => now()]);

        $tools = new SupportTools(SupportConversation::create(['wa_id' => '5511992345678', 'phone' => '5511992345678']), null, app(WhatsAppChat::class), app(DocsRepository::class), app(PlanCatalog::class), app(EmailCodes::class), app(ProductReference::class));
        [$out] = $tools->run('ver_planos', []);
        $plans = collect(json_decode($out, true));
        $firma = $plans->firstWhere('plano', 'Team');
        $this->assertSame(['codigo' => 'ANUAL15', 'desconto' => '15%', 'preco_com_cupom' => 'R$ 254,15', 'valido_ate' => '31/12/2026 às 23:59', 'quando_oferecer' => 'Só para quem achar o preço alto.', 'contratar_com_cupom' => rtrim((string) config('app.url'), '/').'/contratar/'.$this->firmaAnual->id.'?cupom=ANUAL15'],
            array_diff_key($firma['anual']['cupons_liberados'][0], ['regras' => 1]));
        $this->assertCount(1, $firma['anual']['cupons_liberados']);
        $this->assertArrayNotHasKey('cupons_liberados', $firma['mensal'], 'o cupom vale só no anual');
        $this->assertArrayNotHasKey('cupons_liberados', $plans->firstWhere('plano', 'Business')['anual']);
        $this->assertStringNotContainsString('INTERNO', $out);
        $this->assertStringNotContainsString('VENCIDO', $out);
        $this->assertStringNotContainsString('CHEIO', $out);

        // Sem nenhum liberado, a lista de planos sai como antes (sem a chave).
        Coupon::query()->update(['assistant' => false]);
        $this->assertStringNotContainsString('cupons_liberados', $tools->run('ver_planos', [])[0]);
    }
}
