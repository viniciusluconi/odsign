<?php

namespace Tests\Feature;

use App\Http\Controllers\Auth\GoogleController;
use App\Http\Controllers\Auth\LoginController;
use App\Models\ActivityLog;
use App\Models\AppLogin;
use App\Models\Feature;
use App\Models\FeatureOverride;
use App\Models\Integration;
use App\Models\User;
use App\Models\UserDevice;
use App\Models\UserIdentity;
use App\Services\Auth\AppLogins;
use App\Services\Auth\GoogleLogin;
use App\Services\Auth\GoogleOAuth;
use App\Services\Auth\GoogleProfile;
use App\Services\FeatureManager;
use Closure;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\LoginHelpers;
use Tests\TestCase;

/**
 * Continuar com o Google (docs/estrategia-login.md, fase 2): ida pelo OAuth com PKCE, volta com o
 * id_token e as regras de vínculo de App\Services\Auth\GoogleLogin. O Google é sempre simulado (Http::fake).
 */
class GoogleLoginTest extends TestCase
{
    use LoginHelpers;

    protected const CLIENT = '123456789-abc.apps.googleusercontent.com';

    /** Claims do próximo id_token (ou a resposta de erro do Google, para o teste do Superadmin). */
    protected array $claims = [];

    protected ?array $tokenError = null;

    /** Sem conexão com o Google (tempo esgotado). */
    protected bool $offline = false;

    protected function setUp(): void
    {
        parent::setUp();
        // Endereço do app fixo em https (o do .env pode ser http://localhost): o retorno do Google segue o esquema dele.
        config(['app.url' => 'https://app.odsign.test']);
        // Um único stub do Google por teste (o primeiro stub que casa responde): o conteúdo vem das propriedades.
        Http::fake(['oauth2.googleapis.com/token' => function () {
            if ($this->offline) {
                throw new ConnectionException('cURL error 28: Operation timed out');
            }

            return $this->tokenError
                ? Http::response($this->tokenError[0], $this->tokenError[1])
                : Http::response(['access_token' => 'nao-guardado', 'id_token' => self::jwt($this->claims)]);
        }]);
    }

    protected function googleReady(): void
    {
        Integration::create(['type' => 'google', 'active' => true, 'credentials' => ['client_id' => self::CLIENT, 'client_secret' => 'GOCSPX-segredo']]);
    }

    protected static function jwt(array $claims): string
    {
        $b64 = fn (array $a) => rtrim(strtr(base64_encode((string) json_encode($a)), '+/', '-_'), '=');

        return $b64(['alg' => 'RS256', 'typ' => 'JWT']).'.'.$b64($claims).'.assinatura';
    }

    /** Ida ao Google a partir do login (ou do cadastro) e volta com o id_token destes dados. */
    protected function viaGoogle(array $claims, string $from = 'login'): TestResponse
    {
        if ($from === 'signup') {
            $this->get(route('signup'))->assertOk();
        } else {
            $this->startLogin();
        }
        $go = $this->get(route('google.redirect', $from === 'signup' ? ['para' => 'cadastro'] : []))->assertRedirect()->headers->get('Location');
        $this->assertStringStartsWith(GoogleOAuth::AUTH_URL.'?', $go);
        parse_str((string) parse_url($go, PHP_URL_QUERY), $q);
        $this->claims = $claims + ['iss' => 'https://accounts.google.com', 'aud' => self::CLIENT, 'exp' => now()->addHour()->getTimestamp(), 'email_verified' => true];

        return $this->get(route('google.callback', ['state' => $q['state'], 'code' => '4/codigo-do-google']));
    }

    public function test_the_button_needs_the_integration_and_the_trip_uses_pkce_and_the_app_callback(): void
    {
        $this->get(route('login'))->assertInertia(fn ($p) => $p->where('google', false));
        $this->get(route('google.redirect'))->assertRedirect(route('login'))->assertSessionHas('error');

        $this->googleReady();
        $this->get(route('login'))->assertInertia(fn ($p) => $p->where('google', true));
        $go = $this->get(route('google.redirect', ['email' => 'pessoa@empresa.test']))->headers->get('Location');
        parse_str((string) parse_url($go, PHP_URL_QUERY), $q);
        $this->assertSame([self::CLIENT, 'code', 'openid email profile', 'S256', 'select_account'], [$q['client_id'], $q['response_type'], $q['scope'], $q['code_challenge_method'], $q['prompt']]);
        $this->assertArrayNotHasKey('login_hint', $q, 'nenhum dado da pessoa vai ao Google na ida');
        $this->assertSame('https://'.$this->appHost().'/google/retorno', $q['redirect_uri']);
        $this->assertSame(GoogleOAuth::redirectUri(), $q['redirect_uri']);

        $user = User::factory()->create();
        UserIdentity::create(['user_id' => $user->id, 'provider' => 'google', 'subject' => 'sub-1', 'email' => $user->email, 'linked_at' => now()]);
        $this->viaGoogle(['sub' => 'sub-1', 'email' => $user->email]);
        // A troca do código leva o verificador do PKCE que corresponde ao desafio da ida.
        Http::assertSent(function (HttpRequest $r) {
            parse_str($r->body(), $form);

            return str_contains($r->url(), 'oauth2.googleapis.com/token') && $form['grant_type'] === 'authorization_code' && strlen($form['code_verifier']) === 64 && $form['redirect_uri'] === GoogleOAuth::redirectUri();
        });
    }

