<?php

namespace App\Jobs;

use App\Models\WebhookDelivery;
use App\Support\OutboundUrl;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

/**
 * Entrega um webhook assinado com HMAC-SHA256 do corpo enviado (cabeçalho X-Signature) e o evento em X-Event.
 * Até 3 tentativas com backoff; entrega já feita, webhook excluído ou desligado não são (re)enviados.
 * Só envia para endereços públicos (OutboundUrl), sem seguir redirecionamentos.
 */
class DeliverWebhook implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public array $backoff = [10, 60, 300];

    public function __construct(public int $deliveryId) {}

    public function handle(): void
    {
        $delivery = WebhookDelivery::with('webhook')->find($this->deliveryId);
        $webhook = $delivery?->webhook;
        // Reentrega da fila depois do sucesso, webhook excluído ou desligado após o evento: nada a enviar.
        // O teste manual (test.ping) vale também para webhook desligado.
        if (! $delivery || ! $webhook || $delivery->delivered_at || $webhook->trashed()
            || (! $webhook->active && $delivery->event !== 'test.ping')) {
            return;
        }
        $body = json_encode($delivery->payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $signature = hash_hmac('sha256', $body, (string) $webhook->secret);
        $delivery->increment('attempts');

        try {
            $ips = OutboundUrl::check($webhook->url);
        } catch (\InvalidArgumentException $e) {
            // Endereço interno/reservado (ex.: DNS trocado depois do cadastro): bloqueado, sem novas tentativas.
            $delivery->update(['status_code' => null, 'response' => null, 'error' => $e->getMessage()]);

            return;
        } catch (\RuntimeException $e) {
            $delivery->update(['status_code' => null, 'response' => null, 'error' => $e->getMessage()]);
            $this->retry();

            return;
        }

        $timeout = min(60, max(1, (int) config('services.webhooks.timeout', 10)));
        try {
            $res = Http::timeout($timeout)
                ->withoutRedirecting()
                ->withOptions(OutboundUrl::pinOptions($webhook->url, $ips))
                ->withHeaders(['X-Signature' => $signature, 'X-Event' => $delivery->event])
                ->withBody($body, 'application/json')
                ->post($webhook->url);
            $ok = $res->successful();
            $delivery->update([
                'status_code' => $res->status(),
                'response' => mb_strcut($res->body(), 0, 2000),
                'error' => $ok ? null : 'HTTP '.$res->status(),
                'delivered_at' => $ok ? now() : null,
            ]);
            if (! $ok) {
                $this->retry();
            }
        } catch (\Throwable $e) {
            $error = $e instanceof ConnectionException
                ? "Sem resposta do servidor (tempo limite de {$timeout} s ou falha de conexão)."
                : mb_strcut($e->getMessage(), 0, 2000);
            $delivery->update(['status_code' => null, 'response' => null, 'error' => $error]);
            $this->retry();
        }
    }

    /** Nova tentativa com backoff, só enquanto houver tentativas (a última falha fica registrada, sem ir para failed_jobs). */
    protected function retry(): void
    {
        if ($this->attempts() < $this->tries) {
            $this->release($this->backoff[$this->attempts() - 1] ?? 300);
        }
    }
}
