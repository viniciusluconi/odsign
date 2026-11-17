<?php

namespace Tests\Feature;

use App\Models\ActivityLog;
use App\Models\LoginHandoff;
use App\Models\Plan;
use App\Models\User;
use App\Services\Auth\LoginHandoffs;
use App\Services\Auth\PasswordLinks;
use App\Services\Notifier;
use App\Support\AuthDomain;
use Illuminate\Support\Carbon;
use Tests\Concerns\UsesAuthDomain;
use Tests\TestCase;

/**
 * Login no endereço próprio (AUTH_DOMAIN): o app cria o estado e manda ao secure., que confere a pessoa sem abrir sessão
 * e devolve um código de uso único; o app troca o código pela própria sessão (docs/estrategia-login.md, fase 1).
 */
class SecureLoginTest extends TestCase
{
    use UsesAuthDomain;

    public function test_login_routes_live_on_the_auth_domain_and_the_app_keeps_the_entry(): void
    {
        $this->assertSame(self::AUTH_HOST, parse_url(route('login'), PHP_URL_HOST));
        $this->assertSame(self::AUTH_HOST, parse_url(route('signup'), PHP_URL_HOST));
        $this->assertSame(self::AUTH_HOST, parse_url(route('password.reset', ['token' => 'abc']), PHP_URL_HOST));
        $this->assertSame('/entrar', route('login.start', [], false));
        $this->assertSame('/entrar/retorno', route('login.return', [], false));
        // Links de e-mail com a rota do login saem no endereço dele, com o esquema do APP_URL.
        $scheme = parse_url((string) config('app.url'), PHP_URL_SCHEME);
        $this->assertStringStartsWith("{$scheme}://".self::AUTH_HOST.'/redefinir-senha/abc', Notifier::url('password.reset', ['token' => 'abc', 'email' => 'a@b.test']));
        $this->assertStringStartsWith(rtrim((string) config('app.url'), '/').'/assinar/', Notifier::url('signing.show', ['token' => 'x']));
    }

    public function test_password_login_is_checked_on_secure_and_the_session_opens_on_the_app(): void
    {
        $user = User::factory()->create(['password' => '123456']);
        $state = $this->startLogin(['email' => $user->email]);

        $this->get(route('login', ['state' => $state, 'email' => $user->email]))
            ->assertOk()->assertInertia(fn ($p) => $p->component('Auth/Login')->where('email', $user->email));
        $this->inertiaPost(route('login'), ['email' => $user->email, 'password' => 'errada'])->assertSessionHasErrors('email');

        $response = $this->inertiaPost(route('login'), ['email' => $user->email, 'password' => '123456', 'remember' => true])->assertStatus(409);
        $this->assertGuest(); // o secure. só confere a senha
        $handoff = LoginHandoff::sole();
        $this->assertSame(['password', true, null], [$handoff->method, $handoff->remember, $handoff->consumed_at]);

        $this->get($this->handoffUrl($response))->assertRedirect($this->appUrl('/'));
        $this->assertAuthenticatedAs($user);
        $this->assertNotNull($handoff->fresh()->consumed_at);
        $this->assertNotNull($user->fresh()->last_login_at);
        $this->assertTrue(ActivityLog::where('action', 'login')->where('target_id', $user->id)->exists());
    }