    public function test_the_android_app_login_offers_google_without_the_sms_code_and_returns_to_the_app(): void
    {
        $this->googleReady();
        $user = User::factory()->create();
        UserIdentity::create(['user_id' => $user->id, 'provider' => 'google', 'subject' => 'sub-android', 'email' => $user->email, 'linked_at' => now()]);
        $verifier = Str::random(64);
        $this->get(route('mobile.login', ['challenge' => AppLogins::challengeFor($verifier), 'method' => 'S256', 'aparelho' => 'Pixel', 'plataforma' => 'android']))
            ->assertRedirect(route('login'));
        $this->get(route('login'))->assertInertia(fn ($p) => $p->where('google', true)->where('sms', false)->where('signup', false));
        $this->post(route('login.sms'), ['email' => $user->email])->assertSessionHasErrors('email');

        $go = $this->get(route('google.redirect'))->assertRedirect()->headers->get('Location');
        $this->assertStringStartsWith(GoogleOAuth::AUTH_URL.'?', $go);
        parse_str((string) parse_url($go, PHP_URL_QUERY), $q);
        $this->claims = ['sub' => 'sub-android', 'email' => $user->email, 'iss' => 'https://accounts.google.com', 'aud' => self::CLIENT, 'exp' => now()->addHour()->getTimestamp(), 'email_verified' => true];
        $callback = (string) $this->get(route('google.callback', ['state' => $q['state'], 'code' => '4/codigo-do-google']))->headers->get('Location');
        $this->assertStringStartsWith(AppLogins::CALLBACK.'?code=', $callback);
        $this->assertGuest();
        parse_str((string) parse_url($callback, PHP_URL_QUERY), $back);
        $this->postJson('/api/app/sessions', ['code' => $back['code'], 'code_verifier' => $verifier, 'device' => ['platform' => 'android']])->assertCreated();
        $this->assertSame('android', UserDevice::sole()->platform);
        $this->assertSame('google', AppLogin::sole()->method);
    }

    public function test_a_google_email_without_an_odsign_user_gets_the_neutral_message_in_the_android_app(): void
    {
        $this->googleReady();
        $this->get(route('mobile.login', ['challenge' => AppLogins::challengeFor(Str::random(64)), 'method' => 'S256', 'plataforma' => 'android']));
        $go = $this->get(route('google.redirect'))->headers->get('Location');
        parse_str((string) parse_url($go, PHP_URL_QUERY), $q);
        $this->claims = ['sub' => 'sub-novo', 'email' => 'ninguem@gmail.com', 'iss' => 'https://accounts.google.com', 'aud' => self::CLIENT, 'exp' => now()->addHour()->getTimestamp(), 'email_verified' => true];
        $this->get(route('google.callback', ['state' => $q['state'], 'code' => '4/codigo']))->assertRedirect(route('login'));
        $error = mb_strtolower((string) session('error'));
        $this->assertNotSame('', $error);
        foreach (['cadastr', 'grátis', 'plano', 'contrat'] as $word) {
            $this->assertStringNotContainsString($word, $error, 'sem caminho de cadastro nem de contratação no app');
        }
        $this->assertNull(session(GoogleController::SIGNUP), 'o app não leva ao cadastro');
        $this->assertSame(0, User::where('email', 'ninguem@gmail.com')->count());
    }

    public function test_a_linked_google_account_enters_through_the_app_without_storing_tokens(): void
    {
        $this->googleReady();
        $user = User::factory()->create(['last_login_at' => now()->subDay()]);
        UserIdentity::create(['user_id' => $user->id, 'provider' => 'google', 'subject' => 'sub-1', 'email' => 'antigo@gmail.com', 'linked_at' => now()]);

        // O e-mail mudou no Google: o vínculo pelo "sub" continua valendo.
        $response = $this->viaGoogle(['sub' => 'sub-1', 'email' => 'novo@gmail.com']);
        $this->entered($response)->assertRedirect(route('home'));
        $this->assertAuthenticatedAs($user);
        $this->assertStringContainsString('(Google)', (string) ActivityLog::where('action', 'login')->latest('id')->value('description'));
        $this->assertNotNull(UserIdentity::sole()->last_used_at);
        $this->assertSame($user->email, $user->fresh()->email);
    }

    public function test_an_invited_user_who_never_entered_is_linked_and_the_admin_password_stops_working(): void
    {
        $this->googleReady();
        $user = User::factory()->create(['email' => 'convidada@empresa.test', 'password' => '123456', 'last_login_at' => null]);

        $response = $this->viaGoogle(['sub' => 'sub-2', 'email' => 'Convidada@Empresa.test', 'hd' => 'empresa.test']);
        $this->entered($response);
        $this->assertAuthenticatedAs($user);
        $identity = UserIdentity::sole();
        $this->assertSame([$user->id, 'sub-2', 'convidada@empresa.test', 'empresa.test'], [$identity->user_id, $identity->subject, $identity->email, $identity->hosted_domain]);
        $this->assertFalse(Hash::check('123456', $user->fresh()->password), 'só o dono do e-mail fica com o acesso');
        $this->assertTrue(ActivityLog::where('action', 'google_linked')->exists());
    }

