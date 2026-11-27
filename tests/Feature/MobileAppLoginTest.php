<?php

namespace Tests\Feature;

use App\Http\Controllers\Auth\GoogleController;
use App\Models\ApiToken;
use App\Models\AppLogin;
use App\Models\Integration;
use App\Models\User;
use App\Models\UserDevice;
use App\Services\Auth\AppLogins;
use App\Services\Auth\GoogleOAuth;
use App\Services\PhoneVerification;
use Illuminate\Support\Str;
use Tests\Concerns\LoginHelpers;
use Tests\TestCase;

/**
 * Login do app do celular: o app abre /app/entrar com o desafio PKCE, a pessoa entra na tela de sempre (sem Google e
 * sem cadastro) e volta ao app por odsign://entrar com um código que, com o verificador, vira o token do aparelho
 * (docs/modulos/app-ios.md).
 */
class MobileAppLoginTest extends TestCase
{
    use LoginHelpers;

    /** Abre o login do app como o ASWebAuthenticationSession: devolve o endereço da tela de entrar. */
    protected function openAppLogin(string $verifier, array $query = []): string
    {
        $location = $this->get(route('mobile.login', $query + ['challenge' => AppLogins::challengeFor($verifier), 'method' => 'S256']))
            ->assertRedirect()->headers->get('Location');
        $this->assertSame(route('login'), $location);

        return $location;
    }

    protected function codeFrom(string $callback): string
    {
        $this->assertStringStartsWith(AppLogins::CALLBACK.'?', $callback);
        parse_str((string) parse_url($callback, PHP_URL_QUERY), $q);

        return (string) ($q['code'] ?? '');
    }

    public function test_the_app_logs_in_on_the_site_and_trades_the_code_and_verifier_for_a_device_token(): void
    {
        $user = User::factory()->create(['password' => '123456', 'name' => 'Carla Dias']);
        $verifier = Str::random(64);
        $location = $this->openAppLogin($verifier, ['aparelho' => 'iPhone de Carla']);

        // Tela de sempre, sem o Google e sem o cadastro (regra 4.8 da App Store e app sem criação de conta).
        $this->get($location)->assertOk()->assertInertia(fn ($p) => $p->component('Auth/Login')->where('google', false)->where('signup', false));
        $response = $this->inertiaPost(route('login'), ['email' => $user->email, 'password' => '123456']);
        $this->assertGuest(); // o login do app não abre sessão no site
        $code = $this->codeFrom((string) $response->headers->get('X-Inertia-Location'));
        $this->assertSame(48, strlen($code));
        $this->assertSame('password', AppLogin::sole()->method);

        // Sem o verificador certo, o código não vale (e não é gasto).
        $this->postJson($this->appUrl('/api/app/sessions'), ['code' => $code, 'code_verifier' => Str::random(64)])->assertStatus(422)->assertJsonPath('code', 'expired');
        $this->assertNull(AppLogin::sole()->consumed_at);

        $token = $this->postJson($this->appUrl('/api/app/sessions'), ['code' => $code, 'code_verifier' => $verifier, 'device' => ['model' => 'iPhone15,2', 'os_version' => '26.1', 'app_version' => '1.0 (7)']])
            ->assertCreated()
            ->assertJsonPath('data.user.email', $user->email)
            ->assertJsonPath('data.capabilities.channels.0.key', 'email')
            ->json('token');
        $this->assertStringStartsWith('ods_', $token);
        $this->assertSame('device', ApiToken::sole()->kind);
        $device = UserDevice::sole();
        $this->assertSame(['iPhone de Carla', 'iPhone15,2', '26.1', '1.0 (7)'], [$device->name, $device->model, $device->os_version, $device->app_version]);
        $this->assertNotNull($user->fresh()->last_login_at);

        // Uso único.
        $this->postJson($this->appUrl('/api/app/sessions'), ['code' => $code, 'code_verifier' => $verifier])->assertStatus(422);

        // O token do aparelho abre só as rotas do app.
        $this->getJson($this->appUrl('/api/app/me'), ['Authorization' => "Bearer {$token}"])->assertOk()->assertJsonPath('data.user.name', 'Carla Dias');
        $this->getJson($this->appUrl('/api/v1/envelopes'), ['Authorization' => "Bearer {$token}"])->assertUnauthorized();
    }

    public function test_the_code_expires_and_a_new_login_on_the_same_browser_is_a_regular_one(): void
    {
        $user = User::factory()->create(['password' => '123456']);
        $verifier = Str::random(50);
        $this->get($this->openAppLogin($verifier))->assertOk();
        $code = $this->codeFrom((string) $this->inertiaPost(route('login'), ['email' => $user->email, 'password' => '123456'])->headers->get('X-Inertia-Location'));

        $this->travel(AppLogins::CODE_SECONDS + 1)->seconds();
        $this->postJson($this->appUrl('/api/app/sessions'), ['code' => $code, 'code_verifier' => $verifier])->assertStatus(422);
        $this->travelBack();
        $this->assertSame(0, ApiToken::count());

        // O estado do app valeu uma vez: o próximo login neste navegador é o do site (o Google volta a aparecer, se pronto).
        $this->entered($this->inertiaPost(route('login'), ['email' => $user->email, 'password' => '123456']));
    }

