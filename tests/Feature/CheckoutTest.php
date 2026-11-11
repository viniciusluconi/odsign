<?php

namespace Tests\Feature;

use App\Http\Controllers\CheckoutController;
use App\Models\Account;
use App\Models\Payment;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\User;
use App\Services\Billing\BillingService;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/** Contratação online: site → /contratar → cadastro ou Plano e cobrança → Asaas; o plano só muda ao pagar. */
class CheckoutTest extends TestCase
{
    protected Plan $free;

    protected Plan $firmaAnual;

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.asaas.key' => null, 'services.asaas.environment' => 'sandbox', 'services.asaas.webhook_token' => 'tok-123', 'services.asaas.overdue_days' => 0]);
        $this->free = Plan::where('name', 'Rubrica')->firstOrFail();
        $this->firmaAnual = Plan::where('name', 'Firma Anual')->firstOrFail();
    }

    protected function admin(array $account = []): User
    {
        return User::factory()->create(['account_id' => Account::factory()->create(['plan_id' => $this->free->id] + $account)->id, 'phone_verified_at' => now()]);
    }

    protected function fakeAsaas(): void
    {
        config(['services.asaas.key' => '$aact_TESTE']);
        Http::fake([
            '*/customers' => Http::response(['id' => 'cus_1']),
            '*/subscriptions/sub_1/payments' => Http::response(['data' => [[
                'id' => 'pay_1', 'status' => 'PENDING', 'value' => 299, 'dueDate' => now()->toDateString(), 'invoiceUrl' => 'https://www.asaas.com/i/pay_1',
                'subscription' => 'sub_1', 'customer' => 'cus_1', 'billingType' => 'UNDEFINED', 'description' => 'Plano Firma Anual',
            ]]]),
            '*/subscriptions/sub_1' => Http::response(['deleted' => true]),
            '*/subscriptions' => Http::response(['id' => 'sub_1']),
        ]);
    }

    public function test_entry_point_sends_guests_to_signup_and_admins_to_plan_page(): void
    {
        $this->get('/contratar/'.$this->firmaAnual->id)->assertRedirect(route('signup', ['plano' => $this->firmaAnual->id]));
        $this->assertSame($this->firmaAnual->id, session(CheckoutController::SESSION));
        $this->get(route('signup'))->assertInertia(fn (Assert $p) => $p->component('Auth/Signup')->where('chosenPlan.name', 'Firma Anual')->where('chosenPlan.cycle', 'yearly'));

        $admin = $this->admin();
        $this->actingAs($admin)->get('/contratar/'.$this->firmaAnual->id)->assertRedirect(route('settings.plan', ['plano' => $this->firmaAnual->id]));

        $sender = User::factory()->create(['account_id' => $admin->account_id, 'role' => 'sender', 'phone_verified_at' => now()]);
        $this->actingAs($sender)->get('/contratar/'.$this->firmaAnual->id)->assertRedirect(route('home'));

        Plan::whereKey($this->firmaAnual->id)->update(['is_public' => false]);
        $this->actingAs($admin)->get('/contratar/'.$this->firmaAnual->id)->assertRedirect(route('settings.plan'));
    }

    public function test_plan_page_shows_catalog_usage_and_preselected_plan(): void
    {
        $this->actingAs($this->admin())->get(route('settings.plan', ['plano' => $this->firmaAnual->id]))
            ->assertInertia(fn (Assert $p) => $p->component('Settings/Plan')
                ->where('plan.name', 'Rubrica')
                ->where('selected.plan_id', $this->firmaAnual->id)
                ->where('selected.cycle', 'yearly')
                ->where('catalog.max_savings_pct', 16)
                ->has('catalog.offers', 4)
                ->where('checkoutAvailable', false)
                ->has('usage.envelopes'));
    }

    public function test_checkout_creates_pending_order_and_activates_plan_only_after_payment(): void
    {
        $this->fakeAsaas();
        $admin = $this->admin();
        $account = $admin->account;

        // Sem CPF/CNPJ na conta: é pedido na hora (e validado).
        $this->actingAs($admin)->post(route('settings.plan.checkout'), ['plan_id' => $this->firmaAnual->id])->assertSessionHasErrors('document');
        $this->actingAs($admin)->post(route('settings.plan.checkout'), ['plan_id' => $this->firmaAnual->id, 'document' => '111.111.111-11'])->assertSessionHasErrors('document');

        $this->actingAs($admin)->post(route('settings.plan.checkout'), ['plan_id' => $this->firmaAnual->id, 'document' => '529.982.247-25'])
            ->assertRedirect('https://www.asaas.com/i/pay_1');

        $account->refresh();
        $this->assertSame('529.982.247-25', $account->document);
        $this->assertSame($this->free->id, $account->plan_id, 'o plano só muda depois do pagamento');
        $pending = $account->pendingSubscription;
        $this->assertSame(['pending', $this->firmaAnual->id, 'sub_1'], [$pending->status, $pending->plan_id, $pending->asaas_subscription_id]);
        $this->assertNull($account->subscription, 'pedido pendente não é a assinatura em vigor');
        $this->assertSame('pending', Payment::where('asaas_payment_id', 'pay_1')->value('status'));
        Http::assertSent(fn (HttpRequest $r) => str_ends_with($r->url(), '/subscriptions') && $r['cycle'] === 'YEARLY' && $r['billingType'] === 'UNDEFINED' && (float) $r['value'] === 299.0);

        // Pagamento confirmado pelo webhook: o pedido vira a assinatura e a conta muda de plano.
        $this->postJson(route('webhooks.asaas'), ['event' => 'PAYMENT_RECEIVED', 'payment' => ['id' => 'pay_1', 'status' => 'RECEIVED', 'value' => 299, 'subscription' => 'sub_1', 'customer' => 'cus_1', 'paymentDate' => now()->toDateString()]], ['asaas-access-token' => 'tok-123'])->assertOk();

        $account->refresh();
        $this->assertSame($this->firmaAnual->id, $account->plan_id);
        $this->assertSame('active', $account->subscription->status);
        $this->assertNull($account->pendingSubscription);
    }

    public function test_pending_order_can_be_replaced_or_canceled_and_never_suspends_the_account(): void
    {
        $this->fakeAsaas();
        $admin = $this->admin(['document' => '529.982.247-25']);
        $this->actingAs($admin)->post(route('settings.plan.checkout'), ['plan_id' => $this->firmaAnual->id]);
        $pending = $admin->account->pendingSubscription;

        // Cobrança do pedido vencida há dias não suspende: o plano nem mudou.
        Payment::where('subscription_id', $pending->id)->update(['status' => 'overdue', 'due_date' => now()->subDays(20)->toDateString()]);
        $this->assertSame(0, app(BillingService::class)->suspendOverdue(5));
        $this->assertSame('active', $admin->account->fresh()->status);

        $this->actingAs($admin)->post(route('settings.plan.cancel'))->assertRedirect(route('settings.plan'));
        $this->assertSame('canceled', $pending->fresh()->status);
        $this->assertSame('canceled', Payment::where('subscription_id', $pending->id)->value('status'));
        $this->assertSame($this->free->id, $admin->account->fresh()->plan_id);
        Http::assertSent(fn (HttpRequest $r) => $r->method() === 'DELETE' && str_ends_with($r->url(), '/subscriptions/sub_1'));
    }

    public function test_checkout_is_refused_without_payment_gateway_or_for_non_purchasable_plans(): void
    {
        $admin = $this->admin(['document' => '529.982.247-25']);
        $this->actingAs($admin)->post(route('settings.plan.checkout'), ['plan_id' => $this->firmaAnual->id])->assertSessionHas('error', fn ($m) => str_contains($m, 'indisponível'));
        $this->assertSame(0, Subscription::count());

        $this->fakeAsaas();
        $this->firmaAnual->update(['purchasable' => false]);
        $this->actingAs($admin)->post(route('settings.plan.checkout'), ['plan_id' => $this->firmaAnual->id])->assertSessionHas('error', fn ($m) => str_contains($m, 'não está disponível'));
        $this->actingAs($admin)->post(route('settings.plan.checkout'), ['plan_id' => $this->free->id])->assertSessionHas('error');
        $this->assertSame(0, Subscription::count());
    }

    public function test_superadmin_edits_site_fields_and_quick_toggle_keeps_them(): void
    {
        $this->actingAs(User::factory()->superadmin()->create());
        $firma = Plan::where('name', 'Firma')->first();
        $base = ['name' => 'Firma Anual', 'price' => 279, 'cycle' => 'yearly', 'active' => true];

        $this->put(route('superadmin.plans.update', $this->firmaAnual), $base + ['is_public' => true, 'purchasable' => true, 'sort_order' => 5, 'badge' => 'Melhor custo-benefício', 'description' => 'Para quem quer economizar.', 'benefits' => ['Suporte por e-mail', ' '], 'cta_label' => 'Quero este', 'monthly_plan_id' => $firma->id])->assertSessionHasNoErrors();
        $plan = $this->firmaAnual->fresh();
        $this->assertSame(['Melhor custo-benefício', ['Suporte por e-mail'], 'Quero este', $firma->id], [$plan->badge, $plan->benefits, $plan->cta_label, $plan->monthly_plan_id]);

        // "Tirar de venda" manda só os campos básicos: os textos do site ficam.
        $this->put(route('superadmin.plans.update', $plan), ['name' => 'Firma Anual', 'price' => 279, 'cycle' => 'yearly', 'active' => false])->assertSessionHasNoErrors();
        $this->assertSame('Melhor custo-benefício', $plan->fresh()->badge);

        // O "mesmo plano no mensal" precisa ser um plano mensal.
        $this->put(route('superadmin.plans.update', $plan), $base + ['monthly_plan_id' => $plan->id])->assertSessionHasErrors('monthly_plan_id');
    }
}
