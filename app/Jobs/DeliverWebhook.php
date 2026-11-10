<?php

namespace App\Jobs;

use App\Models\WebhookDelivery;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Http;

/** Entrega um webhook assinado com HMAC-SHA256 (cabeçalho X-Signature). Tenta 3 vezes. */
class DeliverWebhook implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public array $backoff = [10, 60, 300];

    public function __construct(public int $deliveryId) {}

    public function handle(): void
    {
        $delivery = WebhookDelivery::with('webhook')->find($this->deliveryId);
        if (! $delivery || ! $delivery->webhook) {
            return;
        }
        $body = json_encode($delivery->payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $signature = hash_hmac('sha256', $body, (string) $delivery->webhook->secret);
        $delivery->increment('attempts');

        try {
            $res = Http::timeout(10)
                ->withHeaders(['X-Signature' => $signature, 'X-Event' => $delivery->event, 'Content-Type' => 'application/json'])
                ->withBody($body, 'application/json')
                ->post($delivery->webhook->url);
            $delivery->update([
                'status_code' => $res->status(),
                'response' => substr($res->body(), 0, 2000),
                'error' => $res->successful() ? null : 'HTTP '.$res->status(),
                'delivered_at' => $res->successful() ? now() : null,
            ]);
            if (! $res->successful()) {
                $this->release($this->backoff[$this->attempts() - 1] ?? 300);
            }
        } catch (\Throwable $e) {
            $delivery->update(['error' => substr($e->getMessage(), 0, 2000)]);
            if ($this->attempts() < $this->tries) {
                $this->release($this->backoff[$this->attempts() - 1] ?? 300);
            }
        }
    }
}
