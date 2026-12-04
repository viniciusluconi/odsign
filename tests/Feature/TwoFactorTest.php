<?php

namespace Tests\Feature;

use App\Http\Middleware\RecordAccess;
use App\Models\ActivityLog;
use App\Models\User;
use App\Models\UserDevice;
use App\Services\Auth\TwoFactor;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Tests\Concerns\LoginHelpers;
use Tests\TestCase;

/**
 * Verificação em duas etapas (App\Services\Auth\TwoFactor), só por SMS desde 04/12/2026: a ativação em Segurança, o
 * passo do código no login do site e dos apps, os códigos de recuperação, a obrigação do Superadmin e a migração de quem
 * usava o app autenticador. Também os registros de acesso do Marco Civil (RecordAccess).
 */
class TwoFactorTest extends TestCase
{
    use LoginHelpers;

    protected const DEVICE = ['platform' => 'ios', 'name' => 'iPhone de Ana', 'model' => 'iPhone16,1', 'os_version' => '26.1', 'app_version' => '1.0.0'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->smsReady();
    }

    public function test_the_app_authenticator_is_gone(): void
    {
        $this->assertFalse(class_exists('App\\Services\\Auth\\Totp'));
        $this->assertFalse(Schema::hasColumn('users', 'two_factor_secret'));
        $this->assertFalse(Schema::hasColumn('users', 'two_factor_last_step'));
        $user = User::factory()->create(['phone' => '5511987654321', 'phone_verified_at' => now()]);
        $this->actingAs($user)->post(route('settings.two-factor.start'))->assertSessionHasNoErrors();
        $setup = $this->get(route('settings.security'))->viewData('page')['props']['twoFactor']['setup'];
        $this->assertSame(['method', 'phone'], array_keys($setup), 'Nada de QR Code nem segredo.');
    }

    public function test_security_page_enables_by_sms_and_shows_the_recovery_codes_once(): void
    {
        $user = User::factory()->create(['email' => 'ana@empresa.test', 'phone' => '5511987654321', 'phone_verified_at' => now()]);
        $this->actingAs($user);

        $this->post(route('settings.two-factor.start'))->assertRedirect();
        $page = $this->get(route('settings.security'))->assertOk()->viewData('page')['props']['twoFactor'];
        $this->assertFalse($page['enabled']);
        $this->assertStringContainsString('4321', $page['setup']['phone']);

        $wrong = $this->lastSmsCode() === '000000' ? '111111' : '000000';
        $this->post(route('settings.two-factor.confirm'), ['code' => $wrong])->assertSessionHasErrors('code');
        $this->assertNull($user->fresh()->two_factor_confirmed_at);

        $this->post(route('settings.two-factor.confirm'), ['code' => $this->lastSmsCode()])->assertSessionHasNoErrors()->assertSessionHas('two_factor_codes');
        $user->refresh();
        $this->assertTrue(TwoFactor::enabled($user));
        $this->assertSame('sms', $user->two_factor_method);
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
        [$user, $codes] = $this->enabledUser();

        $this->post(route('login'), ['email' => $user->email, 'password' => 'password'])->assertRedirect(route('login.two-factor'));
        $this->assertGuest();
        $this->get(route('login.two-factor'))->assertOk()->assertInertia(fn ($page) => $page->component('Auth/TwoFactor'));
        $this->post(route('login.two-factor.verify'), ['code' => 'errad-oerrado'])->assertSessionHasErrors(['code' => 'Código de recuperação incorreto.']);
        $this->assertGuest();
        $this->post(route('login.two-factor.verify'), ['code' => $this->lastSmsCode()])->assertRedirect(route('home'));
        $this->assertAuthenticatedAs($user);

        // Código de recuperação: entra uma vez e deixa de valer.
        $this->signOut();
        $this->post(route('login'), ['email' => $user->email, 'password' => 'password'])->assertRedirect(route('login.two-factor'));
        $this->post(route('login.two-factor.verify'), ['code' => strtoupper($codes[0])])->assertRedirect(route('home'));
        $this->assertAuthenticatedAs($user);
        $this->assertCount(TwoFactor::RECOVERY_CODES - 1, $user->fresh()->two_factor_recovery_codes);

        $this->signOut();
        $this->post(route('login'), ['email' => $user->email, 'password' => 'password']);
        $this->post(route('login.two-factor.verify'), ['code' => $codes[0]])->assertSessionHasErrors('code');
        $this->assertGuest();
    }

