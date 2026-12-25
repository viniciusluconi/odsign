<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Models\ActivityLog;
use App\Models\ApiToken;
use App\Models\OauthAuthorization;
use App\Models\OauthClient;
use App\Models\OauthConnection;
use App\Models\OauthRefreshToken;
use App\Models\Plan;
use App\Models\Setting;
use App\Models\User;
use App\Services\OAuth\OAuthServer;
use App\Support\LegalInfo;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Str;
use Tests\Concerns\UsesOAuth;
use Tests\TestCase;

/**
 * Servidor de autorização OAuth 2.0 (docs/integracoes/oauth.md): o pedido, a tela de
 * consentimento, a troca do código, a rotação do refresh token, a revogação e a API v1 com o access token. Cada regra
 * da seção de segurança tem o seu caso (PKCE S256, redirect_uri exato, state e iss, código de uso único, rotação com
 * detecção de reuso, recusas e escopos). O fluxo com o login está em OAuthLoginFlowTest.
 */
class OAuthServerTest extends TestCase
{
    use UsesOAuth;

    protected function setUp(): void
    {
        parent::setUp();
        $this->makeClient();
    }

    protected function admin(array $attributes = []): User
    {
        $plan = Plan::factory()->create(['name' => 'Business', 'max_envelopes_month' => 140, 'max_sms_month' => 0, 'max_whatsapp_month' => null]);
        $account = Account::factory()->create(['name' => 'Frutuoso e Luconi', 'plan_id' => $plan->id]);

        return User::factory()->create($attributes + ['account_id' => $account->id, 'name' => 'Ana Souza', 'phone_verified_at' => now()]);
    }

    // ---------------------------------------------------------------- pedido

    public function test_unknown_client_or_redirect_uri_shows_an_error_page_and_never_redirects(): void
    {
        $user = $this->admin();
        $verifier = Str::random(64);
        foreach ([
            ['client_id' => 'nao-existe'],
            ['client_id' => null],
            ['redirect_uri' => 'https://atacante.test/callback'],
            ['redirect_uri' => self::REDIRECT.'/'],
            ['redirect_uri' => self::REDIRECT.'?a=1'],
            ['redirect_uri' => null],
        ] as $overrides) {
            $res = $this->actingAs($user)->get($this->authorizeUrl($verifier, $overrides));
            $res->assertStatus(400)->assertInertia(fn ($p) => $p->component('OAuth/Error'));
            $this->assertNull($res->headers->get('Location'));
            $this->assertSame('DENY', $res->headers->get('X-Frame-Options'));
        }
        // Aplicativo desativado na equipe: mesma página.
        $this->client->update(['active' => false]);
        $this->actingAs($user)->get($this->authorizeUrl($verifier))->assertStatus(400)->assertInertia(fn ($p) => $p->component('OAuth/Error'));
        $this->assertSame(0, OauthAuthorization::count());
    }

    public function test_pkce_s256_state_and_scopes_are_required_and_errors_go_back_with_state_and_iss(): void
    {
        $user = $this->admin();
        $verifier = Str::random(64);
        $cases = [
            [['code_challenge' => null], 'invalid_request'],
            [['code_challenge_method' => null], 'invalid_request'], // sem o método, o padrão seria plain
            [['code_challenge_method' => 'plain', 'code_challenge' => $verifier], 'invalid_request'],
            [['code_challenge' => 'curto'], 'invalid_request'],
            [['scope' => 'envelopes:read admin:all'], 'invalid_scope'],
            [['response_type' => 'token'], 'unsupported_response_type'],
            [['prompt' => 'select_account'], 'invalid_request'],
        ];
        foreach ($cases as [$overrides, $error]) {
            $q = $this->returnQuery($this->actingAs($user)->get($this->authorizeUrl($verifier, $overrides))->assertRedirect());
            $this->assertSame([$error, 'estado-do-cliente-123', OAuthServer::issuer()], [$q['error'] ?? null, $q['state'] ?? null, $q['iss'] ?? null], json_encode($overrides));
            $this->assertNotEmpty($q['error_description']);
        }
        // Sem state: volta sem ele (não há o que devolver), com o iss.
        $q = $this->returnQuery($this->actingAs($user)->get($this->authorizeUrl($verifier, ['state' => null]))->assertRedirect());
        $this->assertSame(['invalid_request', OAuthServer::issuer()], [$q['error'], $q['iss']]);
        $this->assertArrayNotHasKey('state', $q);
        $this->assertSame(0, OauthAuthorization::count());

        // Escopo restrito ao que o aplicativo pode pedir; sem o parâmetro, os permitidos.
        $this->client->update(['scopes' => ['account:read', 'envelopes:read']]);
        $q = $this->returnQuery($this->actingAs($user)->get($this->authorizeUrl($verifier))->assertRedirect());
        $this->assertSame('invalid_scope', $q['error']);
        $this->actingAs($user)->get($this->authorizeUrl($verifier, ['scope' => null]))->assertOk()
            ->assertInertia(fn ($p) => $p->component('OAuth/Authorize')->has('scopes', 2)->where('scopes.0.key', 'account:read'));
    }

