<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Models\Integration;
use App\Models\OauthAuthorization;
use App\Models\OauthConnection;
use App\Models\Plan;
use App\Models\SmsAction;
use App\Models\User;
use App\Services\OAuth\OAuthServer;
use App\Services\Sms\SmsService;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\Concerns\FakesFirebase;
use Tests\Concerns\LoginHelpers;
use Tests\Concerns\OpensBrowsers;
use Tests\Concerns\UsesOAuth;
use Tests\TestCase;

/**
 * "Conectar com ODSign": quem chega ao /oauth/authorize sem sessão entra (senha, Google ou código por SMS) ou cria a
 * conta e volta ao consentimento, à frente do destino de sempre do cadastro; quem precisa confirmar o celular faz isso
 * antes. Depois, Permitir e a troca do código.
 */
class OAuthLoginFlowTest extends TestCase
{
    use FakesFirebase, LoginHelpers, OpensBrowsers, UsesOAuth;

    protected function setUp(): void
    {
        parent::setUp();
        $this->makeClient();
    }

    /** O /oauth/authorize sem sessão: devolve o endereço da tela de entrar (ou do cadastro). */
    protected function startOAuth(string $verifier, array $query = [], string $entry = '/login'): string
    {
        $entryUrl = $this->get($this->appUrl('/oauth/authorize', $this->authorizeQuery($verifier, $query)))->assertRedirect()->headers->get('Location');
        $this->assertSame($entry, parse_url($entryUrl, PHP_URL_PATH));

        return $entryUrl;
    }

    /** Depois de entrar: a sessão abre e a resposta leva ao pedido de autorização guardado. */
    protected function backToConsent(TestResponse $entered): void
    {
        $consent = $entered->assertRedirect()->headers->get('Location');
        $this->assertSame('/oauth/authorize', parse_url($consent, PHP_URL_PATH));
        $this->get($consent)->assertOk()->assertInertia(fn ($p) => $p->component('OAuth/Authorize')->where('refusal', null));
    }

    protected function allowAndExchange(string $verifier): array
    {
        $authorization = OauthAuthorization::latest('id')->firstOrFail();
        $q = $this->returnQuery($this->post($this->appUrl('/oauth/authorize'), ['authorization' => $authorization->id, 'decision' => 'allow'], ['X-Inertia' => 'true']));
        $this->assertSame(OAuthServer::issuer(), $q['iss']);

        return $this->exchange($q['code'], $verifier)->assertOk()->json();
    }

    public function test_login_comes_back_to_the_consent_and_connects(): void
    {
        $plan = Plan::factory()->create(['name' => 'Corporate', 'max_envelopes_month' => 300]);
        $account = Account::factory()->create(['name' => 'Frutuoso e Luconi', 'plan_id' => $plan->id]);
        $user = User::factory()->create(['account_id' => $account->id, 'password' => '123456', 'email' => 'ana@frutuoso.test', 'phone_verified_at' => now()]);
        $verifier = Str::random(64);

        $entry = $this->startOAuth($verifier, ['login_hint' => 'ana@frutuoso.test']);
        // O e-mail sugerido pelo aplicativo já vem no login.
        $this->get($entry)->assertOk()->assertInertia(fn ($p) => $p->component('Auth/Login')->where('email', 'ana@frutuoso.test'));
        $response = $this->inertiaPost(route('login'), ['email' => 'ana@frutuoso.test', 'password' => '123456']);
        $this->backToConsent($this->entered($response));
        $this->assertAuthenticatedAs($user);

        $tokens = $this->allowAndExchange($verifier);
        $this->assertSame('Frutuoso e Luconi', $tokens['connection']['account']['name']);
        $this->getJson($this->appUrl('/api/v1/account'), $this->bearer($tokens['access_token']))->assertOk()->assertJsonPath('data.plan.name', 'Corporate');
    }

