<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Refresh token de uma conexão OAuth, só em SHA-256. Rotativo: cada renovação gasta este (rotated_at, replaced_by) e
 * emite outro, que vence depois de OAuthServer::REFRESH_DAYS dias sem uso. Um token já gasto que volta depois da janela
 * de tolerância revoga a conexão inteira (RFC 9700 §4.14.2). Sai na limpeza diária um dia depois de vencer, ou 30 dias
 * depois de gasto ou revogado.
 */
class OauthRefreshToken extends Model
{
    use MassPrunable;

    protected $fillable = ['oauth_connection_id', 'token_hash', 'parent_id', 'expires_at', 'rotated_at', 'replaced_by', 'revoked_at'];

    protected $casts = ['expires_at' => 'datetime', 'rotated_at' => 'datetime', 'revoked_at' => 'datetime'];

    public function connection(): BelongsTo
    {
        return $this->belongsTo(OauthConnection::class, 'oauth_connection_id');
    }

    public function prunable(): Builder
    {
        return static::where('expires_at', '<', now()->subDay())
            ->orWhere('rotated_at', '<', now()->subDays(30))
            ->orWhere('revoked_at', '<', now()->subDays(30));
    }
}
