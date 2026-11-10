<?php

namespace App\Services;

use App\Jobs\DeliverWebhook;
use App\Models\Envelope;
use App\Models\Recipient;
use App\Models\Webhook;
use App\Support\Tenant;

class WebhookDispatcher
{
    public function envelope(Envelope $e, string $event, ?Recipient $r = null): void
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

        Tenant::withoutScope(function () use ($e, $event, $payload) {
            Webhook::where('active', true)
                ->where(fn ($q) => $q->where('account_id', $e->account_id)->orWhereNull('account_id'))
                ->get()
                ->filter(fn (Webhook $w) => in_array($event, $w->events ?? [], true))
                ->each(function (Webhook $w) use ($event, $payload) {
                    $delivery = $w->deliveries()->create(['event' => $event, 'payload' => $payload]);
                    DeliverWebhook::dispatch($delivery->id);
                });
        });
    }
}
