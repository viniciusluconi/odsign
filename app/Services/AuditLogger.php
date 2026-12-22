<?php

namespace App\Services;

use App\Models\AuditEvent;
use App\Models\Envelope;
use App\Models\Recipient;

class AuditLogger
{
    public function log(Envelope $envelope, string $action, string $description, ?Recipient $recipient = null, array $meta = [], ?string $sha256 = null): AuditEvent
    {
        $request = request();
        $user = auth()->user();
        $fromPublic = $recipient && ! $user;
        $console = app()->runningInConsole() && ! app()->runningUnitTests();

        return AuditEvent::create([
            'envelope_id' => $envelope->id,
            'recipient_id' => $recipient?->id,
            'user_id' => $fromPublic ? null : $user?->id,
            'action' => $action,
            'description' => $description,
            'actor_name' => $fromPublic || ! $user ? ($recipient?->name ?? 'Sistema') : $user->name,
            'actor_email' => $fromPublic || ! $user ? $recipient?->email : $user->email,
            'source' => $console ? 'sistema' : ($request?->is('api/*') ? 'api' : 'web'),
            'ip' => $console ? null : $request?->ip(),
            'user_agent' => $console ? null : substr((string) $request?->userAgent(), 0, 1000),
            'document_sha256' => $sha256,
            'envelope_status' => $envelope->status,
            'meta' => $meta ?: null,
            'created_at' => now(),
        ]);
    }

    /** O que o sistema fez sozinho, como o aviso que saiu pela fila: quem o recebe não aparece como autor. */
    public function system(Envelope $envelope, string $action, string $description, ?Recipient $recipient = null, array $meta = [], ?string $sha256 = null): AuditEvent
    {
        return AuditEvent::create([
            'envelope_id' => $envelope->id,
            'recipient_id' => $recipient?->id,
            'action' => $action,
            'description' => $description,
            'actor_name' => 'Sistema',
            'source' => 'sistema',
            'document_sha256' => $sha256,
            'envelope_status' => $envelope->status,
            'meta' => $meta ?: null,
            'created_at' => now(),
        ]);
    }
}
