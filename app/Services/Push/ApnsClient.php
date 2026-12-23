<?php

namespace App\Services\Push;

use App\Models\Integration;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Push da Apple (APNs) pelo provedor com chave .p8: JWT ES256 (Team ID, Key ID), HTTP/2 e o tópico = Bundle ID do app.
 * As credenciais vêm da integração "apns" de Superadmin › Integrações ou, sem ela, de config/mobile.php (.env), e são
 * lidas na hora do envio (o worker da fila não precisa reiniciar depois de uma troca).
 */
class ApnsClient
{
    public const HOSTS = ['production' => 'https://api.push.apple.com', 'sandbox' => 'https://api.sandbox.push.apple.com'];

    /** A Apple aceita o mesmo JWT por até uma hora e recusa trocas a menos de 20 minutos: renovamos a cada 50. */
    public const JWT_MINUTES = 50;

    /** Respostas que significam que o token do aparelho não vale mais (o app foi apagado, outro ambiente...). */
    public const DEAD_TOKEN_REASONS = ['BadDeviceToken', 'Unregistered', 'DeviceTokenNotForTopic', 'ExpiredToken'];

    /** @return array{team_id: string, key_id: string, key: string, bundle_id: string}|null */
    public function credentials(): ?array
    {
        $integration = Integration::active('apns');
        $team = trim((string) ($integration?->credential('team_id') ?: config('mobile.ios.team_id')));
        $keyId = trim((string) ($integration?->credential('key_id') ?: config('mobile.apns.key_id')));
        $bundle = trim((string) ($integration?->credential('bundle_id') ?: config('mobile.ios.bundle_id')));
        $key = self::normalizeKey((string) ($integration?->credential('private_key') ?: $this->configKey()));
        if (! preg_match('/^[A-Z0-9]{10}$/', $team) || ! preg_match('/^[A-Z0-9]{10}$/', $keyId) || $bundle === '' || $key === '') {
            return null;
        }

        return ['team_id' => $team, 'key_id' => $keyId, 'key' => $key, 'bundle_id' => $bundle];
    }

    public function configured(): bool
    {
        return $this->credentials() !== null;
    }

    protected function configKey(): string
    {
        $key = (string) config('mobile.apns.key');
        if ($key === '' && ($path = (string) config('mobile.apns.key_path')) !== '' && is_readable($path)) {
            $key = (string) file_get_contents($path);
        }

        return $key;
    }

    /** Aceita o .p8 colado (com quebras de linha reais ou "\n") ou em base64. */
    public static function normalizeKey(string $key): string
    {
        $key = trim(str_replace('\n', "\n", $key));
        if ($key !== '' && ! str_contains($key, 'BEGIN') && ($decoded = base64_decode($key, true)) !== false && str_contains($decoded, 'BEGIN')) {
            $key = trim($decoded);
        }

        return preg_match('/-----BEGIN (EC )?PRIVATE KEY-----/', $key) ? $key."\n" : '';
    }

    /**
     * Envia um push a um aparelho.
     *
     * @param  array<string, mixed>  $payload  corpo JSON (aps + dados do app)
     * @param  array<string, string>  $headers  apns-collapse-id, apns-priority...
     * @return array{status: int, reason: string|null, id: string|null}
     */
    public function send(string $deviceToken, string $environment, array $payload, array $headers = []): array
    {
        $c = $this->credentials() ?? throw new RuntimeException('Push da Apple não configurado (integração APNs).');
        $host = self::HOSTS[$environment] ?? self::HOSTS['production'];
        $response = Http::withOptions(['version' => 2.0])
            ->connectTimeout(5)->timeout(max(2, (int) config('mobile.apns.timeout', 10)))
            ->withHeaders([
                'authorization' => 'bearer '.$this->jwt($c),
                'apns-topic' => $c['bundle_id'],
                'apns-push-type' => 'alert',
                'apns-priority' => '10',
            ] + $headers)
            ->withBody(json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR), 'application/json')
            ->post("{$host}/3/device/{$deviceToken}");
        // A Apple invalida o JWT na troca da chave: o próximo envio gera outro.
        if ($response->status() === 403 && in_array($response->json('reason'), ['ExpiredProviderToken', 'InvalidProviderToken'], true)) {
            Cache::forget($this->jwtKey($c));
        }