    public function test_an_account_already_used_confirms_once_with_the_password_or_the_sms_code(): void
    {
        $this->googleReady();
        $user = User::factory()->create(['email' => 'ana@empresa.test', 'password' => '123456', 'last_login_at' => now()->subWeek(), 'phone' => '5511987654321', 'phone_verified_at' => now()]);

        $this->viaGoogle(['sub' => 'sub-3', 'email' => 'ana@empresa.test'])->assertRedirect(route('google.confirm'));
        $this->assertSame(0, UserIdentity::count(), 'nada é vinculado antes da confirmação');
        $this->get(route('google.confirm'))->assertInertia(fn ($p) => $p->component('Auth/GoogleConfirm')->where('email', 'ana@empresa.test')->where('sms', null));
        $this->inertiaPost(route('google.confirm.password'), ['password' => 'errada'])->assertSessionHasErrors('password');
        $response = $this->inertiaPost(route('google.confirm.password'), ['password' => '123456']);
        $this->entered($response);
        $this->assertAuthenticatedAs($user);
        $this->assertSame('sub-3', UserIdentity::sole()->subject);
        $this->assertTrue(Hash::check('123456', $user->fresh()->password), 'a senha continua valendo');

        // Da segunda vez em diante, entra direto.
        $this->post($this->appUrl('/logout'));
        $this->entered($this->viaGoogle(['sub' => 'sub-3', 'email' => 'ana@empresa.test']));
        $this->assertAuthenticatedAs($user);

        // Com o SMS pronto, a confirmação também vale pelo código no celular confirmado.
        $this->post($this->appUrl('/logout'));
        UserIdentity::query()->delete();
        $this->smsReady(['login_code']);
        $this->viaGoogle(['sub' => 'sub-4', 'email' => 'ana@empresa.test'])->assertRedirect(route('google.confirm'));
        $this->get(route('google.confirm'))->assertInertia(fn ($p) => $p->where('sms', '+55 11 •••••-4321'));
        $this->post(route('google.confirm.sms'))->assertSessionHas('success');
        $this->inertiaPost(route('google.confirm.code'), ['code' => $this->lastSmsCode() === '000000' ? '111111' : '000000'])->assertSessionHasErrors('code');
        $this->entered($this->inertiaPost(route('google.confirm.code'), ['code' => $this->lastSmsCode()]));
        $this->assertAuthenticatedAs($user);
        $this->assertSame('sub-4', UserIdentity::sole()->subject);
    }

    public function test_the_superadmin_enters_with_google_under_the_same_rules(): void
    {
        $this->googleReady();
        $sa = User::factory()->superadmin()->create(['email' => 'equipe@odsign.test', 'password' => '123456', 'last_login_at' => now()->subWeek()]);

        // Conta já usada: confirma uma vez com a senha (o código por SMS não vale para o Superadmin).
        $this->viaGoogle(['sub' => 'sub-sa', 'email' => 'equipe@odsign.test'])->assertRedirect(route('google.confirm'));
        $this->get(route('google.confirm'))->assertInertia(fn ($p) => $p->where('sms', null));
        $this->entered($this->inertiaPost(route('google.confirm.password'), ['password' => '123456']));
        $this->assertAuthenticatedAs($sa);
        $this->assertSame([$sa->id, 'sub-sa'], [UserIdentity::sole()->user_id, UserIdentity::sole()->subject]);

        // Da segunda vez em diante, entra direto; o vínculo aparece em Segurança.
        $this->post($this->appUrl('/logout'));
        $this->entered($this->viaGoogle(['sub' => 'sub-sa', 'email' => 'equipe@odsign.test']));
        $this->assertAuthenticatedAs($sa);
        $this->get($this->appUrl('/configuracoes/seguranca'))->assertInertia(fn ($p) => $p->where('logins.google.email', 'equipe@odsign.test'));
    }

    public function test_an_unknown_email_signs_up_with_the_google_data_and_the_sms_code(): void
    {
        $this->googleReady();
        $this->signupReady();
        $this->viaGoogle(['sub' => 'sub-5', 'email' => 'nova@gmail.com', 'name' => 'Nova Pessoa', 'given_name' => 'Nova', 'family_name' => 'Pessoa'], 'signup')->assertRedirect(route('signup'));
        $this->get(route('signup'))->assertInertia(fn ($p) => $p->where('step', 'email')->where('google.email', 'nova@gmail.com'));

        // O e-mail é o confirmado pelo Google, mesmo que chegue outro.
        $this->inertiaPost(route('signup.start'), ['email' => 'outro@empresa.test']);
        $this->get(route('signup'))->assertInertia(fn ($p) => $p->where('step', 'details')->where('email', 'nova@gmail.com')->where('details.first_name', 'Nova'));
        $this->inertiaPost(route('signup.details'), ['first_name' => 'Nova', 'last_name' => 'Pessoa', 'phone' => '(11) 98765-4321'])->assertSessionHasNoErrors();
        $response = $this->inertiaPost(route('signup.verify'), ['code' => $this->lastSmsCode()]);
        $this->entered($response);

        $user = User::where('email', 'nova@gmail.com')->sole();
        $this->assertAuthenticatedAs($user);
        $this->assertNotNull($user->email_verified_at);
        $this->assertNotNull($user->phone_verified_at);
        $this->assertSame([$user->id, 'sub-5'], [UserIdentity::sole()->user_id, UserIdentity::sole()->subject]);
        $this->assertFalse(User::where('email', 'outro@empresa.test')->exists());
    }

