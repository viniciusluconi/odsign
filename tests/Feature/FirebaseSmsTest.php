<?php

namespace Tests\Feature;

use App\Jobs\DeleteFirebaseUser;
use App\Models\Integration;
use App\Models\SmsCode;
use App\Models\SmsMessage;
use App\Models\User;
use App\Services\Auth\IdTokens;
use App\Services\Sms\FirebasePhoneAuth;
use App\Services\Sms\SmsCodes;
use Firebase\JWT\JWT;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\LoginHelpers;
use Tests\TestCase;

/**
 * Códigos por SMS pelo Firebase com a SMS Mais de reserva (docs/integracoes/sms.md): o servidor entrega o desafio ao
 * navegador em vez de enviar, confere o token do Firebase (chave RSA de teste no lugar das chaves do Google) e, quando
 * o Firebase não envia, o mesmo código sai pela SMS Mais.
 */
class FirebaseSmsTest extends TestCase
{
    use LoginHelpers;

    protected const PROJECT = 'odsign-teste';

    protected const PHONE = '5511987654321';

    protected string $rsa;

    protected function setUp(): void
    {
        parent::setUp();
        // A contingência dos códigos da conta (docs/integracoes/sms.md); a rota de todo dia está no PhoneOtpTest.
        config(['services.phone_otp.provider' => 'firebase']);
        Http::preventStrayRequests();
        Queue::fake([DeleteFirebaseUser::class]);
        Cache::flush();
        $key = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_RSA, 'private_key_bits' => 2048]);
        openssl_pkey_export($key, $pem);
        $this->rsa = $pem;
        $details = openssl_pkey_get_details($key)['rsa'];
        $b64 = fn (string $v) => rtrim(strtr(base64_encode($v), '+/', '-_'), '=');
        Http::fake([IdTokens::FIREBASE_KEYS => Http::response(['keys' => [['kty' => 'RSA', 'kid' => 'fb', 'use' => 'sig', 'alg' => 'RS256', 'n' => $b64($details['n']), 'e' => $b64($details['e'])]]])]);
        $this->smsReady();
    }

    protected function firebaseOn(bool $active = true): void
    {
        Integration::create(['type' => FirebasePhoneAuth::INTEGRATION, 'active' => $active, 'credentials' => [
            'api_key' => 'AIzaSyTesteTesteTesteTesteTesteTeste12', 'project_id' => self::PROJECT, 'app_id' => '1:1234567890:web:abc123def456',
        ]]);
    }

    /** Token do Firebase como o navegador recebe depois de digitar o código. */
    protected function token(array $claims = []): string
    {
        return JWT::encode($claims + [
            'iss' => 'https://securetoken.google.com/'.self::PROJECT, 'aud' => self::PROJECT, 'sub' => 'uidDoFirebase123',
            'phone_number' => '+'.self::PHONE, 'auth_time' => time(), 'iat' => time(), 'exp' => time() + 3600,
            'firebase' => ['sign_in_provider' => 'phone', 'identities' => ['phone' => ['+'.self::PHONE]]],
        ], $this->rsa, 'RS256', 'fb');
    }

    protected function person(): User
    {
        return User::factory()->create(['phone' => null, 'phone_verified_at' => null]);
    }

    /** POST do app web (Inertia, com o cabeçalho do Firebase). */
    protected function web(string $url, array $data = [], bool $firebase = true): TestResponse
    {
        return $this->post($url, $data, ['X-Inertia' => 'true', 'X-Requested-With' => 'XMLHttpRequest'] + ($firebase ? [FirebasePhoneAuth::HEADER => '1'] : []));
    }

    /** Desafio entregue à próxima página (flash do Inertia). @return array<string, mixed>|null */
    protected function challenge(string $url): ?array
    {
        return $this->get($url, ['X-Inertia' => 'true', 'X-Inertia-Version' => $this->screenVersion(), 'X-Requested-With' => 'XMLHttpRequest'])->json('flash.firebaseSms');
    }

    public function test_the_code_goes_by_firebase_and_the_token_confirms_the_phone(): void
    {
        $this->firebaseOn();
        $user = $this->person();
        $this->actingAs($user);

        $this->web(route('phone.send'), ['phone' => '(11) 98765-4321', 'channel' => 'sms'])->assertSessionHasNoErrors();
        $this->assertSame([], $this->smsTexts(), 'nada sai pela SMS Mais');
        $challenge = $this->challenge(route('phone.show'));
        $this->assertSame(['phone', '+'.self::PHONE, self::PROJECT, 40], [$challenge['purpose'], $challenge['phone'], $challenge['config']['projectId'], strlen($challenge['handle'])]);
        $message = SmsMessage::sole();
        $this->assertSame(['firebase', 'accepted', 'phone_verification'], [$message->provider, $message->status, $message->action]);
        $this->assertSame('firebase', SmsCode::sole()->via);

        // 6 dígitos não conferem com o código do Firebase (só o token).
        $this->web(route('phone.verify'), ['code' => '123456'])->assertSessionHasErrors('code');
        $this->web(route('phone.verify'), ['code' => $this->token()])->assertSessionHasNoErrors();
        $this->assertSame(self::PHONE, $user->fresh()->phone);
        $this->assertNotNull($user->fresh()->phone_verified_at);
        $this->assertSame('delivered', $message->fresh()->status);
        Queue::assertPushed(DeleteFirebaseUser::class, fn ($job) => $job->uid === 'uidDoFirebase123' && $job->projectId === self::PROJECT);
    }

    public function test_without_the_header_or_with_the_integration_off_the_code_goes_by_sms_mais(): void
    {
        $this->firebaseOn(active: false);
        $this->actingAs($this->person());
        $this->web(route('phone.send'), ['phone' => '(11) 98765-4321', 'channel' => 'sms'])->assertSessionHasNoErrors();
        $this->assertCount(1, $this->smsTexts());

        Integration::where('type', FirebasePhoneAuth::INTEGRATION)->update(['active' => true]);
        $this->actingAs($other = $this->person());
        // Apps do celular e telas antigas não mandam o cabeçalho.
        $this->web(route('phone.send'), ['phone' => '(11) 98765-1111', 'channel' => 'sms'], firebase: false)->assertSessionHasNoErrors();
        $this->assertCount(2, $this->smsTexts());
        $this->assertNull(SmsCode::where('subject_id', $other->id)->sole()->via);
    }

    /** Respostas do Firebase aos pedidos do servidor (envio e conferência). */
    protected function googleAnswers(mixed $send, mixed $check = null): void
    {
        Http::fake([
            'identitytoolkit.googleapis.com/v1/accounts:sendVerificationCode*' => $send,
            'identitytoolkit.googleapis.com/v1/accounts:signInWithPhoneNumber*' => $check ?? Http::response([], 500),
        ]);
    }

    protected function captcha(): array
    {
        return [FirebasePhoneAuth::CAPTCHA_FIELD => str_repeat('tokenDoRecaptcha_-', 5)];
    }

    protected function owner(): User
    {
        return User::factory()->create(['phone' => self::PHONE, 'phone_verified_at' => now()]);
    }

    protected function google(string $method): int
    {
        return Http::recorded(fn ($r) => str_contains($r->url(), "accounts:{$method}"))->count();
    }

    public function test_the_password_code_is_asked_and_checked_by_the_server_without_the_phone_in_the_browser(): void
    {
        $this->firebaseOn();
        $user = $this->owner();
        $this->googleAnswers(
            Http::response(['sessionInfo' => 'sessao-secreta']),
            Http::sequence()->push(['error' => ['message' => 'INVALID_CODE']], 400)
                ->push(['localId' => 'uidDoFirebase123', 'phoneNumber' => '+'.self::PHONE, 'idToken' => 'x']),
        );

        $this->web(route('password.sms'), ['email' => $user->email] + $this->captcha())->assertRedirect(route('password.code'));
        $this->assertSame([], $this->smsTexts(), 'nada sai pela SMS Mais');
        Http::assertSent(fn ($r) => str_contains($r->url(), 'accounts:sendVerificationCode') && $r['phoneNumber'] === '+'.self::PHONE
            && $r['recaptchaToken'] === $this->captcha()['recaptcha'] && $r->hasHeader('X-Firebase-Locale', 'pt-BR'));
        $page = $this->get(route('password.code'), ['X-Inertia' => 'true', 'X-Inertia-Version' => $this->screenVersion(), 'X-Requested-With' => 'XMLHttpRequest']);
        $this->assertNull($page->json('flash.firebaseSms'));
        foreach ([self::PHONE, 'sessao-secreta'] as $secret) {
            $this->assertStringNotContainsString($secret, (string) $page->getContent());
        }
        $this->assertSame(self::PROJECT, $page->json('props.captcha.projectId'));
        $row = SmsCode::sole();
        $this->assertSame(['password', 'firebase'], [$row->purpose, $row->via]);
        $this->assertStringNotContainsString('sessao-secreta', (string) Cache::get(SmsCodes::SESSION_INFO_KEY.$row->id));

        $this->web(route('password.code.verify'), ['code' => '000000'])->assertSessionHasErrors('code');
        $this->assertSame(1, $row->fresh()->attempts);
        $this->web(route('password.code.verify'), ['code' => '123456'])->assertSessionHasNoErrors();
        $this->assertNotNull($row->fresh()->consumed_at);
        $this->assertSame('delivered', SmsMessage::sole()->status);
        Queue::assertPushed(DeleteFirebaseUser::class, fn ($job) => $job->uid === 'uidDoFirebase123');
    }

    public function test_an_unknown_email_gets_the_same_screen_and_nothing_goes_to_google(): void
    {
        $this->firebaseOn();
        $this->web(route('password.sms'), ['email' => 'ninguem@exemplo.test'] + $this->captcha())->assertRedirect(route('password.code'));
        $this->assertSame(0, $this->google('sendVerificationCode'));
        $this->assertSame(0, SmsMessage::count());
    }

    public function test_when_firebase_refuses_the_server_the_code_goes_by_sms_mais_in_the_same_request(): void
    {
        $this->firebaseOn();
        $user = $this->owner();
        $this->googleAnswers(Http::response(['error' => ['message' => 'CAPTCHA_CHECK_FAILED : Hostname match not found']], 400));

        $this->web(route('password.sms'), ['email' => $user->email] + $this->captcha())->assertRedirect(route('password.code'));
        $this->assertCount(1, $this->smsTexts());
        $failed = SmsMessage::where('provider', 'firebase')->sole();
        $this->assertSame(['failed', 'O Firebase não enviou (CAPTCHA_CHECK_FAILED).'], [$failed->status, $failed->error]);
        $this->web(route('password.code.verify'), ['code' => $this->lastSmsCode()])->assertSessionHasNoErrors();
        $this->assertSame(0, $this->google('signInWithPhoneNumber'));
    }

    public function test_without_the_captcha_or_on_resend_the_code_goes_by_sms_mais(): void
    {
        $this->firebaseOn();
        $user = $this->owner();
        $this->googleAnswers(Http::response(['sessionInfo' => 'sessao']));

        $this->web(route('password.sms'), ['email' => $user->email]);
        $this->assertSame([1, 0], [count($this->smsTexts()), $this->google('sendVerificationCode')]);
        $this->travel(61)->seconds();
        $this->web(route('password.sms'), ['email' => $user->email] + $this->captcha());
        $this->assertSame([1, 1], [count($this->smsTexts()), $this->google('sendVerificationCode')]);
        $this->travel(61)->seconds();
        $this->web(route('password.sms'), ['email' => $user->email] + $this->captcha());
        $this->assertSame([2, 1], [count($this->smsTexts()), $this->google('sendVerificationCode')]);
        $this->web(route('password.code.verify'), ['code' => $this->lastSmsCode()])->assertSessionHasNoErrors();
    }

    public function test_the_server_check_keeps_the_attempt_limit_and_refuses_other_numbers(): void
    {
        $this->firebaseOn();
        $user = $this->owner();
        $wrong = ['error' => ['message' => 'INVALID_CODE']];
        $this->googleAnswers(Http::response(['sessionInfo' => 'sessao']), Http::sequence()
            ->push([], 503)->push($wrong, 400)->push($wrong, 400)->push($wrong, 400)->push($wrong, 400)
            ->push(['localId' => 'uidOutro', 'phoneNumber' => '+5511900000000'])
            ->push(['localId' => 'uidDoFirebase123', 'phoneNumber' => '+'.self::PHONE]));
        $codes = app(SmsCodes::class);
        request()->merge($this->captcha());
        $row = $codes->send('login', $user, self::PHONE, ['user_id' => $user->id]);
        $this->assertSame('firebase', $row->via);

        $errors = [];
        for ($i = 0; $i < 7; $i++) {
            try {
                $codes->verify('login', $user, '123456');
            } catch (\RuntimeException $e) {
                $errors[] = $e->getMessage();
            }
        }
        // Firebase fora do ar não gasta tentativa; depois da quinta, nem o código certo entra.
        $this->assertCount(7, $errors);
        $this->assertStringContainsString('agora', $errors[0]);
        $this->assertStringContainsString('4 tentativas', $errors[1]);
        $this->assertStringContainsString('expirou', $errors[5]);
        $this->assertStringContainsString('esgotadas', $errors[6]);
        $this->assertSame(6, $this->google('signInWithPhoneNumber'));
        $this->assertNull($row->fresh()->consumed_at);
    }

    public function test_the_browser_purposes_never_go_by_the_server_and_vice_versa(): void
    {
        $this->assertSame([], array_intersect(FirebasePhoneAuth::PURPOSES, FirebasePhoneAuth::SERVER_PURPOSES));
        $this->firebaseOn();
        $user = $this->owner();
        // Só o cabeçalho do app web, sem o reCAPTCHA: nada de desafio com o celular da conta.
        request()->headers->set(FirebasePhoneAuth::HEADER, '1');
        app(SmsCodes::class)->send('login', $user, self::PHONE, ['user_id' => $user->id]);
        $this->assertCount(1, $this->smsTexts());
        $this->assertNull(app(SmsCodes::class)->challenge());
    }

    public function test_forged_reused_or_other_number_tokens_are_refused(): void
    {
        $this->firebaseOn();
        $user = $this->person();
        $this->actingAs($user);
        $this->web(route('phone.send'), ['phone' => '(11) 98765-4321', 'channel' => 'sms']);

        $other = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_RSA, 'private_key_bits' => 2048]);
        openssl_pkey_export($other, $pem);
        $forged = JWT::encode(['iss' => 'https://securetoken.google.com/'.self::PROJECT, 'aud' => self::PROJECT, 'sub' => 'x', 'phone_number' => '+'.self::PHONE, 'auth_time' => time(), 'exp' => time() + 600, 'firebase' => ['sign_in_provider' => 'phone']], $pem, 'RS256', 'fb');
        foreach ([
            $forged,
            $this->token(['phone_number' => '+5511900000000']),
            $this->token(['aud' => 'outro-projeto', 'iss' => 'https://securetoken.google.com/outro-projeto']),
            $this->token(['firebase' => ['sign_in_provider' => 'password']]),
            // Entrada no Firebase de antes do pedido do código (token antigo reaproveitado).
            $this->token(['auth_time' => time() - 3600]),
        ] as $token) {
            $this->web(route('phone.verify'), ['code' => $token])->assertSessionHasErrors('code');
        }
        $this->assertNull($user->fresh()->phone_verified_at);

        $token = $this->token();
        $this->web(route('phone.verify'), ['code' => $token])->assertSessionHasNoErrors();
        // O mesmo token num código novo não vale de novo.
        $user->forceFill(['phone_verified_at' => null])->save();
        $this->travel(61)->seconds();
        $this->web(route('phone.send'), ['phone' => '(11) 98765-4321', 'channel' => 'sms']);
        $this->web(route('phone.verify'), ['code' => $token])->assertSessionHasErrors('code');
        Queue::assertPushed(DeleteFirebaseUser::class, 1);
    }

    public function test_when_firebase_does_not_send_the_same_code_goes_by_sms_mais_at_once(): void
    {
        $this->firebaseOn();
        $user = $this->person();
        $this->actingAs($user);
        $this->web(route('phone.send'), ['phone' => '(11) 98765-4321', 'channel' => 'sms']);
        $handle = $this->challenge(route('phone.show'))['handle'];

        $this->postJson(route('sms.firebase.fallback'), ['handle' => str_repeat('a', 40)])->assertStatus(422);
        $this->postJson(route('sms.firebase.fallback'), ['handle' => $handle, 'reason' => 'auth/captcha-check-failed'])->assertOk()->assertJson(['sent' => true]);
        $this->assertCount(1, $this->smsTexts());
        // Uma vez só.
        $this->postJson(route('sms.firebase.fallback'), ['handle' => $handle])->assertStatus(422);
        $this->assertCount(1, $this->smsTexts());

        $failed = SmsMessage::where('provider', 'firebase')->sole();
        $this->assertSame('failed', $failed->status);
        $this->assertStringContainsString('auth/captcha-check-failed', (string) $failed->error);
        $this->assertSame('smsmais', SmsMessage::whereKeyNot($failed->id)->sole()->provider);

        $this->web(route('phone.verify'), ['code' => $this->lastSmsCode()])->assertSessionHasNoErrors();
        $this->assertNotNull($user->fresh()->phone_verified_at);
    }

    public function test_the_fallback_only_works_in_the_session_that_got_the_challenge(): void
    {
        $this->firebaseOn();
        $this->actingAs($this->person());
        $this->web(route('phone.send'), ['phone' => '(11) 98765-4321', 'channel' => 'sms']);
        $handle = $this->challenge(route('phone.show'))['handle'];

        $this->flushSession();
        $this->actingAs($this->person());
        $this->postJson(route('sms.firebase.fallback'), ['handle' => $handle])->assertStatus(422);
        $this->assertSame([], $this->smsTexts());
    }

    public function test_the_resend_of_a_firebase_code_goes_by_sms_mais(): void
    {
        $this->firebaseOn();
        $user = $this->person();
        $this->actingAs($user);
        $this->web(route('phone.send'), ['phone' => '(11) 98765-4321', 'channel' => 'sms']);
        $this->web(route('phone.send'), ['phone' => '(11) 98765-4321', 'channel' => 'sms'])->assertSessionHasErrors('phone'); // intervalo de reenvio
        $this->travel(61)->seconds();
        $this->web(route('phone.send'), ['phone' => '(11) 98765-4321', 'channel' => 'sms'])->assertSessionHasNoErrors();
        $this->assertCount(1, $this->smsTexts());
        $this->web(route('phone.verify'), ['code' => $this->lastSmsCode()])->assertSessionHasNoErrors();
    }

    public function test_superadmin_saves_and_tests_the_firebase_configuration(): void
    {
        $sa = User::factory()->superadmin()->create();
        $this->actingAs($sa)->put(route('superadmin.integrations.update', 'firebase_sms'), ['active' => true, 'credentials' => ['api_key' => 'chave-errada', 'project_id' => self::PROJECT, 'app_id' => '1:1234567890:web:abc123']])->assertSessionHasErrors('credentials.api_key');
        $this->actingAs($sa)->put(route('superadmin.integrations.update', 'firebase_sms'), ['active' => true, 'credentials' => ['api_key' => ' AIzaSyTesteTesteTesteTesteTesteTeste12 ', 'project_id' => self::PROJECT, 'app_id' => '1:1234567890:web:abc123']])->assertSessionHas('success');
        $this->assertTrue(app(FirebasePhoneAuth::class)->ready());
        $page = $this->get(route('superadmin.sms.index', ['tab' => 'conexao']));
        $page->assertInertia(fn ($p) => $p->where('firebase.active', true)->where('firebase.ready', true)->where('firebase.credentials.api_key', '••••te12')->where('firebase.credentials.app_id', '1:1234567890:web:abc123'));
        // Salvar com a chave mascarada mantém a chave.
        $this->put(route('superadmin.integrations.update', 'firebase_sms'), ['active' => true, 'credentials' => ['api_key' => '••••te12', 'project_id' => self::PROJECT, 'app_id' => '1:1234567890:web:abc123']])->assertSessionHas('success');
        $this->assertSame('AIzaSyTesteTesteTesteTesteTesteTeste12', Integration::where('type', 'firebase_sms')->value('credentials')['api_key']);

        $host = parse_url((string) config('app.url'), PHP_URL_HOST);
        // O Firebase responde com o número do projeto (o do ID do app Web).
        Http::fake(['identitytoolkit.googleapis.com/v1/projects*' => Http::sequence()
            ->push(['projectId' => '1234567890', 'authorizedDomains' => ['localhost', $host]])
            ->push(['projectId' => '1234567890', 'authorizedDomains' => ['outro.exemplo.test']])
            ->push(['error' => ['message' => 'API key not valid. Please pass a valid API key.']], 400)]);
        $this->post(route('superadmin.integrations.test', 'firebase_sms'))->assertSessionHas('success');
        $this->post(route('superadmin.integrations.test', 'firebase_sms'))->assertSessionHas('error', fn ($m) => str_contains($m, "Autorize o domínio {$host}"));
        $this->post(route('superadmin.integrations.test', 'firebase_sms'))->assertSessionHas('error', fn ($m) => str_contains($m, 'API key not valid'));
    }

    public function test_tokens_are_told_apart_from_codes(): void
    {
        $this->assertTrue(FirebasePhoneAuth::looksLikeToken($this->token()));
        foreach (['123456', '123 456', 'abcde-fghij', str_repeat('a', 200), 'a.b.c'] as $code) {
            $this->assertFalse(FirebasePhoneAuth::looksLikeToken($code), $code);
        }
    }
}
