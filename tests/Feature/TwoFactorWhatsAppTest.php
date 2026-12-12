<?php

namespace Tests\Feature;

use App\Http\Controllers\Auth\LoginController;
use App\Models\ActivityLog;
use App\Models\Feature;
use App\Models\Integration;
use App\Models\User;
use App\Models\UserDevice;
use App\Models\WhatsappAction;
use App\Models\WhatsappCode;
use App\Models\WhatsappMessage;
use App\Models\WhatsappTemplate;
use App\Services\Auth\Totp;
use App\Services\Auth\TwoFactor;
use App\Services\FeatureManager;
use App\Services\IntegrationConfigurator;
use App\Services\Sms\SmsService;
use App\Services\WhatsApp\TemplateSchema;
use App\Services\WhatsApp\WhatsAppActions;
use App\Services\WhatsApp\WhatsAppService;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;
use Tests\Concerns\LoginHelpers;
use Tests\TestCase;

/**
 * Verificação em duas etapas pelo WhatsApp (11/12/2026, App\Services\Auth\TwoFactor): escolher entre o app autenticador e
 * o código pelo WhatsApp no celular confirmado, a funcionalidade e a ação que nascem desligadas, o passo do código no login
 * do site e dos apps (com o Reenviar), os códigos de recuperação, a troca da forma com o código atual, o Superadmin com o
 * WhatsApp e o fim da entrada só pelo código por SMS. Nunca chama a Meta de verdade.
 */
class TwoFactorWhatsAppTest extends TestCase
{
    use LoginHelpers;

    protected const DEVICE = ['platform' => 'android', 'name' => 'Pixel de Ana', 'model' => 'Pixel 9', 'os_version' => '16', 'app_version' => '1.3.0'];

    protected const PHONE = '5511987654321';

    /** @var list<string> códigos enviados à Meta, na ordem */
    protected array $codes = [];

