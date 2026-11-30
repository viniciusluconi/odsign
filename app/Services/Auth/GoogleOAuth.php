<?php

namespace App\Services\Auth;

use App\Models\Integration;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * "Continuar com o Google" pelo redirecionamento comum do OAuth 2.0 / OpenID Connect: código de autorização com PKCE
 * (S256) e state, trocado no servidor pelo id_token. O id_token chega direto do Google, pela conexão TLS com o
 * client_secret, então basta conferir emissor, destinatário e validade (OpenID Connect Core, 3.1.3.7). Nenhum script
 * do Google na página e nenhum token guardado: o ODSign não chama outra API do Google.
 *
 * Credenciais em Superadmin › Integrações › Google (integração "google", lidas na hora).
 */
class GoogleOAuth
{
    public const AUTH_URL = 'https://accounts.google.com/o/oauth2/v2/auth';

    public const TOKEN_URL = 'https://oauth2.googleapis.com/token';

    public const ISSUERS = ['accounts.google.com', 'https://accounts.google.com'];

    public const SCOPES = 'openid email profile';

    /** @return array{client_id: string, client_secret: string}|null credenciais da integração ativa */
    public function credentials(): ?array
    {
        $i = Integration::active('google');
        $id = trim((string) $i?->credential('client_id'));
        $secret = trim((string) $i?->credential('client_secret'));

        return $id !== '' && $secret !== '' ? ['client_id' => $id, 'client_secret' => $secret] : null;
    }

    public function configured(): bool
    {
        return $this->credentials() !== null;
    }

    /**
     * Client IDs aceitos no id_token que chega dos apps do celular (docs/modulos/app-login.md): o de Aplicativo da Web
     * (o Android o usa como serverClientId no Credential Manager) e o do tipo iOS (OAuth com PKCE no iPhone, sem secret).
     *
     * @return array{web: string|null, ios: string|null}
     */
    public function nativeClientIds(): array
    {
        $i = Integration::active('google');
        $web = trim((string) $i?->credential('client_id'));
        $ios = trim((string) $i?->credential('ios_client_id'));

        return ['web' => $web !== '' ? $web : null, 'ios' => $ios !== '' ? $ios : null];
    }

    /** Endereço de retorno cadastrado no Google, no APP_URL. */
    public static function redirectUri(): string
    {
        return rtrim((string) config('app.url'), '/').route('google.callback', [], false);
    }

    public function authorizationUrl(string $state, string $verifier): string
    {
        $creds = $this->credentials() ?? throw new RuntimeException('Entrar com o Google não está disponível no momento.');

        return self::AUTH_URL.'?'.http_build_query(array_filter([
            'client_id' => $creds['client_id'],
            'redirect_uri' => self::redirectUri(),
            'response_type' => 'code',
            'scope' => self::SCOPES,
            'state' => $state,
            'code_challenge' => self::challenge($verifier),
            'code_challenge_method' => 'S256',
            'prompt' => 'select_account',
        ]), '', '&', PHP_QUERY_RFC3986);
    }

    public static function challenge(string $verifier): string
    {
        return rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '=');
    }

    /** Troca o código pelo id_token e devolve quem o Google confirmou. Falha: RuntimeException com a mensagem da tela. */
    public function profile(string $code, string $verifier): GoogleProfile
    {
        $creds = $this->credentials() ?? throw new RuntimeException('Entrar com o Google não está disponível no momento.');
        try {
            $response = Http::asForm()->acceptJson()->timeout(10)->post(self::TOKEN_URL, [
                'code' => $code,
                'client_id' => $creds['client_id'],
                'client_secret' => $creds['client_secret'],
                'redirect_uri' => self::redirectUri(),
                'grant_type' => 'authorization_code',
                'code_verifier' => $verifier,
            ]);
        } catch (ConnectionException) {
            throw new RuntimeException('Não conseguimos falar com o Google agora. Tente de novo em instantes.');
        }
        $token = $response->successful() ? $response->json('id_token') : null;
        if (! is_string($token)) {
            throw new RuntimeException('O Google não confirmou a entrada. Tente de novo.');
        }
        $claims = self::claims($token);
        if (! in_array($claims['iss'] ?? null, self::ISSUERS, true) || ($claims['aud'] ?? null) !== $creds['client_id']
            || (int) ($claims['exp'] ?? 0) < now()->getTimestamp() - 60 || empty($claims['sub']) || empty($claims['email'])) {
            throw new RuntimeException('O Google não confirmou a entrada. Tente de novo.');
        }

        return GoogleProfile::fromClaims($claims);
    }

    /** @return array<string, mixed> conteúdo (payload) do JWT */
    public static function claims(string $jwt): array
    {
        $parts = explode('.', $jwt);
        if (count($parts) !== 3) {
            return [];
        }
        $json = base64_decode(strtr($parts[1], '-_', '+/'), true);
        $claims = $json !== false ? json_decode($json, true) : null;

        return is_array($claims) ? $claims : [];
    }

    /**
     * Teste do Superadmin sem login de ninguém: um código inválido com as credenciais salvas. O Google responde
     * invalid_grant quando aceita o Client ID e o secret, e invalid_client quando os recusa.
     *
     * @param  array<string, mixed>  $credentials
     */
    public function test(array $credentials): string
    {
        $id = trim((string) ($credentials['client_id'] ?? ''));
        $secret = trim((string) ($credentials['client_secret'] ?? ''));
        if ($id === '' || $secret === '') {
            throw new RuntimeException('Informe o Client ID e o Client secret antes de testar.');
        }
        if (! str_ends_with($id, '.apps.googleusercontent.com')) {
            throw new RuntimeException('O Client ID do Google termina em .apps.googleusercontent.com.');
        }
        try {
            $response = Http::asForm()->acceptJson()->timeout(10)->post(self::TOKEN_URL, ['code' => 'teste-odsign', 'client_id' => $id, 'client_secret' => $secret, 'redirect_uri' => self::redirectUri(), 'grant_type' => 'authorization_code']);
        } catch (ConnectionException) {
            throw new RuntimeException('Não conseguimos falar com o Google (oauth2.googleapis.com).');
        }
        $error = (string) $response->json('error');

        return match ($error) {
            'invalid_grant' => 'Credenciais aceitas pelo Google. Endereço de retorno: '.self::redirectUri(),
            'invalid_client', 'unauthorized_client' => throw new RuntimeException('O Google recusou o Client ID ou o Client secret.'),
            default => throw new RuntimeException('Resposta inesperada do Google'.($error !== '' ? " ({$error})" : '').'.'),
        };
    }
}