    public function test_refusals_keep_people_on_the_login_with_the_reason(): void
    {
        $this->googleReady();
        $this->viaGoogle(['sub' => 'x', 'email' => 'a@b.test', 'email_verified' => false])->assertRedirect(route('login'))->assertSessionHas('error', 'O Google não confirmou este e-mail. Entre com o e-mail e a senha.');

        $blocked = User::factory()->create(['status' => 'blocked']);
        $this->viaGoogle(['sub' => 'b', 'email' => $blocked->email])->assertSessionHas('error', 'Usuário bloqueado.');

        $off = User::factory()->create();
        app(FeatureManager::class)->sync();
        FeatureOverride::create(['scope' => 'user', 'scope_id' => $off->id, 'feature_key' => 'login.google', 'enabled' => false]);
        app(FeatureManager::class)->flush();
        $this->viaGoogle(['sub' => 'off', 'email' => $off->email])->assertSessionHas('error');
        $this->assertSame(0, UserIdentity::count());

        // Sem cadastro público, e-mail desconhecido não cria nada.
        $this->viaGoogle(['sub' => 'novo', 'email' => 'ninguem@empresa.test'])->assertSessionHas('error');
        $this->assertGuest();

        // Volta com outro state (aberta em outro navegador) ou cancelada no Google.
        $this->startLogin();
        $this->get(route('google.redirect'));
        $this->get(route('google.callback', ['state' => 'outro', 'code' => 'x']))->assertSessionHas('error', 'A conexão com o Google expirou. Tente de novo.');
        $go = $this->get(route('google.redirect'))->headers->get('Location');
        parse_str((string) parse_url($go, PHP_URL_QUERY), $q);
        $this->get(route('google.callback', ['state' => $q['state'], 'error' => 'access_denied']))->assertSessionHas('error', 'Entrada com o Google cancelada.');
    }

    public function test_security_shows_and_unlinks_the_google_account(): void
    {
        $this->googleReady();
        $user = User::factory()->create(['phone_verified_at' => now()]);
        UserIdentity::create(['user_id' => $user->id, 'provider' => 'google', 'subject' => 'sub-9', 'email' => 'eu@gmail.com', 'linked_at' => now()]);
        $this->actingAs($user)->get($this->appUrl('/configuracoes/seguranca'))->assertInertia(fn ($p) => $p->component('Settings/Security')->where('logins.google.email', 'eu@gmail.com')->missing('logins.superadmin'));
        $this->delete($this->appUrl('/configuracoes/perfil/google'))->assertSessionHas('success');
        $this->assertSame(0, UserIdentity::count());
        $this->assertTrue(ActivityLog::where('action', 'google_unlinked')->exists());
    }

    public function test_the_superadmin_tests_the_credentials_without_anyone_logging_in(): void
    {
        $sa = User::factory()->superadmin()->create();
        $this->actingAs($sa)->put($this->appUrl('/superadmin/integracoes/google'), ['active' => true, 'credentials' => ['client_id' => ' '.self::CLIENT.' ', 'client_secret' => 'GOCSPX-segredo']])->assertSessionHas('success');
        $this->assertSame(self::CLIENT, Integration::where('type', 'google')->sole()->credential('client_id'));

        $this->tokenError = [['error' => 'invalid_grant'], 400];
        $this->post($this->appUrl('/superadmin/integracoes/google/testar'))->assertSessionHas('success');
        $this->assertTrue((bool) Integration::where('type', 'google')->sole()->last_test_ok);

        $this->tokenError = [['error' => 'invalid_client'], 401];
        $this->post($this->appUrl('/superadmin/integracoes/google/testar'))->assertSessionHas('error');
        $this->assertFalse((bool) Integration::where('type', 'google')->sole()->last_test_ok);

        // O Client secret nunca volta inteiro: tela mascarada, mensagens e o último erro sem ele.
        $this->assertStringNotContainsString('GOCSPX-segredo', (string) session('error'));
        $this->assertStringNotContainsString('GOCSPX-segredo', (string) Integration::where('type', 'google')->sole()->last_error);
        $this->get($this->appUrl('/superadmin/integracoes'))->assertDontSee('GOCSPX-segredo')
            ->assertInertia(fn ($p) => $p->where('integrations.google.credentials.client_secret', '••••redo')->where('integrations.google.credentials.client_id', self::CLIENT));
        // Salvar com o valor mascarado mantém o segredo.
        $this->put($this->appUrl('/superadmin/integracoes/google'), ['active' => true, 'credentials' => ['client_id' => self::CLIENT, 'client_secret' => '••••redo']])->assertSessionHas('success');
        $this->assertSame('GOCSPX-segredo', Integration::where('type', 'google')->sole()->credential('client_secret'));

        // Só o Superadmin (fora do "acessar como") mexe na integração.
        $this->actingAs(User::factory()->create())->post($this->appUrl('/superadmin/integracoes/google/testar'))->assertForbidden();
        $this->actingAs($sa)->withSession(['impersonator_id' => $sa->id])->post($this->appUrl('/superadmin/integracoes/google/testar'))->assertForbidden();
    }