    public function test_people_outside_an_active_account_go_back_to_the_app_with_the_reason(): void
    {
        $admin = User::factory()->superadmin()->create(['password' => '123456', 'account_id' => null]);
        $this->get($this->openAppLogin(Str::random(60)))->assertOk();
        $callback = (string) $this->inertiaPost(route('login'), ['email' => $admin->email, 'password' => '123456'])->headers->get('X-Inertia-Location');
        $this->assertSame(AppLogins::CALLBACK.'?erro=conta', $callback);
        $this->assertGuest();
        $this->assertSame(0, ApiToken::count());
    }

    public function test_a_superadmin_with_an_account_uses_the_app_as_an_admin_of_that_account(): void
    {
        $this->mock(PhoneVerification::class, fn ($mock) => $mock->shouldReceive('required')->andReturn(true));
        $owner = User::factory()->superadmin()->create(['password' => '123456', 'phone_verified_at' => null]);
        $other = User::factory()->create();
        $verifier = Str::random(60);
        $this->get($this->openAppLogin($verifier))->assertOk();
        $code = $this->codeFrom((string) $this->inertiaPost(route('login'), ['email' => $owner->email, 'password' => '123456'])->headers->get('X-Inertia-Location'));
        $token = $this->postJson($this->appUrl('/api/app/sessions'), ['code' => $code, 'code_verifier' => $verifier])->assertCreated()->json('token');
        $this->assertSame(1, ApiToken::where('user_id', $owner->id)->where('kind', 'device')->count());

        // O token fica preso à conta do Superadmin: o app não enxerga as outras contas.
        $me = $this->withToken($token)->getJson($this->appUrl('/api/app/me'))->assertOk();
        $this->assertNotSame($other->account_id, $owner->account_id);
        $this->assertStringNotContainsString($other->email, $me->getContent());
    }

    public function test_with_phone_confirmation_required_the_app_asks_to_confirm_it_first(): void
    {
        $this->mock(PhoneVerification::class, fn ($mock) => $mock->shouldReceive('required')->andReturn(true));
        $user = User::factory()->create(['password' => '123456', 'phone_verified_at' => null]);
        $this->get($this->openAppLogin(Str::random(60)))->assertOk();
        $callback = (string) $this->inertiaPost(route('login'), ['email' => $user->email, 'password' => '123456'])->headers->get('X-Inertia-Location');
        $this->assertSame(AppLogins::CALLBACK.'?erro=celular', $callback);

        $user->forceFill(['phone_verified_at' => now()])->save();
        $verifier = Str::random(60);
        $this->get($this->openAppLogin($verifier))->assertOk();
        $code = $this->codeFrom((string) $this->inertiaPost(route('login'), ['email' => $user->email, 'password' => '123456'])->headers->get('X-Inertia-Location'));
        $this->postJson($this->appUrl('/api/app/sessions'), ['code' => $code, 'code_verifier' => $verifier])->assertCreated();
    }

    public function test_the_app_login_hides_google_and_the_direct_address_does_not_go_to_google(): void
    {
        Integration::create(['type' => 'google', 'active' => true, 'credentials' => ['client_id' => '123-abc.apps.googleusercontent.com', 'client_secret' => 'GOCSPX-segredo']]);
        $this->get($this->openAppLogin(Str::random(60)))->assertOk()->assertInertia(fn ($p) => $p->where('google', false));
        $this->get(route('google.redirect'))->assertRedirect(route('login'))->assertSessionHas('error', 'Entrar com o Google não está disponível no app. Entre com o e-mail e a senha.');
        $this->assertNull(session(GoogleController::OAUTH), 'nenhuma ida ao Google começa');
        $this->assertNull(AppLogin::sole()->code_hash);

        // Fora do app (outra sessão do navegador), o login vai ao Google normalmente.
        $this->flushSession();
        $this->startLogin();
        $this->assertStringStartsWith(GoogleOAuth::AUTH_URL, (string) $this->get(route('google.redirect'))->headers->get('Location'));
    }

    public function test_an_invalid_request_from_the_app_is_refused(): void
    {
        $this->get(route('mobile.login', ['challenge' => 'curto']))->assertStatus(400);
        $this->get(route('mobile.login', ['challenge' => AppLogins::challengeFor(Str::random(60)), 'method' => 'plain']))->assertStatus(400);
        $this->assertSame(0, AppLogin::count());
    }
}
