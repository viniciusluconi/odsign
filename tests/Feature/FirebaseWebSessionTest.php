<?php

namespace Tests\Feature;

use App\Jobs\RevokeFirebaseSessions;
use App\Models\FeatureOverride;
use App\Models\User;
use App\Services\FeatureManager;
use App\Services\Firebase\FirebaseMirror;
use App\Services\Firebase\FirebaseSessions;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\FakesFirebase;
use Tests\Concerns\LoginHelpers;
use Tests\TestCase;

/**
 * Sessão do site pelo Firebase, Fase 2 (docs/integracoes/firebase-auth.md): com auth.firebase.web, a senha é conferida
 * no Firebase (a do ODSign só de reserva), a entrada cria o cookie de sessão do Firebase e o middleware FirebaseSession
 * encerra a sessão sem ele, com ele cortado ou de outra pessoa, e a reabre quando a do Laravel expira. Sem a
 * funcionalidade, nada muda.
 */
class FirebaseWebSessionTest extends TestCase
{
    use FakesFirebase, LoginHelpers;

    protected function setUp(): void
    {
        parent::setUp();
        $this->fakeFirebase();
    }

    /** Usuário com a cópia no Firebase e, se pedido, a funcionalidade ligada só para ele. */
    protected function person(bool $firebase = true, array $attributes = []): User
    {
        $user = User::factory()->create($attributes + ['password' => 'segredo123']);
        $this->artisan('firebase:import-users', ['--user' => $user->id])->assertSuccessful();
        app(FirebaseMirror::class)->turn(true);
        if ($firebase) {
            FeatureOverride::create(['feature_key' => 'auth.firebase.web', 'scope' => 'user', 'scope_id' => $user->id, 'enabled' => true]);
            app(FeatureManager::class)->flush();
        }

        return $user->fresh();
    }

    protected function login(User $user, string $password = 'segredo123', bool $remember = false): TestResponse
    {
        return $this->post(route('login'), ['email' => $user->email, 'password' => $password, 'remember' => $remember]);
    }

    protected function firebaseCookie(TestResponse $response): ?string
    {
        $cookie = $response->getCookie(FirebaseSessions::COOKIE);

        return $cookie && $cookie->getExpiresTime() >= 0 && $cookie->getValue() !== '' ? $cookie->getValue() : null;
    }

    public function test_without_the_feature_nothing_goes_to_firebase(): void
    {
        $user = $this->person(firebase: false);

        $response = $this->login($user)->assertRedirect();

        $this->assertAuthenticatedAs($user);
        $this->assertNull($this->firebaseCookie($response));
        Http::assertNotSent(fn (Request $r) => str_contains($r->url(), 'signInWithPassword') || str_contains($r->url(), 'createSessionCookie'));
    }

    public function test_password_is_checked_by_firebase_and_the_session_comes_from_its_cookie(): void
    {
        $user = $this->person();

        $response = $this->login($user, remember: true)->assertRedirect();

        $this->assertAuthenticatedAs($user);
        $this->assertNotNull($this->firebaseCookie($response));
        $this->assertSame($user->firebase_uid, session(FirebaseSessions::SESSION_KEY));
        $this->assertFalse($this->remembered($response), 'o cookie do Firebase faz o papel do "Manter conectado"');
        Http::assertSent(fn (Request $r) => str_contains($r->url(), 'accounts:signInWithPassword') && $r->hasHeader('Referer'));
        Http::assertSent(fn (Request $r) => str_ends_with($r->url(), ':createSessionCookie') && $r['validDuration'] === '1209600');
    }

    public function test_wrong_password_is_refused(): void
    {
        $user = $this->person();

        $this->login($user, 'errada123')->assertSessionHasErrors(['email' => 'E-mail ou senha incorretos.']);
        $this->assertGuest();
    }

    public function test_when_firebase_is_down_the_odsign_password_still_lets_the_person_in(): void
    {
        $user = $this->person();
        $this->firebaseDown = true;

        $response = $this->login($user)->assertRedirect();

        $this->assertAuthenticatedAs($user);
        $this->assertNull($this->firebaseCookie($response));
        $this->assertNull(session(FirebaseSessions::SESSION_KEY));
    }