        return ['status' => $response->status(), 'reason' => $response->successful() ? null : (string) ($response->json('reason') ?? 'HTTP '.$response->status()), 'id' => $response->header('apns-id') ?: null];
    }

    /**
     * Teste de Superadmin › Integrações: a chave assina e a Apple aceita o JWT (aparelho inexistente responde BadDeviceToken).
     * Em produção, o ambiente do TestFlight e da App Store: a chave do ODSign é só de produção e restrita ao Bundle ID.
     */
    public function test(): string
    {
        $c = $this->credentials() ?? throw new RuntimeException('Preencha o Team ID, o Key ID, a chave .p8 e o Bundle ID.');
        $result = $this->send(str_repeat('0', 64), 'production', ['aps' => ['alert' => ['title' => 'Teste', 'body' => 'Teste da integração']]]);
        if (in_array($result['reason'], ['InvalidProviderToken', 'ExpiredProviderToken', 'MissingProviderToken'], true)) {
            throw new RuntimeException('A Apple recusou a chave: confira o Team ID, o Key ID e o arquivo .p8 ('.$result['reason'].').');
        }
        if ($result['reason'] === 'TopicDisallowed' || $result['reason'] === 'BadTopic') {
            throw new RuntimeException("A chave não pode enviar para o app {$c['bundle_id']}: confira o Bundle ID ({$result['reason']}).");
        }

        return "Chave aceita pela Apple para o app {$c['bundle_id']}.";
    }

    /** @param  array{team_id: string, key_id: string, key: string, bundle_id: string}  $c */
    public function jwt(array $c): string
    {
        return Cache::remember($this->jwtKey($c), now()->addMinutes(self::JWT_MINUTES), fn () => self::sign($c['key'], $c['key_id'], $c['team_id'], time()));
    }

    protected function jwtKey(array $c): string
    {
        return 'apns.jwt.'.$c['team_id'].'.'.$c['key_id'].'.'.substr(hash('sha256', $c['key']), 0, 12);
    }

    /** JWT ES256 do provedor: cabeçalho {alg, kid} e {iss = Team ID, iat}. */
    public static function sign(string $pem, string $keyId, string $teamId, int $issuedAt): string
    {
        $key = openssl_pkey_get_private($pem) ?: throw new RuntimeException('Chave .p8 inválida.');
        $segments = [self::base64Url(json_encode(['alg' => 'ES256', 'kid' => $keyId])), self::base64Url(json_encode(['iss' => $teamId, 'iat' => $issuedAt]))];
        if (! openssl_sign(implode('.', $segments), $der, $key, OPENSSL_ALGO_SHA256)) {
            throw new RuntimeException('Não foi possível assinar com a chave .p8.');
        }
        $segments[] = self::base64Url(self::derToJose($der, 32));

        return implode('.', $segments);
    }

    /** Assinatura ECDSA em DER (SEQUENCE de dois INTEGER) para o formato do JWS: R || S, cada um com $size bytes. */
    public static function derToJose(string $der, int $size): string
    {
        $offset = 2 + (ord($der[1]) & 0x80 ? ord($der[1]) & 0x7F : 0);
        $parts = [];
        for ($i = 0; $i < 2; $i++) {
            if (ord($der[$offset]) !== 0x02) {
                throw new RuntimeException('Assinatura ECDSA inesperada.');
            }
            $length = ord($der[$offset + 1]);
            $value = ltrim(substr($der, $offset + 2, $length), "\x00");
            $parts[] = str_pad($value, $size, "\x00", STR_PAD_LEFT);
            $offset += 2 + $length;
        }

        return $parts[0].$parts[1];
    }

    public static function base64Url(string $value): string
    {
        return rtrim(strtr(base64_encode($value), '+/', '-_'), '=');
    }
}