    public function test_consent_shows_the_app_account_user_plan_and_permissions(): void
    {
        $user = $this->admin(['email' => 'ana@frutuoso.test']);
        $res = $this->actingAs($user)->get($this->authorizeUrl(Str::random(64)))->assertOk();
        $res->assertInertia(fn ($p) => $p->component('OAuth/Authorize')
            ->where('client.name', 'Aplicativo Exemplo')
            ->where('client.host', 'app.cliente.test')
            ->where('account.name', 'Frutuoso e Luconi')
            ->where('user.email', 'ana@frutuoso.test')
            ->where('user.role_label', 'Administrador')
            ->where('plan.name', 'Business')
            ->where('plan.status', 'active')
            ->where('plan.usage.envelopes.limit', 140)
            ->where('plan.usage.sms.limit', 0)
            ->where('plan.usage.whatsapp.limit', null)
            ->has('scopes', 4)
            ->where('refusal', null)
            ->where('canSwitch', true));
        // Consentimento fora de cache e de molduras (clickjacking).
        $this->assertStringContainsString('no-store', (string) $res->headers->get('Cache-Control'));
        $this->assertSame(['DENY', "frame-ancestors 'none'", 'no-referrer'], [$res->headers->get('X-Frame-Options'), $res->headers->get('Content-Security-Policy'), $res->headers->get('Referrer-Policy')]);
        $authorization = OauthAuthorization::sole();
        $this->assertSame([$user->id, $user->account_id, 'estado-do-cliente-123', null], [$authorization->user_id, $authorization->account_id, $authorization->state, $authorization->code_hash]);
        $this->assertTrue($authorization->expires_at->between(now()->addMinutes(14), now()->addMinutes(15)));
    }

    public function test_allow_returns_a_single_use_code_with_state_and_iss_and_cancel_returns_access_denied(): void
    {
        $this->freezeSecond(); // o código vale 60 s e é conferido com 1 s de margem: com o relógio andando, a virada do segundo a estoura
        $user = $this->admin();
        $verifier = Str::random(64);
        $this->actingAs($user)->get($this->authorizeUrl($verifier))->assertOk();
        $authorization = OauthAuthorization::sole();
        // Pelo Inertia (XHR), a volta ao aplicativo é o 409 com o endereço.
        $res = $this->post(route('oauth.decide'), ['authorization' => $authorization->id, 'decision' => 'allow'], ['X-Inertia' => 'true'])->assertStatus(409);
        $q = $this->returnQuery($res);
        $this->assertSame(['estado-do-cliente-123', OAuthServer::issuer()], [$q['state'], $q['iss']]);
        $this->assertMatchesRegularExpression('/^[A-Za-z0-9]{48}$/', $q['code']);
        $authorization->refresh();
        $this->assertSame(hash('sha256', $q['code']), $authorization->code_hash);
        $this->assertTrue($authorization->code_expires_at->between(now()->addSeconds(59), now()->addSeconds(60)));
        // O mesmo pedido não é decidido de novo.
        $this->post(route('oauth.decide'), ['authorization' => $authorization->id, 'decision' => 'allow'])->assertStatus(400)->assertInertia(fn ($p) => $p->component('OAuth/Error'));

        $this->actingAs($user)->get($this->authorizeUrl($verifier))->assertOk();
        $second = OauthAuthorization::latest('id')->first();
        $q = $this->returnQuery($this->post(route('oauth.decide'), ['authorization' => $second->id, 'decision' => 'deny'])->assertRedirect());
        $this->assertSame(['access_denied', 'estado-do-cliente-123', OAuthServer::issuer()], [$q['error'], $q['state'], $q['iss']]);
        $this->assertArrayNotHasKey('code', $q);
        $this->assertNull($second->fresh()->code_hash);
        // Pedido de outra pessoa não é decidido por ninguém mais.
        $this->actingAs($user)->get($this->authorizeUrl($verifier))->assertOk();
        $third = OauthAuthorization::latest('id')->first();
        $this->actingAs($this->admin())->post(route('oauth.decide'), ['authorization' => $third->id, 'decision' => 'allow'])->assertStatus(400);
        $this->assertNull($third->fresh()->code_hash);
    }

