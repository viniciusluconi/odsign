<?php

namespace App\Services\Auth;

use App\Services\Firebase\FirebaseUnavailable;
use Firebase\JWT\JWK;
use Firebase\JWT\JWT;
use Firebase\JWT\Key;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Throwable;

/**
 * Confere os id_token que os apps do celular recebem direto do provedor (docs/modulos/app-login.md): Continuar com o
 * Google (iPhone pelo OAuth com PKCE, Android pelo Credential Manager) e Iniciar sessão com a Apple. Diferente do login
 * do site, o token chega do aparelho, então a assinatura é conferida com as chaves públicas do provedor (JWKS, em cache
 * por uma hora), além do emissor, do destinatário e da validade.
 */
class IdTokens
{
    public const GOOGLE_KEYS = 'https://www.googleapis.com/oauth2/v3/certs';

    public const APPLE_KEYS = 'https://appleid.apple.com/auth/keys';

    /** Chaves dos tokens de identidade do Firebase (Authentication). */
    public const FIREBASE_KEYS = 'https://www.googleapis.com/service_accounts/v1/jwk/securetoken@system.gserviceaccount.com';

    /** Certificados (PEM por kid) dos cookies de sessão do Firebase. */
    public const FIREBASE_SESSION_KEYS = 'https://www.googleapis.com/identitytoolkit/v3/relyingparty/publicKeys';

    public const APPLE_ISSUER = 'https://appleid.apple.com';

    /** Folga de relógio aceita entre o servidor e o provedor. */
    public const LEEWAY = 60;

    /**
     * id_token do Google com o destinatário entre os Client IDs do ODSign (o de Aplicativo da Web, que o Android usa como
     * serverClientId, e o do iOS).
     *
     * @param  list<string>  $audiences
     * @return array<string, mixed>
     */
    public function google(string $token, array $audiences): array
    {
        $claims = $this->decode($token, self::GOOGLE_KEYS, 'Google');
        if (! in_array($claims['iss'] ?? null, GoogleOAuth::ISSUERS, true) || ! in_array($claims['aud'] ?? null, array_filter($audiences), true)
            || empty($claims['sub']) || empty($claims['email'])) {
            throw new RuntimeException('O Google não confirmou a entrada. Tente de novo.');
        }

        return $claims;
    }

    /**
     * identityToken da Apple para o app (destinatário = Bundle ID).
     *
     * @return array<string, mixed>
     */
    public function apple(string $token, string $bundleId): array
    {
        $claims = $this->decode($token, self::APPLE_KEYS, 'Apple');
        if (($claims['iss'] ?? null) !== self::APPLE_ISSUER || ($claims['aud'] ?? null) !== $bundleId || empty($claims['sub'])) {
            throw new RuntimeException('A Apple não confirmou a entrada. Tente de novo.');
        }

        return $claims;
    }

    /**
     * Token de identidade do Firebase depois do código por SMS digitado no navegador (App\Services\Sms\FirebasePhoneAuth):
     * emissor e destinatário do projeto e entrada pelo telefone, com o número em E.164.
     *
     * @return array<string, mixed>
     */
    public function firebasePhone(string $token, string $projectId): array
    {
        $claims = $this->decode($token, self::FIREBASE_KEYS, 'Google');
        $firebase = (array) ($claims['firebase'] ?? []);
        if ($projectId === '' || ($claims['iss'] ?? null) !== 'https://securetoken.google.com/'.$projectId || ($claims['aud'] ?? null) !== $projectId
            || empty($claims['sub']) || ($firebase['sign_in_provider'] ?? null) !== 'phone' || empty($claims['phone_number'])) {
            throw new RuntimeException('O Google não confirmou o código. Tente de novo.');
        }

        return $claims;
    }

    /**
     * Token de identidade do Firebase de qualquer provedor (e-mail e senha, Google, Apple, custom token), na entrada pelo
     * Firebase Authentication (docs/integracoes/firebase-auth.md): emissor e destinatário do projeto, uid presente.
     *
     * @return array<string, mixed>
     */
    public function firebase(string $token, string $projectId): array
    {
        $claims = $this->decode($token, self::FIREBASE_KEYS, 'Google');
        if ($projectId === '' || ($claims['iss'] ?? null) !== 'https://securetoken.google.com/'.$projectId || ($claims['aud'] ?? null) !== $projectId
            || empty($claims['sub']) || ! is_string($claims['sub']) || strlen($claims['sub']) > 128) {
            throw new RuntimeException('O Google não confirmou a entrada. Tente de novo.');
        }

        return $claims;
    }

