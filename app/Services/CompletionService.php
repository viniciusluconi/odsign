<?php

namespace App\Services;

use App\Models\Envelope;
use App\Services\Pdf\PdfService;
use App\Services\Proofs\ProofManager;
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
        protected ProofManager $proofs,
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
        // e a conclusão é refeita depois (comando envelopes:process-schedules). O caminho leva o SHA-256: duas
        // conclusões simultâneas (ou uma retentativa) nunca sobrescrevem o arquivo da outra, e o envelope aponta só
        // para a versão que venceu o bloqueio — a mesma que o carimbo e o selo usam.
        $final = $this->pdf->renderFinal($envelope);
        $sha = hash('sha256', $final);
        $finalPath = "{$base}/final-".substr($sha, 0, 16).'.pdf';
        $this->storage->put($finalPath, $final);

        try {
            $claimed = $this->claim($envelope, $base, $finalPath, $sha);
        } catch (\Throwable $e) {
            $this->storage->delete($finalPath);
            throw $e;
        }
        if (! $claimed) {
            $winner = Envelope::withoutGlobalScopes()->withTrashed()->whereKey($envelope->id)->value('final_document_path');
            if ($winner !== $finalPath) {
                $this->storage->delete($finalPath);
            }

            return;
        }
        $this->proofs->dispatch($envelope);
        $this->notifyCompleted($envelope);
    }

    protected function claim(Envelope $envelope, string $base, string $finalPath, string $sha): bool
    {
        return DB::transaction(function () use ($envelope, $base, $finalPath, $sha) {
            // Conclusão uma vez só, mesmo com duas execuções simultâneas: a segunda espera o bloqueio e desiste.
            if (Envelope::withoutGlobalScopes()->whereKey($envelope->id)->lockForUpdate()->value('status') === 'completed') {
                return false;
            }
            $envelope->forceFill([
                'status' => 'completed',
                'completed_at' => now(),
                'status_changed_at' => now(),
                'final_document_path' => $finalPath,
                'final_sha256' => $sha,
            ])->save();

            foreach ($envelope->recipients as $r) {
                if ($r->status === 'signed' || ($r->type === 'viewer' && $r->status === 'delivered')) {
                    $r->update(['status' => 'completed']);
                }
            }

            $this->audit->log($envelope, 'completed', 'O envelope foi concluído por todos os destinatários', null, [], $sha);
            // Provas das integrações ativas agora (carimbo FreeTSA e selo ICP-Brasil), pendentes até a fila emitir.
            $this->proofs->register($envelope);

            // Certificado depois do evento "completed" para incluí-lo na trilha. Falha ao gravá-lo desfaz a conclusão
            // (nada de envelope concluído sem certificado).
            $this->storage->put("{$base}/certificate.pdf", $this->pdf->certificate($envelope->fresh()));
            $envelope->forceFill(['certificate_path' => "{$base}/certificate.pdf"])->save();

            return true;
        });
    }

    protected function notifyCompleted(Envelope $envelope): void
    {
        // Notificações: remetente, destinatários e cópias recebem link de download, um aviso por e-mail
        // (o remetente que também assina recebe só o dele; destinatários repetidos recebem uma vez).
        $this->notifier->completed($envelope, null, Notifier::url('envelopes.show', $envelope));
        $notified = [$envelope->sender?->email];
        foreach ($envelope->recipients as $r) {
            if ($r->type === 'cc') {
                $r->update(['status' => 'completed', 'sent_at' => now()]);
            }
            // Forma de envio WhatsApp ou SMS (só celular): a cópia vai pelo celular, uma vez por número.
            $key = $r->email ?: ($r->phone ? 'tel:'.$r->phone : null);
            if (! $key || collect($notified)->contains(fn ($seen) => $seen === $key || Notifier::sameEmail($seen, $r->email))) {
                continue;
            }
            $notified[] = $key;
            $token = $r->issueToken(30);
            $url = $r->signingUrl($token);
            $r->type === 'cc' ? $this->notifier->carbonCopy($envelope, $r, $url, $token) : $this->notifier->completed($envelope, $r, $url, $token);
            $this->audit->log($envelope, 'copy_sent', "{$r->name} recebeu o documento concluído por ".$r->channelLabel(), $r);
        }

        $this->webhooks->envelope($envelope, 'envelope.completed');
    }
}