    public function test_refusals_for_superadmin_impersonation_non_admins_and_accounts_waiting_for_a_plan(): void
    {
        $verifier = Str::random(64);
        $sa = User::factory()->superadmin()->create(['account_id' => null, 'phone_verified_at' => now()]);
        $this->actingAs($sa)->get($this->authorizeUrl($verifier))->assertOk()->assertInertia(fn ($p) => $p->where('refusal.code', 'conta'));

        $admin = $this->admin();
        $this->actingAs($admin)->withSession(['impersonator_id' => $sa->id])->get($this->authorizeUrl($verifier))->assertOk()
            ->assertInertia(fn ($p) => $p->where('refusal.code', 'impersonating')->where('canSwitch', false));
        // No "acessar como", Permitir vira a recusa: o aplicativo recebe access_denied.
        $authorization = OauthAuthorization::latest('id')->first();
        $q = $this->returnQuery($this->post(route('oauth.decide'), ['authorization' => $authorization->id, 'decision' => 'allow']));
        $this->assertSame('access_denied', $q['error']);
        // E o prompt=login não derruba a sessão do Superadmin.
        $this->get($this->authorizeUrl($verifier, ['prompt' => 'login']))->assertOk()->assertInertia(fn ($p) => $p->where('refusal.code', 'impersonating'));
        $this->assertAuthenticatedAs($admin);
        $this->flushSession();

        foreach (['sender' => 'Remetente', 'viewer' => 'Visualizador'] as $role => $label) {
            $user = User::factory()->create(['account_id' => $admin->account_id, 'role' => $role, 'phone_verified_at' => now()]);
            $this->actingAs($user)->get($this->authorizeUrl($verifier))->assertOk()
                ->assertInertia(fn ($p) => $p->where('refusal.code', 'role')->where('refusal.message', fn ($m) => str_contains($m, $label) && str_contains($m, 'Peça a um administrador')));
            $authorization = OauthAuthorization::latest('id')->first();
            $q = $this->returnQuery($this->post(route('oauth.decide'), ['authorization' => $authorization->id, 'decision' => 'allow']));
            $this->assertSame('access_denied', $q['error']);
        }

        // Só com os envios parados (aqui, à espera de um plano), o administrador conecta como sempre.
        $waiting = $this->admin();
        $waiting->account->forceFill(['status' => 'suspended', 'settings' => [Account::AWAITING_PLAN => ['reason' => 'free']]])->save();
        $this->actingAs($waiting->fresh())->get($this->authorizeUrl($verifier))->assertOk()
            ->assertInertia(fn ($p) => $p->where('refusal', null));
        // Conta suspensa pela equipe: quem não pode entrar sai antes de chegar à tela.
        $suspended = $this->admin();
        $suspended->account->update(['status' => 'suspended']);
        $this->actingAs($suspended->fresh())->get($this->authorizeUrl($verifier))->assertRedirect();
        $this->assertGuest();
        $this->assertSame(0, OauthAuthorization::whereNotNull('code_hash')->count());
    }

    public function test_superadmin_who_is_admin_of_an_account_connects_it_with_the_api_scoped_to_that_account(): void
    {
        // Como no token pessoal: o Superadmin da plataforma que é administrador de uma conta conecta por ela.
        $sa = $this->admin(['is_superadmin' => true, 'role' => 'admin']);
        $other = $this->admin(['email' => 'outra@conta.test']);
        $verifier = Str::random(64);
        $this->actingAs($sa)->get($this->authorizeUrl($verifier))->assertOk()->assertInertia(fn ($p) => $p->where('refusal', null));
        auth()->guard('web')->logout();

        $tokens = $this->connect($sa);
        $this->assertSame($sa->account_id, OauthConnection::withoutGlobalScopes()->sole()->account_id);
        $this->getJson('/api/v1/account', $this->bearer($tokens['access_token']))->assertOk()
            ->assertJsonPath('data.account.id', $sa->account_id)->assertJsonPath('data.user.role', 'admin');
        $this->assertNotSame($sa->account_id, $other->account_id);

        // Superadmin sem perfil de administrador na conta segue recusado pelo perfil.
        $viewer = $this->admin(['is_superadmin' => true, 'role' => 'viewer', 'email' => 'sa-visualizador@conta.test']);
        $this->actingAs($viewer)->get($this->authorizeUrl($verifier))->assertOk()->assertInertia(fn ($p) => $p->where('refusal.code', 'role'));
    }

