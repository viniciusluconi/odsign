<?php

namespace App\Models;

use App\Models\Concerns\LogsActivity;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Str;

/**
 * Token da API: pessoal (Configurações › API, para a API REST v1) ou do aparelho (app do celular, só para as rotas do
 * app; criado no login do app e apagado ao sair). Criar e revogar entram no log de atividades (o uso não, é silencioso).
 */
class ApiToken extends Model
{
    use LogsActivity, MassPrunable;

    public const KINDS = ['personal', 'device'];

    /** Token do aparelho sem uso por este tempo sai na limpeza diária (o celular esquecido perde o acesso). */
    public const DEVICE_IDLE_DAYS = 180;

    protected $fillable = ['user_id', 'name', 'kind', 'token_hash', 'last_used_at'];

    protected $casts = ['last_used_at' => 'datetime'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function device(): HasOne
    {
        return $this->hasOne(UserDevice::class);
    }

    /** Só os tokens de aparelho parados há DEVICE_IDLE_DAYS (os pessoais ficam até a pessoa revogar). */
    public function prunable(): Builder
    {
        return static::where('kind', 'device')->where(fn ($q) => $q->where('last_used_at', '<', now()->subDays(self::DEVICE_IDLE_DAYS))
            ->orWhere(fn ($w) => $w->whereNull('last_used_at')->where('created_at', '<', now()->subDays(self::DEVICE_IDLE_DAYS))));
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

        return [static::create(['user_id' => $user->id, 'name' => $name, 'kind' => in_array($kind, self::KINDS, true) ? $kind : 'personal', 'token_hash' => hash('sha256', $plain)]), $plain];
    }
}
