<?php

namespace Tests\Feature;

use App\Jobs\RevokeAppleSignIn;
use App\Mail\EnvelopeNotification;
use App\Models\ApiToken;
use App\Models\Integration;
use App\Models\Signup;
use App\Models\User;
use App\Models\UserDevice;
use App\Models\UserIdentity;
use App\Services\Auth\AppleSignIn;
use App\Services\Auth\IdTokens;
use App\Support\LegalInfo;
use Firebase\JWT\JWT;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Tests\Concerns\LoginHelpers;
use Tests\TestCase;

/**
 * Login, cadastro e nova senha nas telas dos apps do celular (docs/modulos/app-login.md): e-mail e senha, Google e Apple
 * com o id_token conferido pelas chaves públicas (simuladas aqui com uma chave RSA de teste), o código por e-mail da nova
 * senha e o cadastro em três etapas com o código por SMS.
 */
class MobileAppNativeAuthTest extends TestCase
{
    use LoginHelpers;

    protected const WEB_CLIENT = '111-web.apps.googleusercontent.com';

    protected const IOS_CLIENT = '111-ios.apps.googleusercontent.com';

    protected const DEVICE = ['platform' => 'ios', 'name' => 'iPhone de Ana', 'model' => 'iPhone17,1', 'os_version' => '26.1', 'app_version' => '1.2.0'];

    protected string $rsa;