    public function test_guest_is_sent_to_login_or_signup_and_comes_back_to_the_consent(): void
    {
        $user = $this->admin(['password' => '123456', 'email' => 'ana@frutuoso.test']);
        $verifier = Str::random(64);
        $url = $this->authorizeUrl($verifier, ['login_hint' => 'ana@frutuoso.test']);
        $this->get($url)->assertRedirect(route('login', ['email' => 'ana@frutuoso.test']));
        $pending = session(OAuthServer::PENDING);
        $this->assertStringNotContainsString('login_hint', $pending['url']);

        // Entrar leva de volta ao pedido, sem o login_hint e sem o prompt.
        $back = $this->post(route('login'), ['email' => 'ana@frutuoso.test', 'password' => '123456'])->assertRedirect()->headers->get('Location');
        $this->assertSame('/oauth/authorize', parse_url($back, PHP_URL_PATH));
        $this->get($back)->assertOk()->assertInertia(fn ($p) => $p->component('OAuth/Authorize'));
        $this->assertNull(session(OAuthServer::PENDING));
        $this->assertAuthenticatedAs($user);

        // "Criar conta": direto ao cadastro.
        auth()->guard('web')->logout();
        $this->get($this->authorizeUrl($verifier, ['screen_hint' => 'signup']))->assertRedirect(route('signup'));
        // O pedido guardado vence depois do prazo.
        $this->travel(OAuthServer::REQUEST_MINUTES + 1)->minutes();
        $this->post(route('login'), ['email' => 'ana@frutuoso.test', 'password' => '123456'])->assertRedirect(route('home'));
    }

    public function test_prompt_login_and_switch_account_sign_out_and_keep_the_request(): void
    {
        $user = $this->admin();
        $verifier = Str::random(64);
        $this->actingAs($user)->get($this->authorizeUrl($verifier, ['prompt' => 'login']))->assertRedirect(route('login'));
        $this->assertGuest();
        $this->assertStringNotContainsString('prompt', session(OAuthServer::PENDING)['url']);

        $this->actingAs($user)->get($this->authorizeUrl($verifier))->assertOk();
        $authorization = OauthAuthorization::latest('id')->first();
        $this->post(route('oauth.switch'), ['authorization' => $authorization->id])->assertRedirect(route('login'));
        $this->assertGuest();
        $this->assertFalse($authorization->fresh()->pending());
        $this->assertSame('/oauth/authorize', parse_url(session(OAuthServer::PENDING)['url'], PHP_URL_PATH));

        // prompt=none nunca pula o consentimento.
        $q = $this->returnQuery($this->actingAs($user)->get($this->authorizeUrl($verifier, ['prompt' => 'none'])));
        $this->assertSame('consent_required', $q['error']);
        auth()->guard('web')->logout();
        $q = $this->returnQuery($this->get($this->authorizeUrl($verifier, ['prompt' => 'none'])));
        $this->assertSame('login_required', $q['error']);
    }

    // ---------------------------------------------------------------- troca do código

    public function test_the_code_is_exchanged_once_for_hashed_tokens_and_a_connection(): void
    {
        $user = $this->admin();
        $verifier = Str::random(64);
        $code = $this->approve($user, $verifier);
        auth()->guard('web')->logout();

        $res = $this->exchange($code, $verifier)->assertOk()->assertHeader('Pragma', 'no-cache');
        $this->assertStringContainsString('no-store', (string) $res->headers->get('Cache-Control'));
        $body = $res->json();
        $this->assertSame(['Bearer', 3600, 'account:read envelopes:read envelopes:write documents:read'], [$body['token_type'], $body['expires_in'], $body['scope']]);
        $this->assertMatchesRegularExpression('/^odat_[A-Za-z0-9]{48}$/', $body['access_token']);
        $this->assertMatchesRegularExpression('/^odrt_[A-Za-z0-9]{48}$/', $body['refresh_token']);
        $connection = OauthConnection::sole();
        $this->assertSame(['id' => $connection->id, 'account' => ['id' => $user->account_id, 'name' => 'Frutuoso e Luconi'], 'user' => ['id' => $user->id, 'name' => 'Ana Souza', 'email' => $user->email, 'role' => 'admin']], $body['connection']);
        // Só os hashes ficam no banco.
        $access = ApiToken::sole();
        $this->assertSame(['oauth', $connection->id, hash('sha256', $body['access_token'])], [$access->kind, $access->oauth_connection_id, $access->token_hash]);
        $this->assertTrue($access->expires_at->between(now()->addMinutes(59), now()->addMinutes(60)));
        $this->assertSame(hash('sha256', $body['refresh_token']), OauthRefreshToken::sole()->token_hash);
        $this->assertTrue(OauthRefreshToken::sole()->expires_at->between(now()->addDays(179), now()->addDays(180)));
        // Conectar entra no log de atividades, no nome de quem autorizou e sem nenhum token.
        $log = ActivityLog::where('action', 'oauth_connected')->sole();
        $this->assertSame([$user->id, $user->account_id], [$log->user_id, $log->account_id]);
        $this->assertStringNotContainsString($body['access_token'], json_encode($log->toArray()));
        // Nenhum registro de token no log (o access token é renovado a cada hora).
        $this->assertSame(0, ActivityLog::where('target_type', 'ApiToken')->count());

        $this->getJson('/api/v1/envelopes', $this->bearer($body['access_token']))->assertOk();

        // Código repetido: recusado e o que ele emitiu deixa de valer.
        $this->exchange($code, $verifier)->assertStatus(400)->assertJsonPath('error', 'invalid_grant');
        $this->assertNotNull($connection->fresh()->revoked_at);
        $this->assertSame('code_reuse', $connection->fresh()->revoke_reason);
        $this->getJson('/api/v1/envelopes', $this->bearer($body['access_token']))->assertUnauthorized();
    }

