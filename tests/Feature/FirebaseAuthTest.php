<?php

namespace Tests\Feature;

use App\Jobs\ForgetFirebaseAccount;
use App\Jobs\SyncFirebaseUser;
use App\Models\Integration;
use App\Models\User;
use App\Models\UserIdentity;
use App\Services\Auth\IdTokens;
use App\Services\Firebase\FirebaseAuth;
use App\Services\Firebase\FirebaseMirror;
use App\Services\Push\FcmClient;
use App\Services\Sms\FirebasePhoneAuth;
use Firebase\JWT\JWT;
use Firebase\JWT\Key;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use RuntimeException;
use Tests\TestCase;

/**
 * Base da entrada pelo Firebase Authentication, Fase 0 (docs/integracoes/firebase-auth.md): conferência dos tokens e
 * do cookie de sessão, registro de importação com o bcrypt do ODSign, custom token e as funcionalidades desligadas.
 * Chave RSA de teste no lugar das chaves do Google; nenhuma chamada sai do teste.
 */
class FirebaseAuthTest extends TestCase
{
    protected const PROJECT = 'odsign-teste';

    protected string $rsa;

    protected string $publicPem;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        Cache::flush();
        $key = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_RSA, 'private_key_bits' => 2048]);
        openssl_pkey_export($key, $pem);
        $this->rsa = $pem;
        $details = openssl_pkey_get_details($key);
        $this->publicPem = $details['key'];
        $b64 = fn (string $v) => rtrim(strtr(base64_encode($v), '+/', '-_'), '=');
        $csr = openssl_csr_new(['commonName' => 'teste'], $key);
        openssl_x509_export(openssl_csr_sign($csr, null, $key, 1), $cert);
        Http::fake([
            IdTokens::FIREBASE_KEYS => Http::response(['keys' => [['kty' => 'RSA', 'kid' => 'fb', 'use' => 'sig', 'alg' => 'RS256', 'n' => $b64($details['rsa']['n']), 'e' => $b64($details['rsa']['e'])]]]),
            IdTokens::FIREBASE_SESSION_KEYS => Http::response(['sess' => $cert]),
            FcmClient::TOKEN_URI => Http::response(['access_token' => 'token-de-acesso']),
            FirebaseAuth::BASE.'*' => fn (Request $r) => Http::response($this->firebaseResponse($r)),
        ]);
        Integration::create(['type' => FirebasePhoneAuth::INTEGRATION, 'active' => true, 'credentials' => [
            'api_key' => 'AIzaSyTesteTesteTesteTesteTesteTeste12', 'project_id' => self::PROJECT, 'app_id' => '1:1234567890:web:abc123def456',
        ]]);
        config(['mobile.fcm.service_account' => json_encode([
            'project_id' => self::PROJECT, 'client_email' => 'firebase-adminsdk@'.self::PROJECT.'.iam.gserviceaccount.com', 'private_key' => $this->rsa,
        ])]);
    }

    /** @var array<string, array<string, mixed>> cópias guardadas pelo Firebase falso */
    protected array $remote = [];

    /** Firebase falso: guarda as cópias importadas, responde às consultas e apaga. */
    protected function firebaseResponse(Request $r): array
    {
        $url = $r->url();
        if (str_ends_with($url, 'accounts:batchCreate')) {
            $errors = [];
            foreach ($r['users'] as $i => $user) {
                if ($user['localId'] === 'erro') {
                    $errors[] = ['index' => $i, 'message' => 'email exists'];

                    continue;
                }
                $this->remote[$user['localId']] = $user + ['providerUserInfo' => []];
            }

            return $errors ? ['error' => $errors] : [];
        }
        if (str_ends_with($url, 'accounts:lookup')) {
            return ['users' => array_values(array_intersect_key($this->remote, array_flip($r['localId'])))];
        }
        if (str_ends_with($url, 'accounts:batchDelete')) {
            foreach ($r['localIds'] as $uid) {
                unset($this->remote[$uid]);
            }

            return [];
        }

        return match (true) {
            str_ends_with($url, 'accounts:query') => ['recordsCount' => '3'],
            str_ends_with($url, ':createSessionCookie') => ['sessionCookie' => 'cookie-de-sessao'],
            default => [],
        };
    }

    protected function idToken(array $claims = [], string $kid = 'fb'): string
    {
        return JWT::encode($claims + [
            'iss' => 'https://securetoken.google.com/'.self::PROJECT, 'aud' => self::PROJECT, 'sub' => 'ods-1',
            'auth_time' => time(), 'iat' => time(), 'exp' => time() + 3600, 'firebase' => ['sign_in_provider' => 'password'],
        ], $this->rsa, 'RS256', $kid);
    }

    public function test_features_are_base_and_start_disabled(): void
    {
        $user = User::factory()->create();
        foreach (['auth.firebase.web', 'auth.firebase.apps', 'auth.firebase.mfa'] as $key) {
            $this->assertFalse(feature($key, $user), $key);
        }
    }

    public function test_firebase_id_token_from_any_provider_is_accepted_for_the_project(): void
    {
        $claims = app(IdTokens::class)->firebase($this->idToken(), self::PROJECT);
        $this->assertSame('ods-1', $claims['sub']);
        $this->assertSame('password', $claims['firebase']['sign_in_provider']);
    }

    public function test_firebase_id_token_of_another_project_is_refused(): void
    {
        $this->expectException(RuntimeException::class);
        app(IdTokens::class)->firebase($this->idToken(['aud' => 'outro-projeto']), self::PROJECT);
    }

    public function test_session_cookie_is_checked_with_the_session_certificates(): void
    {
        $cookie = JWT::encode([
            'iss' => 'https://session.firebase.google.com/'.self::PROJECT, 'aud' => self::PROJECT, 'sub' => 'ods-7',
            'auth_time' => time(), 'iat' => time(), 'exp' => time() + 3600,
        ], $this->rsa, 'RS256', 'sess');
        $this->assertSame('ods-7', app(IdTokens::class)->firebaseSession($cookie, self::PROJECT)['sub']);

        // Um ID token comum não serve como cookie de sessão.
        $this->expectException(RuntimeException::class);
        app(IdTokens::class)->firebaseSession($this->idToken([], 'sess'), self::PROJECT);
    }

    public function test_import_record_carries_the_bcrypt_hash_and_providers_but_never_the_phone(): void
    {
        $user = User::factory()->create(['email' => 'Pessoa@Exemplo.com', 'password' => 'segredo123', 'phone' => '5511987654321', 'status' => 'blocked']);
        $user->forceFill(['email_verified_at' => now()])->save();
        UserIdentity::create(['user_id' => $user->id, 'provider' => UserIdentity::GOOGLE, 'subject' => 'google-sub', 'email' => 'pessoa@gmail.com', 'linked_at' => now()]);
        UserIdentity::create(['user_id' => $user->id, 'provider' => UserIdentity::APPLE, 'subject' => 'apple-sub', 'linked_at' => now()]);

        $record = app(FirebaseAuth::class)->record($user->fresh());

        $this->assertSame('ods-'.$user->id, $record['localId']);
        $this->assertSame('pessoa@exemplo.com', $record['email']);
        $this->assertTrue($record['emailVerified']);
        $this->assertTrue($record['disabled']);
        $this->assertTrue(password_verify('segredo123', base64_decode($record['passwordHash'])));
        $this->assertEqualsCanonicalizing(['google.com', 'apple.com'], array_column($record['providerUserInfo'], 'providerId'));
        $this->assertArrayNotHasKey('phoneNumber', $record);
    }

    public function test_import_sends_bcrypt_and_returns_errors_by_position(): void
    {
        $errors = app(FirebaseAuth::class)->import([['localId' => 'ods-1'], ['localId' => 'erro']]);

        $this->assertSame([1 => 'email exists'], $errors);
        Http::assertSent(fn (Request $r) => str_ends_with($r->url(), '/projects/'.self::PROJECT.'/accounts:batchCreate')
            && $r['hashAlgorithm'] === 'BCRYPT' && $r['allowOverwrite'] === false && $r->hasHeader('Authorization', 'Bearer token-de-acesso'));
    }

    public function test_custom_token_is_signed_by_the_service_account(): void
    {
        $token = app(FirebaseAuth::class)->customToken('ods-9', ['migrated' => true]);
        $claims = (array) JWT::decode($token, new Key($this->publicPem, 'RS256'));

        $this->assertSame('ods-9', $claims['uid']);
        $this->assertSame(FirebaseAuth::CUSTOM_TOKEN_AUDIENCE, $claims['aud']);
        $this->assertSame($claims['iss'], $claims['sub']);
        $this->assertTrue(((array) $claims['claims'])['migrated']);
    }

    public function test_session_cookie_duration_is_kept_within_firebase_limits(): void
    {
        $this->assertSame('cookie-de-sessao', app(FirebaseAuth::class)->sessionCookie('id-token', 999999999));
        Http::assertSent(fn (Request $r) => str_ends_with($r->url(), ':createSessionCookie') && $r['validDuration'] === (string) FirebaseAuth::SESSION_MAX);
    }

    public function test_service_account_of_another_project_is_not_used(): void
    {
        config(['mobile.fcm.service_account' => json_encode(['project_id' => 'outro', 'client_email' => 'a@outro.iam.gserviceaccount.com', 'private_key' => $this->rsa])]);

        $this->assertFalse(app(FirebaseAuth::class)->configured());
        $this->artisan('firebase:check')->assertFailed();
    }

    public function test_check_command_counts_the_users_of_the_project(): void
    {
        $this->artisan('firebase:check')->expectsOutputToContain('(3 usuários)')->assertSuccessful();
    }

    public function test_user_is_found_only_by_the_stored_uid(): void
    {
        $user = User::factory()->create(['email' => 'ods-1@exemplo.com']);
        $this->assertNull(FirebaseAuth::userFor('ods-'.$user->id));

        $user->forceFill(['firebase_uid' => 'ods-'.$user->id])->save();
        $this->assertTrue(FirebaseAuth::userFor('ods-'.$user->id)->is($user));
    }

    public function test_import_copies_every_user_links_the_uid_and_turns_the_mirror_on(): void
    {
        $users = User::factory()->count(3)->create();
        $this->assertFalse(app(FirebaseMirror::class)->enabled());

        $this->artisan('firebase:import-users', ['--dry-run' => true])->expectsOutputToContain('Seriam copiados: 3')->assertSuccessful();
        $this->assertSame([], $this->remote);

        $this->artisan('firebase:import-users')->expectsOutputToContain('Copiados: 3 de 3')->assertSuccessful();
        $this->assertTrue(app(FirebaseMirror::class)->enabled());
        foreach ($users as $user) {
            $this->assertSame('ods-'.$user->id, $user->fresh()->firebase_uid);
            $this->assertNotNull($user->fresh()->firebase_synced_at);
            $this->assertArrayHasKey('ods-'.$user->id, $this->remote);
        }
        Http::assertSent(fn (Request $r) => str_ends_with($r->url(), 'accounts:batchCreate') && $r['allowOverwrite'] === true);

        $this->artisan('firebase:audit')->expectsOutputToContain('Sem divergências: 3')->assertSuccessful();
    }

    public function test_mirror_off_queues_nothing(): void
    {
        Queue::fake();
        $user = User::factory()->create();
        $user->update(['email' => 'outro@exemplo.com']);
        $user->delete();

        Queue::assertNothingPushed();
    }

    public function test_mirror_on_queues_the_copy_only_for_fields_that_go_to_firebase(): void
    {
        app(FirebaseMirror::class)->turn(true);
        Queue::fake();
        $user = User::factory()->create();
        Queue::assertPushed(SyncFirebaseUser::class, 1);

        // Com a cópia ainda na fila, outra mudança não agenda de novo (a da fila lê o usuário na hora).
        $user->update(['name' => 'Outro nome']);
        Queue::assertPushed(SyncFirebaseUser::class, 1);
        $this->startProcessing($user); // a cópia começou a ser gravada: a trava sai

        $user->update(['last_login_at' => now()]);
        Queue::assertPushed(SyncFirebaseUser::class, 1);

        $user->update(['password' => 'outra-senha']);
        Queue::assertPushed(SyncFirebaseUser::class, 2);
        $this->startProcessing($user);

        UserIdentity::create(['user_id' => $user->id, 'provider' => UserIdentity::GOOGLE, 'subject' => 'g-1', 'linked_at' => now()]);
        Queue::assertPushed(SyncFirebaseUser::class, 3);

        $user->forceFill(['firebase_uid' => 'ods-'.$user->id])->saveQuietly();
        $user->delete();
        Queue::assertPushed(ForgetFirebaseAccount::class, fn ($job) => $job->uid === 'ods-'.$user->id);
    }

    /** O worker pegou a cópia da fila: a trava de ShouldBeUniqueUntilProcessing sai. */
    protected function startProcessing(User $user): void
    {
        Cache::lock('laravel_unique_job:'.SyncFirebaseUser::class.':'.$user->id)->forceRelease();
    }

    public function test_sync_job_rewrites_the_copy_with_the_new_password_and_providers(): void
    {
        app(FirebaseMirror::class)->turn(true);
        $user = User::factory()->create(['password' => 'antiga123']);
        $user->update(['password' => 'nova12345']);
        UserIdentity::create(['user_id' => $user->id, 'provider' => UserIdentity::APPLE, 'subject' => 'apple-1', 'linked_at' => now()]);

        $copy = $this->remote['ods-'.$user->id];
        $this->assertTrue(password_verify('nova12345', base64_decode($copy['passwordHash'])));
        $this->assertSame('apple.com', $copy['providerUserInfo'][0]['providerId']);
        $this->assertSame('ods-'.$user->id, $user->fresh()->firebase_uid);
    }

    public function test_deleted_user_is_removed_from_firebase(): void
    {
        app(FirebaseMirror::class)->turn(true);
        $user = User::factory()->create();
        $this->assertArrayHasKey('ods-'.$user->id, $this->remote);

        $user->fresh()->delete();

        Http::assertSent(fn (Request $r) => str_ends_with($r->url(), 'accounts:delete') && $r['localId'] === 'ods-'.$user->id);
    }

    public function test_audit_points_out_users_without_a_copy(): void
    {
        $user = User::factory()->create();

        $this->artisan('firebase:audit')->expectsOutputToContain("Usuário {$user->id}: sem vínculo no ODSign, sem cópia no Firebase")->assertFailed();
    }

    public function test_purge_needs_confirmation_then_removes_the_copies_and_turns_the_mirror_off(): void
    {
        $user = User::factory()->create();
        $this->artisan('firebase:import-users')->assertSuccessful();

        $this->artisan('firebase:purge')->assertFailed();
        $this->assertArrayHasKey('ods-'.$user->id, $this->remote);

        $this->artisan('firebase:purge', ['--confirm' => true])->expectsOutputToContain('1 cópias excluídas')->assertSuccessful();
        $this->assertSame([], $this->remote);
        $this->assertNull($user->fresh()->firebase_uid);
        $this->assertFalse(app(FirebaseMirror::class)->enabled());
    }
}
