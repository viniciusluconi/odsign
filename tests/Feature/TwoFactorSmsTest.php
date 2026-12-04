<?php

namespace Tests\Feature;

use App\Models\SmsAction;
use App\Models\SmsCode;
use App\Models\User;
use App\Models\UserDevice;
use App\Services\Auth\Totp;
use App\Services\Auth\TwoFactor;
use App\Services\Sms\SmsService;
use Tests\Concerns\LoginHelpers;
use Tests\TestCase;

/**
 * Verificação em duas etapas por SMS (04/12/2026, App\Services\Auth\TwoFactor): ativar com o código no celular
 * confirmado, o passo do código no login do site e dos apps, a ação que nasce desligada, o fim da entrada só pelo código
 * por SMS e o Superadmin preso ao app autenticador.
 */
class TwoFactorSmsTest extends TestCase
{
    use LoginHelpers;

    protected const DEVICE = ['platform' => 'ios', 'name' => 'iPhone de Ana', 'model' => 'iPhone16,1', 'os_version' => '26.1', 'app_version' => '1.0.0'];

    public function test_sms_is_offered_only_with_a_confirmed_phone_and_the_action_on(): void
    {
        $user = User::factory()->create(['phone' => '5511987654321', 'phone_verified_at' => now()]);
        $this->smsReady(['login_code']);
        $page = $this->actingAs($user)->get(route('settings.security'))->viewData('page')['props']['twoFactor'];
        $this->assertFalse($page['sms_available'], 'A ação two_factor_code nasce desligada.');
        $this->post(route('settings.two-factor.sms'))->assertSessionHasErrors('code');

        $this->smsAction();
        $this->assertTrue($this->get(route('settings.security'))->viewData('page')['props']['twoFactor']['sms_available']);
        $this->assertFalse(app(TwoFactor::class)->smsAvailable(User::factory()->create(['phone' => '5511900000000'])), 'Sem o celular confirmado, não.');
        $this->assertFalse(app(TwoFactor::class)->smsAvailable(User::factory()->superadmin()->create(['phone' => '5511911111111', 'phone_verified_at' => now()])), 'O Superadmin fica no app.');
    }

    public function test_enabling_by_sms_and_logging_in_with_the_sms_code(): void
    {
        $user = $this->smsUser();
        $this->signOut();

        $this->post(route('login'), ['email' => $user->email, 'password' => 'password'])->assertRedirect(route('login.two-factor'));
        $this->assertGuest();
        $this->get(route('login.two-factor'))->assertOk()->assertInertia(fn ($page) => $page->component('Auth/TwoFactor')->where('method', 'sms')->where('phone', fn ($p) => str_contains($p, '4321')));
        $this->assertStringContainsString('verificacao em duas etapas', (string) collect($this->smsTexts())->last());
        $sent = count($this->smsTexts());
        $this->get(route('login.two-factor'))->assertOk();
        $this->assertCount($sent, $this->smsTexts(), 'Recarregar a página não gasta outro SMS enquanto o código vale.');

        $this->post(route('login.two-factor.verify'), ['code' => '000000'])->assertSessionHasErrors(['code' => 'Código incorreto. Você ainda tem 4 tentativa(s).']);
        $this->post(route('login.two-factor.verify'), ['code' => $this->lastSmsCode()])->assertRedirect(route('home'));
        $this->assertAuthenticatedAs($user);
    }

