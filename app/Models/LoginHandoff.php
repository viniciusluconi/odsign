<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Repasse do login do secure. para o app: código de uso único (só o hash), válido por um minuto e preso ao estado que
 * o app guardou na própria sessão (App\Services\Auth\LoginHandoffs).
 */
class LoginHandoff extends Model
{
    use MassPrunable;

    protected $fillable = ['code_hash', 'state_hash', 'user_id', 'method', 'remember', 'intended', 'flash', 'ip', 'user_agent', 'expires_at', 'consumed_at'];

    protected $hidden = ['code_hash', 'state_hash'];

    protected $casts = ['remember' => 'boolean', 'flash' => 'array', 'expires_at' => 'datetime', 'consumed_at' => 'datetime'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** Vencidos ou usados há mais de um dia (o código só vale um minuto). */
    public function prunable(): Builder
    {
        return static::where('created_at', '<', now()->subDay());
    }
}
