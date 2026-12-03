<?php

namespace Tests\Feature;

use App\Http\Middleware\RecordAccess;
use App\Models\ActivityLog;
use App\Models\User;
use App\Models\UserDevice;
use App\Services\Auth\Totp;
use App\Services\Auth\TwoFactor;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

/**
 * Verificação em duas etapas (App\Services\Auth\TwoFactor): o TOTP da RFC 6238, a ativação em Segurança, o passo do
 * código no login do site e dos apps, os códigos de recuperação e a obrigação do Superadmin. Também os registros de
 * acesso do Marco Civil (RecordAccess).
 */
class TwoFactorTest extends TestCase
{
    protected const DEVICE = ['platform' => 'ios', 'name' => 'iPhone de Ana', 'model' => 'iPhone16,1', 'os_version' => '26.1', 'app_version' => '1.0.0'];

    /** Vetores da RFC 6238 (apêndice B), segredo "12345678901234567890" em Base32, com 6 dígitos. */
    public function test_totp_matches_the_rfc_vectors_and_never_accepts_the_same_step_twice(): void
    {
        $secret = 'GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ';
        $this->assertSame('287082', Totp::code($secret, 59));
        $this->assertSame('081804', Totp::code($secret, 1111111109));
        $this->assertSame('005924', Totp::code($secret, 1234567890));
        $this->assertSame('279037', Totp::code($secret, 2000000000));

        $step = Totp::verify($secret, '005924', null, 1234567890);
        $this->assertSame(intdiv(1234567890, 30), $step);
        $this->assertNull(Totp::verify($secret, '005924', $step, 1234567890), 'O mesmo código não entra de novo.');
        $this->assertSame($step, Totp::verify($secret, '005 924', null, 1234567890 + 30), 'Aceita o intervalo anterior (relógio atrasado) e espaços.');
        $this->assertNull(Totp::verify($secret, '005924', null, 1234567890 + 90));
        $this->assertNull(Totp::verify($secret, '12345', null, 1234567890));
        $this->assertStringStartsWith('otpauth://totp/ODSign:ana%40empresa.test?secret=', Totp::uri($secret, 'ODSign', 'ana@empresa.test'));
        $this->assertMatchesRegularExpression('/^[A-Z2-7]{32}$/', Totp::secret());
    }

    public function test_security_page_enables_with_the_qr_code_and_shows_the_recovery_codes_once(): void
    {
        $user = User::factory()->create(['email' => 'ana@empresa.test']);
        $this->actingAs($user);

        $this->post(route('settings.two-factor.start'))->assertRedirect();
        $page = $this->get(route('settings.security'))->assertOk()->viewData('page')['props']['twoFactor'];
        $this->assertFalse($page['enabled']);
        $this->assertStringStartsWith('data:image/svg+xml;base64,', $page['setup']['qr']);
        $secret = str_replace(' ', '', $page['setup']['secret']);

        $this->post(route('settings.two-factor.confirm'), ['code' => '000000'])->assertSessionHasErrors('code');
        $this->assertNull($user->fresh()->two_factor_confirmed_at);

        $this->post(route('settings.two-factor.confirm'), ['code' => Totp::code($secret)])->assertSessionHasNoErrors()->assertSessionHas('two_factor_codes');
        $user->refresh();
        $this->assertTrue(TwoFactor::enabled($user));
        $this->assertSame($secret, $user->two_factor_secret);
        $this->assertNotSame($secret, $user->getRawOriginal('two_factor_secret'), 'O segredo fica cifrado no banco.');
        $this->assertCount(TwoFactor::RECOVERY_CODES, $user->two_factor_recovery_codes);
        $this->assertTrue(ActivityLog::where('action', 'two_factor_enabled')->exists());

        $shown = $this->get(route('settings.security'))->viewData('page')['props']['twoFactor'];
        $this->assertCount(TwoFactor::RECOVERY_CODES, $shown['recovery_codes']);
        $after = $this->get(route('settings.security'))->viewData('page')['props']['twoFactor'];
        $this->assertTrue($after['enabled']);
        $this->assertNull($after['setup']);
        $this->assertNull($after['recovery_codes'], 'Os códigos aparecem uma vez só.');
    }

