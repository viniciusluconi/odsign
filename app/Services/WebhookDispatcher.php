<?php

namespace App\Services;

use App\Jobs\DeliverWebhook;
use App\Models\Account;
use App\Models\Envelope;
use App\Models\Recipient;
use App\Models\Webhook;
use App\Support\Tenant;
use Illuminate\Support\Facades\Log;

class WebhookDispatcher
{
    /**
     * Cria uma entrega (e enfileira DeliverWebhook) para cada webhook ativo da conta do envelope inscrito no evento,
     * só com a funcionalidade `webhooks` valendo para a conta. Falha aqui (banco ou fila fora do ar) nunca interrompe
     * quem disparou (envio, abertura, assinatura, recusa, anulação, conclusão): fica no log, sem o corpo do evento.
     */
    public function envelope(Envelope $e, string $event, ?Recipient $r = null): void
    {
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
}