    public function test_firebase_throttling_the_server_falls_back_to_the_odsign_password(): void
    {
        $user = $this->person();
        $this->firebaseThrottled = true;

        $this->login($user)->assertRedirect();
        $this->assertAuthenticatedAs($user);
        $this->post(route('logout'));

        $this->login($user, 'errada123')->assertSessionHasErrors(['email' => 'E-mail ou senha incorretos.']);
    }

    public function test_a_password_not_yet_copied_to_firebase_is_accepted_and_copied_now(): void
    {
        $user = $this->person();
        $user->forceFill(['password' => 'nova12345'])->saveQuietly(); // a cópia ainda não recebeu

        $this->login($user, 'nova12345')->assertRedirect();

        $this->assertAuthenticatedAs($user);
        $this->assertTrue(password_verify('nova12345', base64_decode($this->remote[$user->firebase_uid]['passwordHash'])));
    }

    public function test_session_without_the_firebase_cookie_ends(): void
    {
        $user = $this->person();

        $this->actingAs($user)->withSession([FirebaseSessions::SESSION_KEY => $user->firebase_uid])
            ->get(route('home'))->assertRedirect(route('login', ['aviso' => 'expirou']));

        $this->assertGuest();
    }

    /** Salvar ou enviar em Preparar: a tela continua com o que a pessoa digitou, e ela entra de novo em outra aba. */
    public function test_an_ended_session_does_not_take_the_person_out_of_preparar(): void
    {
        $user = $this->person();

        $this->actingAs($user)->withSession([FirebaseSessions::SESSION_KEY => $user->firebase_uid])
            ->put(route('envelopes.update', '0199f3a2-0000-7000-8000-000000000000'), [], ['X-Inertia' => 'true'])
            ->assertUnauthorized()->assertHeaderMissing('X-Inertia-Location')->assertJsonPath('message', 'Sua sessão expirou. Entre de novo para continuar.');

        $this->assertGuest();
    }

    public function test_valid_cookie_keeps_the_session(): void
    {
        $user = $this->person();

        $this->actingAs($user)->withSession([FirebaseSessions::SESSION_KEY => $user->firebase_uid])
            ->withCookie(FirebaseSessions::COOKIE, $this->sessionCookie($user->firebase_uid))
            ->get(route('home'))->assertOk();

        $this->assertAuthenticatedAs($user);
    }

    public function test_cut_sessions_end_on_the_next_request(): void
    {
        $user = $this->person();
        $cookie = $this->sessionCookie($user->firebase_uid, authTime: time() - 120);
        $user->forceFill(['tokens_valid_after' => now()->subMinute()])->saveQuietly();

        $this->actingAs($user)->withSession([FirebaseSessions::SESSION_KEY => $user->firebase_uid])
            ->withCookie(FirebaseSessions::COOKIE, $cookie)
            ->get(route('home'))->assertRedirect(route('login', ['aviso' => 'expirou']));

        $this->assertGuest();
    }

    public function test_blocked_person_loses_the_session(): void
    {
        $user = $this->person();
        $cookie = $this->sessionCookie($user->firebase_uid);
        $user->forceFill(['status' => 'blocked'])->saveQuietly();

        $this->actingAs($user)->withSession([FirebaseSessions::SESSION_KEY => $user->firebase_uid])
            ->withCookie(FirebaseSessions::COOKIE, $cookie)
            ->get(route('home'))->assertRedirect(route('login', ['aviso' => 'expirou']));
    }

    public function test_expired_odsign_session_is_reopened_from_a_valid_cookie(): void
    {
        $user = $this->person();

        $this->withCookie(FirebaseSessions::COOKIE, $this->sessionCookie($user->firebase_uid))
            ->get(route('home'))->assertOk();

        $this->assertAuthenticatedAs($user);
        $this->assertSame($user->firebase_uid, session(FirebaseSessions::SESSION_KEY));
    }

    public function test_cookie_of_someone_without_the_feature_does_not_reopen_a_session(): void
    {
        $user = $this->person(firebase: false);

        $this->withCookie(FirebaseSessions::COOKIE, $this->sessionCookie($user->firebase_uid))
            ->get(route('home'))->assertRedirect();

        $this->assertGuest();
    }

    public function test_impersonation_uses_the_superadmin_cookie(): void
    {
        $admin = $this->person(attributes: ['is_superadmin' => true]);
        $target = User::factory()->create();

        $this->actingAs($target)->withSession([
            FirebaseSessions::SESSION_KEY => $admin->firebase_uid, 'impersonator_id' => $admin->id, 'impersonation_started_at' => now()->toIso8601String(),
        ])->withCookie(FirebaseSessions::COOKIE, $this->sessionCookie($admin->firebase_uid))
            ->get(route('home'))->assertOk();

        $this->assertAuthenticatedAs($target);
    }

