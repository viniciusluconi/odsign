<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Models\Payment;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\User;
use App\Services\Billing\BillingService;
use App\Services\FeatureManager;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class SuperadminTest extends TestCase
{
    protected User $sa;

    protected function setUp(): void
    {
        parent::setUp();
        $this->sa = User::factory()->superadmin()->create();
        $this->actingAs($this->sa);
    }

    public function test_accounts_crud_with_trash(): void
    {
        $plan = Plan::factory()->create();
        $this->post(route('superadmin.accounts.store'), ['name' => 'Cliente SA', 'email' => 'c@sa.test', 'plan_id' => $plan->id, 'admin_name' => 'Dono', 'admin_email' => 'dono@sa.test', 'admin_password' => '123456'])->assertSessionHas('success');
        $acc = Account::where('name', 'Cliente SA')->first();
        $this->assertSame('admin', User::where('email', 'dono@sa.test')->value('role'));

        $this->put(route('superadmin.accounts.update', $acc), ['name' => 'Cliente SA 2', 'plan_id' => $plan->id, 'custom_limits' => ['max_users' => 3]])->assertSessionHas('success');
        $this->assertSame(3, $acc->fresh()->limit('max_users'));

        $this->post(route('superadmin.accounts.status', $acc));
        $this->assertSame('suspended', $acc->fresh()->status);

        $this->delete(route('superadmin.accounts.destroy', $acc))->assertSessionHas('undo');
        $this->assertSoftDeleted($acc);
        $this->post(route('superadmin.accounts.restore', $acc->id));
        $this->assertNotSoftDeleted($acc);

        $this->get(route('superadmin.accounts.show', $acc))->assertOk();
    }

    public function test_users_crud_bulk_and_impersonation(): void
    {
        $acc = Account::factory()->create();
        $this->post(route('superadmin.users.store'), ['name' => 'Novo', 'email' => 'novo@sa.test', 'account_id' => $acc->id, 'role' => 'sender', 'password' => '123456'])->assertSessionHas('success');
        $u = User::where('email', 'novo@sa.test')->first();

        $this->post(route('superadmin.users.bulk'), ['action' => 'block', 'ids' => [$u->id]]);
        $this->assertSame('blocked', $u->fresh()->status);
        $this->post(route('superadmin.users.bulk'), ['action' => 'unblock', 'ids' => [$u->id]]);

        $this->delete(route('superadmin.users.destroy', $u));
        $this->assertSoftDeleted($u);
        $this->post(route('superadmin.users.restore', $u->id));

        $this->post(route('superadmin.impersonate', $u))->assertRedirect(route('home'));
        $this->assertAuthenticatedAs($u->fresh());
        $this->get(route('home'))->assertInertia(fn ($p) => $p->where('auth.impersonating.by', $this->sa->name));
        $this->get(route('superadmin.dashboard'))->assertForbidden();
        $this->post(route('impersonate.stop'))->assertRedirect(route('superadmin.dashboard'));
        $this->assertAuthenticatedAs($this->sa);
    }

    public function test_cannot_remove_own_superadmin(): void
    {
        $this->put(route('superadmin.users.update', $this->sa), ['name' => 'X', 'email' => $this->sa->email, 'account_id' => $this->sa->account_id, 'role' => 'admin', 'status' => 'active', 'is_superadmin' => false])->assertSessionHas('error');
        $this->assertTrue($this->sa->fresh()->is_superadmin);
    }

    public function test_plans_crud_with_features_and_trash(): void
    {
        $this->post(route('superadmin.plans.store'), ['name' => 'Pro', 'price' => 99.9, 'cycle' => 'monthly', 'max_users' => 10, 'active' => true, 'features' => ['webhooks' => false]])->assertSessionHas('success');
        $plan = Plan::where('name', 'Pro')->first();
        $this->assertDatabaseHas('feature_overrides', ['scope' => 'plan', 'scope_id' => $plan->id, 'feature_key' => 'webhooks', 'enabled' => false]);

        $user = User::factory()->create();
        $user->account->update(['plan_id' => $plan->id]);
        app(FeatureManager::class)->flush();
        $this->assertFalse(feature('webhooks', $user->fresh()));

        $this->delete(route('superadmin.plans.destroy', $plan));
        $this->assertSoftDeleted($plan);
        $this->post(route('superadmin.plans.restore', $plan->id));
        $this->assertNotSoftDeleted($plan);
    }

    public function test_billing_local_and_asaas_webhook_with_auto_suspension(): void
    {
        $acc = Account::factory()->create();
        $plan = Plan::factory()->create(['price' => 50]);
        $this->post(route('superadmin.billing.subscribe'), ['account_id' => $acc->id, 'plan_id' => $plan->id, 'discount' => 10, 'courtesy' => false, 'billing_type' => 'PIX', 'next_due_date' => now()->addDay()->toDateString()])->assertSessionHas('success');
        $sub = Subscription::where('account_id', $acc->id)->first();
        $this->assertSame(40.0, $sub->effectiveValue());

        $this->post(route('superadmin.billing.one-off'), ['account_id' => $acc->id, 'value' => 25, 'due_date' => now()->toDateString(), 'description' => 'Avulsa', 'billing_type' => 'BOLETO']);
        $p = Payment::where('account_id', $acc->id)->first();
        $this->post(route('superadmin.billing.paid', $p));
        $this->assertSame('received', $p->fresh()->status);

        // Webhook do Asaas: exige token
        config(['services.asaas.webhook_token' => 'tok-123']);
        $p2 = Payment::create(['account_id' => $acc->id, 'value' => 40, 'due_date' => now()->subDays(10), 'status' => 'pending', 'asaas_payment_id' => 'pay_abc']);
        $this->postJson(route('webhooks.asaas'), ['event' => 'PAYMENT_OVERDUE', 'payment' => ['id' => 'pay_abc', 'value' => 40, 'dueDate' => now()->subDays(10)->toDateString()]])->assertUnauthorized();
        $this->postJson(route('webhooks.asaas'), ['event' => 'PAYMENT_OVERDUE', 'payment' => ['id' => 'pay_abc', 'value' => 40, 'dueDate' => now()->subDays(10)->toDateString()]], ['asaas-access-token' => 'tok-123'])->assertOk();
        $this->assertSame('overdue', $p2->fresh()->status);

        // Suspensão automática após N dias (0 desliga)
        config(['services.asaas.overdue_days' => 0]);
        $this->artisan('billing:suspend-overdue');
        $this->assertSame('active', $acc->fresh()->status);
        config(['services.asaas.overdue_days' => 5]);
        $this->artisan('billing:suspend-overdue');
        $this->assertSame('suspended', $acc->fresh()->status);

        // Pagamento confirmado reativa
        $this->postJson(route('webhooks.asaas'), ['event' => 'PAYMENT_RECEIVED', 'payment' => ['id' => 'pay_abc', 'value' => 40, 'paymentDate' => now()->toDateString()]], ['asaas-access-token' => 'tok-123'])->assertOk();
        $this->assertSame('active', $acc->fresh()->status);
    }

    public function test_asaas_client_calls_sandbox_api(): void
    {
        Http::fake([
            'api-sandbox.asaas.com/v3/customers' => Http::response(['id' => 'cus_1'], 200),
            'api-sandbox.asaas.com/v3/subscriptions' => Http::response(['id' => 'sub_1'], 200),
        ]);
        config(['services.asaas.key' => 'k', 'services.asaas.environment' => 'sandbox']);
        $acc = Account::factory()->create(['document' => '123.456.789-09']);
        $plan = Plan::factory()->create(['price' => 30]);
        $sub = (new BillingService)->subscribe($acc, $plan, ['billing_type' => 'PIX', 'next_due_date' => now()->addDay()->toDateString()]);
        $this->assertSame('sub_1', $sub->asaas_subscription_id);
        $this->assertSame('cus_1', $acc->fresh()->asaas_customer_id);
        Http::assertSent(fn ($r) => $r->hasHeader('access_token', 'k') && str_contains($r->url(), '/customers') && $r['cpfCnpj'] === '12345678909');
    }

    public function test_system_page_and_predefined_actions(): void
    {
        $this->get(route('superadmin.system.index'))->assertOk();
        $this->post(route('superadmin.system.action', 'clear-cache'))->assertSessionHas('success');
        $this->post(route('superadmin.system.action', 'rm-rf'))->assertNotFound();
    }
}