    public function test_only_a_valid_id_token_for_this_client_enters_and_google_failures_become_clear_messages(): void
    {
        $this->googleReady();
        $user = User::factory()->create(['last_login_at' => now()->subDay()]);
        UserIdentity::create(['user_id' => $user->id, 'provider' => 'google', 'subject' => 'sub-1', 'email' => $user->email, 'linked_at' => now()]);
        $refused = 'O Google não confirmou a entrada. Tente de novo.';
        foreach ([
            'outro emissor' => ['iss' => 'https://accounts.evil.test'],
            'outro Client ID' => ['aud' => '999-outro.apps.googleusercontent.com'],
            'vencido' => ['exp' => now()->subMinutes(5)->getTimestamp()],
            'sem sub' => ['sub' => ''],
            'sem e-mail' => ['email' => ''],
        ] as $case => $claims) {
            $this->viaGoogle($claims + ['sub' => 'sub-1', 'email' => $user->email])->assertRedirect(route('login'))->assertSessionHas('error', $refused);
            $this->assertGuest();
            $this->assertGuest();
        }

        // Erro do Google na troca do código e falha de rede: mensagens claras, sem o Client secret.
        $this->tokenError = [['error' => 'invalid_grant', 'error_description' => 'Bad Request'], 400];
        $this->viaGoogle(['sub' => 'sub-1', 'email' => $user->email])->assertSessionHas('error', $refused);
        $this->tokenError = null;
        $this->offline = true;
        $this->viaGoogle(['sub' => 'sub-1', 'email' => $user->email])->assertSessionHas('error', 'Não conseguimos falar com o Google agora. Tente de novo em instantes.');
        $this->assertStringNotContainsString('GOCSPX', (string) session('error'));
        $this->assertGuest();

        // O state vale uma vez: repetir o mesmo retorno não entra.
        $this->offline = false;
        $this->startLogin();
        $go = $this->get(route('google.redirect'))->headers->get('Location');
        parse_str((string) parse_url($go, PHP_URL_QUERY), $q);
        $this->claims = ['iss' => 'accounts.google.com', 'aud' => self::CLIENT, 'exp' => now()->addHour()->getTimestamp(), 'sub' => 'sub-1', 'email' => $user->email, 'email_verified' => true];
        $this->entered($this->get(route('google.callback', ['state' => $q['state'], 'code' => 'c'])));
        $this->assertAuthenticated();
        auth()->guard('web')->logout();
        $this->get(route('google.callback', ['state' => $q['state'], 'code' => 'c']))->assertSessionHas('error', 'A conexão com o Google expirou. Tente de novo.');
        $this->assertGuest();

        // Passados os 10 minutos, o state da ida não vale mais.
        $this->startLogin();
        $go = $this->get(route('google.redirect'))->headers->get('Location');
        parse_str((string) parse_url($go, PHP_URL_QUERY), $q);
        $this->travel(GoogleController::PENDING_MINUTES + 1)->minutes();
        $this->get(route('google.callback', ['state' => $q['state'], 'code' => 'c']))->assertSessionHas('error', 'A conexão com o Google expirou. Tente de novo.');
        $this->assertGuest();

        // Nada do Google fica guardado na sessão.
        $this->assertStringNotContainsString('nao-guardado', (string) json_encode(session()->all()));
    }

    public function test_suspended_accounts_deleted_users_and_another_google_are_refused_without_a_session(): void
    {
        $this->googleReady();
        $link = fn (User $u, string $sub) => UserIdentity::create(['user_id' => $u->id, 'provider' => 'google', 'subject' => $sub, 'email' => $u->email, 'linked_at' => now()]);

        $suspended = User::factory()->create(['last_login_at' => now()->subDay()]);
        $suspended->account->update(['status' => 'suspended']);
        $link($suspended, 'sub-s');
        $this->viaGoogle(['sub' => 'sub-s', 'email' => $suspended->email])->assertRedirect(route('login'))->assertSessionHas('error', LoginController::NOTICES['suspensa']);
        // Na tela de entrada, o motivo fica fixo no cartão (prop notice), sem o toast que some.
        $this->get(route('login'))->assertInertia(fn ($p) => $p->where('notice.text', LoginController::NOTICES['suspensa'])->where('notice.tone', 'warning')->where('flash.error', null));

        $deleted = User::factory()->create(['last_login_at' => now()->subDay()]);
        $link($deleted, 'sub-d');
        $deleted->delete();
        $this->viaGoogle(['sub' => 'sub-d', 'email' => $deleted->email])->assertSessionHas('error', 'Não encontramos a conta ligada a este Google. Fale com o suporte.');
        $gone = User::factory()->create(['last_login_at' => null]);
        $gone->delete();
        $this->viaGoogle(['sub' => 'sub-g', 'email' => $gone->email])->assertSessionHas('error', 'Este e-mail pertence a uma conta excluída. Fale com o suporte.');
        $this->assertFalse(UserIdentity::where('subject', 'sub-g')->exists(), 'excluído não ganha vínculo');

        // Outro Google com o mesmo e-mail (domínio comprado por outra pessoa): o vínculo antigo continua.
        $ana = User::factory()->create(['last_login_at' => null]);
        $link($ana, 'sub-antigo');
        $this->viaGoogle(['sub' => 'sub-novo', 'email' => $ana->email])->assertSessionHas('error', GoogleLogin::OTHER_GOOGLE);
        $this->assertSame('sub-antigo', $ana->identities()->sole()->subject);
        $this->assertGuest();
        $this->assertGuest();
    }

