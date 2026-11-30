<?php

namespace App\Services\Auth;

use App\Models\Integration;
use App\Services\FeatureManager;
use App\Services\Push\ApnsClient;
use Firebase\JWT\JWT;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Throwable;

/**
 * Iniciar sessão com a Apple no app do iPhone (docs/modulos/app-login.md). O app recebe da Apple o identityToken
 * (conferido por IdTokens::apple) e o authorizationCode, que o servidor troca uma vez pelo refresh token. Esse token
 * fica guardado, cifrado, no vínculo, porque a Apple pede que ele seja revogado quando a conta é excluída
 * (App Store, regra 5.1.1(v); RevokeAppleSignIn).
 *
 * Credenciais em Superadmin › Integrações › Apple (integração "apple", lidas na hora): Team ID (sem ele, o IOS_TEAM_ID
 * do .env), Key ID e a chave .p8 com o serviço Sign in with Apple. O destinatário é o Bundle ID do app
 * (config/mobile.php). Nasce desligada: sem a integração ativa, o botão não aparece.
 */
class AppleSignIn
{
    public const TOKEN_URL = 'https://appleid.apple.com/auth/token';

    public const REVOKE_URL = 'https://appleid.apple.com/auth/revoke';

    public function bundleId(): string
    {
        return trim((string) config('mobile.ios.bundle_id'));
    }

    /** O botão aparece no app: integração ativa e a funcionalidade ligada no padrão global. */
    public function offered(): bool
    {
        return Integration::active('apple') !== null && $this->bundleId() !== ''
            && app(FeatureManager::class)->enabledForAccount('login.apple', null);
    }

    /** @return array{team_id: string, key_id: string, key: string}|null credenciais para falar com a Apple */
    public function credentials(?array $values = null): ?array
    {
        $i = $values === null ? Integration::active('apple') : null;
        $get = fn (string $k) => trim((string) ($values !== null ? ($values[$k] ?? '') : $i?->credential($k)));
        $team = $get('team_id') ?: trim((string) config('mobile.ios.team_id'));
        $keyId = $get('key_id');
        $key = ApnsClient::normalizeKey($values !== null ? (string) ($values['private_key'] ?? '') : (string) $i?->credential('private_key'));
        if (! preg_match('/^[A-Z0-9]{10}$/', $team) || ! preg_match('/^[A-Z0-9]{10}$/', $keyId) || $key === '') {
            return null;
        }

        return ['team_id' => $team, 'key_id' => $keyId, 'key' => $key];
    }

    /** client_secret da Apple: JWT ES256 assinado com a chave .p8, válido por 5 minutos. */
    public function clientSecret(array $creds): string
    {
        $now = now()->getTimestamp();

        return JWT::encode([
            'iss' => $creds['team_id'],
            'iat' => $now,
            'exp' => $now + 300,
            'aud' => IdTokens::APPLE_ISSUER,
            'sub' => $this->bundleId(),
        ], $creds['key'], 'ES256', $creds['key_id']);
    }

    /** Troca o authorizationCode pelo refresh token (null se a Apple recusar ou faltarem as credenciais). */
    public function exchange(string $code): ?string
    {
        $creds = $this->credentials();
        if (! $creds || $code === '') {
            return null;
        }
        try {
            $response = Http::asForm()->acceptJson()->timeout(10)->post(self::TOKEN_URL, [
                'client_id' => $this->bundleId(),
                'client_secret' => $this->clientSecret($creds),
                'code' => $code,
                'grant_type' => 'authorization_code',
            ]);
        } catch (Throwable) {
            return null;
        }
        $token = $response->successful() ? $response->json('refresh_token') : null;

        return is_string($token) && $token !== '' ? $token : null;
    }

    /** Revoga o refresh token (exclusão da conta). Falha: RuntimeException, para a fila tentar de novo. */
    public function revoke(string $refreshToken): void
    {
        $creds = $this->credentials() ?? throw new RuntimeException('Integração Apple sem credenciais.');
        try {
            $response = Http::asForm()->acceptJson()->timeout(10)->post(self::REVOKE_URL, [
                'client_id' => $this->bundleId(),
                'client_secret' => $this->clientSecret($creds),
                'token' => $refreshToken,
                'token_type_hint' => 'refresh_token',
            ]);
        } catch (ConnectionException) {
            throw new RuntimeException('Sem conexão com a Apple.');
        }
        if (! $response->successful() && $response->json('error') !== 'invalid_grant') {
            throw new RuntimeException('A Apple recusou a revogação ('.$response->status().').');
        }
    }

    /**
     * Teste do Superadmin sem login de ninguém: um código inválido com as credenciais salvas. A Apple responde
     * invalid_grant quando aceita a chave e invalid_client quando a recusa.
     *
     * @param  array<string, mixed>  $values
     */
    public function test(array $values): string
    {
        $creds = $this->credentials($values) ?? throw new RuntimeException('Informe o Team ID (ou o IOS_TEAM_ID do .env), o Key ID e a chave .p8 antes de testar.');
        if ($this->bundleId() === '') {
            throw new RuntimeException('Falta o Bundle ID do app (IOS_BUNDLE_ID).');
        }
        try {
            $response = Http::asForm()->acceptJson()->timeout(10)->post(self::TOKEN_URL, [
                'client_id' => $this->bundleId(),
                'client_secret' => $this->clientSecret($creds),
                'code' => 'teste-odsign',
                'grant_type' => 'authorization_code',
            ]);
        } catch (ConnectionException) {
            throw new RuntimeException('Não conseguimos falar com a Apple (appleid.apple.com).');
        } catch (Throwable) {
            throw new RuntimeException('A chave .p8 não é válida. Cole o arquivo AuthKey inteiro, com as linhas BEGIN e END.');
        }
        $error = (string) $response->json('error');

        return match ($error) {
            'invalid_grant' => 'Credenciais aceitas pela Apple para o app '.$this->bundleId().'.',
            'invalid_client' => throw new RuntimeException('A Apple recusou a chave: confira o Team ID, o Key ID e se a chave tem o serviço Sign in with Apple para este app.'),
            default => throw new RuntimeException('Resposta inesperada da Apple'.($error !== '' ? " ({$error})" : '').'.'),
        };
    }
}
