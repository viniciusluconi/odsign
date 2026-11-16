<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Pedido de autorização em andamento (a tela de consentimento aberta, válida por OAuthServer::REQUEST_MINUTES) e, depois
 * do Permitir, o código de uso único (OAuthServer::CODE_SECONDS), guardado só em SHA-256 e consumido de forma atômica na
 * troca. Sai na limpeza diária depois de um dia.
 */
class OauthAuthorization extends Model
{
    use MassPrunable;

    protected $fillable = ['oauth_client_id', 'user_id', 'account_id', 'redirect_uri', 'scopes', 'state', 'code_challenge', 'ip', 'user_agent', 'expires_at', 'code_hash', 'code_expires_at', 'consumed_at', 'oauth_connection_id'];

    protected $casts = ['scopes' => 'array', 'expires_at' => 'datetime', 'code_expires_at' => 'datetime', 'consumed_at' => 'datetime'];

    public function client(): BelongsTo
    {
        return $this->belongsTo(OauthClient::class, 'oauth_client_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function connection(): BelongsTo
    {
        return $this->belongsTo(OauthConnection::class, 'oauth_connection_id');
    }

    /** Ainda na tela de consentimento: sem código e dentro do prazo. */
    public function pending(): bool
    {
        return $this->code_hash === null && $this->expires_at->isFuture();
    }

    public function prunable(): Builder
    {
        return static::where('created_at', '<', now()->subDay());
    }
}
