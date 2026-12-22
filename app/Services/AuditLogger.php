<?php

namespace App\Services;

use App\Models\AuditEvent;
use App\Models\Envelope;
use App\Models\Recipient;

class AuditLogger
{
    /** @param  bool  $system  aviso que saiu pela fila: quem fez foi o sistema, não a pessoa que o recebe */
    public function log(Envelope $envelope, string $action, string $description, ?Recipient $recipient = null, array $meta = [], ?string $sha256 = null, bool $system = false): AuditEvent
    {
        $request = request();
        $user = $system ? null : auth()->user();
        $who = $user ?? ($system ? null : $recipient);
        $console = $system || (app()->runningInConsole() && ! app()->runningUnitTests());

        return AuditEvent::create([
            'envelope_id' => $envelope->id,
            'recipient_id' => $recipient?->id,
            'user_id' => $user?->id,
            'action' => $action,
            'description' => $description,
            'actor_name' => $who?->name ?? 'Sistema',
            'actor_email' => $who?->email,
            'source' => $console ? 'sistema' : ($request?->is('api/*') ? 'api' : 'web'),
            'ip' => $console ? null : $request?->ip(),
            'user_agent' => $console ? null : substr((string) $request?->userAgent(), 0, 1000),
            'document_sha256' => $sha256,
            'envelope_status' => $envelope->status,
            'meta' => $meta ?: null,
            'created_at' => now(),
        ]);
    }
}