    public function test_on_an_account_awaiting_a_plan_only_the_administrator_enters_with_google(): void
    {
        $this->googleReady();
        $link = fn (User $u, string $sub) => UserIdentity::create(['user_id' => $u->id, 'provider' => 'google', 'subject' => $sub, 'email' => $u->email, 'linked_at' => now()]);
        // Como no login com senha: o administrador entra só para contratar.
        $admin = User::factory()->create(['last_login_at' => now()->subDay()]);
        $admin->account->suspendAwaitingPlan('free');
        $member = User::factory()->role('sender')->create(['account_id' => $admin->account_id, 'last_login_at' => now()->subDay()]);
        $link($member, 'sub-m');
        $link($admin, 'sub-a');
        $this->viaGoogle(['sub' => 'sub-m', 'email' => $member->email])->assertSessionHas('error', LoginController::NOTICES['plano']);
        $this->assertGuest();
        $this->assertGuest();
        $this->entered($this->viaGoogle(['sub' => 'sub-a', 'email' => $admin->email]));
        $this->assertAuthenticatedAs($admin);
    }

    public function test_concurrent_returns_and_a_google_linked_elsewhere_never_become_errors(): void
    {
        $this->googleReady();
        $this->signupReady();
        $logins = app(GoogleLogin::class);

        // Dois vínculos iguais ao mesmo tempo: o segundo esbarra no índice único e não muda nada (nem a senha de novo).
        $profile = GoogleProfile::fromClaims(['sub' => 'sub-r', 'email' => 'rui@empresa.test', 'email_verified' => true]);
        $rui = User::factory()->create(['email' => 'rui@empresa.test', 'last_login_at' => null]);
        $this->assertNotNull($logins->link($rui, $profile, fresh: true));
        $hash = $rui->fresh()->password;
        $this->assertNull($logins->link($rui->fresh(), $profile, fresh: true));
        $this->assertSame($hash, $rui->fresh()->password);
        $this->assertNull($logins->link(User::factory()->create(), $profile), 'o mesmo Google não liga em dois usuários');
        $this->assertSame(1, UserIdentity::count());
        $this->assertSame(1, ActivityLog::where('action', 'google_linked')->count());

        // Conta já usada: durante a confirmação, ela ganhou outro Google ou este Google foi ligado a outro usuário.
        $ana = User::factory()->create(['email' => 'ana@empresa.test', 'password' => '123456', 'last_login_at' => now()->subWeek()]);
        $this->viaGoogle(['sub' => 'sub-a', 'email' => 'ana@empresa.test'])->assertRedirect(route('google.confirm'));
        UserIdentity::create(['user_id' => $ana->id, 'provider' => 'google', 'subject' => 'sub-outro', 'email' => 'ana@gmail.com', 'linked_at' => now()]);
        $this->post(route('google.confirm.password'), ['password' => '123456'])->assertRedirect(route('login'))->assertSessionHas('error', GoogleLogin::OTHER_GOOGLE);
        $this->assertGuest();
        $this->assertSame('sub-outro', $ana->identities()->sole()->subject);

        $bia = User::factory()->create(['email' => 'bia@empresa.test', 'password' => '123456', 'last_login_at' => now()->subWeek()]);
        $this->viaGoogle(['sub' => 'sub-b', 'email' => 'bia@empresa.test'])->assertRedirect(route('google.confirm'));
        UserIdentity::create(['user_id' => User::factory()->create()->id, 'provider' => 'google', 'subject' => 'sub-b', 'email' => 'bia@empresa.test', 'linked_at' => now()]);
        $this->post(route('google.confirm.password'), ['password' => '123456'])->assertRedirect(route('login'))->assertSessionHas('error', GoogleLogin::TAKEN);
        $this->assertSame(0, $bia->identities()->count());
        $this->assertGuest();

        // Cadastro pelo Google: este Google foi ligado a outro usuário antes do código. A conta nasce, sem o vínculo.
        $this->viaGoogle(['sub' => 'sub-c', 'email' => 'nova@gmail.com', 'given_name' => 'Nova', 'family_name' => 'Pessoa'], 'signup');
        $this->inertiaPost(route('signup.start'), ['email' => 'nova@gmail.com']);
        $this->inertiaPost(route('signup.details'), ['first_name' => 'Nova', 'last_name' => 'Pessoa', 'phone' => '(11) 98765-4321'])->assertSessionHasNoErrors();
        $other = User::factory()->create();
        UserIdentity::create(['user_id' => $other->id, 'provider' => 'google', 'subject' => 'sub-c', 'email' => 'nova@gmail.com', 'linked_at' => now()]);
        $this->entered($this->inertiaPost(route('signup.verify'), ['code' => $this->lastSmsCode()]));
        $nova = User::where('email', 'nova@gmail.com')->sole();
        $this->assertAuthenticatedAs($nova);
        $this->assertSame(0, $nova->identities()->count());
        $this->assertSame($other->id, UserIdentity::where('subject', 'sub-c')->sole()->user_id);
        $this->post($this->appUrl('/logout'));

        // Convite que nunca entrou, com o outro retorno gravando o mesmo vínculo no meio: entra, sem erro 500.
        $lia = User::factory()->create(['email' => 'lia@empresa.test', 'last_login_at' => null]);
        $racing = new class extends GoogleLogin
        {
            public ?Closure $before = null;

            protected function createLink(User $user, GoogleProfile $profile, bool $fresh): UserIdentity
            {
                if ($before = $this->before) {
                    $this->before = null;
                    $before();
                }

                return parent::createLink($user, $profile, $fresh);
            }
        };
        $racing->before = fn () => UserIdentity::create(['user_id' => $lia->id, 'provider' => 'google', 'subject' => 'sub-l', 'email' => $lia->email, 'linked_at' => now()]);
        $this->app->instance(GoogleLogin::class, $racing);
        $this->entered($this->viaGoogle(['sub' => 'sub-l', 'email' => 'lia@empresa.test']));
        $this->assertAuthenticatedAs($lia);
        $this->assertSame(1, $lia->identities()->count());
    }

