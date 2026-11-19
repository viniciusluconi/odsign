<?php

namespace App\Services\Ai;

use App\Models\Integration;
use Firebase\JWT\JWK;
use Firebase\JWT\JWT;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use RuntimeException;

final class ChatGptGrant
{
    private const ISSUER = 'https://auth.openai.com';

    public const RESOURCE = 'https://api.openai.com/v1';

    private const PERMISSIONS = ['resource.invoke', 'chatgpt.tokens.use.direct'];

    public const SCOPES = 'openid profile email offline_access resource.invoke chatgpt.tokens.use.direct';

    public function __construct(private int $userId) {}

    public static function callback(): string
    {
        return rtrim(config('app.url'), '/').route('superadmin.integrations.openai.callback', [], false);
    }

    public static function metadata(): array
    {
        return Cache::remember('openai:discovery', 3600, function () {
            $d = Http::withoutRedirecting()->timeout(10)->get(self::ISSUER.'/.well-known/openid-configuration')->json();
            if (($d['issuer'] ?? null) !== self::ISSUER) {
                throw new RuntimeException('Não foi possível verificar o emissor da OpenAI.');
            }
            foreach (['authorization_endpoint', 'token_endpoint', 'jwks_uri'] as $key) {
                if (! str_starts_with($d[$key] ?? '', self::ISSUER.'/')) {
                    throw new RuntimeException('Metadados inválidos da OpenAI.');
                }
            }

            return $d;
        });
    }

    private function record(): Integration
    {
        // O registro global de versões antigas não identifica quem autorizou.
        return Integration::firstOrNew(['type' => 'openai_grant_'.$this->userId]);
    }

    public function selected(): bool
    {
        return $this->record()->exists;
    }

    public function connected(string $client): bool
    {
        $g = $this->record()->credentials ?? [];

        return ($g['client_id'] ?? null) === $client && (filled($g['refresh_token'] ?? null) || ($g['expires_at'] ?? 0) > time() + 30);
    }

    private function exchange(string $client, array $form): array
    {
        $res = Http::asForm()->withoutRedirecting()->timeout(10)->post(self::metadata()['token_endpoint'], $form + ['client_id' => $client, 'resource' => self::RESOURCE]);
        $tokens = $res->json();
        if (! $res->successful()) {
            $error = $tokens['error'] ?? null;
            $error = is_array($error) ? ($error['code'] ?? null) : $error;
            if ($form['grant_type'] === 'refresh_token' && in_array($error, ['invalid_grant', 'invalid_refresh_token', 'token_expired', 'refresh_token_expired', 'refresh_token_invalidated', 'refresh_token_reused'], true)) {
                $this->expire($client);
            }
            throw new RuntimeException('A OpenAI recusou a autorização. Confira o cliente e reconecte a conta se a permissão expirou.');
        }
        if (! filled($tokens['access_token'] ?? null) || strtolower($tokens['token_type'] ?? '') !== 'bearer' || (int) ($tokens['expires_in'] ?? 0) <= 0) {
            throw new RuntimeException('Resposta de autorização incompleta.');
        }

        return $tokens;
    }

    private function expire(string $client): void
    {
        // Mantém a escolha de cobrança até desconexão explícita do titular.
        $this->record()->forceFill(['credentials' => ['client_id' => $client]])->saveQuietly();
    }

    public function authorize(string $client, string $code, string $verifier, string $nonce): void
    {
        $tokens = $this->exchange($client, ['grant_type' => 'authorization_code', 'code' => $code, 'code_verifier' => $verifier, 'redirect_uri' => self::callback()]);
        $keys = Http::withoutRedirecting()->timeout(10)->get(self::metadata()['jwks_uri'])->json();
        $claims = JWT::decode($tokens['id_token'] ?? '', JWK::parseKeySet($keys, 'RS256'));
        if (($claims->iss ?? null) !== self::ISSUER || ! in_array($client, (array) ($claims->aud ?? []), true)
            || ((isset($claims->azp) || count((array) $claims->aud) > 1) && ($claims->azp ?? null) !== $client)
            || ! is_string($claims->sub ?? null) || trim($claims->sub) === '' || empty($claims->iat) || ($claims->exp ?? 0) <= time()
            || ! hash_equals($nonce, (string) ($claims->nonce ?? ''))) {
            throw new RuntimeException('Não foi possível validar a identidade autorizada.');
        }
        Cache::lock('openai:grant:'.$this->userId, 60)->block(15, fn () => $this->save($tokens, $client, $claims->sub));
    }

    private function save(array $tokens, string $client, string $subject, string $priorScope = ''): void
    {
        $scope = $tokens['scope'] ?? $priorScope;
        if (array_diff(self::PERMISSIONS, explode(' ', $scope)) || ! filled($tokens['refresh_token'] ?? null)) {
            if ($priorScope !== '') {
                $this->expire($client);
            }
            throw new RuntimeException('O plano não concedeu as permissões para inferência e renovação.');
        }
        $this->record()->forceFill(['credentials' => ['access_token' => $tokens['access_token'], 'refresh_token' => $tokens['refresh_token'], 'expires_at' => time() + (int) $tokens['expires_in'], 'client_id' => $client, 'sub' => $subject, 'scope' => $scope]])->saveQuietly();
    }

    public function token(string $client): string
    {
        return Cache::lock('openai:grant:'.$this->userId, 60)->block(15, function () use ($client) {
            $g = $this->record()->credentials ?? [];
            if (($g['client_id'] ?? null) !== $client || empty($g['access_token'])) {
                throw new RuntimeException('Reconecte sua assinatura em Integrações › OpenAI.');
            }
            if ($g['expires_at'] > time() + 60) {
                return $g['access_token'];
            }
            $tokens = $this->exchange($client, ['grant_type' => 'refresh_token', 'refresh_token' => $g['refresh_token']]);
            $this->save($tokens, $client, $g['sub'], $g['scope']);

            return $tokens['access_token'];
        });
    }

    public function disconnect(): bool
    {
        return Cache::lock('openai:grant:'.$this->userId, 60)->block(15, function () {
            $record = $this->record();
            $g = $record->credentials ?? [];
            $revoked = true;
            if (filled($g['refresh_token'] ?? null)) {
                try {
                    $url = self::metadata()['revocation_endpoint'] ?? '';
                    $revoked = str_starts_with($url, self::ISSUER.'/') && Http::asForm()->withoutRedirecting()->timeout(10)->post($url, ['client_id' => $g['client_id'], 'token' => $g['refresh_token'], 'token_type_hint' => 'refresh_token'])->ok();
                } catch (\Throwable) {
                    $revoked = false;
                }
            }
            $record->delete();

            return $revoked;
        });
    }
}