    public function test_the_code_step_needs_a_pending_login_and_locks_after_too_many_errors(): void
    {
        $this->get(route('login.two-factor'))->assertRedirect(route('login'));
        $this->post(route('login.two-factor.verify'), ['code' => '123456'])->assertRedirect(route('login'));

        [$user] = $this->enabledUser();
        $this->post(route('login'), ['email' => $user->email, 'password' => 'password']);
        $this->get(route('login.two-factor'));
        $code = $this->lastSmsCode();
        for ($i = 0; $i < TwoFactor::MAX_ATTEMPTS; $i++) {
            $this->post(route('login.two-factor.verify'), ['code' => 'errad-oerrado']);
        }
        $this->post(route('login.two-factor.verify'), ['code' => $code])->assertSessionHasErrors(['code' => 'Muitas tentativas. Tente de novo em 5 min.']);
        $this->assertGuest();
    }

    public function test_disabling_and_new_codes_need_a_valid_code_and_never_work_while_impersonating(): void
    {
        [$user, $codes] = $this->enabledUser();
        $this->actingAs($user);

        $this->delete(route('settings.two-factor.destroy'), ['code' => 'errad-oerrado'])->assertSessionHasErrors('code');
        $new = $this->post(route('settings.two-factor.codes'), ['code' => $codes[1]])->assertSessionHas('two_factor_codes')->getSession()->get('two_factor_codes');
        $this->post(route('settings.two-factor.codes'), ['code' => $codes[2]])->assertSessionHasErrors('code', null);
        $this->assertNotContains(hash_hmac('sha256', $codes[2], (string) config('app.key')), $user->fresh()->two_factor_recovery_codes, 'Os códigos antigos deixam de valer.');

        $this->withSession(['impersonator_id' => 999])->delete(route('settings.two-factor.destroy'), ['code' => $new[0]])->assertForbidden();
        $this->withSession(['impersonator_id' => null]);
        session()->forget('impersonator_id');

        $this->travel(6)->minutes();
        $this->delete(route('settings.two-factor.destroy'), ['code' => $new[0]])->assertSessionHasNoErrors();
        $this->assertFalse(TwoFactor::enabled($user->fresh()));
    }

    public function test_support_turns_it_off_by_command(): void
    {
        [$user] = $this->enabledUser();
        $this->artisan('user:two-factor-off', ['email' => 'ANA@empresa.test'])->assertSuccessful();
        $this->assertFalse(TwoFactor::enabled($user->fresh()));
        $this->assertSame('support', ActivityLog::where('action', 'two_factor_disabled')->latest('id')->first()->changes['by'] ?? null);
        $this->artisan('user:two-factor-off', ['email' => 'ana@empresa.test'])->assertFailed();
    }

    public function test_superadmin_must_enable_it_by_sms_before_opening_the_superadmin_and_cannot_disable(): void
    {
        config(['auth.two_factor.superadmin' => true]);
        $admin = User::factory()->superadmin()->create(['phone' => '5511987654321', 'phone_verified_at' => now()]);
        $this->actingAs($admin)->get(route('superadmin.dashboard'))->assertRedirect(route('settings.security'));

        $codes = $this->enable($admin);
        $this->assertSame('sms', $admin->fresh()->two_factor_method);
        $this->get(route('superadmin.dashboard'))->assertOk();
        $this->delete(route('settings.two-factor.destroy'), ['code' => $codes[0]])->assertSessionHasErrors('code');
        $this->assertTrue(TwoFactor::enabled($admin->fresh()));
    }