    public function test_logout_removes_the_cookie(): void
    {
        $user = $this->person();
        $cookie = $this->firebaseCookie($this->login($user)->assertRedirect());

        $response = $this->withCookie(FirebaseSessions::COOKIE, $cookie)->post(route('logout'))->assertRedirect(route('login'));

        $this->assertGuest();
        $cookie = $response->getCookie(FirebaseSessions::COOKIE, false);
        $this->assertNotNull($cookie);
        $this->assertTrue($cookie->getExpiresTime() < time());
    }

    public function test_logout_from_the_app_reloads_the_whole_login_page(): void
    {
        // O Sair vem do Inertia: a página inteira recarrega (409 com X-Inertia-Location), sem as telas do HMR.
        $user = User::factory()->create(['is_superadmin' => true]);

        $this->actingAs($user)->post(route('logout'), [], ['X-Inertia' => 'true', 'X-Requested-With' => 'XMLHttpRequest'])
            ->assertStatus(409)->assertHeader('X-Inertia-Location', route('login'));
        $this->assertGuest();
    }

    public function test_superadmin_ending_sessions_cuts_them_in_firebase_too(): void
    {
        Queue::fake([RevokeFirebaseSessions::class]);
        $admin = User::factory()->create(['is_superadmin' => true]);
        $user = $this->person();

        $this->actingAs($admin)->post(route('superadmin.users.sessions', $user))->assertRedirect();

        $this->assertNotNull($user->fresh()->tokens_valid_after);
        Queue::assertPushed(RevokeFirebaseSessions::class, fn ($job) => $job->uid === $user->firebase_uid);
    }

    public function test_session_opened_before_firebase_moves_to_its_cookie_silently(): void
    {
        $user = $this->person();

        $response = $this->actingAs($user)->get(route('home'))->assertOk();

        $this->assertAuthenticatedAs($user);
        $this->assertNotNull($this->firebaseCookie($response));
        $this->assertSame($user->firebase_uid, session(FirebaseSessions::SESSION_KEY));
    }

    public function test_remember_me_of_the_old_session_becomes_the_long_firebase_cookie(): void
    {
        $user = $this->person();
        $recaller = auth()->guard('web')->getRecallerName();

        $response = $this->actingAs($user)->withCookie($recaller, 'antigo')->get(route('home'))->assertOk();

        $cookie = $response->getCookie(FirebaseSessions::COOKIE);
        $this->assertNotNull($cookie);
        $this->assertGreaterThan(time() + 86400, $cookie->getExpiresTime());
        $this->assertLessThan(time(), $response->getCookie($recaller)?->getExpiresTime() ?? PHP_INT_MAX);
    }

    public function test_old_session_without_the_feature_stays_as_it_was(): void
    {
        $user = $this->person(firebase: false);

        $response = $this->actingAs($user)->get(route('home'))->assertOk();

        $this->assertNull($this->firebaseCookie($response));
        $this->assertNull(session(FirebaseSessions::SESSION_KEY));
        Http::assertNotSent(fn (Request $r) => str_contains($r->url(), 'createSessionCookie'));
    }

    public function test_firebase_down_keeps_the_old_session_and_waits_before_trying_again(): void
    {
        $user = $this->person();
        $this->firebaseDown = true;

        $this->actingAs($user)->get(route('home'))->assertOk();
        $this->assertAuthenticatedAs($user);
        $this->assertNull(session(FirebaseSessions::SESSION_KEY));
        $this->assertGreaterThan(time(), session(FirebaseSessions::ADOPT_RETRY_KEY));

        $this->firebaseDown = false;
        $this->get(route('home'))->assertOk();
        $this->assertNull(session(FirebaseSessions::SESSION_KEY));
    }

    public function test_impersonation_and_posts_are_not_migrated(): void
    {
        $admin = $this->person(attributes: ['is_superadmin' => true]);
        $target = User::factory()->create();

        $response = $this->actingAs($target)->withSession(['impersonator_id' => $admin->id])->get(route('home'));

        $this->assertNull($this->firebaseCookie($response));
        $this->assertNull(session(FirebaseSessions::SESSION_KEY));
    }
}