    public function test_wrong_verifier_redirect_uri_or_client_do_not_spend_the_code_and_it_expires_in_60_seconds(): void
    {
        $user = $this->admin();
        $verifier = Str::random(64);
        $code = $this->approve($user, $verifier);
        auth()->guard('web')->logout();

        $this->exchange($code, Str::random(64))->assertStatus(400)->assertJsonPath('error', 'invalid_grant');
        $this->exchange($code, $verifier, ['redirect_uri' => 'https://app.cliente.test/outro'])->assertStatus(400)->assertJsonPath('error', 'invalid_grant');
        $this->exchange($code, $verifier, ['code_verifier' => ''])->assertStatus(400)->assertJsonPath('error', 'invalid_request');
        // Outro aplicativo, com o próprio segredo.
        $mine = [$this->client, $this->clientSecret];
        $this->makeClient(['name' => 'Outro', 'redirect_uris' => [self::REDIRECT]]);
        $this->exchange($code, $verifier)->assertStatus(400)->assertJsonPath('error', 'invalid_grant');
        [$this->client, $this->clientSecret] = $mine;
        $this->assertNull(OauthAuthorization::sole()->consumed_at);

        $this->travel(OAuthServer::CODE_SECONDS + 1)->seconds();
        $this->exchange($code, $verifier)->assertStatus(400)->assertJsonPath('error', 'invalid_grant');
        $this->assertSame(0, OauthConnection::count());
    }

    public function test_client_authentication_basic_post_and_errors(): void
    {
        $user = $this->admin();
        $verifier = Str::random(64);
        $code = $this->approve($user, $verifier);
        auth()->guard('web')->logout();
        $data = ['grant_type' => 'authorization_code', 'code' => $code, 'redirect_uri' => self::REDIRECT, 'code_verifier' => $verifier];

        // Sem autenticação, segredo errado e aplicativo desativado: 401 invalid_client.
        $this->post(route('oauth.token'), $data, ['Accept' => 'application/json'])->assertStatus(401)->assertJsonPath('error', 'invalid_client');
        $res = $this->tokenRequest($data, true, 'odcs_errado')->assertStatus(401)->assertJsonPath('error', 'invalid_client');
        $this->assertStringStartsWith('Basic realm=', (string) $res->headers->get('WWW-Authenticate'));
        $this->assertNull($this->tokenRequest($data, false, 'odcs_errado')->assertStatus(401)->headers->get('WWW-Authenticate'));
        // Os dois jeitos ao mesmo tempo: recusado.
        $this->post(route('oauth.token'), $data + ['client_secret' => $this->clientSecret], [
            'Authorization' => 'Basic '.base64_encode($this->client->client_id.':'.$this->clientSecret), 'Accept' => 'application/json',
        ])->assertStatus(400)->assertJsonPath('error', 'invalid_request');
        $this->tokenRequest(['grant_type' => 'password'])->assertStatus(400)->assertJsonPath('error', 'unsupported_grant_type');
        $this->tokenRequest([])->assertStatus(400)->assertJsonPath('error', 'invalid_request');
        $this->assertNull(OauthAuthorization::sole()->consumed_at);

        // client_secret_post funciona.
        $this->tokenRequest($data, false)->assertOk()->assertJsonStructure(['access_token', 'refresh_token']);
        $this->client->update(['active' => false]);
        $this->tokenRequest(['grant_type' => 'refresh_token', 'refresh_token' => 'odrt_'.Str::random(48)])->assertStatus(401);
    }

    public function test_the_user_must_still_be_able_to_authorize_when_the_code_is_exchanged(): void
    {
        $user = $this->admin();
        $verifier = Str::random(64);
        $code = $this->approve($user, $verifier);
        auth()->guard('web')->logout();
        $user->update(['role' => 'sender']);
        $this->exchange($code, $verifier)->assertStatus(400)->assertJsonPath('error', 'invalid_grant');

        $user->update(['role' => 'admin']);
        $code = $this->approve($user->fresh(), $verifier);
        auth()->guard('web')->logout();
        $user->update(['status' => 'blocked']);
        $this->exchange($code, $verifier)->assertStatus(400)->assertJsonPath('error', 'invalid_grant');
        $this->assertSame(0, OauthConnection::count());
    }

