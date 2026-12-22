<?php

namespace Tests\Concerns;

use App\Models\FeatureOverride;
use App\Models\Integration;
use App\Models\User;
use App\Services\Auth\IdTokens;
use App\Services\Auth\Totp;
use App\Services\FeatureManager;
use App\Services\Firebase\FirebaseMirror;
use App\Services\Push\FcmClient;
use App\Services\Sms\FirebasePhoneAuth;
use Firebase\JWT\JWT;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

/**
 * Firebase Authentication falso para os testes (docs/integracoes/firebase-auth.md): chave RSA de teste no lugar das
 * chaves do Google, as cópias importadas guardadas em $remote, a conferência da senha pelo bcrypt importado, a troca do
 * custom token e o cookie de sessão assinados com a mesma chave. A hora em que cada sessão nasce (auth_time) acompanha o
 * relógio do teste (travel). Nenhuma chamada sai do teste.
 */
trait FakesFirebase
{
    protected const PROJECT = 'odsign-teste';

    protected string $rsa;

    protected string $publicPem;

    /** @var array<string, array<string, mixed>> cópias guardadas pelo Firebase falso */
    protected array $remote = [];

    /** O Firebase não responde (503). */
    protected bool $firebaseDown = false;

    /** Relógio do Firebase em relação ao nosso, em segundos. */
    protected int $firebaseClock = 0;

    /** O Firebase barra a conferência da senha por excesso de tentativas. */
    protected bool $firebaseThrottled = false;

    /** @var array<string, array{enrollment: string, secret: string}> app autenticador cadastrado no Firebase falso, por uid */
    protected array $mfa = [];

    /** @var array<string, string> cadastros do app autenticador em andamento (uid => segredo) */
    protected array $enrolling = [];

