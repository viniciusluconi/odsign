<?php

namespace Tests\Feature;

use App\Http\Controllers\Auth\LoginController;
use App\Models\Account;
use App\Models\ActivityLog;
use App\Models\Feature;
use App\Models\FeatureOverride;
use App\Models\Integration;
use App\Models\User;
use App\Models\WhatsappAction;
use App\Models\WhatsappTemplate;
use App\Services\Auth\PhoneLogin;
use App\Services\Auth\Totp;
use App\Services\Auth\TwoFactor;
use App\Services\FeatureManager;
use App\Services\IntegrationConfigurator;
use App\Services\Verification\VerificationCodes;
use App\Services\WhatsApp\TemplateSchema;
use App\Services\WhatsApp\WhatsAppActions;
use App\Services\WhatsApp\WhatsAppService;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\LoginHelpers;
use Tests\TestCase;

/**
 * Entrar com o celular confirmado, sem senha (24/12/2026, docs/modulos/login-telefone.md): código pelo WhatsApp ou por SMS,
 * a mesma resposta para todo número e o Superadmin com as duas etapas depois do código. Meta e SMS Mais simulados.
 */
class PhoneLoginTest extends TestCase
{
    use LoginHelpers;

    protected const PHONE = '5511987654321';

    protected const WRONG = 'Código incorreto ou expirado. Confira o código ou peça um novo.';

    /** @var list<array{to: string, code: string}> códigos enviados à Meta, na ordem */
    protected array $sent = [];

    protected bool $metaFails = false;

    protected function setUp(): void
    {
        parent::setUp();
        Sleep::fake();
        Http::preventStrayRequests();
        Http::fake(['graph.facebook.com/v27.0/222/messages*' => function (HttpRequest $r) {
            if ($this->metaFails) {
                return Http::response(['error' => ['code' => 131026, 'message' => 'Message undeliverable']], 400);
            }
            $this->sent[] = ['to' => (string) $r['to'], 'code' => (string) ($r->data()['template']['components'][0]['parameters'][0]['text'] ?? '')];

            return Http::response(['messaging_product' => 'whatsapp', 'contacts' => [['input' => $r['to'], 'wa_id' => $r['to']]], 'messages' => [['id' => 'wamid.P'.count($this->sent)]]]);
        }]);
    }

    public function test_the_field_takes_a_phone_only_with_the_feature_and_a_channel(): void
    {
        $this->assertFalse(app(FeatureManager::class)->enabledForAccount(PhoneLogin::FEATURE, null), 'A funcionalidade nasce desligada.');
        $this->assertTrue(FeatureManager::isBase(PhoneLogin::FEATURE));
        $this->get(route('login'))->assertInertia(fn ($p) => $p->where('phone', null));
        $this->ask()->assertSessionHasErrors('phone');

        $this->turn(true);
        $this->get(route('login'))->assertInertia(fn ($p) => $p->where('phone', null));
        $this->smsReady(['login_code']);
        $this->get(route('login'))->assertInertia(fn ($p) => $p->where('phone', 'sms'));
        $this->whatsappReady();
        $this->get(route('login'))->assertInertia(fn ($p) => $p->where('phone', 'whatsapp'));
    }

    public function test_the_code_goes_by_whatsapp_and_opens_the_same_session_as_the_password(): void
    {
        $this->ready();
        $user = $this->person();

        foreach (['(11) 98765-4321', '11987654321', '+55 11 98765-4321', '5511987654321', '011 98765 4321'] as $i => $typed) {
            $this->travel(61)->minutes();
            $this->ask(['phone' => $typed, 'remember' => false])->assertRedirect(route('login.code'));
            $this->assertCount($i + 1, $this->sent, $typed);
        }
        $this->get(route('login.code'))->assertInertia(fn ($p) => $p->component('Auth/LoginCode')
            ->where('phone', '+55 11 •••••-4321')->where('channel', 'whatsapp')->where('channels', ['whatsapp', 'sms'])->missing('email'));
        $this->assertSame([], $this->smsTexts());

        $code = $this->lastCode();
        $this->answer($code === '000000' ? '111111' : '000000')->assertSessionHasErrors(['code' => self::WRONG]);
        $this->assertGuest();
        $response = $this->answer($code)->assertRedirect(route('home'));
        $this->assertAuthenticatedAs($user);
        $this->assertFalse($this->remembered($response));
        $this->assertNull(session(LoginController::SMS_SESSION));
        $this->assertStringContainsString('(código pelo WhatsApp)', (string) ActivityLog::where('action', 'login')->latest('id')->value('description'));
    }