    // ---------------------------------------------------------------- renovação

    public function test_refresh_rotates_the_token_and_reuse_after_the_grace_window_revokes_the_connection(): void
    {
        $user = $this->admin();
        $first = $this->connect($user);
        $refresh = fn (string $token) => $this->tokenRequest(['grant_type' => 'refresh_token', 'refresh_token' => $token]);

        $second = $refresh($first['refresh_token'])->assertOk()->json();
        $this->assertNotSame($first['refresh_token'], $second['refresh_token']);
        $this->assertNotSame($first['access_token'], $second['access_token']);
        $old = OauthRefreshToken::where('token_hash', hash('sha256', $first['refresh_token']))->sole();
        $new = OauthRefreshToken::where('token_hash', hash('sha256', $second['refresh_token']))->sole();
        $this->assertSame([$new->id, $old->id], [$old->replaced_by, $new->parent_id]);
        $this->assertNotNull($old->rotated_at);
        $this->getJson('/api/v1/envelopes', $this->bearer($second['access_token']))->assertOk();

        // Dois pedidos ao mesmo tempo (ou a resposta anterior perdida): o mesmo token, dentro da tolerância, é aceito.
        $this->travel(OAuthServer::REUSE_GRACE_SECONDS - 10)->seconds();
        $parallel = $refresh($first['refresh_token'])->assertOk()->json();
        $this->getJson('/api/v1/envelopes', $this->bearer($parallel['access_token']))->assertOk();

        // Fora da tolerância: reuso. A conexão inteira cai, com todos os tokens.
        $this->travel(20)->seconds();
        $refresh($first['refresh_token'])->assertStatus(400)->assertJsonPath('error', 'invalid_grant');
        $connection = OauthConnection::sole();
        $this->assertSame('reuse', $connection->revoke_reason);
        $this->assertSame(0, ApiToken::count());
        $refresh($second['refresh_token'])->assertStatus(400)->assertJsonPath('error', 'invalid_grant');
        $refresh($parallel['refresh_token'])->assertStatus(400);
        $this->getJson('/api/v1/envelopes', $this->bearer($second['access_token']))->assertUnauthorized();
        $this->assertSame(1, ActivityLog::where('action', 'oauth_disconnected')->count());
    }

    public function test_refresh_token_expires_after_180_days_without_use_and_follows_the_authorizing_admin(): void
    {
        $user = $this->admin();
        $tokens = $this->connect($user);
        $this->travel(OAuthServer::REFRESH_DAYS * 24 * 60 - 60)->minutes();
        $tokens = $this->tokenRequest(['grant_type' => 'refresh_token', 'refresh_token' => $tokens['refresh_token']])->assertOk()->json();
        // Cada renovação dá mais 180 dias.
        $this->travel(OAuthServer::REFRESH_DAYS + 1)->days();
        $this->tokenRequest(['grant_type' => 'refresh_token', 'refresh_token' => $tokens['refresh_token']])->assertStatus(400)->assertJsonPath('error', 'invalid_grant');

        // Quem autorizou deixou de ser administrador: a renovação desfaz a conexão.
        $this->travelBack();
        $other = $this->admin();
        $tokens = $this->connect($other);
        $other->update(['role' => 'viewer']);
        $this->getJson('/api/v1/envelopes', $this->bearer($tokens['access_token']))->assertUnauthorized();
        $this->tokenRequest(['grant_type' => 'refresh_token', 'refresh_token' => $tokens['refresh_token']])->assertStatus(400);
        $this->assertSame('user', OauthConnection::where('user_id', $other->id)->sole()->revoke_reason);
    }

    public function test_revoke_drops_the_connection_and_answers_200_for_unknown_tokens(): void
    {
        $user = $this->admin();
        $tokens = $this->connect($user);
        $this->post(route('oauth.revoke'), ['token' => 'odrt_'.Str::random(48)], ['Authorization' => 'Basic '.base64_encode($this->client->client_id.':'.$this->clientSecret)])->assertOk();
        $this->assertNull(OauthConnection::sole()->revoked_at);
        $this->post(route('oauth.revoke'), ['token' => $tokens['refresh_token']], ['Accept' => 'application/json'])->assertStatus(401)->assertJsonPath('error', 'invalid_client');

        // Token de outro aplicativo: recusado.
        $mine = [$this->client, $this->clientSecret];
        $this->makeClient(['name' => 'Outro']);
        $this->post(route('oauth.revoke'), ['token' => $tokens['access_token'], 'token_type_hint' => 'access_token'], ['Authorization' => 'Basic '.base64_encode($this->client->client_id.':'.$this->clientSecret)])
            ->assertStatus(400)->assertJsonPath('error', 'invalid_request');
        [$this->client, $this->clientSecret] = $mine;

        $this->post(route('oauth.revoke'), ['token' => $tokens['access_token'], 'token_type_hint' => 'access_token'], ['Authorization' => 'Basic '.base64_encode($this->client->client_id.':'.$this->clientSecret)])
            ->assertOk()->assertHeader('Pragma', 'no-cache');
        $connection = OauthConnection::sole();
        $this->assertSame('client', $connection->revoke_reason);
        $this->getJson('/api/v1/envelopes', $this->bearer($tokens['access_token']))->assertUnauthorized();
        $this->tokenRequest(['grant_type' => 'refresh_token', 'refresh_token' => $tokens['refresh_token']])->assertStatus(400);
    }

