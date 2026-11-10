<?php

namespace App\Services;

use App\Models\Envelope;
use App\Services\Pdf\PdfService;
use App\Services\Storage\DocumentStorage;

/** Finaliza o envelope: aplica campos no PDF, calcula SHA-256, gera certificado e notifica todos. */
class CompletionService
{
    public function __construct(
        protected PdfService $pdf,
        protected DocumentStorage $storage,
        protected AuditLogger $audit,
        protected Notifier $notifier,
        protected WebhookDispatcher $webhooks,
    ) {}

    public function complete(Envelope $envelope): void
    {
        $envelope->refresh()->load(['documents', 'recipients', 'fields.recipient']);
        $base = "envelopes/{$envelope->account_id}/{$envelope->id}";

        $final = $this->pdf->renderFinal($envelope);
        $sha = hash('sha256', $final);
        $this->storage->put("{$base}/final.pdf", $final);

        $envelope->forceFill([
            'status' => 'completed',
            'completed_at' => now(),
            'status_changed_at' => now(),
            'final_document_path' => "{$base}/final.pdf",
            'final_sha256' => $sha,
        ])->save();

        foreach ($envelope->recipients as $r) {
            if ($r->status === 'signed' || ($r->type === 'viewer' && $r->status === 'delivered')) {
                $r->update(['status' => 'completed']);
            }
        }

        $this->audit->log($envelope, 'completed', 'O envelope foi concluído por todos os destinatários', null, [], $sha);

        // Certificado depois do evento "completed" para incluí-lo na trilha.
        $this->storage->put("{$base}/certificate.pdf", $this->pdf->certificate($envelope->fresh()));
        $envelope->forceFill(['certificate_path' => "{$base}/certificate.pdf"])->save();

        // Notificações: remetente, destinatários e cópias recebem link de download.
        $this->notifier->completed($envelope, null, route('envelopes.show', $envelope));
        foreach ($envelope->recipients as $r) {
            if (! $r->email) {
                continue;
            }
            $token = $r->issueToken(30);
            $url = route('signing.show', $token);
            $r->type === 'cc' ? $this->notifier->carbonCopy($envelope, $r, $url) : $this->notifier->completed($envelope, $r, $url);
            if ($r->type === 'cc') {
                $r->update(['status' => 'completed', 'sent_at' => now()]);
            }
            $this->audit->log($envelope, 'copy_sent', "{$r->name} recebeu o documento concluído por e-mail", $r);
        }

        $this->webhooks->envelope($envelope, 'envelope.completed');
    }
}
