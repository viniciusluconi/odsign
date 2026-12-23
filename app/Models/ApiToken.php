<?php

namespace App\Models;

use App\Models\Concerns\HasNumericKey;
use App\Models\Concerns\LogsActivity;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Str;

/**
 * Token da API: pessoal (Configurações › API, para a API REST v1), do aparelho (app do celular, só para as rotas do app;
 * criado no login do app e apagado ao sair) ou OAuth (access token de um aplicativo conectado, App\Services\OAuth: vale
 * 1 h, preso à conexão e aos escopos). Criar e revogar o pessoal e o do aparelho entram no log de atividades (o uso não,
 * é silencioso); o OAuth é renovado a cada hora e fica de fora (o log registra conectar e desconectar o aplicativo).
 */
class ApiToken extends Model
{
    use HasNumericKey, LogsActivity, MassPrunable;

    public const KINDS = ['personal', 'device', 'oauth'];

    /** Token do aparelho sem uso por este tempo sai na limpeza diária (o celular esquecido perde o acesso). */
    public const DEVICE_IDLE_DAYS = 180;

    protected $fillable = ['user_id', 'name', 'kind', 'oauth_connection_id', 'scopes', 'token_hash', 'last_used_at', 'expires_at', 'firebase_uid'];

    protected $casts = ['last_used_at' => 'datetime', 'expires_at' => 'datetime', 'scopes' => 'array'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function device(): HasOne
    {
        return $this->hasOne(UserDevice::class);
    }

    public function connection(): BelongsTo
    {
        return $this->belongsTo(OauthConnection::class, 'oauth_connection_id');
    }

    /**
     * Os tokens de aparelho parados há DEVICE_IDLE_DAYS e os OAuth vencidos há mais de um dia (os pessoais ficam até a
     * pessoa revogar).
     */
    public function prunable(): Builder
    {
        return static::where(fn ($device) => $device->where('kind', 'device')->where(fn ($q) => $q->where('last_used_at', '<', now()->subDays(self::DEVICE_IDLE_DAYS))
            ->orWhere(fn ($w) => $w->whereNull('last_used_at')->where('created_at', '<', now()->subDays(self::DEVICE_IDLE_DAYS)))))
            ->orWhere(fn ($oauth) => $oauth->where('kind', 'oauth')->where('expires_at', '<', now()->subDay()));
    }

    public function scopePersonal(Builder $q): Builder
    {
        return $q->where('kind', 'personal');
    }

    public function isDevice(): bool
    {
        return $this->kind === 'device';
    }

    /** @return array{0: self, 1: string} token salvo e valor em texto (exibido uma única vez) */
    public static function issue(User $user, string $name, string $kind = 'personal'): array
    {
        $plain = 'ods_'.Str::random(48);
        $kind = in_array($kind, ['personal', 'device'], true) ? $kind : 'personal';

        return [static::create(['user_id' => $user->id, 'name' => $name, 'kind' => $kind, 'token_hash' => hash('sha256', $plain)]), $plain];
    }

    /**
     * Access token de um aplicativo conectado (OAuth): age em nome de quem autorizou, só com os escopos da conexão, e
     * vence em $seconds. Gravado sem eventos, para não entrar no log de atividades a cada renovação.
     *
     * @return array{0: self, 1: string}
     */
    public static function issueOauth(OauthConnection $connection, string $name, int $seconds): array
    {
        $plain = 'odat_'.Str::random(48);
        $token = new static(['user_id' => $connection->user_id, 'name' => mb_substr($name, 0, 255), 'kind' => 'oauth', 'oauth_connection_id' => $connection->id,
            'scopes' => $connection->scopes, 'token_hash' => hash('sha256', $plain), 'expires_at' => now()->addSeconds($seconds)]);
        $token->saveQuietly();

        return [$token, $plain];
    }

    public function isOauth(): bool
    {
        return $this->kind === 'oauth';
    }

    /**
     * De quem é o limite de requisições de um token: da conexão do aplicativo, do aparelho ou da pessoa (somados os tokens
     * pessoais dela). null para token que não existe: aí vale o endereço de rede, e trocar de palpite não renova o limite.
     */
    public static function limitKey(?string $plain): ?string
    {
        $token = $plain ? static::where('token_hash', hash('sha256', $plain))->first(['id', 'user_id', 'kind', 'oauth_connection_id']) : null;

        return match ($token?->kind) {
            null => null,
            'oauth' => 'oauth:'.$token->oauth_connection_id,
            'device' => 'aparelho:'.$token->id,
            default => 'usuario:'.$token->user_id,
        };
    }
}