    // ---------------------------------------------------------------- API v1

    public function test_api_v1_with_the_oauth_token_checks_expiry_scopes_and_stopped_accounts(): void
    {
        $user = $this->admin();
        $tokens = $this->connect($user, ['scope' => 'account:read']);
        $h = $this->bearer($tokens['access_token']);
        $this->getJson('/api/v1/account', $h)->assertOk()->assertJsonPath('data.account.name', 'Frutuoso e Luconi');
        $res = $this->getJson('/api/v1/envelopes', $h)->assertForbidden()->assertJsonPath('code', 'insufficient_scope');
        $this->assertSame('Bearer error="insufficient_scope", scope="envelopes:read"', $res->headers->get('WWW-Authenticate'));
        $this->postJson('/api/v1/envelopes', [], $h)->assertForbidden()->assertJsonPath('code', 'insufficient_scope');
        $this->assertNotNull(OauthConnection::sole()->last_used_at);

        // Só com os envios parados, a leitura segue. Suspensa pela equipe: 403 com o código, sem derrubar a conexão.
        $user->account->forceFill(['status' => 'suspended', 'settings' => [Account::AWAITING_PLAN => ['reason' => 'free']]])->save();
        $this->getJson('/api/v1/account', $h)->assertOk()->assertJsonPath('data.plan.status', 'awaiting_plan')->assertJsonPath('data.usage.envelopes.limit', 0);
        $user->account->forceFill(['settings' => []])->save();
        $this->getJson('/api/v1/account', $h)->assertForbidden()->assertJsonPath('code', 'inactive');
        $user->account->update(['status' => 'active']);
        $user->update(['status' => 'blocked']);
        $this->getJson('/api/v1/account', $h)->assertForbidden()->assertJsonPath('code', 'inactive');
        $user->update(['status' => 'active']);
        $this->getJson('/api/v1/account', $h)->assertOk();
        $this->assertNull(OauthConnection::sole()->revoked_at);

        // Vencido: 401 com o WWW-Authenticate do Bearer.
        $this->travel(OAuthServer::ACCESS_SECONDS + 1)->seconds();
        $res = $this->getJson('/api/v1/account', $h)->assertUnauthorized()->assertJsonPath('message', 'Não autenticado.');
        $this->assertSame('Bearer error="invalid_token"', $res->headers->get('WWW-Authenticate'));
        // Aplicativo desativado pela equipe: os tokens deixam de valer.
        $fresh = $this->tokenRequest(['grant_type' => 'refresh_token', 'refresh_token' => $tokens['refresh_token']])->assertOk()->json();
        $this->getJson('/api/v1/account', $this->bearer($fresh['access_token']))->assertOk();
        $this->client->update(['active' => false]);
        $this->getJson('/api/v1/account', $this->bearer($fresh['access_token']))->assertUnauthorized();
    }

    public function test_personal_and_device_tokens_keep_working_as_before(): void
    {
        $user = $this->admin();
        [, $personal] = ApiToken::issue($user, 'ERP');
        [, $device] = ApiToken::issue($user, 'iPhone', 'device');
        $this->getJson('/api/v1/envelopes', $this->bearer($personal))->assertOk();
        $this->getJson('/api/v1/account', $this->bearer($personal))->assertOk()->assertJsonPath('data.user.role', 'admin');
        $this->getJson('/api/v1/envelopes', $this->bearer($device))->assertUnauthorized();
        $this->getJson('/api/app/me', $this->bearer($device))->assertOk();
        // O OAuth não abre as rotas do app do celular.
        $tokens = $this->connect($user);
        $this->getJson('/api/app/me', $this->bearer($tokens['access_token']))->assertUnauthorized();
        // Conta suspensa: o pessoal segue com 401 sem código; o do aparelho, 403 inactive.
        $user->account->update(['status' => 'suspended']);
        $this->getJson('/api/v1/envelopes', $this->bearer($personal))->assertUnauthorized()->assertJsonMissingPath('code');
        $this->getJson('/api/app/me', $this->bearer($device))->assertForbidden()->assertJsonPath('code', 'inactive');
        $this->getJson('/api/v1/envelopes', $this->bearer($tokens['access_token']))->assertForbidden()->assertJsonPath('code', 'inactive');
    }

