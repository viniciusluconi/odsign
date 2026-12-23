<?php

namespace App\Models;

use App\Models\Concerns\BelongsToAccount;
use App\Models\Concerns\HasNumericKey;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Aplicativo conectado a uma conta (Configurações › API, aba Aplicativos conectados): nasce na troca do código
 * autorizado por um administrador e vale até ser desconectado na conta, pelo próprio aplicativo (/oauth/revoke) ou pela
 * detecção de reuso de um token. Cada autorização é uma conexão: a mesma conta pode conectar o mesmo aplicativo mais de
 * uma vez (por exemplo, dois escritórios no mesmo aplicativo conectado).
 *
 * `external_id`: a conta do aplicativo que pediu a provisão da conta (no Orvya, o escritório), única por aplicativo, para
 * a chamada repetida devolver a mesma conexão (App\Services\OAuth\OAuthProvisioning).
 *
 * Conectar e desconectar entram no log de atividades com ações próprias (oauth_connected e oauth_disconnected, gravadas
 * pelo App\Services\OAuth\OAuthConnections), em vez do LogsActivity: a conexão nasce na troca do código, sem sessão, e o
 * uso (last_used_at) é silencioso.
 */
class OauthConnection extends Model
{
    use BelongsToAccount, HasNumericKey;

    public const REVOKE_REASONS = ['admin', 'client', 'reuse', 'code_reuse', 'user'];

    protected $fillable = ['oauth_client_id', 'account_id', 'user_id', 'external_id', 'scopes', 'last_used_at', 'revoked_at', 'revoked_by', 'revoke_reason'];

    protected $casts = ['scopes' => 'array', 'last_used_at' => 'datetime', 'revoked_at' => 'datetime'];

    public function client(): BelongsTo
    {
        return $this->belongsTo(OauthClient::class, 'oauth_client_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function scopeActive(Builder $q): Builder
    {
        return $q->whereNull('revoked_at');
    }

    public function isActive(): bool
    {
        return $this->revoked_at === null && (bool) $this->client?->active;
    }

    /**
     * Quem autorizou continua podendo agir pela conexão: o mesmo usuário, ainda na mesma conta e ainda administrador
     * (D4: só o administrador autoriza, porque alcança todos os envelopes). Conta ou usuário parados são outra coisa: a
     * conexão continua, e a API responde 403 até reativar.
     */
    public function authorizedBy(?User $user): bool
    {
        return $user !== null && (int) $user->id === (int) $this->user_id
            && (int) $user->account_id === (int) $this->account_id && $user->role === 'admin';
    }

    public function activityLabel(): string
    {
        return (string) ($this->client?->name ?? 'Aplicativo');
    }
}