    public function test_sms_replaces_whatsapp_and_only_the_last_code_enters(): void
    {
        $this->ready();
        $user = $this->person();
        $this->ask();
        $first = $this->lastCode();

        // Receber por SMS na tela do código: na hora, sem mandar o número de novo e com o "Manter conectado" do login.
        $this->inertiaPost(route('login.phone'), ['channel' => 'sms'])->assertRedirect(route('login.code'))->assertSessionHasNoErrors();
        $this->get(route('login.code'))->assertInertia(fn ($p) => $p->where('channel', 'sms'));
        $sms = $this->lastSmsCode();
        if ($first !== $sms) {
            $this->answer($first)->assertSessionHasErrors('code');
        }
        $this->assertTrue($this->remembered($this->answer($sms)->assertRedirect(route('home'))));
        $this->assertAuthenticatedAs($user);
        $this->assertStringContainsString('(código por SMS)', (string) ActivityLog::where('action', 'login')->latest('id')->value('description'));
    }

    public function test_a_failed_second_send_keeps_the_code_already_received(): void
    {
        $this->ready();
        $user = $this->person();
        $this->inertiaPost(route('login.phone'), ['phone' => self::PHONE, 'channel' => 'sms']);
        $code = $this->lastSmsCode();

        $this->metaFails = true;
        $this->inertiaPost(route('login.phone'), ['channel' => 'whatsapp'])->assertRedirect(route('login.code'))->assertSessionHasNoErrors();
        $this->answer($code)->assertRedirect(route('home'));
        $this->assertAuthenticatedAs($user);
    }

    public function test_every_number_gets_the_same_answer_and_only_the_owner_gets_a_code(): void
    {
        $this->ready();
        $this->person(['phone' => '5511911110001', 'phone_verified_at' => null]);
        $this->person(['phone' => '5511911110002', 'status' => 'blocked']);
        $this->person(['phone' => '5511911110003', 'role' => 'sender', 'account_id' => Account::factory()->create(['status' => 'suspended'])->id]);
        // O mesmo número confirmado em duas contas: ninguém entra por ele, nem com uma delas bloqueada.
        $this->person(['phone' => '5511911110004']);
        $this->person(['phone' => '5511911110004', 'status' => 'blocked']);
        $this->person(['phone' => '5511911110005', 'two_factor_method' => TwoFactor::TOTP, 'two_factor_secret' => Totp::secret(), 'two_factor_confirmed_at' => now()]);
        $off = $this->person(['phone' => '5511911110007']);
        FeatureOverride::create(['scope' => 'user', 'scope_id' => $off->id, 'feature_key' => PhoneLogin::FEATURE, 'enabled' => false]);
        app(FeatureManager::class)->flush();

        foreach (range(0, 7) as $n) {
            $response = $this->ask(['phone' => '551191111000'.$n])->assertRedirect(route('login.code'))->assertSessionHasNoErrors();
            $this->assertSame((string) strlen((string) $response->getContent()), $response->headers->get('Content-Length'), 'A resposta termina antes do envio.');
            $this->get(route('login.code'))->assertInertia(fn ($p) => $p->where('phone', '+55 11 •••••-000'.$n)->where('channel', 'whatsapp'));
            $this->answer('123456')->assertSessionHasErrors(['code' => self::WRONG]);
        }
        $this->assertSame([], $this->sent);
        $this->assertSame([], $this->smsTexts());
        $this->assertGuest();
    }

    /** Por SMS, só celular do Brasil: o de fora recebe pelo WhatsApp, com ou sem conta, no site e nos apps. */
    public function test_a_foreign_number_gets_the_code_only_by_whatsapp(): void
    {
        $this->ready();
        $this->person(['phone' => '351912345678']);
        foreach (['+351 912 345 678' => 1, '+351 912 345 679' => 0] as $phone => $codes) {
            $this->sent = [];
            $this->ask(['phone' => $phone, 'channel' => 'sms'])->assertRedirect(route('login.code'));
            $this->get(route('login.code'))->assertInertia(fn ($p) => $p->where('channel', 'whatsapp')->where('channels', ['whatsapp']));
            $this->askInApp(['phone' => $phone, 'channel' => 'sms'])->assertOk()->assertJsonPath('channel', 'whatsapp')->assertJsonPath('channels', ['whatsapp']);
            $this->assertCount($codes, $this->sent, 'o segundo pedido espera o intervalo');
        }
        $this->assertSame([], $this->smsTexts());
        $this->askInApp(['channel' => 'sms'])->assertJsonPath('channel', 'sms')->assertJsonPath('channels', ['whatsapp', 'sms']);
    }

