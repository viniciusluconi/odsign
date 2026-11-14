<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Aparelho conectado ao app do celular: um por token do aparelho (api_tokens.kind = device), com o token do push da
 * Apple quando a pessoa permite as notificações. Sair do app ou desconectar o aparelho apaga o token e este registro.
 */
class UserDevice extends Model
{
    public const ENVIRONMENTS = ['production', 'sandbox'];

    protected $fillable = ['user_id', 'api_token_id', 'platform', 'name', 'model', 'os_version', 'app_version', 'push_token', 'push_environment', 'push_enabled', 'push_failed_at', 'last_seen_at'];

    protected $hidden = ['push_token'];

    protected $casts = ['push_enabled' => 'boolean', 'push_failed_at' => 'datetime', 'last_seen_at' => 'datetime'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function token(): BelongsTo
    {
        return $this->belongsTo(ApiToken::class, 'api_token_id');
    }

    public function canReceivePush(): bool
    {
        return $this->push_enabled && is_string($this->push_token) && $this->push_token !== '';
    }
}