    protected function fakeFirebase(): void
    {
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
            'https://identitytoolkit.googleapis.com/*' => fn (Request $r) => $this->firebaseResponse($r),
            'https://securetoken.googleapis.com/*' => fn (Request $r) => $this->firebaseDown ? Http::response([], 503)
                : (str_starts_with((string) $r['refresh_token'], 'rt-')
                    ? Http::response(['id_token' => $this->idToken(['sub' => substr($r['refresh_token'], 3)]), 'refresh_token' => $r['refresh_token'], 'expires_in' => '3600', 'user_id' => substr($r['refresh_token'], 3)])
                    : Http::response(['error' => ['message' => 'INVALID_REFRESH_TOKEN']], 400)),
        ]);
        Integration::create(['type' => FirebasePhoneAuth::INTEGRATION, 'active' => true, 'credentials' => [
            'api_key' => 'AIzaSyTesteTesteTesteTesteTesteTeste12', 'project_id' => self::PROJECT, 'app_id' => '1:1234567890:web:abc123def456',
        ]]);
        config(['mobile.fcm.service_account' => json_encode([
            'project_id' => self::PROJECT, 'client_email' => 'firebase-adminsdk@'.self::PROJECT.'.iam.gserviceaccount.com', 'private_key' => $this->rsa,
        ])]);
    }

    /**
     * A pessoa passa a entrar pelo Firebase falso, no site e nos apps: a cópia dela e as funcionalidades, ligadas só para ela.
     */
    protected function onFirebase(User $user): User
    {
        $this->artisan('firebase:import-users', ['--user' => $user->id])->assertSuccessful();
        app(FirebaseMirror::class)->turn(true);
        foreach (['auth.firebase.web', 'auth.firebase.apps'] as $key) {
            FeatureOverride::create(['feature_key' => $key, 'scope' => 'user', 'scope_id' => $user->id, 'enabled' => true]);
        }
        app(FeatureManager::class)->flush();

        return $user->fresh();
    }

    protected function firebaseResponse(Request $r): mixed
    {
        if ($this->firebaseDown) {
            return Http::response(['error' => ['message' => 'UNAVAILABLE']], 503);
        }
        $url = $r->url();
        if (str_contains($url, 'accounts:signInWithPassword') && $this->firebaseThrottled) {
            return Http::response(['error' => ['message' => 'TOO_MANY_ATTEMPTS_TRY_LATER : Access to this account has been temporarily disabled.']], 400);
        }
        if (str_contains($url, 'accounts:signInWithPassword')) {
            foreach ($this->remote as $uid => $user) {
                if (($user['email'] ?? null) === $r['email'] && isset($user['passwordHash']) && password_verify($r['password'], base64_decode($user['passwordHash']))) {
                    // Com o app autenticador no Firebase, a segunda etapa no lugar do ID token.
                    return Http::response(isset($this->mfa[$uid])
                        ? ['localId' => $uid, 'mfaPendingCredential' => 'pend-'.$uid, 'mfaInfo' => [['mfaEnrollmentId' => $this->mfa[$uid]['enrollment'], 'displayName' => 'App autenticador', 'totpInfo' => (object) []]]]
                        : ['localId' => $uid, 'idToken' => $this->idToken(['sub' => $uid])]);
                }
            }

            return Http::response(['error' => ['message' => 'INVALID_LOGIN_CREDENTIALS']], 400);
        }
        if (str_contains($url, 'accounts:signInWithCustomToken')) {
            $claims = json_decode(base64_decode(strtr(explode('.', $r['token'])[1], '-_', '+/')), true);

            return Http::response(['idToken' => $this->idToken(['sub' => $claims['uid'], 'firebase' => ['sign_in_provider' => 'custom']] + (array) ($claims['claims'] ?? [])), 'refreshToken' => 'rt-'.$claims['uid'], 'expiresIn' => '3600']);
        }
        if (str_ends_with($url, ':createSessionCookie')) {
            $claims = json_decode(base64_decode(strtr(explode('.', $r['idToken'])[1], '-_', '+/')), true);

            return Http::response(['sessionCookie' => $this->sessionCookie($claims['sub'], (int) $r['validDuration'], (int) $claims['auth_time'], array_intersect_key($claims, ['firebase' => 1, 'ods_2fa' => 1]))]);
        }
        if (str_contains($url, 'mfaEnrollment:start')) {
            $uid = $this->claimsOf($r['idToken'])['sub'];
            $this->enrolling[$uid] = Totp::secret();

            return Http::response(['totpSessionInfo' => ['sharedSecretKey' => $this->enrolling[$uid], 'sessionInfo' => 'enr-sess-'.$uid, 'verificationCodeLength' => 6, 'periodSec' => 30]]);
        }
        if (str_contains($url, 'mfaEnrollment:finalize')) {
            $uid = $this->claimsOf($r['idToken'])['sub'];
            $secret = $this->enrolling[$uid] ?? '';
            if (Totp::verify($secret, (string) $r['totpVerificationInfo']['verificationCode']) === null) {
                return Http::response(['error' => ['message' => 'INVALID_CODE']], 400);
            }
            $this->mfa[$uid] = ['enrollment' => 'enr-'.$uid, 'secret' => $secret];

            return Http::response(['idToken' => $this->idToken(['sub' => $uid, 'firebase' => ['sign_in_provider' => 'password', 'sign_in_second_factor' => 'totp', 'second_factor_identifier' => 'enr-'.$uid]]), 'refreshToken' => 'rt-'.$uid]);
        }
        if (str_contains($url, 'mfaSignIn:finalize')) {
            $uid = substr((string) $r['mfaPendingCredential'], 5);
            if (! isset($this->mfa[$uid]) || Totp::verify($this->mfa[$uid]['secret'], (string) $r['totpVerificationInfo']['verificationCode']) === null) {
                return Http::response(['error' => ['message' => 'INVALID_CODE']], 400);
            }

            return Http::response(['idToken' => $this->idToken(['sub' => $uid, 'firebase' => ['sign_in_provider' => 'password', 'sign_in_second_factor' => 'totp', 'second_factor_identifier' => $this->mfa[$uid]['enrollment']]]), 'refreshToken' => 'rt-'.$uid]);
        }
        if (str_ends_with($url, 'accounts:update')) {
            $uid = (string) $r['localId'];
            if (isset($r['mfa'])) {
                unset($this->mfa[$uid]);
            }
            if (isset($r['password'])) {
                $this->remote[$uid]['passwordHash'] = base64_encode(password_hash($r['password'], PASSWORD_BCRYPT));
            }
            foreach (['email', 'displayName'] as $field) {
                if (isset($r[$field])) {
                    $this->remote[$uid][$field] = $r[$field];
                }
            }

            return Http::response(['localId' => $uid]);
        }
        if (str_ends_with($url, 'accounts:batchCreate')) {
            $errors = [];
            foreach ($r['users'] as $i => $user) {
                if ($user['localId'] === 'erro') {
                    $errors[] = ['index' => $i, 'message' => 'email exists'];

                    continue;
                }
                $this->remote[$user['localId']] = $user + ['providerUserInfo' => []];
                // Como o Firebase de verdade: a importação com sobrescrita apaga o fator (teste de 16/12/2026).
                unset($this->mfa[$user['localId']]);
            }

            return Http::response($errors ? ['error' => $errors] : []);
        }
        if (str_ends_with($url, 'accounts:lookup')) {
            return Http::response(['users' => array_values(array_intersect_key($this->remote, array_flip($r['localId'])))]);
        }
        if (str_ends_with($url, 'accounts:batchDelete')) {
            foreach ($r['localIds'] as $uid) {
                unset($this->remote[$uid]);
            }

            return Http::response([]);
        }

        return Http::response(str_ends_with($url, 'accounts:query') ? ['recordsCount' => '3'] : []);
    }

    /** ID token do Firebase assinado com a chave de teste. */
    protected function idToken(array $claims = [], string $kid = 'fb'): string
    {
        return JWT::encode($claims + [
            'iss' => 'https://securetoken.google.com/'.self::PROJECT, 'aud' => self::PROJECT, 'sub' => 'ods-1',
            'auth_time' => now()->getTimestamp() + $this->firebaseClock, 'iat' => time(), 'exp' => time() + 3600, 'firebase' => ['sign_in_provider' => 'password'],
        ], $this->rsa, 'RS256', $kid);
    }

    /** Cookie de sessão do Firebase assinado com a chave de teste. */
    protected function sessionCookie(string $uid, int $seconds = 3600, ?int $authTime = null, array $extra = []): string
    {
        return JWT::encode([
            'iss' => 'https://session.firebase.google.com/'.self::PROJECT, 'aud' => self::PROJECT, 'sub' => $uid,
            'auth_time' => $authTime ?? now()->getTimestamp(), 'iat' => time(), 'exp' => time() + $seconds,
        ] + $extra, $this->rsa, 'RS256', 'sess');
    }

    /** @return array<string, mixed> declarações de um token sem conferir a assinatura (só nos testes) */
    protected function claimsOf(string $jwt): array
    {
        return (array) json_decode((string) base64_decode(strtr(explode('.', $jwt)[1] ?? '', '-_', '+/')), true);
    }
}