    /**
     * Cookie de sessão do Firebase (createSessionCookie): assinado com os certificados do Identity Toolkit, emissor
     * session.firebase.google.com do projeto.
     *
     * @return array<string, mixed>
     */
    public function firebaseSession(string $cookie, string $projectId): array
    {
        $claims = $this->decode($cookie, self::FIREBASE_SESSION_KEYS, 'Google');
        if ($projectId === '' || ($claims['iss'] ?? null) !== 'https://session.firebase.google.com/'.$projectId || ($claims['aud'] ?? null) !== $projectId
            || empty($claims['sub']) || ! is_string($claims['sub']) || strlen($claims['sub']) > 128) {
            throw new RuntimeException('Sua sessão terminou. Entre de novo.');
        }

        return $claims;
    }

    /** @return array<string, mixed> */
    protected function decode(string $token, string $keysUrl, string $provider): array
    {
        $refused = $provider === 'Apple' ? 'A Apple não confirmou a entrada. Tente de novo.' : 'O Google não confirmou a entrada. Tente de novo.';
        if (substr_count($token, '.') !== 2 || strlen($token) > 8192) {
            throw new RuntimeException($refused);
        }
        foreach ([false, true] as $refresh) {
            try {
                $previous = JWT::$leeway;
                JWT::$leeway = self::LEEWAY;
                try {
                    return (array) json_decode((string) json_encode(JWT::decode($token, $this->keySet($this->keys($keysUrl, $provider, $refresh)))), true);
                } finally {
                    JWT::$leeway = $previous;
                }
            } catch (RuntimeException $e) {
                throw $e;
            } catch (\UnexpectedValueException $e) {
                // Chave nova do provedor ainda fora do cache: busca as chaves de novo uma vez.
                if (! $refresh && str_contains($e->getMessage(), '"kid"')) {
                    continue;
                }

                throw new RuntimeException($refused);
            } catch (Throwable) {
                throw new RuntimeException($refused);
            }
        }

        throw new RuntimeException($refused);
    }

    /**
     * Chaves por kid: JWKS ({"keys": [...]}) ou o mapa kid => certificado PEM dos cookies de sessão do Firebase.
     *
     * @param  array<string, mixed>  $keys
     * @return array<string, Key>
     */
    protected function keySet(array $keys): array
    {
        if (isset($keys['keys'])) {
            return JWK::parseKeySet($keys, 'RS256');
        }
        $set = [];
        foreach ($keys as $kid => $pem) {
            if (is_string($kid) && is_string($pem) && str_contains($pem, 'BEGIN CERTIFICATE')) {
                $set[$kid] = new Key($pem, 'RS256');
            }
        }

        return $set;
    }

    /**
     * Chaves públicas do provedor, por 1 hora. A última resposta boa fica guardada por 7 dias e vale enquanto o provedor não
     * responde (as chaves mudam de semanas em semanas): uma queda dele não encerra a sessão de ninguém. Com ela guardada,
     * uma nova busca só a cada minuto, para os pedidos não esperarem um a um.
     *
     * @return array<string, mixed>
     *
     * @throws FirebaseUnavailable o provedor não respondeu e não há nenhuma guardada: não dá para conferir o token
     */
    protected function keys(string $url, string $provider, bool $refresh): array
    {
        $key = 'id-tokens:jwks:'.md5($url);
        $fresh = $refresh ? null : Cache::get($key);
        if (is_array($fresh)) {
            return $fresh;
        }
        $kept = Cache::get("{$key}:kept");
        if (is_array($kept) && ! Cache::add("{$key}:asked", true, 60)) {
            return $kept;
        }
        try {
            $response = Http::acceptJson()->connectTimeout(5)->timeout(10)->get($url);
            $keys = $response->successful() ? $response->json() : null;
        } catch (ConnectionException) {
            $keys = null;
        }
        if (is_array($keys) && $keys !== [] && ! (isset($keys['keys']) && empty($keys['keys']))) {
            Cache::put($key, $keys, 3600);
            Cache::put("{$key}:kept", $keys, now()->addDays(7));

            return $keys;
        }
        if (is_array($kept)) {
            return $kept;
        }

        throw new FirebaseUnavailable($provider === 'Apple' ? 'Não conseguimos falar com a Apple agora. Tente de novo em instantes.' : 'Não conseguimos falar com o Google agora. Tente de novo em instantes.');
    }
}