    public function test_recovery_code_and_resend_work_and_the_sms_only_login_stops(): void
    {
        $user = $this->smsUser();
        $codes = session('two_factor_codes') ?? [];
        $this->assertNotEmpty($codes);
        $this->signOut();

        // Entrar só com o código por SMS deixaria os dois passos no mesmo celular.
        $before = count($this->smsTexts());
        $this->post(route('login.sms'), ['email' => $user->email]);
        $this->assertCount($before, $this->smsTexts());

        $this->post(route('login'), ['email' => $user->email, 'password' => 'password']);
        $this->get(route('login.two-factor'));
        $this->travel(61)->seconds();
        $this->post(route('login.two-factor.sms'))->assertSessionHas('success');
        $this->assertCount($before + 2, $this->smsTexts(), 'Um ao abrir o passo do código e outro no Reenviar.');
        $this->assertSame(3, SmsCode::where('purpose', 'two_factor')->where('subject_id', $user->id)->count());
        $this->post(route('login.two-factor.verify'), ['code' => $codes[0]])->assertRedirect(route('home'));
        $this->assertAuthenticatedAs($user);
    }

    public function test_disabling_needs_the_sms_code(): void
    {
        $user = $this->smsUser();
        $this->travel(61)->seconds();
        $this->post(route('settings.two-factor.sms-code'))->assertSessionHas('success');
        $this->delete(route('settings.two-factor.destroy'), ['code' => '000000'])->assertSessionHasErrors('code');
        $this->travel(61)->seconds();
        $this->post(route('settings.two-factor.sms-code'))->assertSessionHas('success');
        $this->delete(route('settings.two-factor.destroy'), ['code' => $this->lastSmsCode()])->assertSessionHasNoErrors();
        $this->assertNull(TwoFactor::method($user->fresh()));
        $this->assertNull($user->fresh()->two_factor_method);
    }

    public function test_mobile_challenge_says_sms_and_sends_only_when_the_app_asks(): void
    {
        $user = $this->smsUser();
        $this->signOut();
        $before = count($this->smsTexts());

        $response = $this->postJson(route('mobile.auth.login'), ['email' => $user->email, 'password' => 'password', 'device' => self::DEVICE])
            ->assertForbidden()->assertJsonPath('code', 'two_factor')->assertJsonPath('method', 'sms');
        $this->assertStringContainsString('4321', (string) $response->json('phone'));
        $this->assertCount($before, $this->smsTexts(), 'O login sozinho não gasta SMS.');
        $challenge = $response->json('challenge');

        $this->travel(61)->seconds();
        $this->postJson(route('mobile.auth.two-factor.sms'), ['challenge' => $challenge])->assertOk()->assertJsonPath('status', 'sent');
        $this->postJson(route('mobile.auth.two-factor'), ['challenge' => $challenge, 'code' => $this->lastSmsCode()])->assertOk()->assertJsonPath('status', 'signed_in');
        $this->assertSame(1, UserDevice::where('user_id', $user->id)->count());
    }

    public function test_superadmin_with_sms_is_still_sent_to_enable_the_app(): void
    {
        config(['auth.two_factor.superadmin' => true]);
        $admin = User::factory()->superadmin()->create(['two_factor_method' => 'sms', 'two_factor_confirmed_at' => now(), 'phone' => '5511987654321', 'phone_verified_at' => now()]);
        $this->assertTrue(TwoFactor::enabled($admin));
        $this->actingAs($admin)->get(route('superadmin.dashboard'))->assertRedirect(route('settings.security'));
    }