    public function test_web_login_waits_for_the_code_and_accepts_a_recovery_code_once(): void
    {
        [$user, $secret, $codes] = $this->enabledUser();

        $this->post(route('login'), ['email' => $user->email, 'password' => 'password'])->assertRedirect(route('login.two-factor'));
        $this->assertGuest();
        $this->get(route('login.two-factor'))->assertOk()->assertInertia(fn ($page) => $page->component('Auth/TwoFactor'));
        $this->post(route('login.two-factor.verify'), ['code' => '123456'])->assertSessionHasErrors('code');
        $this->assertGuest();
        $this->post(route('login.two-factor.verify'), ['code' => Totp::code($secret)])->assertRedirect(route('home'));
        $this->assertAuthenticatedAs($user);

        // Código de recuperação: entra uma vez e deixa de valer.
        auth()->logout();
        $this->flushSession();
        $this->post(route('login'), ['email' => $user->email, 'password' => 'password'])->assertRedirect(route('login.two-factor'));
        $this->post(route('login.two-factor.verify'), ['code' => strtoupper($codes[0])])->assertRedirect(route('home'));
        $this->assertAuthenticatedAs($user);
        $this->assertCount(TwoFactor::RECOVERY_CODES - 1, $user->fresh()->two_factor_recovery_codes);

        auth()->logout();
        $this->flushSession();
        $this->post(route('login'), ['email' => $user->email, 'password' => 'password']);
        $this->post(route('login.two-factor.verify'), ['code' => $codes[0]])->assertSessionHasErrors('code');
        $this->assertGuest();
    }

    public function test_the_code_step_needs_a_pending_login_and_locks_after_too_many_errors(): void
    {
        $this->get(route('login.two-factor'))->assertRedirect(route('login'));
        $this->post(route('login.two-factor.verify'), ['code' => '123456'])->assertRedirect(route('login'));

        [$user, $secret] = $this->enabledUser();
        $this->post(route('login'), ['email' => $user->email, 'password' => 'password']);
        for ($i = 0; $i < TwoFactor::MAX_ATTEMPTS; $i++) {
            $this->post(route('login.two-factor.verify'), ['code' => '000000']);
        }
        $this->post(route('login.two-factor.verify'), ['code' => Totp::code($secret)])->assertSessionHasErrors(['code' => 'Muitas tentativas. Tente de novo em 5 min.']);
        $this->assertGuest();
    }

    public function test_disabling_and_new_codes_need_a_valid_code_and_never_work_while_impersonating(): void
    {
        [$user, $secret, $codes] = $this->enabledUser();
        $this->actingAs($user);

        $this->delete(route('settings.two-factor.destroy'), ['code' => '000000'])->assertSessionHasErrors('code');
        $this->post(route('settings.two-factor.codes'), ['code' => $codes[1]])->assertSessionHas('two_factor_codes');
        $this->assertNotContains(hash_hmac('sha256', $codes[2], (string) config('app.key')), $user->fresh()->two_factor_recovery_codes, 'Os códigos antigos deixam de valer.');

        $this->withSession(['impersonator_id' => 999])->delete(route('settings.two-factor.destroy'), ['code' => Totp::code($secret)])->assertForbidden();
        $this->withSession(['impersonator_id' => null]);
        session()->forget('impersonator_id');

        $this->delete(route('settings.two-factor.destroy'), ['code' => Totp::code($secret)])->assertSessionHasNoErrors();
        $this->assertFalse(TwoFactor::enabled($user->fresh()));
        $this->assertNull($user->fresh()->two_factor_secret);
    }

    public function test_support_turns_it_off_by_command(): void
    {
        [$user] = $this->enabledUser();
        $this->artisan('user:two-factor-off', ['email' => 'ANA@empresa.test'])->assertSuccessful();
        $this->assertFalse(TwoFactor::enabled($user->fresh()));
        $this->assertSame('support', ActivityLog::where('action', 'two_factor_disabled')->latest('id')->first()->changes['by'] ?? null);
        $this->artisan('user:two-factor-off', ['email' => 'ana@empresa.test'])->assertFailed();
    }

