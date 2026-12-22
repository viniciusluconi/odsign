<?php

namespace App\Services;

use App\Jobs\DeliverWebhook;
use App\Models\Account;
use App\Models\Envelope;
use App\Models\OauthConnection;
use App\Models\Recipient;
use App\Models\Webhook;
use App\Models\WebhookDelivery;
use App\Services\Billing\AccountUsage;
use App\Support\Tenant;
use Illuminate\Support\Facades\Log;

/**
 * Eventos para fora: os webhooks da conta (Configurações › API, aba Webhooks, só com a funcionalidade `webhooks`) e os
 * eventos do aplicativo, entregues a cada aplicativo conectado à conta que tem URL de eventos (docs/integracoes/oauth.md),
 * em qualquer plano: fazem parte da conexão. Os dois saem pelo DeliverWebhook, com as mesmas tentativas e o mesmo
 * bloqueio de rede privada; o do aplicativo leva também `connection` e é assinado com o segredo dos eventos dele.
 */
class WebhookDispatcher
{
    /**
     * Cria uma entrega (e enfileira DeliverWebhook) para cada webhook ativo da conta do envelope inscrito no evento,
     * só com a funcionalidade `webhooks` valendo para a conta, e para cada aplicativo conectado. Falha aqui (banco ou
     * fila fora do ar) nunca interrompe quem disparou (envio, abertura, assinatura, recusa, anulação, conclusão): fica
     * no log, sem o corpo do evento.
     */
    public function envelope(Envelope $e, string $event, ?Recipient $r = null): void
    {
        if ($e->test_link) {
            return; // link de teste (SigningTestLinks): nenhum evento
        }
        try {
            $this->dispatch($e, $event, $r);
        } catch (\Throwable $ex) {
            Log::warning('Webhooks do evento não puderam ser enfileirados.', ['envelope' => $e->id, 'event' => $event, 'error' => $ex::class]);
        }
    }

    protected function dispatch(Envelope $e, string $event, ?Recipient $r): void
    {
        $payload = [
            'event' => $event,
            'sent_at' => now()->toIso8601String(),
            'envelope' => [
                'id' => $e->id,
                'subject' => $e->subject,
                'status' => $e->status,
                'sent_at' => $e->sent_at?->toIso8601String(),
                'completed_at' => $e->completed_at?->toIso8601String(),
                'final_sha256' => $e->final_sha256,
            ],
            'recipient' => $r ? ['id' => $r->id, 'name' => $r->name, 'email' => $r->email, 'status' => $r->status, 'routing_order' => $r->routing_order] : null,
        ];

        // Sem escopo de tenant (roda também no link público e em jobs): o filtro pela conta do envelope é explícito,
        // e webhook sem conta não recebe evento de ninguém.
        Tenant::withoutScope(function () use ($e, $event, $payload) {
            if (! $e->account_id) {
                return;
            }
            // Eventos do aplicativo: em qualquer plano (a conexão já é a autorização da conta).
            $this->toApps((int) $e->account_id, $event, $payload);
            // A funcionalidade é da conta (conta > plano > global): plano sem webhooks não entrega, nem os já cadastrados
            // (sem ela a conta nem vê a aba para desligá-los).
            if (! app(FeatureManager::class)->enabledForAccount('webhooks', Account::find($e->account_id))) {
                return;
            }
            Webhook::where('active', true)
                ->where('account_id', $e->account_id)
                ->get()
                ->filter(fn (Webhook $w) => in_array($event, $w->events ?? [], true))
                ->each(function (Webhook $w) use ($e, $event, $payload) {
                    // Um webhook com problema não impede os outros da conta.
                    try {
                        $delivery = $w->deliveries()->create(['event' => $event, 'payload' => $payload]);
                        DeliverWebhook::dispatch($delivery->id);
                    } catch (\Throwable $ex) {
                        Log::warning('Entrega de webhook não enfileirada.', ['webhook' => $w->id, 'envelope' => $e->id, 'event' => $event, 'error' => $ex::class]);
                    }
                });
        });
    }

    /**
     * account.plan_changed: plano, limites ou situação da conta mudaram. Só a situação nova vai no corpo; o aplicativo
     * relê o GET /api/v1/account.
     */
    public function accountChanged(Account $account): void
    {
        try {
            Tenant::withoutScope(fn () => $this->toApps((int) $account->id, 'account.plan_changed', [
                'event' => 'account.plan_changed',
                'sent_at' => now()->toIso8601String(),
                'account' => ['id' => $account->id, 'plan' => $account->plan()->value('name'), 'status' => app(AccountUsage::class)->status($account)['status']],
            ]));
        } catch (\Throwable $ex) {
            Log::warning('Evento de plano para aplicativos não enfileirado.', ['account' => $account->id, 'error' => $ex::class]);
        }
    }

    /** connection.revoked: a conexão foi desfeita no ODSign (o aplicativo apaga as credenciais e pede para reconectar). */
    public function connectionRevoked(OauthConnection $connection, string $reason): void
    {
        try {
            $client = $connection->client()->first();
            if ($client?->active && $client->events_url) {
                $this->deliver($connection, ['event' => 'connection.revoked', 'sent_at' => now()->toIso8601String(), 'reason' => $reason]);
            }
        } catch (\Throwable $ex) {
            Log::warning('Aviso de desconexão para o aplicativo não enfileirado.', ['connection' => $connection->id, 'error' => $ex::class]);
        }
    }

    /** Uma entrega para cada aplicativo conectado à conta, ativo e com URL de eventos. */
    protected function toApps(int $accountId, string $event, array $payload): void
    {
        OauthConnection::withoutGlobalScopes()->where('account_id', $accountId)->whereNull('revoked_at')
            ->whereHas('client', fn ($q) => $q->where('active', true)->whereNotNull('events_url'))
            ->get()
            ->each(function (OauthConnection $c) use ($event, $payload) {
                try {
                    $this->deliver($c, $payload);
                } catch (\Throwable $ex) {
                    Log::warning('Evento do aplicativo não enfileirado.', ['connection' => $c->id, 'event' => $event, 'error' => $ex::class]);
                }
            });
    }

    protected function deliver(OauthConnection $c, array $payload): void
    {
        $delivery = WebhookDelivery::create([
            'oauth_connection_id' => $c->id,
            'event' => $payload['event'],
            'payload' => $payload + ['connection' => ['id' => $c->id, 'account_id' => $c->account_id]],
        ]);
        DeliverWebhook::dispatch($delivery->id);
    }
}