    public function test_signup_from_the_window_returns_to_the_consent_with_the_welcome(): void
    {
        $this->signupReady();
        $verifier = Str::random(64);
        $entry = $this->startOAuth($verifier, ['screen_hint' => 'signup'], '/cadastro');
        $this->get($entry)->assertOk()->assertInertia(fn ($p) => $p->component('Auth/Signup'));

        $this->inertiaPost(route('signup.start'), ['email' => 'nova@empresa.test']);
        $this->inertiaPost(route('signup.details'), ['first_name' => 'Nova', 'last_name' => 'Pessoa', 'company' => 'Escritório Novo', 'password' => '123456']);
        $response = $this->inertiaPost(route('signup.verify'), ['code' => $this->lastSignupCode()]);

        // O destino do cadastro (o início) perde para o consentimento; as boas-vindas seguem.
        $consent = $this->entered($response)->assertRedirect()->assertSessionHas('success')->headers->get('Location');
        $this->assertSame('/oauth/authorize', parse_url($consent, PHP_URL_PATH));
        $this->get($consent)->assertOk()->assertInertia(fn ($p) => $p->component('OAuth/Authorize')->where('account.name', 'Escritório Novo')->where('plan.name', 'Starter'));
        $tokens = $this->allowAndExchange($verifier);
        $this->assertSame('nova@empresa.test', $tokens['connection']['user']['email']);
        $this->assertSame(User::where('email', 'nova@empresa.test')->sole()->account_id, OauthConnection::sole()->account_id);
    }

    public function test_signup_with_google_also_returns_to_the_consent(): void
    {
        $this->signupReady();
        Integration::create(['type' => 'google', 'active' => true, 'credentials' => ['client_id' => '123-abc.apps.googleusercontent.com', 'client_secret' => 'GOCSPX-segredo']]);
        $b64 = fn (array $a) => rtrim(strtr(base64_encode((string) json_encode($a)), '+/', '-_'), '=');
        $idToken = $b64(['alg' => 'RS256', 'typ' => 'JWT']).'.'.$b64([
            'iss' => 'https://accounts.google.com', 'aud' => '123-abc.apps.googleusercontent.com', 'exp' => now()->addHour()->getTimestamp(),
            'sub' => 'sub-oauth', 'email' => 'nova@gmail.com', 'email_verified' => true, 'name' => 'Nova Pessoa', 'given_name' => 'Nova', 'family_name' => 'Pessoa',
        ]).'.assinatura';
        Http::fake(['oauth2.googleapis.com/token' => Http::response(['access_token' => 'nao-guardado', 'id_token' => $idToken])]);
        $verifier = Str::random(64);
        $this->get($this->startOAuth($verifier, ['screen_hint' => 'signup'], '/cadastro'))->assertOk();

        $go = $this->get(route('google.redirect', ['para' => 'cadastro']))->assertRedirect()->headers->get('Location');
        parse_str((string) parse_url($go, PHP_URL_QUERY), $q);
        $this->get(route('google.callback', ['state' => $q['state'], 'code' => '4/codigo-do-google']))->assertRedirect(route('signup'));
        // O e-mail é o do Google (o digitado aqui é ignorado); a senha e o código não são pedidos.
        $this->inertiaPost(route('signup.start'), ['email' => 'nova@gmail.com']);
        $response = $this->inertiaPost(route('signup.details'), ['first_name' => 'Nova', 'last_name' => 'Pessoa', 'company' => 'Escritório Google'])->assertSessionHasNoErrors();
        $this->backToConsent($this->entered($response));
        $this->assertSame('nova@gmail.com', auth()->user()->email);
    }