    public function test_app_users_and_the_superadmin_can_ask_for_the_code_by_sms_instead(): void
    {
        config(['auth.two_factor.superadmin' => true]);
        $this->smsReady();
        $secret = Totp::secret();
        $admin = User::factory()->superadmin()->create(['phone' => '5511987654321', 'phone_verified_at' => now(), 'two_factor_method' => 'totp', 'two_factor_secret' => $secret, 'two_factor_confirmed_at' => now(), 'two_factor_recovery_codes' => []]);

        $this->post(route('login'), ['email' => $admin->email, 'password' => 'password'])->assertRedirect(route('login.two-factor'));
        $before = count($this->smsTexts());
        $this->get(route('login.two-factor'))->assertInertia(fn ($page) => $page->where('method', 'totp')->where('smsFallback', fn ($p) => str_contains((string) $p, '4321')));
        $this->assertCount($before, $this->smsTexts(), 'Quem usa o app só recebe o SMS se pedir.');

        $this->post(route('login.two-factor.sms'))->assertSessionHas('success');
        $this->assertCount($before + 1, $this->smsTexts());
        $this->post(route('login.two-factor.verify'), ['code' => '000000'])->assertSessionHasErrors('code');
        $this->post(route('login.two-factor.verify'), ['code' => $this->lastSmsCode()])->assertRedirect();
        $this->assertAuthenticatedAs($admin);
        $this->get(route('superadmin.dashboard'))->assertOk();

        // O código do app continua valendo com o SMS pedido.
        $this->signOut();
        $this->post(route('login'), ['email' => $admin->email, 'password' => 'password']);
        $this->post(route('login.two-factor.sms'))->assertSessionHas('success');
        $this->post(route('login.two-factor.verify'), ['code' => Totp::code($secret)])->assertRedirect();
        $this->assertAuthenticatedAs($admin);
    }

    public function test_no_sms_alternative_after_entering_by_sms_or_without_a_confirmed_phone(): void
    {
        $this->smsReady();
        $user = User::factory()->create(['phone' => '5511987654321', 'phone_verified_at' => now(), 'two_factor_method' => 'totp', 'two_factor_secret' => Totp::secret(), 'two_factor_confirmed_at' => now()]);
        $twoFactor = app(TwoFactor::class);
        $this->assertTrue($twoFactor->smsFallback($user, 'password'));
        $this->assertTrue($twoFactor->smsFallback($user, 'google'));
        $this->assertFalse($twoFactor->smsFallback($user, 'sms'), 'Os dois passos no mesmo celular, não.');
        $this->assertFalse($twoFactor->smsFallback($user->forceFill(['phone_verified_at' => null]), 'password'));

        $user->forceFill(['phone_verified_at' => now()])->save();
        $response = $this->postJson(route('mobile.auth.login'), ['email' => $user->email, 'password' => 'password', 'device' => self::DEVICE])
            ->assertForbidden()->assertJsonPath('method', 'totp');
        $this->assertStringContainsString('4321', (string) $response->json('sms_fallback'));
        $this->postJson(route('mobile.auth.two-factor.sms'), ['challenge' => $response->json('challenge')])->assertOk()->assertJsonPath('status', 'sent');
        $this->postJson(route('mobile.auth.two-factor'), ['challenge' => $response->json('challenge'), 'code' => $this->lastSmsCode(), 'device' => self::DEVICE])->assertOk()->assertJsonPath('status', 'signed_in');
    }

    /** Pessoa com o SMS ativado (e logada). */
    protected function smsUser(): User
    {
        $user = User::factory()->create(['email' => 'ana@empresa.test', 'phone' => '5511987654321', 'phone_verified_at' => now(), 'last_login_at' => now()->subDay()]);
        $this->smsReady();
        $this->actingAs($user)->post(route('settings.two-factor.sms'))->assertSessionHasNoErrors();
        $this->assertSame('sms', $this->get(route('settings.security'))->viewData('page')['props']['twoFactor']['setup']['method']);
        $this->post(route('settings.two-factor.confirm'), ['code' => $this->lastSmsCode()])->assertSessionHasNoErrors()->assertSessionHas('two_factor_codes');
        $user->refresh();
        $this->assertSame(TwoFactor::SMS, TwoFactor::method($user));
        $this->assertNull($user->two_factor_secret);

        return $user;
    }

    /** Sai e passa o intervalo de reenvio do código da ativação. */
    protected function signOut(): void
    {
        auth()->logout();
        $this->flushSession();
        $this->travel(61)->seconds();
    }

    protected function smsAction(): void
    {
        SmsAction::updateOrCreate(['action' => 'two_factor_code'], ['active' => true]);
        app(SmsService::class)->forget();
    }
}