    public function test_each_connection_has_its_own_rate_limit_bucket(): void
    {
        $user = $this->admin();
        $a = $this->connect($user);
        $b = $this->connect($user);
        [, $personal] = ApiToken::issue($user, 'ERP');
        foreach (range(1, 3) as $i) {
            $this->getJson('/api/v1/account', $this->bearer($a['access_token']))->assertOk();
        }
        $this->assertSame('116', $this->getJson('/api/v1/account', $this->bearer($a['access_token']))->headers->get('X-RateLimit-Remaining'));
        $this->assertSame('119', $this->getJson('/api/v1/account', $this->bearer($b['access_token']))->headers->get('X-RateLimit-Remaining'));
        $this->assertSame('119', $this->getJson('/api/v1/account', $this->bearer($personal))->headers->get('X-RateLimit-Remaining'));
    }

    // ---------------------------------------------------------------- cadastro e metadados

    /** Conta criada pelo cadastro do aplicativo: guarda a versão dos Termos do ODSign que a pessoa aceitou lá, se ele a manda. */
    public function test_an_account_created_by_the_app_keeps_the_terms_version_it_sent(): void
    {
        Setting::put('signup.plan_id', (string) Plan::factory()->create(['name' => 'Starter', 'price' => 0])->id);
        $this->client->forceFill(['can_provision' => true])->save();
        $provision = fn (string $id, array $extra = []) => $this->withBasicAuth($this->client->client_id, $this->clientSecret)
            ->post('/oauth/provision', $extra + ['email' => "{$id}@cliente.test", 'name' => 'Ana Lima', 'external_id' => $id]);
        $accepted = fn (string $id) => User::where('email', "{$id}@cliente.test")->sole()->account->setting('signup');

        $provision('com-aceite', ['terms_version' => LegalInfo::VERSION])->assertOk()->assertJsonPath('provisioned', 'created');
        $this->assertSame(LegalInfo::VERSION, $accepted('com-aceite')['terms']);
        $this->assertNotEmpty($accepted('com-aceite')['at']);

        $provision('sem-aceite')->assertOk()->assertJsonPath('provisioned', 'created');
        $this->assertArrayNotHasKey('terms', $accepted('sem-aceite'));

        $provision('errado', ['terms_version' => '<b>2.18</b>'])->assertStatus(400)->assertJsonPath('error', 'invalid_request');
        $this->assertFalse(User::where('email', 'errado@cliente.test')->exists());
    }

    public function test_metadata_and_the_client_command(): void
    {
        $meta = $this->getJson('/.well-known/oauth-authorization-server')->assertOk()->json();
        $issuer = OAuthServer::issuer();
        $this->assertSame([$issuer, $issuer.'/oauth/authorize', $issuer.'/oauth/token', $issuer.'/oauth/revoke'], [$meta['issuer'], $meta['authorization_endpoint'], $meta['token_endpoint'], $meta['revocation_endpoint']]);
        $this->assertSame(['code'], $meta['response_types_supported']);
        $this->assertSame(['S256'], $meta['code_challenge_methods_supported']);
        $this->assertTrue($meta['authorization_response_iss_parameter_supported']);
        $this->assertSame(array_keys(OAuthServer::SCOPES), $meta['scopes_supported']);

        $this->assertSame(1, Artisan::call('oauth:client', ['name' => 'Sem retorno']));
        $this->assertSame(1, Artisan::call('oauth:client', ['name' => 'Inseguro', '--redirect' => ['http://exemplo.test/cb']]));
        $this->assertSame(0, Artisan::call('oauth:client', ['name' => 'Aplicativo Exemplo Homologação', '--redirect' => ['https://hml.cliente.test/api/v1/odsign/oauth/callback'], '--events-url' => 'https://hml.cliente.test/api/v1/webhooks/odsign']));
        $output = Artisan::output();
        $client = OauthClient::where('name', 'Aplicativo Exemplo Homologação')->sole();
        preg_match('/client_secret \(mostrado só agora\): (odcs_\S+)/', $output, $m);
        $this->assertTrue($client->verifySecret($m[1]));
        $this->assertStringContainsString($client->client_id, $output);
        $this->assertNotNull($client->events_secret);
        $this->assertStringNotContainsString($m[1], json_encode(ActivityLog::all()->toArray()));

        $this->assertSame(0, Artisan::call('oauth:client', ['--rotate' => $client->client_id]));
        $this->assertFalse($client->fresh()->verifySecret($m[1]));
        $this->assertSame(0, Artisan::call('oauth:client', ['--list' => true]));
        $this->assertStringContainsString('Aplicativo Exemplo Homologação', Artisan::output());
    }
}
