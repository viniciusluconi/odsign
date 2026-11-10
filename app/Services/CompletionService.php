<?php

namespace App\Services;

use App\Models\Envelope;
use App\Services\Pdf\PdfService;
use App\Services\Storage\DocumentStorage;
use Illuminate\Support\Facades\DB;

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
        // Já concluído (outra assinatura ou o comando de hora em hora chegou antes): não regrava o PDF final
        // nem repete os avisos de conclusão.
        if ($envelope->status === 'completed') {
            return;
        }
        $base = "envelopes/{$envelope->account_id}/{$envelope->id}";

        // PDF final gravado antes de qualquer mudança de estado: se o disco (S3) falhar, o envelope fica como estava
        // e a conclusão é refeita depois (comando envelopes:process-schedules).
        $final = $this->pdf->renderFinal($envelope);
        $sha = hash('sha256', $final);
        $this->storage->put("{$base}/final.pdf", $final);

        $claimed = DB::transaction(function () use ($envelope, $base, $sha) {
            // Conclusão uma vez só, mesmo com duas execuções simultâneas: a segunda espera o bloqueio e desiste.
            if (Envelope::withoutGlobalScopes()->whereKey($envelope->id)->lockForUpdate()->value('status') === 'completed') {
                return false;
            }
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

            // Certificado depois do evento "completed" para incluí-lo na trilha. Falha ao gravá-lo desfaz a conclusão
            // (nada de envelope concluído sem certificado).
            $this->storage->put("{$base}/certificate.pdf", $this->pdf->certificate($envelope->fresh()));
            $envelope->forceFill(['certificate_path' => "{$base}/certificate.pdf"])->save();

            return true;
        });
        if (! $claimed) {
            return;
        }

        // Notificações: remetente, destinatários e cópias recebem link de download, um aviso por e-mail
        // (o remetente que também assina recebe só o dele; destinatários repetidos recebem uma vez).
        $this->notifier->completed($envelope, null, Notifier::url('envelopes.show', $envelope));
        $notified = [$envelope->sender?->email];
        foreach ($envelope->recipients as $r) {
            if ($r->type === 'cc') {
                $r->update(['status' => 'completed', 'sent_at' => now()]);
            }
            // Forma de envio WhatsApp (só celular): a cópia vai pelo WhatsApp, uma vez por número.
            $key = $r->email ?: ($r->phone ? 'tel:'.$r->phone : null);
            if (! $key || collect($notified)->contains(fn ($seen) => $seen === $key || Notifier::sameEmail($seen, $r->email))) {
                continue;
            }
            $notified[] = $key;
            $token = $r->issueToken(30);
            $url = $r->signingUrl($token);
            $r->type === 'cc' ? $this->notifier->carbonCopy($envelope, $r, $url, $token) : $this->notifier->completed($envelope, $r, $url, $token);
            $this->audit->log($envelope, 'copy_sent', "{$r->name} recebeu o documento concluído por ".($r->channel() === 'whatsapp' ? 'WhatsApp' : 'e-mail'), $r);
        }

        $this->webhooks->envelope($envelope, 'envelope.completed');
    }
}