    public function test_an_invalid_number_stays_on_the_login(): void
    {
        $this->ready();
        foreach (['1234', '(11) 98765', 'ana@empresa.test', '99 99999-99999'] as $typed) {
            $this->ask(['phone' => $typed])->assertSessionHasErrors('phone');
        }
        $this->inertiaPost(route('login.phone'), ['channel' => 'sms'])->assertRedirect(route('login'));
        $this->get(route('login.code'))->assertRedirect(route('login'));
    }

    public function test_the_superadmin_enters_by_phone_and_still_passes_the_second_step(): void
    {
        $this->ready();
        config(['auth.two_factor.superadmin' => true]);
        $secret = Totp::secret();
        $sa = User::factory()->superadmin()->create(['phone' => self::PHONE, 'phone_verified_at' => now()]);

        // Sem as duas etapas ativas, entra antes com a senha para ativar.
        $this->ask();
        $this->assertSame([], $this->sent);

        $sa->forceFill(['two_factor_method' => TwoFactor::TOTP, 'two_factor_secret' => $secret, 'two_factor_confirmed_at' => now()])->save();
        $this->ask();
        $this->assertCount(1, $this->sent);
        $this->answer($this->lastCode())->assertRedirect(route('login.two-factor'));
        $this->assertGuest();
        $this->inertiaPost(route('login.two-factor.verify'), ['code' => Totp::code($secret, time())])->assertRedirect();
        $this->assertAuthenticatedAs($sa);
    }

    /** Duas etapas pelo WhatsApp: a segunda seria outro código no mesmo celular. Com a senha, ela continua. */
    public function test_the_phone_code_is_enough_for_who_uses_whatsapp_in_the_second_step(): void
    {
        $this->ready();
        config(['auth.two_factor.superadmin' => true]);
        $twoFactor = ['two_factor_method' => TwoFactor::WHATSAPP, 'two_factor_confirmed_at' => now()];
        $user = $this->person($twoFactor);
        $this->actingAs($user)->get(route('settings.security'))->assertInertia(fn ($p) => $p->where('logins.phone', '+55 11 •••••-4321'));
        $this->post(route('logout'));

        foreach (['whatsapp', 'sms'] as $channel) {
            $this->travel(2)->minutes();
            $this->ask(['channel' => $channel]);
            $this->answer($channel === 'sms' ? $this->lastSmsCode() : $this->lastCode())->assertRedirect(route('home'));
            $this->assertAuthenticatedAs($user);
            $this->post(route('logout'));
            $this->assertGuest();
        }
        $this->assertCount(1, $this->sent, 'Nenhum código das duas etapas saiu.');
        $this->inertiaPost(route('login'), ['email' => $user->email, 'password' => 'password'])->assertRedirect(route('login.two-factor'));
        $this->assertGuest();
        $user->delete();

        $sa = User::factory()->superadmin()->create($twoFactor + ['phone' => self::PHONE, 'phone_verified_at' => now()]);
        $this->travel(2)->minutes();
        $this->ask();
        $this->answer($this->lastCode())->assertRedirect();
        $this->assertAuthenticatedAs($sa);
        $this->get(route('superadmin.dashboard'))->assertOk();
    }

    public function test_who_uses_the_authenticator_app_does_not_enter_by_phone(): void
    {
        $this->ready();
        $this->person(['two_factor_method' => TwoFactor::TOTP, 'two_factor_secret' => Totp::secret(), 'two_factor_confirmed_at' => now()]);
        $this->ask()->assertRedirect(route('login.code'));
        $this->assertSame([], $this->sent);
    }

    public function test_the_code_enters_only_on_the_phone_that_received_it(): void
    {
        $this->ready();
        $user = $this->person();
        $this->ask();
        $code = $this->lastCode();
        $user->forceFill(['phone' => '5511922223333'])->save();
        $this->answer($code)->assertSessionHasErrors('code');
        $this->assertGuest();
    }

    public function test_the_old_number_without_the_ninth_digit_is_found(): void
    {
        $this->ready();
        $this->person(['phone' => '551187654321']);
        $this->ask();
        $this->assertCount(1, $this->sent);
        // Um fixo nunca vira o celular de outra pessoa.
        $this->person(['phone' => '5511932345678']);
        $this->ask(['phone' => '(11) 3234-5678']);
        $this->assertCount(1, $this->sent);
    }