    public function test_superadmin_must_enable_it_before_opening_the_superadmin_and_cannot_disable(): void
    {
        config(['auth.two_factor.superadmin' => true]);
        $admin = User::factory()->superadmin()->create();
        $this->actingAs($admin)->get(route('superadmin.dashboard'))->assertRedirect(route('settings.security'));

        [, $secret] = $this->enable($admin);
        $this->get(route('superadmin.dashboard'))->assertOk();
        $this->delete(route('settings.two-factor.destroy'), ['code' => Totp::code($secret)])->assertSessionHasErrors('code');
        $this->assertTrue(TwoFactor::enabled($admin->fresh()));
    }

    public function test_mobile_login_returns_a_challenge_that_the_code_turns_into_the_device_token(): void
    {
        [$user, $secret] = $this->enabledUser();

        $challenge = $this->postJson(route('mobile.auth.login'), ['email' => $user->email, 'password' => 'password', 'device' => self::DEVICE])
            ->assertForbidden()->assertJsonPath('code', 'two_factor')->assertJsonPath('expires_in', TwoFactor::TTL_MINUTES * 60)
            ->json('challenge');
        $this->assertSame(48, strlen($challenge));
        $this->assertSame(0, UserDevice::where('user_id', $user->id)->count());

        $this->postJson(route('mobile.auth.two-factor'), ['challenge' => $challenge, 'code' => '000000'])->assertUnprocessable()->assertJsonValidationErrors('code');
        $this->postJson(route('mobile.auth.two-factor'), ['challenge' => 'outro', 'code' => Totp::code($secret)])->assertForbidden();
        $this->postJson(route('mobile.auth.two-factor'), ['challenge' => $challenge, 'code' => Totp::code($secret)])
            ->assertOk()->assertJsonPath('status', 'signed_in')->assertJsonStructure(['token']);
        $this->assertSame('iPhone de Ana', UserDevice::where('user_id', $user->id)->value('name'));

        // O desafio vale uma vez só.
        $this->postJson(route('mobile.auth.two-factor'), ['challenge' => $challenge, 'code' => Totp::code($secret, time() + 30)])->assertForbidden();
    }

    public function test_access_log_records_ip_port_route_and_user_without_the_address(): void
    {
        $dir = storage_path('framework/testing/access-'.uniqid());
        config(['logging.access_enabled' => true, 'logging.channels.access.path' => $dir.'/access.log']);
        $user = User::factory()->create();

        $this->actingAs($user)->get(route('settings.security'), [RecordAccess::PORT_HEADER => '51234'])->assertOk();
        $this->get('/s/token-secreto-da-assinatura');

        $lines = collect(File::files($dir))->flatMap(fn ($f) => file($f->getPathname(), FILE_IGNORE_NEW_LINES))->map(fn ($l) => json_decode($l, true)['context']);
        File::deleteDirectory($dir);
        $first = $lines->first();
        $this->assertSame('settings.security', $first['route']);
        $this->assertSame(51234, $first['port']);
        $this->assertSame($user->id, $first['user']);
        $this->assertSame(200, $first['status']);
        $this->assertArrayHasKey('ip', $first);
        $this->assertMatchesRegularExpression('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}\.\d{3}[+-]\d{2}:\d{2}$/', $first['at']);
        $this->assertStringNotContainsString('token-secreto', $lines->toJson(), 'O endereço (com o token) nunca vai ao registro.');

        $this->assertNull(RecordAccess::port(Request::create('/', server: ['HTTP_X_ODSIGN_CLIENT_PORT' => '99999'])));
    }

    /** @return array{0: User, 1: string, 2: list<string>} */
    protected function enabledUser(): array
    {
        $user = User::factory()->create(['email' => 'ana@empresa.test']);
        [$codes, $secret] = $this->enable($user);
        auth()->logout();
        $this->flushSession();

        return [$user->fresh(), $secret, $codes];
    }

    /** @return array{0: list<string>, 1: string} */
    protected function enable(User $user): array
    {
        $this->actingAs($user)->post(route('settings.two-factor.start'));
        $secret = str_replace(' ', '', $this->get(route('settings.security'))->viewData('page')['props']['twoFactor']['setup']['secret']);
        // Um intervalo antes: o login logo depois usa o código do intervalo atual (o mesmo não entra duas vezes).
        $codes = $this->post(route('settings.two-factor.confirm'), ['code' => Totp::code($secret, time() - 30)])->getSession()->get('two_factor_codes');

        return [$codes, $secret];
    }
}