    public function test_when_the_google_signup_expires_the_signup_asks_for_a_password_and_does_not_link(): void
    {
        $this->googleReady();
        $this->signupReady();
        $this->viaGoogle(['sub' => 'sub-6', 'email' => 'lenta@gmail.com', 'given_name' => 'Lenta', 'family_name' => 'Silva'], 'signup');
        $this->inertiaPost(route('signup.start'), ['email' => 'lenta@gmail.com']);
        $this->inertiaPost(route('signup.details'), ['first_name' => 'Lenta', 'last_name' => 'Silva', 'phone' => '(11) 98765-4322'])->assertSessionHasNoErrors();
        $code = $this->lastSmsCode();

        // Passados os 30 minutos da sessão signup.google, o código não cria a conta com a senha que ninguém conhece.
        $this->travel(31)->minutes();
        $this->inertiaPost(route('signup.verify'), ['code' => $code])->assertRedirect(route('signup'))->assertSessionHas('error', 'A confirmação do Google expirou. Crie uma senha para concluir o cadastro.');
        $this->assertFalse(User::where('email', 'lenta@gmail.com')->exists());
        $this->get(route('signup'))->assertInertia(fn ($p) => $p->where('step', 'details')->where('google', null)->where('email', 'lenta@gmail.com'));
        $this->inertiaPost(route('signup.details'), ['first_name' => 'Lenta', 'last_name' => 'Silva', 'phone' => '(11) 98765-4322'])->assertSessionHasErrors('password');
        $this->inertiaPost(route('signup.details'), ['first_name' => 'Lenta', 'last_name' => 'Silva', 'phone' => '(11) 98765-4322', 'password' => 'senha-nova'])->assertSessionHasNoErrors();
        $this->entered($this->inertiaPost(route('signup.verify'), ['code' => $this->lastSmsCode()]));

        $user = User::where('email', 'lenta@gmail.com')->sole();
        $this->assertAuthenticatedAs($user);
        $this->assertTrue(Hash::check('senha-nova', $user->password));
        $this->assertSame(0, UserIdentity::count(), 'sem a sessão do Google, nada é vinculado');
    }

    public function test_a_signup_that_never_entered_with_a_confirmed_phone_is_not_taken_as_an_invite(): void
    {
        // Cadastro público com o e-mail de outra pessoa e o celular de quem cadastrou, sem entrar no app
        // (last_login_at nulo): o Google do dono do e-mail não entra direto, senão quem cadastrou seguiria entrando pelo
        // código no próprio celular.
        $this->googleReady();
        $user = User::factory()->create(['email' => 'vitima@gmail.com', 'password' => '123456', 'last_login_at' => null, 'phone' => '5511987654321', 'phone_verified_at' => now()]);
        $this->assertFalse(GoogleLogin::invited($user));

        $this->viaGoogle(['sub' => 'sub-v', 'email' => 'vitima@gmail.com'])->assertRedirect(route('google.confirm'));
        $this->assertSame(0, UserIdentity::count(), 'nada é vinculado sem a confirmação');
        $this->assertTrue(Hash::check('123456', $user->fresh()->password), 'a senha não é trocada');
        $this->assertGuest();
        $this->assertGuest();

        // O convite de verdade (nunca entrou, sem celular confirmado) continua entrando direto.
        $this->assertTrue(GoogleLogin::invited(User::factory()->create(['last_login_at' => null, 'phone' => '5511912345678'])));
    }

    public function test_with_the_global_default_off_google_creates_no_account_and_the_button_follows_the_overrides(): void
    {
        $this->googleReady();
        $this->signupReady();
        app(FeatureManager::class)->sync();
        Feature::where('key', 'login.google')->update(['default_enabled' => false]);
        app(FeatureManager::class)->flush();
        $this->get(route('login'))->assertInertia(fn ($p) => $p->where('google', false));
        $this->get(route('signup'))->assertInertia(fn ($p) => $p->where('googleLogin', false));

        // Mesmo pelo endereço direto, o e-mail sem conta não vira cadastro pelo Google.
        $this->viaGoogle(['sub' => 'sub-n', 'email' => 'nova@gmail.com'], 'signup')->assertRedirect(route('signup'))->assertSessionHas('error', GoogleLogin::SIGNUP_OFF);
        $this->assertNull(session(GoogleController::SIGNUP));
        $this->assertFalse(User::where('email', 'nova@gmail.com')->exists());

        // Uma conta com a funcionalidade ligada: o botão volta ao login e só ela entra pelo Google.
        $on = User::factory()->create(['last_login_at' => now()->subDay()]);
        $off = User::factory()->create(['last_login_at' => now()->subDay()]);
        UserIdentity::create(['user_id' => $on->id, 'provider' => 'google', 'subject' => 'sub-on', 'email' => $on->email, 'linked_at' => now()]);
        UserIdentity::create(['user_id' => $off->id, 'provider' => 'google', 'subject' => 'sub-off', 'email' => $off->email, 'linked_at' => now()]);
        FeatureOverride::create(['scope' => 'account', 'scope_id' => $on->account_id, 'feature_key' => 'login.google', 'enabled' => true]);
        app(FeatureManager::class)->flush();
        $this->get(route('login'))->assertInertia(fn ($p) => $p->where('google', true));
        $this->viaGoogle(['sub' => 'sub-off', 'email' => $off->email])->assertSessionHas('error', 'Entrar com o Google não está liberado para a sua conta. Entre com o e-mail e a senha.');
        // Mais de 5 logins no mesmo segundo descartariam o estado mais novo (LoginHandoffs::MAX_STATES).
        $this->travel(1)->seconds();
        $this->entered($this->viaGoogle(['sub' => 'sub-on', 'email' => $on->email]));
        $this->assertAuthenticatedAs($on);
    }