    public function test_the_return_code_is_single_use_short_lived_and_bound_to_the_browser_that_started(): void
    {
        $user = User::factory()->create(['password' => '123456']);
        $this->startLogin();
        $url = $this->handoffUrl($this->inertiaPost(route('login'), ['email' => $user->email, 'password' => '123456']));

        // Outro navegador (sem o estado na sessão): login CSRF recusado, o código continua sem uso.
        $this->flushSession();
        $this->get($url)->assertRedirect($this->appUrl('/entrar', ['aviso' => 'expirou']));
        $this->assertGuest();
        $this->assertNull(LoginHandoff::sole()->consumed_at);

        // No navegador certo, mas vencido.
        $this->startLogin();
        $late = $this->handoffUrl($this->inertiaPost(route('login'), ['email' => $user->email, 'password' => '123456']));
        $this->travel(LoginHandoffs::TTL_SECONDS + 1)->seconds();
        $this->get($late)->assertRedirect($this->appUrl('/entrar', ['aviso' => 'expirou']));
        $this->assertGuest();
        $this->travelBack();

        // Dentro do prazo: entra uma vez; o mesmo código de novo não vale.
        $this->startLogin();
        $ok = $this->handoffUrl($this->inertiaPost(route('login'), ['email' => $user->email, 'password' => '123456']));
        $this->get($ok)->assertRedirect($this->appUrl('/'));
        $this->assertAuthenticatedAs($user);
        $this->post($this->appUrl('/logout'));
        $this->get($ok)->assertRedirect($this->appUrl('/entrar', ['aviso' => 'expirou']));
        $this->assertGuest();
    }

    public function test_guest_goes_through_the_entry_and_comes_back_to_the_page_asked(): void
    {
        $user = User::factory()->create(['password' => '123456']);
        $this->get($this->appUrl('/configuracoes/perfil'))->assertRedirect($this->appUrl('/entrar'));
        $this->startLogin();
        $url = $this->handoffUrl($this->inertiaPost(route('login'), ['email' => $user->email, 'password' => '123456']));
        $this->get($url)->assertRedirect($this->appUrl('/configuracoes/perfil'));
    }

    public function test_secure_pages_without_the_state_go_through_the_app_first(): void
    {
        $this->get(route('login', ['email' => 'pessoa@empresa.test']))->assertRedirect($this->appUrl('/entrar', ['email' => 'pessoa@empresa.test']));
        $this->get(route('signup', ['plano' => 7]))->assertRedirect($this->appUrl('/cadastro', ['plano' => 7]));
        // O retorno ao app pela entrada traz o estado na URL.
        $location = $this->get($this->appUrl('/cadastro', ['plano' => 7]))->assertRedirect()->headers->get('Location');
        $this->assertSame(self::AUTH_HOST, parse_url($location, PHP_URL_HOST));
        $this->assertStringContainsString('plano=7', $location);
        $this->assertMatchesRegularExpression('/state=[A-Za-z0-9]{40}/', $location);
        // Esqueci a senha não termina no app: abre direto.
        $this->get(route('password.request'))->assertOk();
    }

    public function test_old_app_addresses_and_other_secure_paths_lead_to_the_right_place(): void
    {
        $this->get($this->appUrl('/login', ['email' => 'pessoa@empresa.test']))->assertRedirect();
        $this->assertStringStartsWith(route('login'), (string) $this->get($this->appUrl('/login'))->headers->get('Location'));
        $root = AuthDomain::root();
        $this->get($this->appUrl('/esqueci-senha'))->assertRedirect("{$root}/esqueci-senha");
        $this->get($this->appUrl('/redefinir-senha/abc', ['email' => 'a@b.test']))->assertRedirect("{$root}/redefinir-senha/abc?email=a%40b.test");
        // No secure., o que não é do login vai para o app; a raiz abre o login.
        $this->get("{$root}/configuracoes/perfil?x=1")->assertRedirect($this->appUrl('/configuracoes/perfil?x=1'));
        $this->get("{$root}/")->assertRedirect(route('login'));
    }

    public function test_secure_pages_have_a_strict_policy_and_their_own_session_cookie(): void
    {
        $state = $this->startLogin();
        $response = $this->get(route('login', ['state' => $state]))->assertOk();
        $csp = (string) $response->headers->get('Content-Security-Policy');
        $this->assertStringContainsString("frame-ancestors 'none'", $csp);
        $this->assertMatchesRegularExpression("/script-src 'self' 'nonce-[A-Za-z0-9]+'/", $csp);
        $this->assertSame('DENY', $response->headers->get('X-Frame-Options'));
        $cookies = collect($response->headers->getCookies())->map->getName();
        $this->assertTrue($cookies->contains(fn ($n) => str_ends_with($n, '_secure')), 'sessão própria do secure.');
        // O app ganha os cabeçalhos básicos (sem bloquear a câmera da assinatura).
        $app = $this->get($this->appUrl('/verificar'));
        $this->assertSame(['nosniff', 'SAMEORIGIN'], [$app->headers->get('X-Content-Type-Options'), $app->headers->get('X-Frame-Options')]);
        $this->assertNull($app->headers->get('Permissions-Policy'));
    }

