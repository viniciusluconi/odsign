<?php

namespace Tests\Feature;

use App\Jobs\SyncFirebaseUser;
use App\Models\FeatureOverride;
use App\Models\User;
use App\Services\Auth\Totp;
use App\Services\Auth\TwoFactor;
use App\Services\FeatureManager;
use App\Services\Firebase\FirebaseDeviceSessions;
use App\Services\Firebase\FirebaseMirror;
use App\Services\Firebase\FirebaseSessions;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\Concerns\FakesFirebase;
use Tests\TestCase;

/**
 * App autenticador no Firebase, Fase 6 (docs/integracoes/firebase-auth.md): com auth.firebase.mfa e a senha confirmada na
 * ativação, o fator TOTP é cadastrado no Firebase; na entrada com a senha, o Firebase pede a segunda etapa e confere o
 * código, e a sessão do site ou do aparelho nasce do token dele (sign_in_second_factor). O segredo fica também no ODSign,
 * que confere o código sem o Firebase. O WhatsApp e os códigos de recuperação seguem no ODSign, com a declaração ods_2fa.
 */
class FirebaseMfaTest extends TestCase
{
    use FakesFirebase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->fakeFirebase();
    }

    protected function person(bool $mfa = true): User
    {
        $user = User::factory()->create(['password' => 'segredo123', 'role' => 'admin']);
        $this->artisan('firebase:import-users', ['--user' => $user->id])->assertSuccessful();
        app(FirebaseMirror::class)->turn(true);
        foreach (['auth.firebase.web' => true, 'auth.firebase.apps' => true, TwoFactor::FIREBASE_FEATURE => $mfa] as $key => $on) {
            FeatureOverride::create(['feature_key' => $key, 'scope' => 'user', 'scope_id' => $user->id, 'enabled' => $on]);
        }
        app(FeatureManager::class)->flush();

        return $user->fresh();
    }

    /** Ativa o app autenticador pela tela de Segurança; devolve o segredo. */
    protected function activate(User $user, ?string $password = 'segredo123'): string
    {
        // A sessão do site já pelo Firebase (o cliente de teste não guarda o cookie entre um pedido e outro).
        $this->withCookie(FirebaseSessions::COOKIE, $this->sessionCookie((string) $user->firebase_uid))
            ->actingAs($user)->post(route('settings.two-factor.start'), array_filter(['password' => $password]))->assertSessionHasNoErrors();
        $secret = str_replace(' ', '', $this->get(route('settings.security'))->viewData('page')['props']['twoFactor']['setup']['secret']);
        $this->post(route('settings.two-factor.confirm'), ['code' => Totp::code($secret)])->assertSessionHasNoErrors();
        auth()->logout();
        $this->flushSession();
        $this->defaultCookies = [];
        $this->unencryptedCookies = [];

        return $secret;
    }

    /** O código da próxima janela do app (o da ativação não vale de novo). */
    protected function nextCode(string $secret): string
    {
        return Totp::code($secret, time() + 30);
    }

    public function test_activation_with_the_password_puts_the_authenticator_in_firebase(): void
    {
        $user = $this->person();

        $this->actingAs($user)->get(route('settings.security'))->assertInertia(fn ($page) => $page->where('twoFactor.firebase', true)->where('twoFactor.in_firebase', false));
        $this->flushSession();
        $secret = $this->activate($user);

        $user->refresh();
        $this->assertTrue(TwoFactor::inFirebase($user));
        $this->assertSame('enr-'.$user->firebase_uid, $user->two_factor_firebase_id);
        $this->assertSame($secret, $this->mfa[$user->firebase_uid]['secret'], 'O QR Code mostra o segredo do Firebase.');
        $this->assertSame($secret, $user->two_factor_secret, 'O ODSign guarda o mesmo segredo, para conferir sem o Firebase.');
        $this->assertCount(TwoFactor::RECOVERY_CODES, $user->two_factor_recovery_codes);
    }

    public function test_wrong_password_does_not_start_the_activation(): void
    {
        $user = $this->person();

        $this->withCookie(FirebaseSessions::COOKIE, $this->sessionCookie((string) $user->firebase_uid))
            ->actingAs($user)->post(route('settings.two-factor.start'), ['password' => 'errada'])->assertSessionHasErrors(['password' => 'Senha incorreta.']);

        $this->assertNull($this->get(route('settings.security'))->viewData('page')['props']['twoFactor']['setup']);
    }

    public function test_without_the_password_or_the_feature_the_authenticator_stays_only_in_odsign(): void
    {
        $google = $this->person();
        $this->activate($google, password: null);
        $this->assertTrue(TwoFactor::enabled($google->fresh()));
        $this->assertFalse(TwoFactor::inFirebase($google->fresh()));

        $off = $this->person(mfa: false);
        $this->activate($off);
        $this->assertFalse(TwoFactor::inFirebase($off->fresh()));
        Http::assertNotSent(fn (Request $r) => str_contains($r->url(), 'mfaEnrollment'));
    }

    public function test_firebase_down_during_activation_keeps_the_authenticator_in_odsign(): void
    {
        $user = $this->person();
        $this->firebaseDown = true;

        $this->activate($user);

        $this->assertTrue(TwoFactor::enabled($user->fresh()));
        $this->assertFalse(TwoFactor::inFirebase($user->fresh()));
    }

    public function test_password_login_asks_firebase_for_the_code_and_the_session_carries_the_second_factor(): void
    {
        $user = $this->person();
        $secret = $this->activate($user);

        $this->post(route('login'), ['email' => $user->email, 'password' => 'segredo123'])->assertRedirect(route('login.two-factor'));
        $this->post(route('login.two-factor.verify'), ['code' => '000000'])->assertSessionHasErrors('code');
        $this->assertGuest();
        $response = $this->post(route('login.two-factor.verify'), ['code' => $this->nextCode($secret)])->assertRedirect(route('home'));

        $this->assertAuthenticatedAs($user);
        Http::assertSent(fn (Request $r) => str_contains($r->url(), 'mfaSignIn:finalize'));
        $cookie = $this->claimsOf($response->getCookie(FirebaseSessions::COOKIE)->getValue());
        $this->assertSame('totp', $cookie['firebase']['sign_in_second_factor'], 'O cookie nasce do token do Firebase, não do custom token.');
    }

    public function test_firebase_down_at_the_code_step_checks_the_code_in_odsign(): void
    {
        $user = $this->person();
        $secret = $this->activate($user);

        $this->post(route('login'), ['email' => $user->email, 'password' => 'segredo123'])->assertRedirect(route('login.two-factor'));
        $this->firebaseDown = true;
        $this->post(route('login.two-factor.verify'), ['code' => $this->nextCode($secret)])->assertRedirect(route('home'));

        $this->assertAuthenticatedAs($user);
    }

    public function test_recovery_code_is_checked_by_odsign_and_marked_in_the_session(): void
    {
        $user = $this->person();
        $this->activate($user);
        $codes = app(TwoFactor::class)->regenerateRecoveryCodes($user->fresh());

        $this->post(route('login'), ['email' => $user->email, 'password' => 'segredo123'])->assertRedirect(route('login.two-factor'));
        $response = $this->post(route('login.two-factor.verify'), ['code' => $codes[0]])->assertRedirect(route('home'));

        $this->assertAuthenticatedAs($user);
        $this->assertSame('recovery', $this->claimsOf($response->getCookie(FirebaseSessions::COOKIE)->getValue())['ods_2fa']);
    }

    public function test_apps_get_the_device_session_from_firebase_after_the_code(): void
    {
        $user = $this->person();
        $secret = $this->activate($user);
        $headers = [FirebaseDeviceSessions::CAPABLE => 'firebase'];
        $device = ['platform' => 'android', 'app_version' => '1.3.0'];

        $challenge = $this->postJson(route('mobile.auth.login'), ['email' => $user->email, 'password' => 'segredo123', 'device' => $device], $headers)
            ->assertForbidden()->assertJsonPath('code', 'two_factor')->json('challenge');
        $login = $this->postJson(route('mobile.auth.two-factor'), ['challenge' => $challenge, 'code' => $this->nextCode($secret), 'device' => $device], $headers)->assertOk();

        $this->assertSame('totp', $this->claimsOf($login->json('firebase.id_token'))['firebase']['sign_in_second_factor']);
        $this->getJson(route('mobile.me'), ['Authorization' => 'Bearer '.$login->json('token'), FirebaseDeviceSessions::TOKEN => $login->json('firebase.id_token')] + $headers)->assertOk();
    }

    public function test_turning_off_or_switching_removes_the_factor_from_firebase(): void
    {
        $user = $this->person();
        $secret = $this->activate($user);
        $this->assertArrayHasKey($user->firebase_uid, $this->mfa);

        $this->withCookie(FirebaseSessions::COOKIE, $this->sessionCookie((string) $user->firebase_uid))
            ->actingAs($user->fresh())->delete(route('settings.two-factor.destroy'), ['code' => $this->nextCode($secret)])->assertSessionHasNoErrors();

        $this->assertArrayNotHasKey($user->firebase_uid, $this->mfa);
        $this->assertNull($user->fresh()->two_factor_firebase_id);
    }

    public function test_the_mirror_never_erases_the_factor(): void
    {
        $user = $this->person();
        $this->activate($user);

        $user->fresh()->update(['name' => 'Nome Novo']);
        SyncFirebaseUser::dispatchSync($user->id);
        $this->artisan('firebase:import-users', ['--user' => $user->id])->assertSuccessful();

        $this->assertArrayHasKey($user->firebase_uid, $this->mfa);
        $this->assertSame('Nome Novo', $this->remote[$user->firebase_uid]['displayName']);
    }

    public function test_password_changed_only_in_odsign_reaches_firebase_without_erasing_the_factor(): void
    {
        $user = $this->person();
        $this->activate($user);
        $user->fresh()->forceFill(['password' => 'nova12345'])->saveQuietly();

        $this->post(route('login'), ['email' => $user->email, 'password' => 'nova12345'])->assertRedirect(route('login.two-factor'));

        $this->assertArrayHasKey($user->firebase_uid, $this->mfa);
        $this->assertTrue(password_verify('nova12345', base64_decode($this->remote[$user->firebase_uid]['passwordHash'])));
    }
}
