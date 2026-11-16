<?php

namespace App\Services\OAuth;

use App\Models\ActivityLog;
use App\Models\ApiToken;
use App\Models\OauthConnection;
use App\Models\OauthRefreshToken;
use App\Models\User;
use App\Services\Notifications\AccountAlerts;
use App\Services\WebhookDispatcher;
use Illuminate\Support\Facades\Auth;

/**
 * Ciclo de vida dos aplicativos conectados: conectar (troca do código) e desconectar (na conta, pelo próprio
 * aplicativo ou pela detecção de reuso), com o registro no log de atividades, o aviso aos administradores da conta
 * (sino) e, quando a desconexão não parte do aplicativo, o evento connection.revoked para ele.
 */
class OAuthConnections
{
    /** Textos do motivo, como aparecem no log de atividades. */
    public const REASONS = [
        'admin' => 'desconectado na conta',
        'client' => 'desconectado pelo aplicativo',
        'reuse' => 'refresh token repetido',
        'code_reuse' => 'código de autorização repetido',
        'user' => 'quem autorizou deixou de ser administrador',
    ];

    /** Conexão nova (o /oauth/token roda sem sessão: o autor do registro é quem autorizou). */
    public function connected(OauthConnection $connection): void
    {
        $user = $connection->user;
        $previous = Auth::user();
        if ($user) {
            Auth::setUser($user);
        }
        try {
            // Na tela do log: "<pessoa> conectou o aplicativo <nome>".
            ActivityLog::record('oauth_connected', $connection, ['scopes' => $connection->scopes], $connection->activityLabel());
        } finally {
            if ($previous) {
                Auth::setUser($previous);
            }
        }
        app(AccountAlerts::class)->appConnected($connection);
    }

    /**
     * Desconecta: a conexão fica revogada (com quem e por quê), os access tokens saem na hora e os refresh tokens deixam
     * de valer. Devolve false se ela já estava desconectada.
     */
    public function revoke(OauthConnection $connection, string $reason, ?User $by = null): bool
    {
        $now = now();
        $done = OauthConnection::withoutGlobalScopes()->whereKey($connection->id)->whereNull('revoked_at')
            ->update(['revoked_at' => $now, 'revoked_by' => $by?->id, 'revoke_reason' => $reason, 'updated_at' => $now]);
        if (! $done) {
            return false;
        }
        ApiToken::where('oauth_connection_id', $connection->id)->delete();
        OauthRefreshToken::where('oauth_connection_id', $connection->id)->whereNull('revoked_at')->update(['revoked_at' => $now]);
        $connection->refresh();
        $label = $connection->activityLabel();
        ActivityLog::record('oauth_disconnected', $connection, ['reason' => $reason], $by ? $label : $label.' ('.(self::REASONS[$reason] ?? $reason).')', system: $by === null);
        // O aplicativo que desconectou já sabe; nos outros casos ele é avisado para apagar as credenciais.
        if ($reason !== 'client') {
            app(WebhookDispatcher::class)->connectionRevoked($connection, $reason);
        }
        app(AccountAlerts::class)->appDisconnected($connection, $by, $reason);

        return true;
    }
}