    public function test_the_sms_confirmation_follows_the_login_sms_feature(): void
    {
        $this->googleReady();
        $this->smsReady(['login_code']);
        app(FeatureManager::class)->sync();
        $user = User::factory()->create(['email' => 'ana@empresa.test', 'password' => '123456', 'last_login_at' => now()->subWeek(), 'phone' => '5511987654321', 'phone_verified_at' => now()]);
        FeatureOverride::create(['scope' => 'user', 'scope_id' => $user->id, 'feature_key' => 'login.sms', 'enabled' => false]);
        app(FeatureManager::class)->flush();

        // Sem o código por SMS para entrar, ele também não confirma o vínculo: só a senha.
        $this->viaGoogle(['sub' => 'sub-3', 'email' => 'ana@empresa.test'])->assertRedirect(route('google.confirm'));
        $this->get(route('google.confirm'))->assertInertia(fn ($p) => $p->where('sms', null)->where('resendIn', 0));
        $this->post(route('google.confirm.sms'))->assertRedirect(route('google.confirm'))->assertSessionHas('error');
        $this->assertSame([], $this->smsTexts());
        $this->post(route('google.confirm.code'), ['code' => '123456'])->assertSessionHasErrors('code');
        $this->assertSame(0, UserIdentity::count());

        FeatureOverride::query()->delete();
        app(FeatureManager::class)->flush();
        $this->get(route('google.confirm'))->assertInertia(fn ($p) => $p->where('sms', '+55 11 •••••-4321'));
        $this->post(route('google.confirm.sms'))->assertSessionHas('success');
        $this->assertCount(1, $this->smsTexts());
    }

    public function test_a_login_email_with_capitals_is_found_by_the_google_email(): void
    {
        // Meu perfil troca só a caixa do e-mail na hora; o Google manda o e-mail em minúsculas. A conta existente é achada
        // (confirmação ou convite), sem virar cadastro duplicado.
        $this->googleReady();
        $this->signupReady();
        $ana = User::factory()->create(['email' => 'Ana.Souza@Empresa.test', 'password' => '123456', 'last_login_at' => now()->subWeek()]);
        $this->viaGoogle(['sub' => 'sub-ana', 'email' => 'ana.souza@empresa.test'], 'signup')->assertRedirect(route('google.confirm'));
        $this->assertNull(session(GoogleController::SIGNUP), 'não vira cadastro');
        $this->get(route('google.confirm'))->assertInertia(fn ($p) => $p->where('email', 'Ana.Souza@Empresa.test'));
        $this->entered($this->inertiaPost(route('google.confirm.password'), ['password' => '123456']));
        $this->assertAuthenticatedAs($ana);
        $this->assertSame($ana->id, UserIdentity::where('subject', 'sub-ana')->sole()->user_id);
        $this->post($this->appUrl('/logout'));

        $convidada = User::factory()->create(['email' => 'Convidada@Empresa.test', 'last_login_at' => null]);
        $this->travel(1)->seconds();
        $this->entered($this->viaGoogle(['sub' => 'sub-conv', 'email' => 'convidada@empresa.test']));
        $this->assertAuthenticatedAs($convidada);
        $this->assertSame(2, User::whereRaw('lower(email) in (?, ?)', ['ana.souza@empresa.test', 'convidada@empresa.test'])->count());
    }

    public function test_a_code_sent_to_the_previous_phone_does_not_confirm_the_link(): void
    {
        $this->googleReady();
        $this->smsReady(['login_code']);
        $user = User::factory()->create(['email' => 'ana@empresa.test', 'password' => '123456', 'last_login_at' => now()->subWeek(), 'phone' => '5511987654321', 'phone_verified_at' => now()]);
        $this->viaGoogle(['sub' => 'sub-3', 'email' => 'ana@empresa.test'])->assertRedirect(route('google.confirm'));
        $this->post(route('google.confirm.sms'))->assertSessionHas('success');
        $code = $this->lastSmsCode();

        // Outro celular confirmado depois do envio (chip perdido): o código do número antigo não liga o Google.
        $user->forceFill(['phone' => '5511912345678', 'phone_verified_at' => now()])->save();
        $this->inertiaPost(route('google.confirm.code'), ['code' => $code])->assertSessionHasErrors('code');
        $this->assertSame(0, UserIdentity::count());
        $this->assertGuest();
    }

    public function test_unlinking_is_refused_while_impersonating(): void
    {
        $this->googleReady();
        $sa = User::factory()->superadmin()->create();
        $user = User::factory()->create();
        UserIdentity::create(['user_id' => $user->id, 'provider' => 'google', 'subject' => 'sub-9', 'email' => 'eu@gmail.com', 'linked_at' => now()]);
        $this->actingAs($user)->withSession(['impersonator_id' => $sa->id])->delete($this->appUrl('/configuracoes/perfil/google'))->assertForbidden();
        $this->assertSame(1, UserIdentity::count());
        $this->assertFalse(ActivityLog::where('action', 'google_unlinked')->exists());
    }
}
