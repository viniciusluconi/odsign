<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Login do app do celular (App\Services\Auth\AppLogins): o estado e o desafio PKCE que o app mandou, e, depois que a
 * pessoa é conferida no endereço do login, o código de uso único que o app troca pelo token do aparelho. Só os hashes.
 */
class AppLogin extends Model
{
    use MassPrunable;

    protected $fillable = ['state_hash', 'challenge', 'device_name', 'user_id', 'method', 'code_hash', 'code_expires_at', 'consumed_at', 'ip', 'user_agent', 'expires_at'];

    protected $hidden = ['state_hash', 'challenge', 'code_hash'];

    protected $casts = ['code_expires_at' => 'datetime', 'consumed_at' => 'datetime', 'expires_at' => 'datetime'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** Vencidos ou usados há mais de um dia (o pedido vale minutos e o código, segundos). */
    public function prunable(): Builder
    {
        return static::where('created_at', '<', now()->subDay());
    }
}
