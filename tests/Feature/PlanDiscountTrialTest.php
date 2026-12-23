<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\User;
use App\Services\Billing\BillingService;
use App\Services\Billing\PlanCatalog;
use App\Services\Billing\TrialService;
use App\Support\Dates;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\TestPlans;
use Tests\TestCase;

/**
 * Desconto e teste grátis dos planos (Superadmin › Planos): o desconto em % vale no site, no app e na cobrança do Asaas;
 * o teste grátis (dias, 0 = sem teste) é sem cartão, um por conta, e no fim devolve a conta ao plano gratuito ou, sem
 * nenhum, pausa os envios até assinar.
 */
class PlanDiscountTrialTest extends TestCase
{
    use TestPlans;

    protected Plan $free;

    protected Plan $firma;

    protected Plan $firmaAnual;

    protected function setUp(): void
    {
        parent::setUp();
        $this->testPlans();
        config(['services.asaas.key' => null, 'services.asaas.environment' => 'sandbox', 'services.asaas.webhook_token' => 'tok-123', 'services.asaas.overdue_days' => 0]);
        $this->free = Plan::where('name', 'Starter')->firstOrFail();
        $this->firma = Plan::where('name', 'Team')->firstOrFail();
        $this->firmaAnual = Plan::where('name', 'Team Anual')->firstOrFail();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    protected function admin(array $account = []): User
    {
        return User::factory()->create(['account_id' => Account::factory()->create(['plan_id' => $this->free->id] + $account)->id, 'phone_verified_at' => now()]);
    }

    public function test_superadmin_sets_discount_and_trial_days_on_a_plan(): void
    {
        $sa = User::factory()->superadmin()->create();
        $fields = ['name' => 'Team', 'price' => 29.90, 'cycle' => 'monthly', 'active' => true];

        $this->actingAs($sa)->put(route('superadmin.plans.update', $this->firma), $fields + ['discount_pct' => 20, 'trial_days' => 14])->assertSessionHasNoErrors();
        $this->firma->refresh();
        $this->assertSame([20, 14], [$this->firma->discount_pct, $this->firma->trial_days]);
        $this->assertSame([5.98, 23.92], [$this->firma->discountAmount(), $this->firma->effectivePrice()], 'desconto em centavos sobre o preço de tabela');
        $this->get(route('superadmin.plans.index'))->assertInertia(fn (Assert $p) => $p->where('plans', fn ($plans) => collect($plans)->firstWhere('id', $this->firma->id)['effective'] === 23.92));

        // "Tirar de venda" não manda os campos novos e não os apaga.
        $this->put(route('superadmin.plans.update', $this->firma), ['active' => false] + $fields)->assertSessionHasNoErrors();
        $this->assertSame([20, 14, false], [$this->firma->fresh()->discount_pct, $this->firma->fresh()->trial_days, $this->firma->fresh()->active]);

        $this->put(route('superadmin.plans.update', $this->firma), $fields + ['discount_pct' => 100, 'trial_days' => 366])->assertSessionHasErrors(['discount_pct', 'trial_days']);
        // No plano gratuito não há desconto; os dias são a duração dele (o plano de entrada do cadastro).
        $this->put(route('superadmin.plans.update', $this->free), ['name' => 'Starter', 'price' => 0, 'cycle' => 'monthly', 'active' => true, 'discount_pct' => 10, 'trial_days' => 7])
            ->assertSessionHasErrors(['discount_pct' => 'Plano gratuito não tem desconto.']);
        $this->assertSame([0, 0], [$this->free->fresh()->discount_pct, $this->free->fresh()->trial_days]);
    }

    public function test_catalog_shows_and_checkout_charges_the_discounted_price(): void
    {
        $this->firmaAnual->update(['discount_pct' => 20]);
        $this->firma->update(['trial_days' => 14]);
        $offer = collect(app(PlanCatalog::class)->offers())->firstWhere('name', 'Team');
        $this->assertSame(['price' => 239.2, 'list_price' => 299.0, 'discount_pct' => 20, 'per_month' => 19.93, 'trial_days' => 0, 'cta' => 'Assinar agora'], Arr::only($offer['yearly'], ['price', 'list_price', 'discount_pct', 'per_month', 'trial_days', 'cta']));
        $this->assertSame(33, $offer['yearly']['savings_pct'], 'a economia do anual sai dos preços com desconto');
        $this->assertSame(['price' => 29.9, 'list_price' => 29.9, 'discount_pct' => 0, 'trial_days' => 14, 'cta' => 'Testar grátis por 14 dias'], Arr::only($offer['monthly'], ['price', 'list_price', 'discount_pct', 'trial_days', 'cta']));
        $this->assertSame(14, $offer['trial_days']);

        // Contratação: o Asaas recebe o valor com desconto (em todas as renovações); a assinatura guarda o de tabela e o desconto.
        config(['services.asaas.key' => '$aact_TESTE']);
        Http::preventStrayRequests();
        Http::fake([
            '*/customers' => Http::response(['id' => 'cus_1']),
            '*/subscriptions/sub_1/payments' => Http::response(['data' => [[
                'id' => 'pay_1', 'status' => 'PENDING', 'value' => 239.2, 'dueDate' => Dates::today(), 'invoiceUrl' => 'https://www.asaas.com/i/pay_1',
                'subscription' => 'sub_1', 'customer' => 'cus_1', 'billingType' => 'PIX', 'description' => 'Plano Team Anual (20% de desconto)',
            ]]]),
            '*/subscriptions/sub_1' => Http::response(['deleted' => true]),
            '*/subscriptions' => Http::response(['id' => 'sub_1']),
            '*/payments/pay_1/pixQrCode' => Http::response(['encodedImage' => 'iVBORw0KGgo=', 'payload' => '00020126PIXCOPIAECOLA', 'expirationDate' => '2026-11-11 23:59:59']),
        ]);
        $admin = $this->admin(['document' => '529.982.247-25']);
        $this->actingAs($admin)->get(route('settings.plan.payment', ['plano' => $this->firmaAnual->id]))
            ->assertInertia(fn (Assert $p) => $p->component('Settings/Checkout')->where('offer.yearly.price', 239.2)->where('offer.yearly.list_price', 299)->where('trial', null));
        $this->postJson(route('settings.plan.checkout'), ['plan_id' => $this->firmaAnual->id, 'method' => 'pix'])->assertOk()
            ->assertJsonPath('order.value', 239.2)->assertJsonPath('order.list_value', 299)->assertJsonPath('order.discount', 59.8);
        Http::assertSent(fn (HttpRequest $r) => $r->method() === 'POST' && str_ends_with($r->url(), '/subscriptions') && (float) $r['value'] === 239.2 && $r['description'] === 'Plano Team Anual (20% de desconto)' && $r['cycle'] === 'YEARLY');
        $pending = $admin->account->fresh()->pendingSubscription;
        $this->assertSame([299.0, 59.8, 239.2], [(float) $pending->value, (float) $pending->discount, $pending->effectiveValue()]);
        $this->actingAs($admin->fresh())->get(route('settings.plan'))->assertInertia(fn (Assert $p) => $p->where('pending.value', 239.2));

        // Desconto mudou com o pedido em aberto: o Pix antigo (valor velho) não é reaproveitado.
        $this->firmaAnual->update(['discount_pct' => 30]);
        $this->postJson(route('settings.plan.checkout'), ['plan_id' => $this->firmaAnual->id, 'method' => 'pix'])->assertOk()->assertJsonPath('order.value', 209.3);
        $this->assertSame('canceled', $pending->fresh()->status);
    }

    public function test_site_data_brings_the_discount_and_the_trial(): void
    {
        $this->firmaAnual->update(['discount_pct' => 20]);
        $this->firma->update(['trial_days' => 14]);
        // O site (fora do app) desenha os cartões com estes dados de /api/public/site.
        $offer = collect($this->getJson('/api/public/site')->assertOk()->json('plans.offers'))->firstWhere('name', $this->firma->name);
        $this->assertSame([20, 299.0], [$offer['yearly']['discount_pct'], (float) $offer['yearly']['list_price']], 'o desconto e o preço de tabela');
        $this->assertSame([14, 0], [$offer['monthly']['trial_days'], (int) $offer['yearly']['trial_days']], 'o teste só no mensal');
    }

    public function test_trial_starts_once_without_card_and_switches_the_plan(): void
    {
        Carbon::setTestNow('2026-11-13 15:00:00');
        $this->firma->update(['trial_days' => 14]);
        $admin = $this->admin();
        $account = $admin->account;
        $selo = Plan::where('name', 'Business')->firstOrFail();

        $this->actingAs($admin)->get(route('settings.plan'))->assertInertia(fn (Assert $p) => $p->where('trialAvailable', true)->where('trial', null)->where('trialEnded', null));
        $this->post(route('settings.plan.trial'), ['plan_id' => $selo->id])->assertRedirect(route('settings.plan'))->assertSessionHas('error', 'Este plano não oferece teste grátis.');
        $this->post(route('settings.plan.trial'), ['plan_id' => $this->firma->id])->assertRedirect(route('settings.plan'))->assertSessionHas('success', 'Teste grátis do plano Team ativado até 26/11/2026. Aproveite!');

        $account->refresh();
        $sub = $account->subscription;
        $this->assertSame(['trial', $this->firma->id, $this->free->id, '2026-11-26', 0.0, 14], [$sub->status, $sub->plan_id, $sub->previous_plan_id, $sub->trial_ends_at->toDateString(), $sub->effectiveValue(), $sub->trialDaysLeft()]);
        $this->assertSame($this->firma->id, $account->plan_id);
        $this->assertSame(40, $account->limit('max_envelopes_month'), 'no teste valem os limites do plano');
        $this->get(route('settings.plan'))->assertInertia(fn (Assert $p) => $p->where('trial.plan', 'Team')->where('trial.until', '2026-11-26')->where('trial.days_left', 14)
            ->where('trial.fallback', 'Starter')->where('trialAvailable', false)->where('subscription.status_label', 'Teste grátis'));

        // Um por conta, mesmo depois de encerrado.
        $this->post(route('settings.plan.trial'), ['plan_id' => $this->firma->id])->assertSessionHas('error', 'Sua conta já usou o teste grátis. Para continuar com um plano pago, é só contratar.');
        $this->assertSame(1, Subscription::where('account_id', $account->id)->count());

        // Quem já assina um plano pago não testa.
        $payer = $this->admin();
        app(BillingService::class)->subscribe($payer->account, $selo);
        $this->actingAs($payer)->post(route('settings.plan.trial'), ['plan_id' => $this->firma->id])->assertSessionHas('error', 'O teste grátis é para quem ainda não assina um plano pago.');
        $this->assertSame($selo->id, $payer->account->fresh()->plan_id);
        // Usuário que não é administrador não chega à tela.
        $sender = User::factory()->role('sender')->create(['account_id' => Account::factory()->create(['plan_id' => $this->free->id])->id, 'phone_verified_at' => now()]);
        $this->actingAs($sender)->post(route('settings.plan.trial'), ['plan_id' => $this->firma->id])->assertForbidden();
    }

    public function test_trial_reminds_before_the_end_and_returns_to_the_free_plan(): void
    {
        Carbon::setTestNow('2026-11-13 15:00:00');
        $this->firma->update(['trial_days' => 14]);
        $admin = $this->admin();
        $trials = app(TrialService::class);
        $sub = $trials->start($admin->account, $this->firma);
        $this->assertSame(['reminded' => 0, 'ended' => 0], $trials->sweep());

        Carbon::setTestNow('2026-11-24 12:00:00'); // faltam 3 dias: 24, 25 e 26
        $this->assertSame(['reminded' => 1, 'ended' => 0], $trials->sweep());
        $this->assertSame(['reminded' => 0, 'ended' => 0], $trials->sweep(), 'o aviso sai uma vez por teste');
        $this->assertNotNull($sub->fresh()->trial_reminded_at);

        Carbon::setTestNow('2026-11-27 02:00:00'); // 23h do dia 26 em Brasília: ainda é o último dia
        $this->assertSame(['reminded' => 0, 'ended' => 0], $trials->sweep());
        Carbon::setTestNow('2026-11-27 12:00:00');
        $this->assertSame(['reminded' => 0, 'ended' => 1], $trials->sweep());

        $account = $admin->account->fresh();
        $this->assertSame([$this->free->id, 'canceled'], [$account->plan_id, $sub->fresh()->status]);
        $this->assertFalse($account->trialEnded(), 'com plano gratuito, a conta só volta para ele');
        $this->assertNull($account->subscription);
        $this->assertSame(5, $account->limit('max_envelopes_month'));
        $this->actingAs($admin->fresh())->get(route('settings.plan'))->assertInertia(fn (Assert $p) => $p->where('trial', null)->where('trialEnded', null)->where('trialAvailable', false));
    }

    public function test_trial_without_a_free_plan_suspends_the_account_until_it_subscribes(): void
    {
        Carbon::setTestNow('2026-11-13 15:00:00');
        $this->firma->update(['trial_days' => 7]);
        // Sem plano gratuito (como depois de tirar o gratuito do catálogo) e conta sem plano.
        Plan::where('price', '<=', 0)->update(['active' => false]);
        $admin = User::factory()->create(['phone_verified_at' => now()]);
        $trials = app(TrialService::class);
        $sub = $trials->start($admin->account, $this->firma);
        $this->assertNull($sub->previous_plan_id);

        Carbon::setTestNow('2026-11-20 12:00:00'); // dia seguinte ao último (13 a 19)
        $this->assertSame(1, $trials->sweep()['ended']);
        $account = $admin->account->fresh();
        $this->assertSame($this->firma->id, $account->plan_id, 'sem plano gratuito, continua no plano do teste');
        $this->assertTrue($account->trialEnded());
        $this->assertSame([0, 0, 0, 3], [$account->limit('max_envelopes_month'), $account->limit('max_whatsapp_month'), $account->limit('max_sms_month'), $account->limit('max_users')]);
        $this->actingAs($admin->fresh())->get(route('settings.plan'))->assertInertia(fn (Assert $p) => $p->where('trialEnded.plan', 'Team')->where('trial', null)->where('trialAvailable', false));

        // Sem plano gratuito para voltar: suspensa até contratar (o administrador só chega a Plano e cobrança).
        $this->assertSame(['suspended', true, 'trial'], [$account->status, $account->awaitingPlan(), $account->setting('awaiting_plan.reason')]);
        $this->get(route('envelopes.index'))->assertRedirect(route('settings.plan'));

        // Assinar (aqui pelo Superadmin) reativa a conta e libera os envios na hora.
        app(BillingService::class)->subscribe($account, $this->firma);
        $account = $account->fresh();
        $this->assertSame(['active', false], [$account->status, $account->trialEnded()]);
        $this->assertSame(40, $account->limit('max_envelopes_month'));
    }

    public function test_paying_during_the_trial_turns_it_into_the_subscription(): void
    {
        Carbon::setTestNow('2026-11-13 15:00:00');
        $this->firma->update(['trial_days' => 14, 'discount_pct' => 10]);
        $admin = $this->admin(['document' => '529.982.247-25']);
        $trial = app(TrialService::class)->start($admin->account, $this->firma);

        config(['services.asaas.key' => '$aact_TESTE']);
        Http::preventStrayRequests();
        Http::fake([
            '*/customers' => Http::response(['id' => 'cus_1']),
            '*/subscriptions/sub_1/payments' => Http::response(['data' => [[
                'id' => 'pay_1', 'status' => 'PENDING', 'value' => 26.91, 'dueDate' => Dates::today(), 'subscription' => 'sub_1', 'customer' => 'cus_1', 'billingType' => 'PIX',
            ]]]),
            '*/subscriptions' => Http::response(['id' => 'sub_1']),
            '*/payments/pay_1/pixQrCode' => Http::response(['encodedImage' => 'iVBORw0KGgo=', 'payload' => '00020126PIXCOPIAECOLA', 'expirationDate' => '2026-11-13 23:59:59']),
        ]);
        // O mesmo plano do teste pode ser contratado (é o que encerra o teste).
        $this->actingAs($admin)->get(route('settings.plan.payment', ['plano' => $this->firma->id]))
            ->assertInertia(fn (Assert $p) => $p->component('Settings/Checkout')->where('trial.plan', 'Team')->where('trial.until', '2026-11-26'));
        $this->postJson(route('settings.plan.checkout'), ['plan_id' => $this->firma->id, 'method' => 'pix'])->assertOk()->assertJsonPath('order.value', 26.91);
        $this->assertSame('trial', $trial->fresh()->status, 'até pagar, o teste continua');

        $this->postJson(route('webhooks.asaas'), ['event' => 'PAYMENT_RECEIVED', 'payment' => ['id' => 'pay_1', 'status' => 'RECEIVED', 'value' => 26.91, 'subscription' => 'sub_1', 'customer' => 'cus_1', 'paymentDate' => Dates::today()]], ['asaas-access-token' => 'tok-123'])->assertOk();
        $account = $admin->account->fresh();
        $this->assertSame(['canceled', 'active', $this->firma->id], [$trial->fresh()->status, $account->subscription->status, $account->plan_id]);
        $this->assertSame(26.91, $account->subscription->effectiveValue());
        $this->assertSame(['reminded' => 0, 'ended' => 0], app(TrialService::class)->sweep());
    }
}