    public function test_requests_are_limited_by_number_and_by_connection_with_or_without_an_account(): void
    {
        $this->ready();
        foreach (range(1, PhoneLogin::PER_PHONE_HOUR) as $i) {
            $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.'.$i])->ask()->assertSessionHasNoErrors();
        }
        $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.99'])->ask()->assertSessionHasErrors('phone');

        foreach (range(1, PhoneLogin::PER_CONNECTION_HOUR) as $i) {
            $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.7'])->ask(['phone' => '55119000000'.sprintf('%02d', $i)])->assertSessionHasNoErrors();
        }
        $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.7'])->ask(['phone' => '5511900000099'])->assertSessionHasErrors('phone');
    }

    public function test_the_attempts_run_out(): void
    {
        $this->ready();
        $this->person();
        $this->ask();
        $code = $this->lastCode();
        foreach (range(1, VerificationCodes::MAX_ATTEMPTS) as $i) {
            $this->answer($code === '000000' ? '111111' : '000000')->assertSessionHasErrors('code');
        }
        $this->answer($code)->assertSessionHasErrors('code');
        $this->assertGuest();
    }

    public function test_security_shows_the_phone_as_a_way_in(): void
    {
        $this->ready();
        $user = $this->person();
        $this->actingAs($user)->get(route('settings.security'))->assertInertia(fn ($p) => $p->where('logins.phone', '+55 11 •••••-4321'));
        $this->turn(false);
        $this->get(route('settings.security'))->assertInertia(fn ($p) => $p->where('logins.phone', null));
    }

    // ── Nas telas dos apps (docs/modulos/app-login.md) ─────────────────────────────────────────────────────────────────

    public function test_the_apps_offer_the_phone_only_when_the_login_takes_it(): void
    {
        $this->smsReady(['login_code']);
        $this->getJson(route('mobile.auth.options'))->assertOk()->assertJsonPath('data.phone', null);
        $this->askInApp()->assertForbidden()->assertJsonPath('code', 'refused');
        $this->answerInApp('123456')->assertUnprocessable()->assertJsonPath('errors.code.0', self::WRONG);

        $this->turn(true);
        $this->getJson(route('mobile.auth.options'))->assertOk()->assertJsonPath('data.phone.channels', ['sms']);
        $this->whatsappReady();
        $this->getJson(route('mobile.auth.options', ['platform' => 'android']))->assertOk()->assertJsonPath('data.phone.channels', ['whatsapp', 'sms']);
    }

    public function test_the_code_opens_the_device_session_in_the_apps(): void
    {
        $this->ready();
        $user = $this->person();
        $this->askInApp(['phone' => '(11) 98765-4321'])->assertOk()->assertExactJson([
            'phone' => '+55 11 •••••-4321', 'channel' => 'whatsapp', 'channels' => ['whatsapp', 'sms'], 'sms_reserve' => false,
            'ttl' => VerificationCodes::TTL_MINUTES, 'resend_in' => VerificationCodes::RESEND_SECONDS,
        ]);
        $code = $this->lastCode();
        $this->answerInApp($code === '000000' ? '111111' : '000000')->assertUnprocessable()->assertJsonPath('errors.code.0', self::WRONG);
        $token = $this->answerInApp($code)->assertOk()->assertJsonPath('status', 'signed_in')->assertJsonPath('data.user.email', $user->email)->json('token');
        $this->getJson(route('mobile.me'), ['Authorization' => "Bearer {$token}"])->assertOk();
        $this->assertStringContainsString('(app do celular, código pelo WhatsApp)', (string) ActivityLog::where('action', 'login')->latest('id')->value('description'));
        // O código vale uma vez só.
        $this->answerInApp($code)->assertUnprocessable();

        // Por SMS, sem o reCAPTCHA do navegador: sai pela SMS Mais.
        $this->askInApp(['channel' => 'sms'])->assertOk()->assertJsonPath('channel', 'sms');
        $this->answerInApp($this->lastSmsCode())->assertOk()->assertJsonPath('status', 'signed_in');
        $this->assertStringContainsString('código por SMS', (string) ActivityLog::where('action', 'login')->latest('id')->value('description'));
    }

    public function test_the_apps_never_say_whether_the_number_has_an_account(): void
    {
        $this->ready();
        $this->person(['phone' => '5511911112222', 'phone_verified_at' => null]);
        foreach (['5511911112222', '5511933334444'] as $phone) {
            $this->askInApp(['phone' => $phone])->assertOk()->assertJsonPath('channel', 'whatsapp')->assertHeader('Content-Length');
            $this->answerInApp('123456', $phone)->assertUnprocessable()->assertJsonPath('errors.code.0', self::WRONG);
        }
        $this->assertSame([], $this->sent);
        $this->askInApp(['phone' => '123'])->assertUnprocessable()->assertJsonValidationErrors('phone');
    }