    public function test_phone_confirmation_comes_before_the_consent_and_returns_to_it(): void
    {
        $this->smsReady();
        SmsAction::where('action', 'phone_verification')->update(['options' => json_encode(['required' => true])]);
        app(SmsService::class)->forget();
        $user = User::factory()->create(['password' => '123456', 'email' => 'carla@empresa.test', 'phone_verified_at' => null]);
        $verifier = Str::random(64);

        $this->get($this->startOAuth($verifier))->assertOk();
        $response = $this->inertiaPost(route('login'), ['email' => 'carla@empresa.test', 'password' => '123456']);
        $consent = $this->entered($response)->assertRedirect()->headers->get('Location');
        // Sem o celular confirmado, a confirmação vem antes; depois dela, o consentimento.
        $this->get($consent)->assertRedirect($this->appUrl('/confirmar-celular'));
        $this->post($this->appUrl('/confirmar-celular/enviar'), ['phone' => '(11) 98765-4300', 'channel' => 'sms'])->assertSessionHasNoErrors();
        $back = $this->post($this->appUrl('/confirmar-celular'), ['code' => $this->lastSmsCode()])->assertRedirect()->headers->get('Location');
        $this->assertSame('/oauth/authorize', parse_url($back, PHP_URL_PATH));
        $this->get($back)->assertOk()->assertInertia(fn ($p) => $p->component('OAuth/Authorize'));
        $this->assertNotNull($user->fresh()->phone_verified_at);
    }

    public function test_switch_account_goes_through_the_login_again(): void
    {
        $first = User::factory()->create(['password' => '123456', 'email' => 'primeira@empresa.test', 'phone_verified_at' => now()]);
        $second = User::factory()->create(['password' => '123456', 'email' => 'segunda@empresa.test', 'phone_verified_at' => now()]);
        $verifier = Str::random(64);
        $this->actingAs($first)->get($this->appUrl('/oauth/authorize', $this->authorizeQuery($verifier)))->assertOk();
        $authorization = OauthAuthorization::sole();

        $entry = $this->post($this->appUrl('/oauth/authorize/outra-conta'), ['authorization' => $authorization->id], ['X-Inertia' => 'true'])->headers->get('X-Inertia-Location');
        $this->assertGuest();
        $this->assertSame(route('login'), $entry);
        $this->get($entry)->assertOk();
        $response = $this->inertiaPost(route('login'), ['email' => 'segunda@empresa.test', 'password' => '123456']);
        $this->backToConsent($this->entered($response));
        $this->assertAuthenticatedAs($second);
        $this->assertSame($second->account_id, $this->allowAndExchange($verifier)['connection']['account']['id']);
    }

    /** Também com a sessão do site pelo Firebase: o cookie da conta que saiu não segura a troca nem perde o pedido. */
    #[TestWith([false], 'sem o Firebase')]
    #[TestWith([true], 'com o Firebase')]
    public function test_entering_with_another_account_returns_to_the_same_request(bool $firebase): void
    {
        $this->databaseSessions();
        $this->fakeFirebase();
        [$first, $second] = array_map(function (string $email) use ($firebase) {
            $user = User::factory()->create(['password' => '123456', 'email' => $email, 'phone_verified_at' => now()]);

            return $firebase ? $this->onFirebase($user) : $user;
        }, ['primeira@empresa.test', 'segunda@empresa.test']);
        $this->signIn('navegador', $first, '123456')->assertRedirect();
        $url = $this->appUrl('/oauth/authorize', $this->authorizeQuery(Str::random(64)));
        $this->browser('navegador', 'GET', $url)->assertOk();

        $this->browser('navegador', 'POST', $this->appUrl('/oauth/authorize/outra-conta'), ['authorization' => OauthAuthorization::sole()->id])->assertRedirect(route('login'));
        $this->browser('navegador', 'GET', route('login'))->assertOk();
        $back = $this->signIn('navegador', $second, '123456')->assertRedirect()->headers->get('Location');
        $this->assertSame('/oauth/authorize', parse_url($back, PHP_URL_PATH));
        $this->browser('navegador', 'GET', $back)->assertOk()->assertInertia(fn ($p) => $p->component('OAuth/Authorize')->where('user.email', 'segunda@empresa.test'));

        // prompt=login: o aplicativo pede a entrada de novo, e o pedido também espera por ela.
        $this->browser('navegador', 'GET', $url.'&prompt=login')->assertRedirect(route('login'));
        $this->browser('navegador', 'GET', route('login'))->assertOk();
        $back = $this->signIn('navegador', $first, '123456')->assertRedirect()->headers->get('Location');
        $this->browser('navegador', 'GET', $back)->assertOk()->assertInertia(fn ($p) => $p->component('OAuth/Authorize')->where('user.email', 'primeira@empresa.test'));
    }
}