    public function test_mobile_login_returns_a_challenge_that_the_code_turns_into_the_device_token(): void
    {
        [$user, $codes] = $this->enabledUser();

        $challenge = $this->postJson(route('mobile.auth.login'), ['email' => $user->email, 'password' => 'password', 'device' => self::DEVICE])
            ->assertForbidden()->assertJsonPath('code', 'two_factor')->assertJsonPath('method', 'sms')->assertJsonPath('sms_fallback', null)
            ->assertJsonPath('expires_in', TwoFactor::TTL_MINUTES * 60)->json('challenge');
        $this->assertSame(48, strlen($challenge));
        $this->assertSame(0, UserDevice::where('user_id', $user->id)->count());

        $this->postJson(route('mobile.auth.two-factor'), ['challenge' => $challenge, 'code' => 'errad-oerrado'])->assertUnprocessable()->assertJsonValidationErrors('code');
        $this->postJson(route('mobile.auth.two-factor'), ['challenge' => 'outro', 'code' => $codes[0]])->assertForbidden();
        $this->postJson(route('mobile.auth.two-factor'), ['challenge' => $challenge, 'code' => $codes[0]])
            ->assertOk()->assertJsonPath('status', 'signed_in')->assertJsonStructure(['token']);
        $this->assertSame('iPhone de Ana', UserDevice::where('user_id', $user->id)->value('name'));

        // O desafio vale uma vez só.
        $this->postJson(route('mobile.auth.two-factor'), ['challenge' => $challenge, 'code' => $codes[1]])->assertForbidden();
    }

    public function test_the_migration_moves_app_users_to_sms_or_turns_it_off_without_a_confirmed_phone(): void
    {
        $migration = require database_path('migrations/2026_12_04_140000_two_factor_sms_only.php');
        $migration->down();
        $withPhone = User::factory()->superadmin()->create(['phone' => '5511987654321', 'phone_verified_at' => now()]);
        $noPhone = User::factory()->create(['phone' => null]);
        $sms = User::factory()->create(['phone' => '5511911111111', 'phone_verified_at' => now()]);
        DB::table('users')->whereIn('id', [$withPhone->id, $noPhone->id])->update(['two_factor_method' => 'totp', 'two_factor_secret' => 'segredo', 'two_factor_confirmed_at' => now(), 'two_factor_recovery_codes' => json_encode(['h1', 'h2'])]);
        DB::table('users')->where('id', $sms->id)->update(['two_factor_method' => 'sms', 'two_factor_confirmed_at' => now(), 'two_factor_recovery_codes' => json_encode(['h3'])]);

        $migration->up();

        $this->assertSame(['sms', true, ['h1', 'h2']], [$withPhone->fresh()->two_factor_method, TwoFactor::enabled($withPhone->fresh()), $withPhone->fresh()->two_factor_recovery_codes]);
        $this->assertFalse(TwoFactor::enabled($noPhone->fresh()));
        $this->assertNull($noPhone->fresh()->two_factor_recovery_codes);
        $this->assertSame(['sms', ['h3']], [$sms->fresh()->two_factor_method, $sms->fresh()->two_factor_recovery_codes]);
        $this->assertFalse(Schema::hasColumn('users', 'two_factor_secret'));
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

    /** @return array{0: User, 1: list<string>} */
    protected function enabledUser(): array
    {
        $user = User::factory()->create(['email' => 'ana@empresa.test', 'phone' => '5511987654321', 'phone_verified_at' => now()]);
        $codes = $this->enable($user);
        $this->signOut();

        return [$user->fresh(), $codes];
    }

    /** Ativa por SMS (a pessoa fica logada). @return list<string> os códigos de recuperação */
    protected function enable(User $user): array
    {
        $this->actingAs($user)->post(route('settings.two-factor.start'))->assertSessionHasNoErrors();

        return $this->post(route('settings.two-factor.confirm'), ['code' => $this->lastSmsCode()])->assertSessionHasNoErrors()->getSession()->get('two_factor_codes');
    }

    /** Sai e passa o intervalo de reenvio do código por SMS. */
    protected function signOut(): void
    {
        auth()->logout();
        $this->flushSession();
        $this->travel(61)->seconds();
    }
}