    public function test_the_limits_of_the_site_and_of_the_apps_are_the_same(): void
    {
        $this->ready();
        foreach (range(1, PhoneLogin::PER_PHONE_HOUR) as $i) {
            $i % 2 ? $this->askInApp()->assertOk() : $this->ask()->assertSessionHasNoErrors();
        }
        $this->askInApp()->assertUnprocessable()->assertJsonValidationErrors('phone');
    }

    public function test_the_second_step_comes_after_the_code_in_the_apps(): void
    {
        $this->ready();
        $this->person(['is_superadmin' => true, 'two_factor_secret' => Totp::secret(), 'two_factor_confirmed_at' => now(), 'two_factor_recovery_codes' => []]);
        $this->askInApp()->assertOk();
        $this->answerInApp($this->lastCode())->assertForbidden()->assertJsonPath('code', 'two_factor')->assertJsonPath('method', 'totp')->assertJsonMissingPath('token');
    }

    public function test_the_phone_code_is_enough_in_the_apps_for_who_uses_whatsapp_in_the_second_step(): void
    {
        $this->ready();
        $this->person(['two_factor_method' => TwoFactor::WHATSAPP, 'two_factor_confirmed_at' => now()]);
        $this->askInApp()->assertOk();
        $this->answerInApp($this->lastCode())->assertOk()->assertJsonPath('status', 'signed_in');
        $this->assertCount(1, $this->sent, 'Nenhum código das duas etapas saiu.');
    }

    // ── Apoio ─────────────────────────────────────────────────────────────────────────────────────────────────────────

    protected function person(array $extra = []): User
    {
        return User::factory()->create($extra + ['phone' => self::PHONE, 'phone_verified_at' => now(), 'last_login_at' => now()->subDay()]);
    }

    protected function ask(array $data = []): TestResponse
    {
        return $this->inertiaPost(route('login.phone'), $data + ['phone' => self::PHONE, 'remember' => true]);
    }

    protected function answer(string $code): TestResponse
    {
        return $this->inertiaPost(route('login.code.verify'), ['code' => $code]);
    }

    protected function askInApp(array $data = []): TestResponse
    {
        return $this->postJson(route('mobile.auth.phone.code'), $data + ['phone' => self::PHONE]);
    }

    protected function answerInApp(string $code, string $phone = self::PHONE): TestResponse
    {
        return $this->postJson(route('mobile.auth.phone.verify'), ['phone' => $phone, 'code' => $code, 'device' => ['platform' => 'ios', 'name' => 'iPhone de Ana']]);
    }

    protected function lastCode(): string
    {
        return (string) (end($this->sent)['code'] ?? '');
    }

    protected function ready(): void
    {
        $this->turn(true);
        $this->smsReady(['login_code']);
        $this->whatsappReady();
    }

    protected function turn(bool $on): void
    {
        app(FeatureManager::class)->sync();
        Feature::where('key', PhoneLogin::FEATURE)->update(['default_enabled' => $on]);
        app(FeatureManager::class)->flush();
    }

    protected function whatsappReady(): void
    {
        Integration::create(['type' => 'whatsapp', 'active' => true, 'credentials' => [
            'token' => 'EAAG-TOKEN', 'waba_id' => '111', 'phone_number_id' => '222', 'app_id' => '333', 'app_secret' => 'segredo', 'verify_token' => 'v', 'api_version' => 'v27.0',
        ]]);
        app(IntegrationConfigurator::class)->apply();
        $t = WhatsappTemplate::create(['name' => 'odsign_codigo', 'meta_id' => '9001', 'language' => 'pt_BR', 'category' => 'AUTHENTICATION', 'status' => 'APPROVED', 'components' => [
            ['type' => 'BODY', 'text' => '*{{1}}* é seu código de verificação. Para sua segurança, não o compartilhe.'],
            ['type' => 'BUTTONS', 'buttons' => [['type' => 'URL', 'text' => 'Copiar código', 'url' => 'https://www.whatsapp.com/otp/code/?otp_type=COPY_CODE&code=otp{{1}}']]],
        ]]);
        WhatsappAction::create(['action' => 'login_code', 'whatsapp_template_id' => $t->id, 'active' => true, 'mapping' => TemplateSchema::autoMapping($t, WhatsAppActions::get('login_code')['variables'])]);
        app(WhatsAppService::class)->forget();
    }
}