    protected function setUp(): void
    {
        parent::setUp();
        $key = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_RSA, 'private_key_bits' => 2048]);
        openssl_pkey_export($key, $pem);
        $this->rsa = $pem;
        $details = openssl_pkey_get_details($key)['rsa'];
        $b64 = fn (string $v) => rtrim(strtr(base64_encode($v), '+/', '-_'), '=');
        $jwks = ['keys' => [['kty' => 'RSA', 'kid' => 'teste', 'use' => 'sig', 'alg' => 'RS256', 'n' => $b64($details['n']), 'e' => $b64($details['e'])]]];
        Http::fake([
            IdTokens::GOOGLE_KEYS => Http::response($jwks),
            IdTokens::APPLE_KEYS => Http::response($jwks),
            // O teste da integração manda um código inválido: a Apple responde invalid_grant quando aceita a chave.
            AppleSignIn::TOKEN_URL => fn ($r) => $r['code'] === 'teste-odsign' ? Http::response(['error' => 'invalid_grant'], 400) : Http::response(['refresh_token' => 'r.apple-refresh', 'id_token' => 'x']),
            AppleSignIn::REVOKE_URL => Http::response([], 200),
        ]);
        Cache::flush();
        config(['mobile.ios.bundle_id' => 'br.com.odsign.app', 'mobile.ios.team_id' => 'TEAM123456']);
    }

    protected function googleReady(): void
    {
        Integration::create(['type' => 'google', 'active' => true, 'credentials' => ['client_id' => self::WEB_CLIENT, 'client_secret' => 'GOCSPX-segredo', 'ios_client_id' => self::IOS_CLIENT]]);
    }

    protected function appleReady(): void
    {
        $ec = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'prime256v1']);
        openssl_pkey_export($ec, $p8);
        Integration::create(['type' => 'apple', 'active' => true, 'credentials' => ['key_id' => 'KEY1234567', 'private_key' => $p8]]);
    }

    protected function idToken(array $claims): string
    {
        return JWT::encode($claims + ['iat' => time(), 'exp' => time() + 600], $this->rsa, 'RS256', 'teste');
    }

    protected function googleToken(string $email, string $sub = 'google-sub-1', string $aud = self::IOS_CLIENT): string
    {
        return $this->idToken(['iss' => 'https://accounts.google.com', 'aud' => $aud, 'sub' => $sub, 'email' => $email, 'email_verified' => true, 'name' => 'Ana Lima', 'given_name' => 'Ana', 'family_name' => 'Lima']);
    }

    protected function appleToken(string $email, string $sub = 'apple-sub-1'): string
    {
        return $this->idToken(['iss' => IdTokens::APPLE_ISSUER, 'aud' => 'br.com.odsign.app', 'sub' => $sub, 'email' => $email, 'email_verified' => 'true']);
    }

    /** Usuário que já entrou e tem celular confirmado: o vínculo novo pede a senha. */
    protected function usedUser(string $email = 'ana@empresa.test'): User
    {
        return User::factory()->create(['email' => $email, 'last_login_at' => now()->subDay(), 'phone' => '5511987654321', 'phone_verified_at' => now()]);
    }

    protected function assertSignedIn($response, User|string $who): string
    {
        $response->assertOk()->assertJsonPath('status', 'signed_in');
        $email = $who instanceof User ? $who->email : $who;
        $response->assertJsonPath('data.user.email', $email);
        $token = (string) $response->json('token');
        $this->assertTrue(ApiToken::where('kind', 'device')->exists());
        $this->getJson(route('mobile.me'), ['Authorization' => "Bearer {$token}"])->assertOk()->assertJsonPath('data.user.email', $email);

        return $token;
    }

    public function test_options_show_what_each_app_offers(): void
    {
        $this->getJson(route('mobile.auth.options', ['platform' => 'ios']))->assertOk()
            ->assertJsonPath('data.google', null)->assertJsonPath('data.apple', false)->assertJsonPath('data.signup', false)
            ->assertJsonPath('data.password_reset', true)->assertJsonPath('data.password_min', 6);

        $this->googleReady();
        $this->appleReady();
        $this->signupReady();
        $this->getJson(route('mobile.auth.options', ['platform' => 'ios']))->assertOk()
            ->assertJsonPath('data.google.client_id', self::IOS_CLIENT)->assertJsonPath('data.apple', true)->assertJsonPath('data.signup', true);
        // No Android: o Client ID de Aplicativo da Web (serverClientId do Credential Manager) e sem a Apple.
        $this->getJson(route('mobile.auth.options', ['platform' => 'android']))->assertOk()
            ->assertJsonPath('data.google.client_id', self::WEB_CLIENT)->assertJsonPath('data.apple', false);
    }

    public function test_email_and_password_sign_in_returns_the_device_token(): void
    {
        $user = User::factory()->create(['email' => 'ana@empresa.test']);
        $this->postJson(route('mobile.auth.login'), ['email' => 'ana@empresa.test', 'password' => 'errada', 'device' => self::DEVICE])
            ->assertUnprocessable()->assertJsonPath('errors.email.0', 'E-mail ou senha incorretos.');
        $this->assertSignedIn($this->postJson(route('mobile.auth.login'), ['email' => 'ana@empresa.test', 'password' => 'password', 'device' => self::DEVICE]), $user);
        $this->assertSame('iPhone de Ana', UserDevice::where('user_id', $user->id)->value('name'));

        $user->update(['status' => 'blocked']);
        $this->postJson(route('mobile.auth.login'), ['email' => 'ana@empresa.test', 'password' => 'password'])->assertForbidden()->assertJsonPath('code', 'bloqueado');
    }

    public function test_forgot_password_sends_an_email_code_and_the_new_password_signs_in(): void
    {
        Mail::fake();
        $user = User::factory()->create(['email' => 'ana@empresa.test']);
        $same = 'Se o e-mail estiver cadastrado, enviamos para ele um código de 6 dígitos.';
        $this->postJson(route('mobile.auth.password.code'), ['email' => 'ninguem@empresa.test'])->assertOk()->assertJsonPath('message', $same);
        Mail::assertNothingSent();

        $this->postJson(route('mobile.auth.password.code'), ['email' => 'ANA@empresa.test'])->assertOk()->assertJsonPath('message', $same)->assertJsonPath('resend_in', 60);
        $code = null;
        Mail::assertSent(EnvelopeNotification::class, function (EnvelopeNotification $m) use (&$code) {
            $code = $m->code;

            return $m->hasTo('ana@empresa.test');
        });
        $this->assertMatchesRegularExpression('/^\d{6}$/', (string) $code);

        $this->postJson(route('mobile.auth.password.reset'), ['email' => 'ana@empresa.test', 'code' => $code === '000000' ? '111111' : '000000', 'password' => 'nova-senha'])
            ->assertUnprocessable()->assertJsonValidationErrors('code');
        $this->postJson(route('mobile.auth.password.reset'), ['email' => 'ana@empresa.test', 'code' => $code, 'password' => '123'])->assertUnprocessable()->assertJsonValidationErrors('password');
        $this->assertSignedIn($this->postJson(route('mobile.auth.password.reset'), ['email' => 'ana@empresa.test', 'code' => $code, 'password' => 'nova-senha', 'device' => self::DEVICE]), $user);
        $this->assertTrue(Hash::check('nova-senha', $user->fresh()->password));
        // O código vale uma vez.
        $this->postJson(route('mobile.auth.password.reset'), ['email' => 'ana@empresa.test', 'code' => $code, 'password' => 'outra-senha'])->assertUnprocessable();
    }

    public function test_google_links_an_used_account_only_with_its_password(): void
    {
        $this->googleReady();
        $user = $this->usedUser();
        $first = $this->postJson(route('mobile.auth.google'), ['id_token' => $this->googleToken('ana@empresa.test'), 'device' => self::DEVICE]);
        $first->assertOk()->assertJsonPath('status', 'confirm')->assertJsonPath('email', 'ana@empresa.test');
        $this->assertFalse(UserIdentity::exists());

        $this->postJson(route('mobile.auth.google'), ['id_token' => $this->googleToken('ana@empresa.test'), 'password' => 'errada'])
            ->assertUnprocessable()->assertJsonPath('errors.password.0', 'Senha incorreta.');
        $this->assertSignedIn($this->postJson(route('mobile.auth.google'), ['id_token' => $this->googleToken('ana@empresa.test'), 'password' => 'password', 'device' => self::DEVICE]), $user);
        $this->assertSame('google-sub-1', $user->identities()->where('provider', 'google')->value('subject'));

        // Já ligado: entra direto, mesmo com o Client ID de Aplicativo da Web (Android).
        $this->assertSignedIn($this->postJson(route('mobile.auth.google'), ['id_token' => $this->googleToken('ana@empresa.test', aud: self::WEB_CLIENT)]), $user);
    }

    public function test_google_tokens_from_other_apps_or_forged_are_refused(): void
    {
        $this->googleReady();
        $this->usedUser();
        $this->postJson(route('mobile.auth.google'), ['id_token' => $this->googleToken('ana@empresa.test', aud: '999-outro.apps.googleusercontent.com')])
            ->assertForbidden()->assertJsonPath('code', 'refused');
        $other = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_RSA, 'private_key_bits' => 2048]);
        openssl_pkey_export($other, $pem);
        $forged = JWT::encode(['iss' => 'https://accounts.google.com', 'aud' => self::IOS_CLIENT, 'sub' => 'x', 'email' => 'ana@empresa.test', 'email_verified' => true, 'exp' => time() + 600], $pem, 'RS256', 'teste');
        $this->postJson(route('mobile.auth.google'), ['id_token' => $forged])->assertForbidden();
        // Sem a integração, o Google não está disponível.
        Integration::where('type', 'google')->update(['active' => false]);
        $this->postJson(route('mobile.auth.google'), ['id_token' => $this->googleToken('ana@empresa.test')])->assertForbidden();
    }

    public function test_google_without_an_account_creates_one_in_the_app_without_a_password(): void
    {
        $this->googleReady();
        $this->signupReady();
        $response = $this->postJson(route('mobile.auth.google'), ['id_token' => $this->googleToken('nova@empresa.test', 'google-sub-nova')]);
        $response->assertOk()->assertJsonPath('status', 'signup')->assertJsonPath('email', 'nova@empresa.test')->assertJsonPath('first_name', 'Ana')->assertJsonPath('last_name', 'Lima');

        $start = $this->postJson(route('mobile.signup.start'), ['identity' => $response->json('identity'), 'email' => 'outro@empresa.test']);
        $start->assertOk()->assertJsonPath('email', 'nova@empresa.test')->assertJsonPath('identity', true);
        $signup = $start->json('signup');
        // O Google já confirmou o e-mail: com os dados (e o aparelho), a conta nasce sem senha e sem código.
        $token = $this->assertSignedIn($this->postJson(route('mobile.signup.details'), ['signup' => $signup, 'first_name' => 'Ana', 'last_name' => 'Lima', 'device' => self::DEVICE]), 'nova@empresa.test');
        $this->assertSame('', $this->lastSignupCode());
        $user = User::where('email', 'nova@empresa.test')->sole();
        $this->assertSame('google-sub-nova', $user->identities()->value('subject'));
        $this->assertNotNull($user->email_verified_at);
        $this->assertNull($user->phone);
        $this->assertSame(LegalInfo::VERSION, $user->account->setting('signup.terms'));
        $this->assertNotEmpty($token);
    }

    public function test_published_apps_still_sign_up_sending_the_phone_and_without_the_device_in_the_details(): void
    {
        $this->freezeTime(); // O resend_in conta os segundos desde o envio: sem parar o relógio, 60 vira 59 ao acaso.
        $this->googleReady();
        $this->signupReady();
        $identity = $this->postJson(route('mobile.auth.google'), ['id_token' => $this->googleToken('nova@empresa.test', 'google-sub-nova')])->json('identity');
        $signup = $this->postJson(route('mobile.signup.start'), ['identity' => $identity])->json('signup');
        // Só conhecem a resposta do código: ele vai para o e-mail, e o celular digitado é ignorado.
        $this->postJson(route('mobile.signup.details'), ['signup' => $signup, 'first_name' => 'Ana', 'last_name' => 'Lima', 'phone' => '(11) 98765-4321'])
            ->assertOk()->assertJsonMissingPath('status')->assertJsonPath('masked', 'nova@empresa.test')->assertJsonPath('resend_in', 60);
        $this->assertSignedIn($this->postJson(route('mobile.signup.verify'), ['signup' => $signup, 'code' => $this->lastSignupCode(), 'device' => self::DEVICE]), 'nova@empresa.test');
        $user = User::where('email', 'nova@empresa.test')->sole();
        $this->assertSame(['google-sub-nova', null], [$user->identities()->value('subject'), $user->phone]);
    }

    public function test_signup_errors_of_the_details_step_are_general_for_the_apps(): void
    {
        $this->signupReady();
        $signup = $this->postJson(route('mobile.signup.start'), ['email' => 'bia@empresa.test'])->json('signup');
        $details = ['signup' => $signup, 'first_name' => 'Bia', 'last_name' => 'Souza', 'password' => '123456', 'device' => self::DEVICE];
        $this->postJson(route('mobile.signup.details'), $details)->assertOk()->assertJsonPath('masked', 'bia@empresa.test');
        // Sem campo: os apps só mostram a mensagem geral quando `errors` vem vazio (e como objeto, não lista).
        $again = $this->postJson(route('mobile.signup.details'), $details)->assertUnprocessable();
        $this->assertStringStartsWith('Aguarde', $again->json('message'));
        $this->assertStringContainsString('"errors":{}', $again->getContent());
        $this->postJson(route('mobile.signup.resend'), ['signup' => $signup])->assertUnprocessable()->assertJsonValidationErrors('code');
    }

    public function test_signup_in_the_app_takes_the_three_steps_of_the_site(): void
    {
        $this->signupReady();
        User::factory()->create(['email' => 'ja@empresa.test']);
        $this->postJson(route('mobile.signup.start'), ['email' => 'ja@empresa.test'])->assertUnprocessable()->assertJsonPath('code', 'exists');

        $start = $this->postJson(route('mobile.signup.start'), ['email' => 'Bia@Empresa.test', 'marketing' => true]);
        $start->assertOk()->assertJsonPath('email', 'bia@empresa.test')->assertJsonPath('identity', false);
        $signup = $start->json('signup');
        $this->postJson(route('mobile.signup.details'), ['signup' => $signup, 'first_name' => 'Bia', 'last_name' => 'Souza'])
            ->assertUnprocessable()->assertJsonValidationErrors('password');
        $this->postJson(route('mobile.signup.details'), ['signup' => $signup, 'first_name' => 'Bia', 'last_name' => 'Souza', 'company' => 'Souza Ltda', 'password' => '123456'])
            ->assertOk()->assertJsonPath('masked', 'bia@empresa.test');
        $this->postJson(route('mobile.signup.verify'), ['signup' => $signup, 'code' => $this->lastSignupCode() === '000000' ? '111111' : '000000'])->assertUnprocessable()->assertJsonValidationErrors('code');
        $this->assertSignedIn($this->postJson(route('mobile.signup.verify'), ['signup' => $signup, 'code' => $this->lastSignupCode(), 'device' => self::DEVICE]), 'bia@empresa.test');
        $this->assertTrue(Signup::where('email', 'bia@empresa.test')->whereNotNull('completed_at')->exists());
        // Concluído (ou um `signup` qualquer), o andamento não vale mais.
        $this->postJson(route('mobile.signup.verify'), ['signup' => $signup, 'code' => '123456'])->assertUnprocessable()->assertJsonPath('code', 'expired');
        $this->postJson(route('mobile.signup.details'), ['signup' => 'qualquer'])->assertUnprocessable()->assertJsonPath('code', 'expired');
    }

    public function test_signup_unavailable_is_said_by_the_api(): void
    {
        $this->postJson(route('mobile.signup.start'), ['email' => 'x@empresa.test'])->assertUnprocessable()->assertJsonPath('code', 'unavailable');
    }

    public function test_apple_links_with_the_password_keeps_the_refresh_token_and_revokes_it_on_deletion(): void
    {
        $this->appleReady();
        $user = $this->usedUser();
        $this->postJson(route('mobile.auth.apple'), ['identity_token' => $this->appleToken('ana@empresa.test'), 'authorization_code' => 'c.apple'])
            ->assertOk()->assertJsonPath('status', 'confirm');
        $this->assertSignedIn($this->postJson(route('mobile.auth.apple'), ['identity_token' => $this->appleToken('ana@empresa.test'), 'authorization_code' => 'c.apple', 'password' => 'password', 'device' => self::DEVICE]), $user);
        $identity = $user->identities()->where('provider', 'apple')->sole();
        $this->assertSame('r.apple-refresh', $identity->secret);
        $this->assertNotSame('r.apple-refresh', $identity->getRawOriginal('secret'), 'guardado cifrado');
        Http::assertSent(fn ($r) => $r->url() === AppleSignIn::TOKEN_URL && $r['code'] === 'c.apple' && $r['client_id'] === 'br.com.odsign.app');

        Queue::fake();
        $user->delete();
        Queue::assertPushed(RevokeAppleSignIn::class, fn ($job) => $job->refreshToken === 'r.apple-refresh');
        $this->assertNull($identity->fresh(), 'o vínculo sai com o usuário');
        (new RevokeAppleSignIn('r.apple-refresh'))->handle(app(AppleSignIn::class));
        Http::assertSent(fn ($r) => $r->url() === AppleSignIn::REVOKE_URL && $r['token'] === 'r.apple-refresh');
    }

    public function test_signup_with_apple_creates_the_account_without_password_or_code(): void
    {
        $this->appleReady();
        $this->signupReady();
        $identity = $this->postJson(route('mobile.auth.apple'), ['identity_token' => $this->appleToken('nova@empresa.test', 'apple-sub-nova'), 'authorization_code' => 'c.apple'])->assertOk()->json('identity');
        $this->assertNotEmpty($identity);
        $signup = $this->postJson(route('mobile.signup.start'), ['identity' => $identity])->assertOk()->json('signup');
        $this->assertSignedIn($this->postJson(route('mobile.signup.details'), ['signup' => $signup, 'first_name' => 'Ana', 'last_name' => 'Lima', 'device' => self::DEVICE]), 'nova@empresa.test');
        $this->assertSame('', $this->lastSignupCode());
        $user = User::where('email', 'nova@empresa.test')->sole();
        $this->assertSame('apple-sub-nova', $user->identities()->where('provider', 'apple')->value('subject'));
        $this->assertNotNull($user->email_verified_at);
    }

    public function test_the_superadmin_with_an_account_signs_in_with_apple_after_the_password(): void
    {
        $this->appleReady();
        $sa = User::factory()->superadmin()->create(['email' => 'equipe@odsign.test', 'last_login_at' => now()->subDay(), 'phone' => '5511987654321', 'phone_verified_at' => now()]);
        $this->postJson(route('mobile.auth.apple'), ['identity_token' => $this->appleToken('equipe@odsign.test', 'apple-sa'), 'authorization_code' => 'c.apple'])
            ->assertOk()->assertJsonPath('status', 'confirm');
        $this->assertSignedIn($this->postJson(route('mobile.auth.apple'), ['identity_token' => $this->appleToken('equipe@odsign.test', 'apple-sa'), 'authorization_code' => 'c.apple', 'password' => 'password', 'device' => self::DEVICE]), $sa);
        $this->assertSame('apple-sa', $sa->identities()->where('provider', 'apple')->value('subject'));
    }

    public function test_apple_is_off_until_the_integration_is_on_and_only_for_the_iphone(): void
    {
        $this->usedUser();
        $this->postJson(route('mobile.auth.apple'), ['identity_token' => $this->appleToken('ana@empresa.test')])->assertForbidden()->assertJsonPath('code', 'refused');
        $this->appleReady();
        $wrongApp = $this->idToken(['iss' => IdTokens::APPLE_ISSUER, 'aud' => 'com.outro.app', 'sub' => 's', 'email' => 'ana@empresa.test']);
        $this->postJson(route('mobile.auth.apple'), ['identity_token' => $wrongApp])->assertForbidden();
    }

    public function test_apple_integration_test_accepts_the_key_when_apple_answers_invalid_grant(): void
    {
        $ec = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'prime256v1']);
        openssl_pkey_export($ec, $p8);
        $this->assertStringContainsString('aceitas', app(AppleSignIn::class)->test(['key_id' => 'KEY1234567', 'private_key' => $p8]));
        $this->expectException(\RuntimeException::class);
        app(AppleSignIn::class)->test(['key_id' => 'curto', 'private_key' => $p8]);
    }
}
