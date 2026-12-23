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
        // Pelo link de assinatura, quem age é o dono do link. A sessão aberta no mesmo navegador pode ser de outra pessoa, até de
        // outra conta: o nome e o e-mail dela não são deste envelope.
        $user = $request?->routeIs('signing.*') ? null : auth()->user();
        $console = app()->runningInConsole() && ! app()->runningUnitTests();
        // Na assinatura pelo WhatsApp e no atendimento, quem chama é outro servidor: o IP e o navegador não são os da pessoa.
        $support = (bool) $request?->routeIs('support.atende.*');
        $origin = $console || $support || $request?->routeIs('webhooks.whatsapp') ? null : $request;

        return AuditEvent::create([
            'envelope_id' => $envelope->id,
            'recipient_id' => $recipient?->id,
            'user_id' => $user?->id,
            'action' => $action,
            'description' => $description,
            'actor_name' => $user ? $user->name : ($recipient?->name ?? 'Sistema'),
            'actor_email' => $user ? $user->email : $recipient?->email,
            'source' => $console ? 'sistema' : ($request?->is('api/*') ? 'api' : 'web'),
            'ip' => $origin?->ip(),
            'user_agent' => $origin ? substr((string) $origin->userAgent(), 0, 1000) : null,
            'document_sha256' => $sha256,
            'envelope_status' => $envelope->status,
            'meta' => $meta + ($support ? ['via' => 'atendimento'] : []) ?: null,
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
