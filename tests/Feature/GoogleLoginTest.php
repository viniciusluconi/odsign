<?php

namespace Tests\Feature;

use App\Models\ActivityLog;
use App\Models\FeatureOverride;
use App\Models\Integration;
use App\Models\User;
use App\Models\UserIdentity;
use App\Services\Auth\GoogleOAuth;
use App\Services\FeatureManager;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\UsesAuthDomain;
use Tests\TestCase;

/**
 * Continuar com o Google no endereço do login (docs/estrategia-login.md, fase 2): ida pelo OAuth com PKCE, volta com o
 * id_token e as regras de vínculo de App\Services\Auth\GoogleLogin. O Google é sempre simulado (Http::fake).
 */
class GoogleLoginTest extends TestCase
{
    use UsesAuthDomain;

    protected const CLIENT = '123456789-abc.apps.googleusercontent.com';

    /** Claims do próximo id_token (ou a resposta de erro do Google, para o teste do Superadmin). */
    protected array $claims = [];

    protected ?array $tokenError = null;

    protected function setUp(): void
    {
        parent::setUp();
        // Um único stub do Google por teste (o primeiro stub que casa responde): o conteúdo vem das propriedades.
        Http::fake(['oauth2.googleapis.com/token' => fn () => $this->tokenError
            ? Http::response($this->tokenError[0], $this->tokenError[1])
            : Http::response(['access_token' => 'nao-guardado', 'id_token' => self::jwt($this->claims)])]);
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
            $this->get($this->get($this->appUrl('/cadastro'))->headers->get('Location'))->assertOk();
        } else {
            $this->startLogin();
        }
        $go = $this->get(route('google.redirect', $from === 'signup' ? ['para' => 'cadastro'] : []))->assertRedirect()->headers->get('Location');
        $this->assertStringStartsWith(GoogleOAuth::AUTH_URL.'?', $go);
        parse_str((string) parse_url($go, PHP_URL_QUERY), $q);
        $this->claims = $claims + ['iss' => 'https://accounts.google.com', 'aud' => self::CLIENT, 'exp' => now()->addHour()->getTimestamp(), 'email_verified' => true];

        return $this->get(route('google.callback', ['state' => $q['state'], 'code' => '4/codigo-do-google']));
    }

    public function test_the_button_needs_the_integration_and_the_trip_uses_pkce_and_the_secure_callback(): void
    {
        $state = $this->startLogin();
        $this->get(route('login', ['state' => $state]))->assertInertia(fn ($p) => $p->where('google', false));
        $this->get(route('google.redirect'))->assertRedirect(route('login'))->assertSessionHas('error');

        $this->googleReady();
        $this->get(route('login', ['state' => $state]))->assertInertia(fn ($p) => $p->where('google', true));
        $go = $this->get(route('google.redirect', ['email' => 'pessoa@empresa.test']))->headers->get('Location');
        parse_str((string) parse_url($go, PHP_URL_QUERY), $q);
        $this->assertSame([self::CLIENT, 'code', 'openid email profile', 'S256', 'select_account'], [$q['client_id'], $q['response_type'], $q['scope'], $q['code_challenge_method'], $q['prompt']]);
        $this->assertArrayNotHasKey('login_hint', $q, 'nenhum dado da pessoa vai ao Google na ida');
        $this->assertSame('https://'.self::AUTH_HOST.'/google/retorno', $q['redirect_uri']);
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

    public function test_a_linked_google_account_enters_through_the_app_without_storing_tokens(): void
    {
        $this->googleReady();
        $user = User::factory()->create(['last_login_at' => now()->subDay()]);
        UserIdentity::create(['user_id' => $user->id, 'provider' => 'google', 'subject' => 'sub-1', 'email' => 'antigo@gmail.com', 'linked_at' => now()]);

        // O e-mail mudou no Google: o vínculo pelo "sub" continua valendo.
        $response = $this->viaGoogle(['sub' => 'sub-1', 'email' => 'novo@gmail.com']);
        $this->assertGuest();
        $this->get($this->handoffUrl($response))->assertRedirect($this->appUrl('/'));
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
        $this->get($this->handoffUrl($response));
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
        $response = $this->inertiaPost(route('google.confirm.password'), ['password' => '123456'])->assertStatus(409);
        $this->get($this->handoffUrl($response));
        $this->assertAuthenticatedAs($user);
        $this->assertSame('sub-3', UserIdentity::sole()->subject);
        $this->assertTrue(Hash::check('123456', $user->fresh()->password), 'a senha continua valendo');

        // Da segunda vez em diante, entra direto.
        $this->post($this->appUrl('/logout'));
        $this->get($this->handoffUrl($this->viaGoogle(['sub' => 'sub-3', 'email' => 'ana@empresa.test'])));
        $this->assertAuthenticatedAs($user);

        // Com o SMS pronto, a confirmação também vale pelo código no celular confirmado.
        $this->post($this->appUrl('/logout'));
        UserIdentity::query()->delete();
        $this->smsReady(['login_code']);
        $this->viaGoogle(['sub' => 'sub-4', 'email' => 'ana@empresa.test'])->assertRedirect(route('google.confirm'));
        $this->get(route('google.confirm'))->assertInertia(fn ($p) => $p->where('sms', '+55 11 •••••-4321'));
        $this->post(route('google.confirm.sms'))->assertSessionHas('success');
        $this->inertiaPost(route('google.confirm.code'), ['code' => $this->lastSmsCode() === '000000' ? '111111' : '000000'])->assertSessionHasErrors('code');
        $this->get($this->handoffUrl($this->inertiaPost(route('google.confirm.code'), ['code' => $this->lastSmsCode()])));
        $this->assertAuthenticatedAs($user);
        $this->assertSame('sub-4', UserIdentity::sole()->subject);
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
        $response = $this->inertiaPost(route('signup.verify'), ['code' => $this->lastSmsCode()])->assertStatus(409);
        $this->get($this->handoffUrl($response));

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

        $sa = User::factory()->superadmin()->create(['last_login_at' => null]);
        $this->viaGoogle(['sub' => 'sa', 'email' => $sa->email])->assertSessionHas('error', 'O Superadmin entra só com e-mail e senha.');
        $this->assertSame(0, UserIdentity::count());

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

    public function test_the_profile_shows_and_unlinks_the_google_account(): void
    {
        $this->googleReady();
        $user = User::factory()->create(['phone_verified_at' => now()]);
        UserIdentity::create(['user_id' => $user->id, 'provider' => 'google', 'subject' => 'sub-9', 'email' => 'eu@gmail.com', 'linked_at' => now()]);
        $this->actingAs($user)->get($this->appUrl('/configuracoes/perfil'))->assertInertia(fn ($p) => $p->where('logins.google.email', 'eu@gmail.com')->where('logins.superadmin', false));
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
    }
}
