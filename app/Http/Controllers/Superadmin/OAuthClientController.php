<?php

namespace App\Http\Controllers\Superadmin;

use App\Http\Controllers\Controller;
use App\Models\OauthClient;
use App\Models\WebhookDelivery;
use Illuminate\Http\RedirectResponse;

/**
 * Aplicativos OAuth em Superadmin › Integrações (permissão de Integrações): a lista, com as conexões ativas e a
 * situação dos eventos do aplicativo, e o liga e desliga. O cadastro e a troca do segredo são pelo
 * `php artisan oauth:client`, que mostra o segredo uma única vez.
 */
class OAuthClientController extends Controller
{
    /** @return list<array<string, mixed>> */
    public static function overview(): array
    {
        return OauthClient::withCount(['connections as active_connections' => fn ($q) => $q->withoutGlobalScopes()->whereNull('revoked_at')])
            ->orderBy('name')->get()->map(function (OauthClient $c) {
                $deliveries = WebhookDelivery::whereIn('oauth_connection_id', $c->connections()->withoutGlobalScopes()->select('id'));
                $last = (clone $deliveries)->latest('id')->first();

                return [
                    'id' => $c->id,
                    'name' => $c->name,
                    'client_id' => $c->client_id,
                    'active' => $c->active,
                    'redirect_uris' => $c->redirect_uris,
                    'events_url' => $c->events_url,
                    'scopes' => $c->scopes,
                    'active_connections' => $c->active_connections,
                    'last_event' => $last ? ['event' => $last->event, 'at' => $last->created_at?->toIso8601String(), 'ok' => $last->delivered_at !== null, 'error' => $last->error] : null,
                    // Entregas que esgotaram as tentativas sem 2xx nas últimas 24 h.
                    'failures_24h' => (clone $deliveries)->whereNull('delivered_at')->where('attempts', '>=', 3)->where('created_at', '>=', now()->subDay())->count(),
                ];
            })->all();
    }

    public function toggle(OauthClient $oauthClient): RedirectResponse
    {
        $oauthClient->update(['active' => ! $oauthClient->active]);

        return back()->with('success', $oauthClient->active
            ? "Aplicativo {$oauthClient->name} ativado."
            : "Aplicativo {$oauthClient->name} desativado: ele não abre a autorização e os tokens dele deixam de valer.");
    }
}
