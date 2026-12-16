<?php

namespace Tests\Feature;

use App\Models\ApiToken;
use App\Models\FeatureOverride;
use App\Models\User;
use App\Services\FeatureManager;
use App\Services\Firebase\FirebaseDeviceSessions;
use App\Services\Firebase\FirebaseMirror;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\FakesFirebase;
use Tests\TestCase;

/**
 * Sessão do Firebase nos apps, Fase 3 (docs/integracoes/firebase-auth.md): com auth.firebase.apps e um app que manda o
 * cabeçalho X-ODSign-Session, a entrada liga o token do aparelho ao Firebase e devolve o ID token e o refresh token; o
 * token passa a valer só com o ID token; o app renova pelo servidor e liga a sessão de um aparelho já conectado. As
 * versões publicadas (sem o cabeçalho) seguem com o token sozinho, e desligar a funcionalidade desfaz o vínculo.
 */
class FirebaseMobileSessionTest extends TestCase
{
    use FakesFirebase;

    protected const CAPABLE = [FirebaseDeviceSessions::CAPABLE => 'firebase'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->fakeFirebase();
    }

    protected function person(bool $firebase = true): User
    {
        $user = User::factory()->create(['password' => 'segredo123', 'role' => 'admin']);
        $this->artisan('firebase:import-users', ['--user' => $user->id])->assertSuccessful();
        app(FirebaseMirror::class)->turn(true);
        if ($firebase) {
            $this->feature($user, true);
        }

        return $user->fresh();
    }

    protected function feature(User $user, bool $on): void
    {
        FeatureOverride::updateOrCreate(['feature_key' => 'auth.firebase.apps', 'scope' => 'user', 'scope_id' => $user->id], ['enabled' => $on]);
        app(FeatureManager::class)->flush();
    }

    protected function login(User $user, array $headers = [], string $password = 'segredo123'): TestResponse
    {
        return $this->postJson(route('mobile.auth.login'), ['email' => $user->email, 'password' => $password, 'device' => ['platform' => 'android', 'app_version' => '1.3.0']], $headers);
    }

    protected function me(string $token, ?string $idToken = null): TestResponse
    {
        return $this->getJson(route('mobile.me'), ['Authorization' => "Bearer {$token}"] + self::CAPABLE + ($idToken ? [FirebaseDeviceSessions::TOKEN => $idToken] : []));
    }

    public function test_published_apps_keep_the_token_alone_even_with_the_feature_on(): void
    {
        $user = $this->person();

        $response = $this->login($user)->assertOk()->assertJsonPath('status', 'signed_in')->assertJsonMissingPath('firebase');

        $this->getJson(route('mobile.me'), ['Authorization' => 'Bearer '.$response->json('token')])->assertOk();
        $this->assertNull(ApiToken::where('user_id', $user->id)->value('firebase_uid'));
    }

    public function test_new_app_gets_a_firebase_session_and_the_token_needs_the_id_token(): void
    {
        $user = $this->person();

        $response = $this->login($user, self::CAPABLE)->assertOk()
            ->assertJsonPath('firebase.refresh_token', 'rt-'.$user->firebase_uid)->assertJsonPath('firebase.expires_in', 3600);
        $token = $response->json('token');

        $this->me($token)->assertUnauthorized()->assertJsonPath('code', 'firebase_session');
        $this->me($token, $this->idToken(['sub' => 'ods-999']))->assertUnauthorized();
        $this->me($token, $response->json('firebase.id_token'))->assertOk()->assertJsonPath('data.firebase_session', 'active');
    }

    public function test_without_the_feature_the_new_app_stays_on_the_token(): void
    {
        $user = $this->person(firebase: false);

        $response = $this->login($user, self::CAPABLE)->assertOk()->assertJsonMissingPath('firebase');

        $this->me($response->json('token'))->assertOk()->assertJsonPath('data.firebase_session', 'off');
    }

    public function test_password_is_checked_by_firebase_on_the_apps(): void
    {
        $user = $this->person();

        $this->login($user, self::CAPABLE, 'errada123')->assertUnprocessable()->assertJsonPath('errors.email.0', 'E-mail ou senha incorretos.');
    }

    public function test_connected_device_upgrades_without_the_password(): void
    {
        $user = $this->person(firebase: false);
        $token = $this->login($user, self::CAPABLE)->json('token');
        $this->feature($user, true);

        $this->me($token)->assertOk()->assertJsonPath('data.firebase_session', 'available');
        $session = $this->postJson(route('mobile.auth.firebase.session'), [], ['Authorization' => "Bearer {$token}"] + self::CAPABLE)
            ->assertOk()->assertJsonPath('status', 'active');

        $this->me($token)->assertUnauthorized();
        $this->me($token, $session->json('firebase.id_token'))->assertOk()->assertJsonPath('data.firebase_session', 'active');
        $this->postJson(route('mobile.auth.firebase.session'), [], ['Authorization' => "Bearer {$token}"] + self::CAPABLE)->assertUnauthorized();
    }

    public function test_refresh_renews_the_id_token(): void
    {
        $user = $this->person();
        $login = $this->login($user, self::CAPABLE);

        $refreshed = $this->postJson(route('mobile.auth.firebase.refresh'), ['refresh_token' => $login->json('firebase.refresh_token')], ['Authorization' => 'Bearer '.$login->json('token')])
            ->assertOk()->assertJsonPath('status', 'refreshed')->assertJsonMissingPath('firebase.uid');

        $this->me($login->json('token'), $refreshed->json('firebase.id_token'))->assertOk();
    }

    public function test_refresh_token_of_someone_else_or_invalid_ends_the_session(): void
    {
        $user = $this->person();
        $login = $this->login($user, self::CAPABLE);
        $headers = ['Authorization' => 'Bearer '.$login->json('token')];

        $this->postJson(route('mobile.auth.firebase.refresh'), ['refresh_token' => 'rt-ods-999'], $headers)->assertUnauthorized();
        $this->postJson(route('mobile.auth.firebase.refresh'), ['refresh_token' => 'qualquer'], $headers)->assertUnauthorized();
        $this->postJson(route('mobile.auth.firebase.refresh'), ['refresh_token' => 'rt-'.$user->firebase_uid], ['Authorization' => 'Bearer ods_invalido'])->assertUnauthorized();
    }

    public function test_cut_sessions_stop_the_device(): void
    {
        $user = $this->person();
        $login = $this->login($user, self::CAPABLE);
        $idToken = $this->idToken(['sub' => $user->firebase_uid, 'auth_time' => time() - 120]);
        $user->forceFill(['tokens_valid_after' => now()->subMinute()])->saveQuietly();

        $this->me($login->json('token'), $idToken)->assertUnauthorized()->assertJsonPath('code', 'firebase_session');
    }

    public function test_turning_the_feature_off_unbinds_the_device(): void
    {
        $user = $this->person();
        $login = $this->login($user, self::CAPABLE);
        $this->feature($user, false);

        $this->postJson(route('mobile.auth.firebase.refresh'), ['refresh_token' => $login->json('firebase.refresh_token')], ['Authorization' => 'Bearer '.$login->json('token')])
            ->assertOk()->assertJsonPath('status', 'legacy');
        $this->me($login->json('token'))->assertOk()->assertJsonPath('data.firebase_session', 'off');
    }

    public function test_when_firebase_is_down_the_new_app_stays_on_the_token(): void
    {
        $user = $this->person();
        $this->firebaseDown = true;

        $response = $this->login($user, self::CAPABLE)->assertOk()->assertJsonMissingPath('firebase');

        $this->me($response->json('token'))->assertOk();
    }
}
