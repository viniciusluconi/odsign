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
        // Pelo link de assinatura, quem age é o dono do link. A sessão aberta no mesmo navegador pode ser de outra pessoa, até de
        // outra conta: o nome e o e-mail dela não são deste envelope.
        $user = $system || $request?->routeIs('signing.*') ? null : auth()->user();
        $who = $user ?? ($system ? null : $recipient);
        $console = $system || (app()->runningInConsole() && ! app()->runningUnitTests());
        // Na assinatura pelo WhatsApp, quem chama é o servidor da Meta: o IP e o navegador não são os da pessoa.
        $origin = $console || $request?->routeIs('webhooks.whatsapp') ? null : $request;

        return AuditEvent::create([
            'envelope_id' => $envelope->id,
            'recipient_id' => $recipient?->id,
            'user_id' => $user?->id,
            'action' => $action,
            'description' => $description,
            'actor_name' => $who?->name ?? 'Sistema',
            'actor_email' => $who?->email,
            'source' => $console ? 'sistema' : ($request?->is('api/*') ? 'api' : 'web'),
            'ip' => $origin?->ip(),
            'user_agent' => $origin ? substr((string) $origin->userAgent(), 0, 1000) : null,
            'document_sha256' => $sha256,
            'envelope_status' => $envelope->status,
            'meta' => $meta ?: null,
            'created_at' => now(),
        ]);
    }
}
