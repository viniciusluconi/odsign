<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Models\AppRelease;
use App\Models\Payment;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\User;
use App\Services\Billing\BillingService;
use App\Services\Deploy\ReleaseService;
use App\Services\FeatureManager;
use App\Support\Branding;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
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

    public function test_accounts_crud_and_permanent_delete(): void
    {
        $plan = Plan::factory()->create();
        $this->post(route('superadmin.accounts.store'), ['name' => 'Cliente SA', 'email' => 'c@sa.test', 'plan_id' => $plan->id, 'admin_name' => 'Dono', 'admin_email' => 'dono@sa.test', 'admin_password' => '123456'])->assertSessionHas('success');
        $acc = Account::where('name', 'Cliente SA')->first();
        $this->assertSame('admin', User::where('email', 'dono@sa.test')->value('role'));

        $this->put(route('superadmin.accounts.update', $acc), ['name' => 'Cliente SA 2', 'plan_id' => $plan->id, 'custom_limits' => ['max_users' => 3]])->assertSessionHas('success');
        $this->assertSame(3, $acc->fresh()->limit('max_users'));

        $this->post(route('superadmin.accounts.status', $acc), ['status' => 'suspended']);
        $this->assertSame('suspended', $acc->fresh()->status);

        $this->get(route('superadmin.accounts.show', $acc))->assertOk();

        $this->delete(route('superadmin.accounts.destroy', $acc))->assertRedirect(route('superadmin.accounts.index'))->assertSessionMissing('undo');
        $this->assertModelMissing($acc);
        $this->assertNull(User::where('email', 'dono@sa.test')->first(), 'os usuários saem com a conta');
        $this->get(route('superadmin.accounts.show', $acc->id))->assertNotFound();
    }

    public function test_users_crud_bulk_and_impersonation(): void
    {
        $acc = Account::factory()->create();
        $this->post(route('superadmin.users.store'), ['name' => 'Novo', 'email' => 'novo@sa.test', 'account_id' => $acc->id, 'role' => 'sender', 'password' => '123456'])->assertSessionHas('success');
        $u = User::where('email', 'novo@sa.test')->first();

        $this->post(route('superadmin.users.bulk'), ['action' => 'block', 'ids' => [$u->id]]);
        $this->assertSame('blocked', $u->fresh()->status);
        $this->post(route('superadmin.users.bulk'), ['action' => 'unblock', 'ids' => [$u->id]]);

        $this->post(route('superadmin.impersonate', $u))->assertRedirect(route('home'));
        $this->assertAuthenticatedAs($u->fresh());
        $this->get(route('home'))->assertInertia(fn ($p) => $p->where('auth.impersonating.by', $this->sa->name));
        $this->get(route('superadmin.dashboard'))->assertForbidden();
        $this->post(route('impersonate.stop'))->assertRedirect(route('superadmin.system.dashboard'));
        $this->assertAuthenticatedAs($this->sa);

        $this->delete(route('superadmin.users.destroy', $u))->assertSessionMissing('undo');
        $this->assertModelMissing($u);
    }

    public function test_cannot_remove_own_superadmin(): void
    {
        $this->put(route('superadmin.users.update', $this->sa), ['name' => 'X', 'email' => $this->sa->email, 'account_id' => $this->sa->account_id, 'role' => 'admin', 'status' => 'active', 'is_superadmin' => false])->assertSessionHas('error');
        $this->assertTrue($this->sa->fresh()->is_superadmin);
    }

    public function test_plans_crud_with_features_and_permanent_delete(): void
    {
        $this->post(route('superadmin.plans.store'), ['name' => 'Pro', 'price' => 99.9, 'cycle' => 'monthly', 'max_users' => 10, 'active' => true, 'features' => ['webhooks' => false]])->assertSessionHas('success');
        $plan = Plan::where('name', 'Pro')->first();
        $this->assertDatabaseHas('feature_overrides', ['scope' => 'plan', 'scope_id' => $plan->id, 'feature_key' => 'webhooks', 'enabled' => false]);

        $user = User::factory()->create();
        $user->account->update(['plan_id' => $plan->id]);
        app(FeatureManager::class)->flush();
        $this->assertFalse(feature('webhooks', $user->fresh()));

        // Em uso por uma conta: não sai.
        $this->delete(route('superadmin.plans.destroy', $plan))->assertSessionHas('error');
        $this->assertModelExists($plan);
        $user->account->update(['plan_id' => null]);
        $this->delete(route('superadmin.plans.destroy', $plan))->assertSessionHas('success', 'Plano Pro excluído.');
        $this->assertModelMissing($plan);
    }

    public function test_billing_local_and_asaas_webhook_with_auto_suspension(): void
    {
        // Cobrança local: nunca chamar o Asaas real, mesmo que o .env do host tenha ASAAS_API_KEY.
        config(['services.asaas.key' => null]);
        Http::preventStrayRequests();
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

        // Suspensão automática após N dias (0 desliga), com a cobrança conferida no Asaas
        Http::fake(['*/payments/pay_abc' => Http::response(['id' => 'pay_abc', 'status' => 'OVERDUE', 'value' => 40])]);
        config(['services.asaas.key' => 'k', 'services.asaas.environment' => 'sandbox', 'services.asaas.overdue_days' => 0]);
        $this->artisan('billing:suspend-overdue');
        $this->assertSame('active', $acc->fresh()->status);
        config(['services.asaas.overdue_days' => 5]);
        Payment::query()->update(['overdue_warned_at' => now()->subDays(3)]); // o aviso sai antes (AccountPausedTest)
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
        // O sistema fica no Dashboard (antes, a aba Configurações › Sistema).
        $this->get(route('superadmin.system.index'))->assertRedirect(route('superadmin.system.dashboard'));
        $this->get(route('superadmin.system.dashboard'))->assertInertia(fn ($p) => $p->has('system.health')->has('system.details')->missing('system.vps')->missing('system.settings')->has('system.integrations', 16)->missing('system.ai')->has('system.releases')->has('system.actions'));
        $this->post(route('superadmin.system.action', 'clear-cache'))->assertSessionHas('success');
        $this->post(route('superadmin.system.action', 'rm-rf'))->assertNotFound();
    }

    public function test_recent_errors_can_be_cleared(): void
    {
        // Storage temporário para não apagar o log real do ambiente de desenvolvimento.
        $dir = sys_get_temp_dir().'/odsign-storage-'.uniqid();
        mkdir($dir.'/logs', 0777, true);
        $this->app->useStoragePath($dir);
        // A linha de outro ambiente (como a suíte de testes no log de produção) não entra nos erros deste.
        file_put_contents($dir.'/logs/laravel.log', "[2026-01-01 10:00:00] testing.ERROR: Falhou algo\n[2026-01-01 10:00:01] local.ERROR: Erro de outro ambiente\n");

        $this->get(route('superadmin.system.dashboard'))->assertInertia(fn ($p) => $p->has('system.errors', 1)->where('system.errors.0.message', 'Falhou algo'));
        $this->delete(route('superadmin.system.errors.clear'))->assertSessionHas('success');
        $this->assertSame('', file_get_contents($dir.'/logs/laravel.log'));
        $this->get(route('superadmin.system.dashboard'))->assertInertia(fn ($p) => $p->has('system.errors', 0));
        $this->assertDatabaseHas('activity_log', ['action' => 'system_clear-errors']);

        // Com um arquivo por dia (LOG_STACK=daily), os mais novos primeiro, e limpar esvazia todos.
        foreach (['2026-01-02' => 'Ontem', '2026-01-03' => 'Hoje'] as $day => $message) {
            file_put_contents($files[] = "{$dir}/logs/laravel-{$day}.log", "[{$day} 10:00:00] testing.ERROR: {$message}\n");
            touch(end($files), strtotime($day));
        }
        $this->get(route('superadmin.system.dashboard'))->assertInertia(fn ($p) => $p->where('system.errors.0.message', 'Hoje')->where('system.errors.1.message', 'Ontem'));
        $this->delete(route('superadmin.system.errors.clear'));
        $this->assertSame('', implode('', array_map('file_get_contents', $files)));

        array_map('unlink', [...$files, $dir.'/logs/laravel.log']);
        @rmdir($dir.'/logs');
        @rmdir($dir);
    }

    public function test_logo_upload_png_and_svg_applies_everywhere(): void
    {
        Storage::fake(config('filesystems.documents', 'local'));
        $base = ['app_name' => 'Minha Marca', 'mail_from_address' => null, 'mail_from_name' => null];
        $png = UploadedFile::fake()->createWithContent('logo.png', base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg=='));

        $this->post(route('superadmin.system.settings'), $base + ['logo' => $png])->assertSessionHas('success');
        $url = Branding::logoUrl();
        $this->assertNotNull($url);
        $this->get(route('home'))->assertInertia(fn ($p) => $p->where('app.logo_url', $url));
        $this->get($url)->assertOk()->assertHeader('Content-Type', 'image/png');
        $this->assertSame($url, Branding::emailLogoUrl());
        $this->assertStringStartsWith('data:image/png;base64,', Branding::logoDataUri());
        $oldPath = Branding::logoPath();

        $svg = UploadedFile::fake()->createWithContent('logo.svg', '<?xml version="1.0"?><svg xmlns="http://www.w3.org/2000/svg" width="10" height="10"><rect width="10" height="10"/></svg>');
        $this->post(route('superadmin.system.settings'), $base + ['logo' => $svg])->assertSessionHas('success');
        $this->assertSame('image/svg+xml', Branding::logoMime());
        $this->assertNull(Branding::emailLogoUrl());
        Storage::disk(config('filesystems.documents', 'local'))->assertMissing($oldPath);
        $this->get(Branding::logoUrl())->assertOk()->assertHeader('Content-Type', 'image/svg+xml');

        $this->post(route('superadmin.system.settings'), $base + ['remove_logo' => true])->assertSessionHas('success');
        $this->assertNull(Branding::logoUrl());
        $this->get(route('branding.logo'))->assertNotFound();
    }

    public function test_superadmin_can_have_its_own_logo_falling_back_to_app_logo(): void
    {
        Storage::fake(config('filesystems.documents', 'local'));
        $base = ['app_name' => 'Minha Marca'];
        $png = fn () => UploadedFile::fake()->createWithContent('logo.png', base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg=='));
        $svg = UploadedFile::fake()->createWithContent('sa.svg', '<svg xmlns="http://www.w3.org/2000/svg" width="10" height="10"><rect width="10" height="10"/></svg>');

        // só o logotipo do app: o Superadmin usa o mesmo
        $this->post(route('superadmin.system.settings'), $base + ['logo' => $png()])->assertSessionHas('success');
        $app = Branding::logoUrl();
        $this->get(route('superadmin.settings.general'))->assertInertia(fn ($p) => $p->where('app.logo_url', $app)->where('app.superadmin_logo_url', $app)->where('settings.superadmin_logo_url', null));

        // logotipo próprio do Superadmin, sem mexer no do app
        $this->post(route('superadmin.system.settings'), $base + ['superadmin_logo' => $svg])->assertSessionHas('success');
        $sa = Branding::logoUrl('superadmin');
        $this->assertNotNull($sa);
        $this->assertSame($app, Branding::logoUrl());
        $this->assertStringContainsString('/marca/logo-superadmin', $sa);
        $this->get(route('superadmin.settings.general'))->assertInertia(fn ($p) => $p->where('app.logo_url', $app)->where('app.superadmin_logo_url', $sa)->where('settings.superadmin_logo_url', $sa));
        $this->get($sa)->assertOk()->assertHeader('Content-Type', 'image/svg+xml');
        // e-mails e certificado continuam com o do app
        $this->assertSame($app, Branding::emailLogoUrl());

        // usuário comum não recebe o logotipo do Superadmin
        $this->actingAs(User::factory()->create())->get(route('home'))->assertInertia(fn ($p) => $p->where('app.logo_url', $app)->missing('app.superadmin_logo_url'));

        // inválido no campo do Superadmin aponta o erro no campo certo
        $evil = UploadedFile::fake()->createWithContent('x.svg', '<svg xmlns="http://www.w3.org/2000/svg" onload="alert(1)"></svg>');
        $this->actingAs($this->sa)->post(route('superadmin.system.settings'), $base + ['superadmin_logo' => $evil])->assertSessionHasErrors('superadmin_logo');

        // remover o próprio volta ao do app
        $path = Branding::logoPath('superadmin');
        $this->post(route('superadmin.system.settings'), $base + ['remove_superadmin_logo' => true])->assertSessionHas('success');
        $this->assertNull(Branding::logoUrl('superadmin'));
        $this->assertSame($app, Branding::superadminLogoUrl());
        Storage::disk(config('filesystems.documents', 'local'))->assertMissing($path);
        $this->get(route('branding.superadmin_logo'))->assertNotFound();
    }

    public function test_favicons_for_app_and_superadmin_with_fallbacks(): void
    {
        Storage::fake(config('filesystems.documents', 'local'));
        $base = ['app_name' => 'Minha Marca'];
        $ico = fn () => UploadedFile::fake()->createWithContent('favicon.ico', "\x00\x00\x01\x00\x01\x00".str_repeat("\x00", 16));
        $svg = UploadedFile::fake()->createWithContent('sa.svg', '<svg xmlns="http://www.w3.org/2000/svg" width="10" height="10"><rect width="10" height="10"/></svg>');

        // sem nada enviado: favicon padrão em todo lugar
        $this->get(route('superadmin.settings.general'))->assertInertia(fn ($p) => $p->where('app.favicon_url', '/favicon.svg')->where('app.superadmin_favicon_url', '/favicon.svg')->where('settings.favicon_url', null));
        $this->get(route('superadmin.dashboard'))->assertSee('href="/favicon.svg"', false);

        // favicon do app (ICO): o Superadmin usa o mesmo
        $this->post(route('superadmin.system.settings'), $base + ['favicon' => $ico()])->assertSessionHas('success');
        $app = Branding::faviconUrl();
        $this->assertStringContainsString('/marca/favicon', $app);
        $this->get($app)->assertOk()->assertHeader('Content-Type', 'image/x-icon');
        $this->get(route('superadmin.dashboard'))->assertInertia(fn ($p) => $p->where('app.favicon_url', $app)->where('app.superadmin_favicon_url', $app));

        // favicon próprio do Superadmin, sem mexer no do app
        $this->post(route('superadmin.system.settings'), $base + ['superadmin_favicon' => $svg])->assertSessionHas('success');
        $sa = Branding::superadminFaviconUrl();
        $this->assertStringContainsString('/marca/favicon-superadmin', $sa);
        $this->assertSame($app, Branding::faviconUrl());
        $this->get($sa)->assertOk()->assertHeader('Content-Type', 'image/svg+xml');
        // o <head> inicial já traz o favicon certo para cada área
        $this->get(route('superadmin.dashboard'))->assertSee('href="'.e($sa).'"', false);
        $this->actingAs(User::factory()->create())->get(route('home'))
            ->assertSee('href="'.e($app).'"', false)
            ->assertInertia(fn ($p) => $p->where('app.favicon_url', $app)->missing('app.superadmin_favicon_url'));

        // ICO não serve como logotipo; tipo trocado e SVG inseguro são recusados no campo certo
        $this->actingAs($this->sa)->post(route('superadmin.system.settings'), $base + ['logo' => $ico()])->assertSessionHasErrors('logo');
        $this->post(route('superadmin.system.settings'), $base + ['favicon' => UploadedFile::fake()->createWithContent('f.ico', '<svg xmlns="http://www.w3.org/2000/svg"></svg>')])->assertSessionHasErrors('favicon');
        $evil = UploadedFile::fake()->createWithContent('x.svg', '<svg xmlns="http://www.w3.org/2000/svg" onload="alert(1)"></svg>');
        $this->post(route('superadmin.system.settings'), $base + ['superadmin_favicon' => $evil])->assertSessionHasErrors('superadmin_favicon');

        // remover ambos volta ao padrão
        $path = Branding::logoPath('superadmin_favicon');
        $this->post(route('superadmin.system.settings'), $base + ['remove_superadmin_favicon' => true, 'remove_favicon' => true])->assertSessionHas('success');
        $this->assertSame('/favicon.svg', Branding::superadminFaviconUrl());
        Storage::disk(config('filesystems.documents', 'local'))->assertMissing($path);
        $this->get(route('branding.favicon'))->assertNotFound();
        $this->get(route('branding.superadmin_favicon'))->assertNotFound();
    }

    public function test_logo_rejects_other_types_and_unsafe_svg(): void
    {
        Storage::fake(config('filesystems.documents', 'local'));
        $base = ['app_name' => 'X'];
        $this->post(route('superadmin.system.settings'), $base + ['logo' => UploadedFile::fake()->image('logo.jpg')])->assertSessionHasErrors('logo');
        $fakePng = UploadedFile::fake()->createWithContent('logo.png', '<svg xmlns="http://www.w3.org/2000/svg"></svg>');
        $this->post(route('superadmin.system.settings'), $base + ['logo' => $fakePng])->assertSessionHasErrors('logo');
        $evil = UploadedFile::fake()->createWithContent('logo.svg', '<svg xmlns="http://www.w3.org/2000/svg" onload="alert(1)"><script>alert(1)</script></svg>');
        $this->post(route('superadmin.system.settings'), $base + ['logo' => $evil])->assertSessionHasErrors('logo');
        $this->assertNull(Branding::logoPath());
    }

    public function test_release_request_is_handed_to_host_agent_and_synced(): void
    {
        $dir = sys_get_temp_dir().'/ods-release-'.uniqid();
        mkdir($dir);
        file_put_contents("$dir/VERSION", "1.0.0\n");
        $this->app->instance(ReleaseService::class, new ReleaseService("$dir/deploy", "$dir/VERSION"));

        $this->post(route('superadmin.system.releases.store'), ['version' => '1.0.0', 'notes' => 'x', 'changes' => 'a'])->assertSessionHasErrors('version');
        $this->post(route('superadmin.system.releases.store'), ['version' => '1.0', 'notes' => 'x', 'changes' => 'a'])->assertSessionHasErrors('version');
        $this->post(route('superadmin.system.releases.store'), ['version' => '1.0.1', 'notes' => 'x', 'changes' => "  \n "])->assertSessionHasErrors('changes');

        $this->post(route('superadmin.system.releases.store'), ['version' => '1.0.1', 'notes' => 'Primeira revisão', 'changes' => "- Logo por upload\n\n* Correção de e-mail"])->assertSessionHas('success');
        $r = AppRelease::sole();
        $this->assertSame(['Logo por upload', 'Correção de e-mail'], $r->changes);
        $this->assertSame('1.0.0', $r->previous_version);
        $this->assertSame("1.0.1\n", file_get_contents("$dir/deploy/requests/{$r->id}.version"));
        $entry = file_get_contents("$dir/deploy/requests/{$r->id}.changelog.md");
        $this->assertStringContainsString('## [1.0.1]', $entry);
        $this->assertStringContainsString('- Correção de e-mail', $entry);

        // Só uma troca por vez.
        $this->post(route('superadmin.system.releases.store'), ['version' => '1.0.2', 'notes' => 'x', 'changes' => 'a'])->assertSessionHasErrors('version');

        // Agente escreve status/log; o painel sincroniza.
        mkdir("$dir/deploy/status");
        file_put_contents("$dir/deploy/status/{$r->id}.status", "running\n");
        file_put_contents("$dir/deploy/status/{$r->id}.log", '==> Construindo');
        $this->getJson(route('superadmin.system.releases.status'))->assertOk()->assertJsonPath('active.status', 'running')->assertJsonPath('active.log', '==> Construindo');
        $this->post(route('superadmin.system.releases.cancel', $r))->assertSessionHasErrors('version');

        file_put_contents("$dir/deploy/status/{$r->id}.status", "success\n");
        file_put_contents("$dir/VERSION", "1.0.1\n");
        $this->get(route('superadmin.system.dashboard'))->assertInertia(fn ($p) => $p->where('system.releases.0.status', 'success')->where('system.details.app_version', '1.0.1')->where('app.version', '1.0.1'));
        $this->assertNotNull($r->fresh()->finished_at);
    }

    public function test_pending_release_can_be_canceled(): void
    {
        $dir = sys_get_temp_dir().'/ods-release-'.uniqid();
        mkdir($dir);
        file_put_contents("$dir/VERSION", '2.3.4');
        $this->app->instance(ReleaseService::class, new ReleaseService("$dir/deploy", "$dir/VERSION"));
        $this->post(route('superadmin.system.releases.store'), ['version' => '2.4.0', 'notes' => 'n', 'changes' => 'c'])->assertSessionHas('success');
        $r = AppRelease::sole();
        $this->post(route('superadmin.system.releases.cancel', $r))->assertSessionHas('success');
        $this->assertSame('canceled', $r->fresh()->status);
        $this->assertFileDoesNotExist("$dir/deploy/requests/{$r->id}.version");
    }

    public function test_system_settings_expose_vps_resources(): void
    {
        $this->get(route('superadmin.system.dashboard'))->assertOk()
            ->assertInertia(fn ($p) => $p->has('resources.cpu')->has('resources.memory')->has('resources.disk')->has('resources.history'));
        $this->getJson(route('superadmin.resources'))->assertOk()->assertJsonStructure(['cpu' => ['percent', 'cores'], 'memory' => ['percent', 'used_mb', 'total_mb'], 'disk' => ['percent', 'used_gb', 'total_gb'], 'network' => ['rx_bps', 'tx_bps', 'rx_total', 'tx_total', 'interface'], 'history']);
    }

    public function test_area_stats_live_on_their_own_pages(): void
    {
        $this->get(route('superadmin.accounts.index'))->assertOk()->assertInertia(fn ($p) => $p->component('Superadmin/Customers/Index')->where('tab', 'accounts')->has('kpis.accounts_active')->has('kpis.accounts_suspended')->missing('counts.deleted'));
        $this->get(route('superadmin.users.index'))->assertOk()->assertInertia(fn ($p) => $p->component('Superadmin/Customers/Index')->where('tab', 'users')->has('kpis.users')->has('kpis.envelopes_month'));
        $this->get(route('superadmin.billing.index'))->assertOk()->assertInertia(fn ($p) => $p->has('stats.mrr')->has('stats.overdue_count')->has('stats.overdue_value'));
        $this->get(route('superadmin.dashboard'))->assertOk()->assertInertia(fn ($p) => $p->missing('stats')->missing('activity'));
    }

    public function test_today_panel_without_system_module_has_no_system_data(): void
    {
        \DB::table('feature_overrides')->insert(['scope' => 'user', 'scope_id' => $this->sa->id, 'feature_key' => 'superadmin.system', 'enabled' => false, 'created_at' => now(), 'updated_at' => now()]);
        app(FeatureManager::class)->flush();
        $this->get(route('superadmin.dashboard'))->assertOk()->assertInertia(fn ($p) => $p->component('Superadmin/Dashboard')->has('kpis')->has('attention')->missing('resources')->missing('system'));
        $this->get(route('superadmin.system.dashboard'))->assertForbidden();
    }

    public function test_customers_users_tab_lists_only_client_users(): void
    {
        $client = User::factory()->create(['name' => 'Cliente Comum']);
        $other = User::factory()->superadmin()->create(['name' => 'Outro SA']);
        $this->get(route('superadmin.users.index'))->assertInertia(fn ($p) => $p->where('users.meta.total', 1)->where('users.data.0.id', $client->id)->where('kpis.users', 1));

        // Ações em lote ignoram membros da equipe
        $this->post(route('superadmin.users.bulk'), ['action' => 'block', 'ids' => [$client->id, $other->id]]);
        $this->assertSame('blocked', $client->fresh()->status);
        $this->assertSame('active', $other->fresh()->status);
    }

    public function test_user_profile_and_feature_overrides(): void
    {
        $u = User::factory()->create();
        $this->get(route('superadmin.users.show', $u))->assertOk()->assertInertia(fn ($p) => $p->component('Superadmin/Users/Show')->has('stats.sessions')->has('featureRows')->has('activity'));
        $this->put(route('superadmin.users.features', $u), ['features' => ['webhooks' => 'off']])->assertSessionHas('success');
        $this->assertFalse(feature('webhooks', $u->fresh()));

        $sa = User::factory()->superadmin()->create();
        $this->get(route('superadmin.users.show', $sa))->assertRedirect(route('superadmin.team.index', ['user' => $sa->id]));
        $this->post(route('superadmin.impersonate', $sa))->assertStatus(422);
    }

    public function test_account_360_view(): void
    {
        $acc = Account::factory()->create();
        $admin = User::factory()->create(['account_id' => $acc->id, 'role' => 'admin']);
        $this->get(route('superadmin.accounts.show', $acc))->assertInertia(fn ($p) => $p->component('Superadmin/Accounts/Show')->where('account.admin_id', $admin->id)->has('users', 1)->has('activity')->has('usage.envelopes_total'));
    }

    public function test_team_promote_permissions_and_revoke(): void
    {
        $u = User::factory()->create();
        $this->get(route('superadmin.team.candidates', ['q' => substr($u->email, 0, 5)]))->assertJsonFragment(['id' => $u->id]);
        $this->post(route('superadmin.team.store'), ['user_id' => $u->id, 'modules' => ['superadmin.accounts', 'superadmin.users']])->assertSessionHas('success');
        $this->assertTrue($u->fresh()->is_superadmin);
        $this->get(route('superadmin.team.index'))->assertInertia(fn ($p) => $p->component('Superadmin/Team/Index')->has('members', 2)->has('modules', 7));

        // Permissões limitadas por módulo
        $this->actingAs($u->fresh());
        $this->get(route('superadmin.accounts.index'))->assertOk();
        $this->get(route('superadmin.billing.index'))->assertForbidden();
        $this->get(route('superadmin.team.index'))->assertForbidden();

        $this->actingAs($this->sa);
        $this->put(route('superadmin.team.permissions', $u), ['modules' => ['superadmin.billing']])->assertSessionHas('success');
        app(FeatureManager::class)->flush();
        $this->assertTrue(feature('superadmin.billing', $u->fresh()));
        $this->assertFalse(feature('superadmin.accounts', $u->fresh()));

        // Não remove o próprio acesso à Equipe nem revoga a si mesmo
        $this->put(route('superadmin.team.permissions', $this->sa), ['modules' => []])->assertSessionHas('error');
        $this->post(route('superadmin.team.revoke', $this->sa))->assertStatus(422);

        $this->post(route('superadmin.team.revoke', $u))->assertSessionHas('success');
        $this->assertFalse($u->fresh()->is_superadmin);
        $this->assertDatabaseMissing('feature_overrides', ['scope' => 'user', 'scope_id' => $u->id, 'feature_key' => 'superadmin.billing']);

        // Novo acesso direto
        $this->post(route('superadmin.team.store'), ['name' => 'Suporte', 'email' => 'suporte@sa.test', 'password' => '123456'])->assertSessionHas('success');
        $this->assertTrue(User::where('email', 'suporte@sa.test')->value('is_superadmin'));
    }

    public function test_plans_billing_features_and_activity_pages_expose_overview_data(): void
    {
        Plan::query()->delete(); // sem o catálogo de lançamento, para os KPIs serem só deste plano
        $plan = Plan::factory()->create(['price' => 120, 'cycle' => 'yearly', 'active' => true]);
        Account::factory()->count(2)->create(['plan_id' => $plan->id]);
        $this->get(route('superadmin.plans.index'))->assertInertia(fn ($p) => $p->where('kpis.accounts', 2)->where('kpis.forecast', 20)->where('kpis.ticket', 10)->where('plans.0.monthly', 10)->has('counts.inactive'));
        $this->put(route('superadmin.plans.update', $plan), ['name' => $plan->name, 'price' => 120, 'cycle' => 'yearly', 'active' => false]);
        $this->get(route('superadmin.plans.index', ['view' => 'inactive']))->assertInertia(fn ($p) => $p->has('plans', 1)->where('counts.active', 0));

        $acc = Account::factory()->create();
        Payment::create(['account_id' => $acc->id, 'value' => 30, 'due_date' => now(), 'status' => 'received', 'paid_at' => now()]);
        Payment::create(['account_id' => $acc->id, 'value' => 15, 'due_date' => now(), 'status' => 'pending']);
        $this->get(route('superadmin.billing.index'))->assertInertia(fn ($p) => $p->where('stats.received_month', 30)->where('stats.pending_value', 15)->where('counts.pending', 1));

        $u = User::factory()->create(['name' => 'Fulano Ajuste']);
        $this->put(route('superadmin.features.update'), ['key' => 'webhooks', 'scope' => 'user', 'user_id' => $u->id, 'value' => 'off']);
        $this->assertDatabaseHas('feature_overrides', ['feature_key' => 'webhooks', 'scope' => 'user', 'scope_id' => $u->id, 'enabled' => false]);
        $this->get(route('superadmin.features.index'))->assertInertia(fn ($p) => $p->missing('userOverrides')->missing('users'));

        // O filtro Pessoa busca no servidor (sem a lista de todos os autores de 30 dias).
        $this->get(route('superadmin.activity', ['type' => 'deletes', 'period' => 'all']))->assertInertia(fn ($p) => $p->where('filters.type', 'deletes')->has('counts.access')->has('counts.team')->has('kpis.today')->missing('users'));
    }
}