    /** A Meta recusa os envios (número sem WhatsApp). */
    protected bool $metaFails = false;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        $this->codes = [];
        Http::fake(['graph.facebook.com/v27.0/222/messages*' => function (HttpRequest $r) {
            if ($this->metaFails) {
                return Http::response(['error' => ['code' => 131026, 'message' => 'Message undeliverable']], 400);
            }
            $this->codes[] = (string) ($r->data()['template']['components'][0]['parameters'][0]['text'] ?? '');

            return Http::response(['messaging_product' => 'whatsapp', 'contacts' => [['input' => $r['to'], 'wa_id' => self::PHONE]], 'messages' => [['id' => 'wamid.T'.count($this->codes)]]]);
        }]);
    }

    public function test_whatsapp_is_offered_only_with_the_feature_the_action_and_a_confirmed_phone(): void
    {
        $user = User::factory()->create(['phone' => self::PHONE, 'phone_verified_at' => now()]);
        $this->assertFalse(feature('two_factor.whatsapp', $user), 'A funcionalidade nasce desligada.');
        $this->assertTrue(FeatureManager::isBase('two_factor.whatsapp'));

        // Ação pronta, funcionalidade desligada: não aparece.
        $this->whatsappReady(feature: false);
        $page = $this->actingAs($user)->get(route('settings.security'))->viewData('page')['props']['twoFactor'];
        $this->assertFalse($page['whatsapp_available']);
        $this->post(route('settings.two-factor.whatsapp'))->assertSessionHasErrors('code');
        $this->assertSame([], $this->codes);

        // Funcionalidade ligada, ação sem configuração: também não (nasce desligada em Superadmin › WhatsApp).
        $this->turnFeature(true);
        WhatsappAction::where('action', 'two_factor_code')->delete();
        app(WhatsAppService::class)->forget();
        $this->assertFalse(app(TwoFactor::class)->whatsappAvailable($user));

        $this->whatsappAction();
        $page = $this->get(route('settings.security'))->viewData('page')['props']['twoFactor'];
        $this->assertTrue($page['whatsapp_available']);
        $this->assertStringContainsString('4321', (string) $page['phone']);
        $this->assertFalse(app(TwoFactor::class)->whatsappAvailable(User::factory()->create(['phone' => '5511900000000'])), 'Sem o celular confirmado, não.');
        $this->assertTrue(app(TwoFactor::class)->whatsappAvailable(User::factory()->superadmin()->create(['phone' => '5511911111111', 'phone_verified_at' => now()])), 'O Superadmin também pode escolher.');
        $this->assertSame('Verificação em duas etapas', WhatsAppActions::label('two_factor_code'));
        $this->assertFalse(WhatsAppActions::get('two_factor_code')['quota']);
        $this->assertSame('AUTHENTICATION', WhatsAppActions::get('two_factor_code')['category']);
    }

    public function test_enabling_by_whatsapp_and_logging_in_with_the_code(): void
    {
        [$user, $recovery] = $this->whatsappUser();
        $this->assertSame(TwoFactor::WHATSAPP, $user->two_factor_method);
        $this->assertNull($user->two_factor_secret);
        $this->assertCount(TwoFactor::RECOVERY_CODES, $recovery);
        $this->assertSame('whatsapp', ActivityLog::where('action', 'two_factor_enabled')->latest('id')->first()->changes['method'] ?? null);
        $this->assertSame(0, WhatsappMessage::countingQuota($user->account_id)->count(), 'O código não conta na cota do plano.');

        $this->post(route('login'), ['email' => $user->email, 'password' => 'password'])->assertRedirect(route('login.two-factor'));
        $this->assertGuest();
        $sent = count($this->codes);
        $this->get(route('login.two-factor'))->assertOk()->assertInertia(fn ($page) => $page->component('Auth/TwoFactor')
            ->where('method', 'whatsapp')->where('phone', fn ($p) => str_contains((string) $p, '4321'))->where('sendError', null)->where('resendIn', fn ($s) => $s > 0));
        $this->assertCount($sent + 1, $this->codes, 'Abrir o passo do código envia pelo WhatsApp.');
        $this->get(route('login.two-factor'))->assertOk();
        $this->assertCount($sent + 1, $this->codes, 'Recarregar a página não gasta outra mensagem enquanto o código vale.');

        $this->post(route('login.two-factor.verify'), ['code' => '000000'])->assertSessionHasErrors(['code' => 'Código incorreto. Você ainda tem 4 tentativa(s).']);
        $this->assertGuest();
        $this->post(route('login.two-factor.verify'), ['code' => end($this->codes)])->assertRedirect(route('home'));
        $this->assertAuthenticatedAs($user);

        // O mesmo código não entra de novo.
        $this->signOut();
        $this->post(route('login'), ['email' => $user->email, 'password' => 'password']);
        $this->post(route('login.two-factor.verify'), ['code' => end($this->codes)])->assertSessionHasErrors('code');
        $this->assertGuest();
    }

    public function test_resend_and_recovery_code_work_and_the_sms_only_login_stops(): void
    {
        [$user, $recovery] = $this->whatsappUser();
        $this->assertFalse(LoginController::smsAllowed($user, app(SmsService::class)), 'Quem usa a verificação não entra só com o código por SMS.');

        $this->post(route('login'), ['email' => $user->email, 'password' => 'password']);
        $this->get(route('login.two-factor'));
        $before = count($this->codes);
        $this->post(route('login.two-factor.whatsapp'))->assertSessionHasErrors('code');
        $this->assertCount($before, $this->codes, 'Reenviar só depois do intervalo.');
        $this->travel(61)->seconds();
        $this->post(route('login.two-factor.whatsapp'))->assertSessionHas('success');
        $this->assertCount($before + 1, $this->codes);
        $this->assertSame(3, WhatsappCode::where('purpose', 'two_factor')->where('subject_id', $user->id)->count(), 'Ativar, abrir o passo e reenviar.');

        $this->post(route('login.two-factor.verify'), ['code' => strtoupper($recovery[0])])->assertRedirect(route('home'));
        $this->assertAuthenticatedAs($user);
        $this->assertCount(TwoFactor::RECOVERY_CODES - 1, $user->fresh()->two_factor_recovery_codes);
    }

    public function test_a_code_sent_before_the_phone_changed_does_not_count(): void
    {
        [$user] = $this->whatsappUser();
        $this->post(route('login'), ['email' => $user->email, 'password' => 'password']);
        $this->get(route('login.two-factor'));
        $code = end($this->codes);
        // O administrador trocou o número: a confirmação some e o código antigo não vale.
        $user->update(['phone' => '5511922223333']);
        $this->assertNull($user->fresh()->phone_verified_at);
        $this->assertTrue(TwoFactor::enabled($user->fresh()), 'A verificação continua ativa (sem o celular, só com um código de recuperação).');
        $this->post(route('login.two-factor.verify'), ['code' => $code])->assertSessionHasErrors('code');
        $this->assertGuest();
        $this->travel(61)->seconds();
        $this->post(route('login.two-factor.whatsapp'))->assertSessionHasErrors(['code' => 'Não há celular confirmado para receber o código. Use um código de recuperação.']);
    }

    public function test_disabling_and_new_codes_need_the_whatsapp_code(): void
    {
        [$user, $recovery] = $this->whatsappUser();
        $this->actingAs($user);

        $this->delete(route('settings.two-factor.destroy'), ['code' => '000000'])->assertSessionHasErrors('code');
        $this->travel(61)->seconds();
        $this->post(route('settings.two-factor.whatsapp-code'))->assertSessionHas('success');
        $this->post(route('settings.two-factor.codes'), ['code' => end($this->codes)])->assertSessionHas('two_factor_codes');
        $this->assertNotContains(hash_hmac('sha256', $recovery[1], (string) config('app.key')), $user->fresh()->two_factor_recovery_codes, 'Os códigos antigos deixam de valer.');

        $this->travel(61)->seconds();
        $this->post(route('settings.two-factor.whatsapp-code'));
        $this->withSession(['impersonator_id' => 999])->delete(route('settings.two-factor.destroy'), ['code' => end($this->codes)])->assertForbidden();
        session()->forget('impersonator_id');
        $this->delete(route('settings.two-factor.destroy'), ['code' => end($this->codes)])->assertSessionHasNoErrors();
        $user->refresh();
        $this->assertFalse(TwoFactor::enabled($user));
        $this->assertNull($user->two_factor_method);
    }

    public function test_switching_methods_needs_the_current_code_and_keeps_the_recovery_codes(): void
    {
        $this->whatsappReady();
        $user = User::factory()->create(['email' => 'ana@empresa.test', 'phone' => self::PHONE, 'phone_verified_at' => now()]);
        $this->actingAs($user)->post(route('settings.two-factor.start'));
        $secret = str_replace(' ', '', $this->get(route('settings.security'))->viewData('page')['props']['twoFactor']['setup']['secret']);
        $recovery = $this->post(route('settings.two-factor.confirm'), ['code' => Totp::code($secret, time() - 30)])->getSession()->get('two_factor_codes');
        $hashes = $user->fresh()->two_factor_recovery_codes;

        // Do app para o WhatsApp: sem o código atual, nada sai.
        $this->post(route('settings.two-factor.whatsapp'))->assertSessionHasErrors('code');
        $this->post(route('settings.two-factor.whatsapp'), ['code' => '000000'])->assertSessionHasErrors('code');
        $this->assertSame([], $this->codes);
        $this->post(route('settings.two-factor.whatsapp'), ['code' => Totp::code($secret)])->assertSessionHasNoErrors();
        $this->assertCount(1, $this->codes);
        $setup = $this->get(route('settings.security'))->viewData('page')['props']['twoFactor']['setup'];
        $this->assertSame('whatsapp', $setup['method']);
        $this->assertSame(TwoFactor::TOTP, $user->fresh()->two_factor_method, 'Até o código do WhatsApp, segue no app.');

        // Reenviar durante a troca não pede o código atual de novo.
        $this->travel(61)->seconds();
        $this->post(route('settings.two-factor.whatsapp'))->assertSessionHasNoErrors();
        $this->assertCount(2, $this->codes);

        $this->post(route('settings.two-factor.confirm'), ['code' => end($this->codes)])->assertSessionHasNoErrors()->assertSessionMissing('two_factor_codes');
        $user->refresh();
        $this->assertSame(TwoFactor::WHATSAPP, $user->two_factor_method);
        $this->assertNull($user->two_factor_secret);
        $this->assertSame($hashes, $user->two_factor_recovery_codes, 'Os códigos de recuperação continuam os mesmos.');
        $this->assertTrue(ActivityLog::where('action', 'two_factor_enabled')->latest('id')->first()->changes['switched'] ?? false);

        // Do WhatsApp de volta ao app, com um código de recuperação.
        $this->post(route('settings.two-factor.start'), ['code' => $recovery[0]])->assertSessionHasNoErrors();
        $secret = str_replace(' ', '', $this->get(route('settings.security'))->viewData('page')['props']['twoFactor']['setup']['secret']);
        $this->post(route('settings.two-factor.confirm'), ['code' => Totp::code($secret)])->assertSessionHasNoErrors();
        $this->assertSame(TwoFactor::TOTP, $user->fresh()->two_factor_method);
        $this->assertSame($secret, $user->fresh()->two_factor_secret);
    }

    public function test_superadmin_can_use_whatsapp_and_still_cannot_disable(): void
    {
        config(['auth.two_factor.superadmin' => true]);
        $this->whatsappReady();
        $admin = User::factory()->superadmin()->create(['phone' => self::PHONE, 'phone_verified_at' => now()]);
        $this->actingAs($admin)->get(route('superadmin.dashboard'))->assertRedirect(route('settings.security'));

        $this->post(route('settings.two-factor.whatsapp'))->assertSessionHasNoErrors();
        $this->post(route('settings.two-factor.confirm'), ['code' => end($this->codes)])->assertSessionHas('two_factor_codes');
        $this->assertSame(TwoFactor::WHATSAPP, TwoFactor::method($admin->fresh()));
        $this->get(route('superadmin.dashboard'))->assertOk();

        $this->travel(61)->seconds();
        $this->post(route('settings.two-factor.whatsapp-code'));
        $this->delete(route('settings.two-factor.destroy'), ['code' => end($this->codes)])->assertSessionHasErrors('code');
        $this->assertTrue(TwoFactor::enabled($admin->fresh()));
    }

    public function test_mobile_login_sends_the_code_with_the_challenge_and_accepts_it(): void
    {
        [$user] = $this->whatsappUser();
        $before = count($this->codes);

        $response = $this->postJson(route('mobile.auth.login'), ['email' => $user->email, 'password' => 'password', 'device' => self::DEVICE])
            ->assertForbidden()->assertJsonPath('code', 'two_factor')->assertJsonPath('method', 'whatsapp')->assertJsonPath('send_error', null)
            ->assertJsonPath('expires_in', TwoFactor::TTL_MINUTES * 60);
        $this->assertStringContainsString('4321', (string) $response->json('phone'));
        $this->assertStringContainsString('WhatsApp', (string) $response->json('message'), 'Os apps antigos mostram a mensagem.');
        $this->assertGreaterThan(0, $response->json('resend_in'));
        $this->assertCount($before + 1, $this->codes, 'O código sai junto com o desafio (os apps publicados não pedem o envio).');
        $challenge = $response->json('challenge');

        $this->postJson(route('mobile.auth.two-factor.whatsapp'), ['challenge' => $challenge])->assertUnprocessable()->assertJsonValidationErrors('code');
        $this->travel(61)->seconds();
        $this->postJson(route('mobile.auth.two-factor.whatsapp'), ['challenge' => $challenge])->assertOk()->assertJsonPath('status', 'sent')->assertJsonPath('resend_in', 60);
        $this->postJson(route('mobile.auth.two-factor.whatsapp'), ['challenge' => 'outro'])->assertForbidden()->assertJsonPath('code', 'refused');

        $this->postJson(route('mobile.auth.two-factor'), ['challenge' => $challenge, 'code' => '000000'])->assertUnprocessable()->assertJsonValidationErrors('code');
        $this->postJson(route('mobile.auth.two-factor'), ['challenge' => $challenge, 'code' => end($this->codes)])
            ->assertOk()->assertJsonPath('status', 'signed_in')->assertJsonStructure(['token']);
        $this->assertSame('Pixel de Ana', UserDevice::where('user_id', $user->id)->value('name'));
    }

    public function test_mobile_totp_challenge_has_no_whatsapp_and_refuses_the_resend(): void
    {
        $this->whatsappReady();
        $user = User::factory()->create(['phone' => self::PHONE, 'phone_verified_at' => now()]);
        $this->actingAs($user)->post(route('settings.two-factor.start'));
        $secret = str_replace(' ', '', $this->get(route('settings.security'))->viewData('page')['props']['twoFactor']['setup']['secret']);
        $this->post(route('settings.two-factor.confirm'), ['code' => Totp::code($secret, time() - 30)]);
        $this->signOut();

        $challenge = $this->postJson(route('mobile.auth.login'), ['email' => $user->email, 'password' => 'password', 'device' => self::DEVICE])
            ->assertForbidden()->assertJsonPath('method', 'totp')->assertJsonMissingPath('phone')->json('challenge');
        $this->postJson(route('mobile.auth.two-factor.whatsapp'), ['challenge' => $challenge])->assertUnprocessable();
        $this->assertSame([], $this->codes);
    }

    public function test_a_meta_failure_on_login_shows_the_error_and_the_recovery_code_still_works(): void
    {
        [$user, $recovery] = $this->whatsappUser();
        $this->metaFails = true;

        $this->post(route('login'), ['email' => $user->email, 'password' => 'password']);
        // O código da ativação já foi usado: abrir o passo tenta enviar outro, e a Meta recusa.
        $this->get(route('login.two-factor'))->assertOk()->assertInertia(fn ($page) => $page->where('sendError', fn ($e) => is_string($e) && $e !== ''));
        $this->post(route('login.two-factor.verify'), ['code' => $recovery[2]])->assertRedirect(route('home'));
        $this->assertAuthenticatedAs($user);
    }

    // ── Apoio ─────────────────────────────────────────────────────────────────────────────────────────────────────────

    /** Integração ativa, o modelo de autenticação aprovado e a ação two_factor_code ligada; a funcionalidade como pedida. */
    protected function whatsappReady(bool $feature = true): void
    {
        Integration::create(['type' => 'whatsapp', 'active' => true, 'credentials' => [
            'token' => 'EAAG-TOKEN', 'waba_id' => '111', 'phone_number_id' => '222', 'app_id' => '333', 'app_secret' => 'segredo', 'verify_token' => 'v', 'api_version' => 'v27.0',
        ]]);
        app(IntegrationConfigurator::class)->apply();
        $this->whatsappAction();
        $this->turnFeature($feature);
    }

    protected function whatsappAction(): void
    {
        $t = WhatsappTemplate::firstOrCreate(['name' => 'odsign_codigo'], ['meta_id' => '9001', 'language' => 'pt_BR', 'category' => 'AUTHENTICATION', 'status' => 'APPROVED', 'components' => [
            ['type' => 'BODY', 'text' => '*{{1}}* é seu código de verificação. Para sua segurança, não o compartilhe.'],
            ['type' => 'FOOTER', 'text' => 'Este código expira em 10 minutos.'],
            ['type' => 'BUTTONS', 'buttons' => [['type' => 'URL', 'text' => 'Copiar código', 'url' => 'https://www.whatsapp.com/otp/code/?otp_type=COPY_CODE&code=otp{{1}}']]],
        ]]);
        WhatsappAction::updateOrCreate(['action' => 'two_factor_code'], ['whatsapp_template_id' => $t->id, 'active' => true, 'mapping' => TemplateSchema::autoMapping($t, WhatsAppActions::get('two_factor_code')['variables'])]);
        app(WhatsAppService::class)->forget();
    }

    protected function turnFeature(bool $on): void
    {
        Feature::where('key', 'two_factor.whatsapp')->update(['default_enabled' => $on]);
        app(FeatureManager::class)->flush();
    }

    /**
     * Pessoa com a verificação pelo WhatsApp ativa e fora da sessão.
     *
     * @return array{0: User, 1: list<string>}
     */
    protected function whatsappUser(): array
    {
        $this->whatsappReady();
        $user = User::factory()->create(['email' => 'ana@empresa.test', 'phone' => self::PHONE, 'phone_verified_at' => now()]);
        $this->actingAs($user)->post(route('settings.two-factor.whatsapp'))->assertSessionHasNoErrors()->assertSessionHas('success');
        $this->assertSame('whatsapp', $this->get(route('settings.security'))->viewData('page')['props']['twoFactor']['setup']['method']);
        $this->post(route('settings.two-factor.confirm'), ['code' => '000000'])->assertSessionHasErrors('code');
        $recovery = $this->post(route('settings.two-factor.confirm'), ['code' => end($this->codes)])->assertSessionHasNoErrors()->getSession()->get('two_factor_codes');
        $this->signOut();

        return [$user->fresh(), (array) $recovery];
    }

    protected function signOut(): void
    {
        auth()->logout();
        $this->flushSession();
    }
}
