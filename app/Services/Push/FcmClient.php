<?php

namespace App\Services\Push;

use App\Models\Integration;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Push do Android pelo Firebase Cloud Messaging (API HTTP v1): a conta de serviço do projeto do Firebase assina um JWT
 * RS256, que vira um token de acesso do Google (guardado por 50 minutos). As credenciais vêm da integração "fcm" de
 * Superadmin › Integrações ou, sem ela, de config/mobile.php (.env), e são lidas na hora do envio. Sem elas, nada sai.
 */
class FcmClient
{
    public const SCOPE = 'https://www.googleapis.com/auth/firebase.messaging';

    public const TOKEN_URI = 'https://oauth2.googleapis.com/token';

    /** O Google aceita o token de acesso por uma hora: renovamos a cada 50 minutos. */
    public const TOKEN_MINUTES = 50;

    /** Respostas que significam que o token do aparelho não vale mais (app apagado, token de outro projeto). */
    public const DEAD_TOKEN_REASONS = ['UNREGISTERED', 'SENDER_ID_MISMATCH'];

    /** @return array{project_id: string, client_email: string, private_key: string}|null */
    public function credentials(): ?array
    {
        $integration = Integration::active('fcm');
        $json = (string) ($integration?->credential('service_account') ?: $this->configAccount());
        $account = json_decode(self::normalizeJson($json), true);
        if (! is_array($account)) {
            return null;
        }
        $project = trim((string) ($integration?->credential('project_id') ?: config('mobile.fcm.project_id') ?: ($account['project_id'] ?? '')));
        $email = trim((string) ($account['client_email'] ?? ''));
        $key = (string) ($account['private_key'] ?? '');
        if ($project === '' || ! filter_var($email, FILTER_VALIDATE_EMAIL) || ! str_contains($key, 'PRIVATE KEY')) {
            return null;
        }

        return ['project_id' => $project, 'client_email' => $email, 'private_key' => $key];
    }

    public function configured(): bool
    {
        return $this->credentials() !== null;
    }

    protected function configAccount(): string
    {
        $json = (string) config('mobile.fcm.service_account');
        if ($json === '' && ($path = (string) config('mobile.fcm.service_account_path')) !== '' && is_readable($path)) {
            $json = (string) file_get_contents($path);
        }

        return $json;
    }

    /** Aceita o JSON da conta de serviço colado como está ou em base64 (cabe numa linha do .env). */
    public static function normalizeJson(string $json): string
    {
        $json = trim($json);
        if ($json !== '' && ! str_starts_with($json, '{') && ($decoded = base64_decode($json, true)) !== false) {
            $json = trim($decoded);
        }

        return $json;
    }

    /**
     * Envia uma mensagem a um aparelho.
     *
     * @param  array<string, mixed>  $message  a mensagem da API v1, sem o token (notification, data, android...)
     * @return array{status: int, reason: string|null, id: string|null}
     */
    public function send(string $deviceToken, array $message): array
    {
        $c = $this->credentials() ?? throw new RuntimeException('Push do Android não configurado (integração FCM).');
        $response = Http::connectTimeout(5)->timeout(max(2, (int) config('mobile.fcm.timeout', 10)))
            ->withToken($this->accessToken($c))
            ->post("https://fcm.googleapis.com/v1/projects/{$c['project_id']}/messages:send", ['message' => ['token' => $deviceToken] + $message]);
        if ($response->status() === 401) {
            // Chave trocada ou revogada: o próximo envio pede outro token de acesso.
            Cache::forget($this->tokenKey($c));
        }
        $reason = null;
        if (! $response->successful()) {
            $reason = collect((array) $response->json('error.details'))->pluck('errorCode')->filter()->first()
                ?? (string) ($response->json('error.status') ?? 'HTTP '.$response->status());
        }

        return ['status' => $response->status(), 'reason' => $reason, 'id' => $response->json('name')];
    }

    /** Teste de Superadmin › Integrações: a conta de serviço assina e o Google entrega um token de acesso. */
    public function test(): string
    {
        $c = $this->credentials() ?? throw new RuntimeException('Cole o JSON da conta de serviço do Firebase (com o project_id).');
        Cache::forget($this->tokenKey($c));
        $this->accessToken($c);

        return "Conta de serviço aceita pelo Google para o projeto {$c['project_id']}.";
    }

    /** @param  array{project_id: string, client_email: string, private_key: string}  $c */
    public function accessToken(array $c, string $scope = self::SCOPE): string
    {
        return Cache::remember($this->tokenKey($c, $scope), now()->addMinutes(self::TOKEN_MINUTES), function () use ($c, $scope) {
            $response = Http::asForm()->connectTimeout(5)->timeout(10)->post(self::TOKEN_URI, [
                'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
                'assertion' => self::assertion($c, time(), $scope),
            ]);
            if ($response->serverError() || $response->status() === 429) {
                throw new PushUnavailable('O Google não deu o token de acesso do Firebase agora (HTTP '.$response->status().').');
            }
            $token = (string) $response->json('access_token');
            if (! $response->successful() || $token === '') {
                throw new RuntimeException('O Google recusou a conta de serviço do Firebase ('.($response->json('error') ?? 'HTTP '.$response->status()).').');
            }

            return $token;
        });
    }

    /** Um token de acesso por conta de serviço e escopo (o do push e, para os códigos por SMS, o do Authentication). */
    protected function tokenKey(array $c, string $scope = self::SCOPE): string
    {
        return 'fcm:token:'.sha1($c['client_email'].'|'.$c['private_key'].($scope === self::SCOPE ? '' : '|'.$scope));
    }

    /** JWT RS256 da conta de serviço (RFC 7523) para trocar pelo token de acesso. */
    public static function assertion(array $c, int $now, string $scope = self::SCOPE): string
    {
        $encode = fn (string $value) => rtrim(strtr(base64_encode($value), '+/', '-_'), '=');
        $header = $encode(json_encode(['alg' => 'RS256', 'typ' => 'JWT'], JSON_THROW_ON_ERROR));
        $claims = $encode(json_encode([
            'iss' => $c['client_email'],
            'scope' => $scope,
            'aud' => self::TOKEN_URI,
            'iat' => $now,
            'exp' => $now + 3600,
        ], JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
        $key = openssl_pkey_get_private($c['private_key']) ?: throw new RuntimeException('Chave da conta de serviço do Firebase inválida.');
        if (! openssl_sign("{$header}.{$claims}", $signature, $key, OPENSSL_ALGO_SHA256)) {
            throw new RuntimeException('Não foi possível assinar com a chave da conta de serviço do Firebase.');
        }

        return "{$header}.{$claims}.".$encode($signature);
    }
}