    public function test_logout_and_blocked_accounts_send_people_to_the_entry_with_the_notice(): void
    {
        $user = User::factory()->create(['password' => '123456']);
        $this->actingAs($user)->inertiaPost($this->appUrl('/logout'))->assertStatus(409)->assertHeader('X-Inertia-Location', $this->appUrl('/entrar'));
        $this->assertGuest();

        $user->account->update(['status' => 'suspended']);
        $this->actingAs($user)->get($this->appUrl('/'))->assertRedirect($this->appUrl('/entrar', ['aviso' => 'suspensa']));
        $this->assertGuest();
        // O aviso fica fixo no cartão (prop notice), não num toast que some.
        $this->get(route('login', ['state' => str_repeat('a', 40), 'aviso' => 'suspensa']))->assertInertia(fn ($p) => $p->where('notice.text', 'Conta suspensa. Fale com o suporte.')->where('notice.tone', 'warning')->where('flash.error', null));

        // Bloqueado entre a senha e o retorno: o código não abre a sessão.
        $other = User::factory()->create(['password' => '123456']);
        $this->startLogin();
        $url = $this->handoffUrl($this->inertiaPost(route('login'), ['email' => $other->email, 'password' => '123456']));
        $other->update(['status' => 'blocked']);
        $this->get($url)->assertRedirect($this->appUrl('/entrar', ['aviso' => 'bloqueado']));
        $this->assertGuest();
    }

    public function test_signup_ends_on_the_app_with_the_welcome_and_the_chosen_plan(): void
    {
        $this->signupReady();
        $paid = Plan::factory()->create(['name' => 'Pro', 'price' => 99, 'is_public' => true, 'active' => true]);
        $location = $this->get($this->appUrl('/contratar/'.$paid->id))->assertRedirect($this->appUrl('/cadastro', ['plano' => $paid->id]))->headers->get('Location');
        $state = $this->get($location)->headers->get('Location');
        $this->get($state)->assertOk()->assertInertia(fn ($p) => $p->component('Auth/Signup')->where('chosenPlan.name', 'Pro'));

        $this->inertiaPost(route('signup.start'), ['email' => 'nova@empresa.test']);
        $this->inertiaPost(route('signup.details'), ['first_name' => 'Nova', 'last_name' => 'Pessoa', 'company' => 'Empresa Nova', 'phone' => '(11) 98765-4321', 'password' => '123456']);
        $response = $this->inertiaPost(route('signup.verify'), ['code' => $this->lastSmsCode()])->assertStatus(409);
        $this->assertGuest();
        $this->assertSame('signup', LoginHandoff::sole()->method);

        $this->get($this->handoffUrl($response))->assertRedirect($this->appUrl('/configuracoes/plano', ['plano' => $paid->id]))->assertSessionHas('success');
        $this->assertAuthenticatedAs(User::where('email', 'nova@empresa.test')->sole());
    }

    public function test_signup_always_starts_on_the_starter_with_its_free_days(): void
    {
        Carbon::setTestNow('2026-11-13 15:00:00');
        try {
            $starter = $this->signupReady();
            $starter->update(['trial_days' => 30]);
            // Mesmo vindo do botão de um plano pago com teste grátis, o cadastro vai direto para o Starter.
            $paid = Plan::factory()->create(['name' => 'Pro', 'price' => 99, 'is_public' => true, 'active' => true, 'trial_days' => 7]);
            $location = $this->get($this->appUrl('/contratar/'.$paid->id))->assertRedirect($this->appUrl('/cadastro', ['plano' => $paid->id]))->headers->get('Location');
            $state = $this->get($location)->headers->get('Location');
            $this->get($state)->assertOk()->assertInertia(fn ($p) => $p->component('Auth/Signup')->where('chosenPlan.name', 'Pro')->where('plan.name', 'Starter')->where('plan.free_days', 30));

            $this->inertiaPost(route('signup.start'), ['email' => 'teste@empresa.test']);
            $this->inertiaPost(route('signup.details'), ['first_name' => 'Teste', 'last_name' => 'Grátis', 'company' => 'Empresa Teste', 'phone' => '(11) 98765-4322', 'password' => '123456']);
            $response = $this->inertiaPost(route('signup.verify'), ['code' => $this->lastSmsCode()])->assertStatus(409);

            $this->get($this->handoffUrl($response))->assertRedirect($this->appUrl('/configuracoes/plano', ['plano' => $paid->id]))
                ->assertSessionHas('success', fn ($m) => str_contains($m, 'Seu plano Starter é grátis até 12/12/2026.') && str_ends_with($m, 'Agora é só concluir a contratação do plano escolhido.'));
            $account = User::where('email', 'teste@empresa.test')->sole()->account;
            $this->assertSame([$starter->id, '2026-12-12', null], [$account->plan_id, $account->free_until->toDateString(), $account->subscription], 'sem teste automático do plano escolhido');
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_password_link_opens_on_the_login_address_and_ends_on_the_login(): void
    {
        $user = User::factory()->create(['email' => 'convite@empresa.test']);
        $url = PasswordLinks::url($user);
        // Link do convite no endereço do login, com o esquema do APP_URL; no app o caminho não existe.
        $scheme = parse_url((string) config('app.url'), PHP_URL_SCHEME);
        $this->assertStringStartsWith("{$scheme}://".self::AUTH_HOST.'/criar-senha/'.$user->id.'/', $url);
        $this->get($url)->assertOk()->assertInertia(fn ($p) => $p->component('Auth/ResetPassword')->where('invite', true)->where('email', 'convite@empresa.test'));
        $this->get($this->appUrl((string) parse_url($url, PHP_URL_PATH)))->assertNotFound();

        // Sem o estado, o login passa antes pelo app (o desvio de sempre, com o e-mail); aqui o estado já está na sessão.
        $this->get(route('login', ['email' => 'convite@empresa.test']))->assertRedirect($this->appUrl('/entrar', ['email' => 'convite@empresa.test']));
        $this->startLogin(['email' => 'convite@empresa.test']);
        $this->inertiaPost($url, ['password' => 'segredo1', 'password_confirmation' => 'segredo1'])->assertRedirect(route('login', ['email' => 'convite@empresa.test']));
        $this->assertGuest(); // o secure. não abre sessão: a pessoa entra pelo login
        $this->get(route('login', ['email' => 'convite@empresa.test']))->assertOk()
            ->assertInertia(fn ($p) => $p->component('Auth/Login')->where('email', 'convite@empresa.test')->where('status', 'Senha criada. Entre com o seu e-mail e a nova senha.'));
        $response = $this->inertiaPost(route('login'), ['email' => 'convite@empresa.test', 'password' => 'segredo1'])->assertStatus(409);
        $this->get($this->handoffUrl($response))->assertRedirect($this->appUrl('/'));
        $this->assertAuthenticatedAs($user);
    }

    public function test_intended_page_never_leaves_the_app(): void
    {
        $app = rtrim((string) config('app.url'), '/');
        $this->assertSame('/configuracoes/plano?plano=3', LoginHandoffs::appPath('/configuracoes/plano?plano=3'));
        $this->assertSame('/envelopes', LoginHandoffs::appPath("{$app}/envelopes"));
        $this->assertNull(LoginHandoffs::appPath('https://exemplo.test/envelopes'));
        $this->assertNull(LoginHandoffs::appPath('//exemplo.test/envelopes'));
        $this->assertNull(LoginHandoffs::appPath('/\\exemplo.test'));
        $this->assertNull(LoginHandoffs::appPath('https://'.self::AUTH_HOST.'/login'));
    }
}
