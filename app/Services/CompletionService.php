<?php

namespace App\Services;

use App\Jobs\AnnounceCompletion;
use App\Models\Envelope;
use App\Models\Recipient;
use App\Services\Marketing\ConversionTracker;
use App\Services\Notifications\EnvelopeAlerts;
use App\Services\Notifications\PlatformAlerts;
use App\Services\Pdf\PdfService;
use App\Services\Proofs\CompletionCertificate;
use App\Services\Proofs\ProofException;
use App\Services\Proofs\ProofManager;
use App\Services\Proofs\ProofPackage;
use App\Services\Proofs\SealService;
use App\Services\Storage\DocumentStorage;
use App\Support\Cnpj;
use App\Support\Dates;
use App\Support\Trail;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/** Finaliza o envelope: aplica campos no PDF, calcula SHA-256, gera o comprovante e notifica todos. */
class CompletionService
{
    /** Dias em que o link do documento concluído funciona (o e-mail diz a data). */
    public const LINK_DAYS = 30;

    public function __construct(
        protected PdfService $pdf,
        protected DocumentStorage $storage,
        protected AuditLogger $audit,
        protected Notifier $notifier,
        protected WebhookDispatcher $webhooks,
        protected ProofManager $proofs,
    ) {}

    /**
     * Quem chama é a fila (App\Jobs\CompleteEnvelope). Falha lança, e ela tenta de novo.
     *
     * @param  bool  $waitForSeal  com a autoridade certificadora fora do ar, lança em vez de concluir sem o selo
     */
    public function complete(Envelope $envelope, bool $waitForSeal = false): void
    {
        $envelope->refresh()->load(['documents', 'recipients', 'fields.recipient']);
        // Já concluído (outra assinatura ou o comando de hora em hora chegou antes): não regrava o PDF final
        // nem repete os avisos de conclusão. Recusado, anulado, expirado ou em correção: não há o que concluir.
        if (! in_array($envelope->status, Envelope::SIGNABLE, true)) {
            return;
        }
        $base = "envelopes/{$envelope->account_id}/{$envelope->id}";

        // PDF final gravado antes de qualquer mudança de estado: se o disco (S3) falhar, o envelope fica como estava
        // e a conclusão é refeita depois (comando envelopes:process-schedules). O caminho leva o SHA-256: duas
        // conclusões simultâneas (ou uma retentativa) nunca sobrescrevem o arquivo da outra, e o envelope aponta só
        // para a versão que venceu o bloqueio — a mesma que o carimbo e o selo usam.
        $completedAt = now();
        // Envelope enviado antes de 22/12/2026: o SHA-256 original guardado era o de uma montagem descartada. A trilha imprime o
        // do arquivo que se baixa em Documento original (gravado em claim, com o resto).
        $envelope->original_sha256 = app(ProofPackage::class)->keepOriginal($envelope);
        [$claimed, $finalPath] = Trail::reusingPhotos(function () use ($envelope, $base, $completedAt, $waitForSeal) {
            [$final, $icp] = $this->render($envelope, $completedAt, $waitForSeal);
            $sha = hash('sha256', $final);
            $finalPath = "{$base}/final-".substr($sha, 0, 16).'.pdf';
            $this->storage->put($finalPath, $final);
            unset($final);
            try {
                return [$this->claim($envelope, $finalPath, $sha, $completedAt, $icp), $finalPath];
            } catch (\Throwable $e) {
                $this->storage->delete($finalPath);
                throw $e;
            }
        });
        if (! $claimed) {
            $winner = Envelope::withoutGlobalScopes()->whereKey($envelope->id)->value('final_document_path');
            if ($winner !== $finalPath) {
                $this->storage->delete($finalPath);
            }

            return;
        }
        // Perdido aqui, proofs:sweep pede de novo. Os avisos já estão na fila (claim).
        $this->proofs->dispatch($envelope);
    }

    /**
     * Documento assinado (documento + trilha). Com o selo ICP-Brasil ativo, é assinado digitalmente com o certificado
     * da operadora antes do SHA-256 (como os PDFs da Clicksign) e a trilha cita essa assinatura; se a assinatura não
     * puder ser aplicada agora (LCR fora do ar, certificado com problema), o documento sai sem ela e sem a menção.
     *
     * @return array{0: string, 1: array<string, mixed>|null}
     */
    protected function render(Envelope $envelope, CarbonInterface $completedAt, bool $waitForSeal = false): array
    {
        $seals = app(SealService::class);
        $icp = $seals->documentSeal();
        $final = $this->pdf->renderFinal($envelope, $completedAt, $icp);
        if (! $icp) {
            return [$final, null];
        }
        try {
            return [$seals->sealDocument($final, $envelope), $icp];
        } catch (\Throwable $e) {
            if ($waitForSeal && $e instanceof ProofException && $e->transient) {
                throw $e;
            }
            Log::warning('Documento assinado concluído sem a assinatura ICP-Brasil da operadora.', ['envelope' => $envelope->id, 'error' => $e->getMessage()]);
            app(PlatformAlerts::class)->documentNotSealed($envelope, $e->getMessage());

            return [$this->pdf->renderFinal($envelope, $completedAt), null];
        }
    }

    /** @param  array<string, mixed>|null  $icp  certificado ICP-Brasil que assinou o documento */
    protected function claim(Envelope $envelope, string $finalPath, string $sha, CarbonInterface $completedAt, ?array $icp = null): bool
    {
        return DB::transaction(function () use ($envelope, $finalPath, $sha, $completedAt, $icp) {
            // Conclusão uma vez só, mesmo com duas execuções simultâneas: a segunda espera o bloqueio e desiste. O mesmo vale
            // para quem recusou, anulou ou corrigiu enquanto o PDF final era gerado.
            if (! in_array($envelope->lockStatus(), Envelope::SIGNABLE, true)) {
                return false;
            }
            $envelope->forceFill([
                'status' => 'completed',
                // O mesmo instante impresso como último item do log da trilha.
                'completed_at' => $completedAt,
                'status_changed_at' => now(),
                'final_document_path' => $finalPath,
                'final_sha256' => $sha,
            ])->save();

            foreach ($envelope->recipients as $r) {
                if ($r->status === 'signed' || ($r->type === 'viewer' && $r->status === 'delivered')) {
                    $r->update(['status' => 'completed']);
                }
            }

            // A marca diz que o documento assinado já traz a trilha de assinaturas no fim (download "Documento assinado"
            // sai como está; nos envelopes anteriores, o documento e o comprovante são juntados).
            $this->audit->log($envelope, 'completed', 'O envelope foi concluído por todos os destinatários', null, ['trail' => true, 'icp' => (bool) $icp, ...(array_filter($this->pdf->noRoom) ? ['no_room' => array_filter($this->pdf->noRoom)] : [])], $sha);
            if ($icp) {
                $this->audit->log($envelope, 'document_sealed', 'Documento assinado digitalmente com o certificado ICP-Brasil de '.$icp['subject_name'].' (CNPJ '.Cnpj::format($icp['cnpj']).')'.(! empty($icp['development']) ? ' — credencial de desenvolvimento' : ''), null, [], $sha);
            }
            // Provas das integrações ativas agora (carimbo do tempo e selo ICP-Brasil), pendentes até a fila emitir.
            $this->proofs->register($envelope);

            // Comprovante depois do evento "completed" para incluí-lo na trilha. Falha ao gravá-lo desfaz a conclusão
            // (nada de envelope concluído sem comprovante).
            $envelope->forceFill(['certificate_path' => app(CompletionCertificate::class)->write($envelope->fresh())])->save();

            $this->queueAnnouncement($envelope);

            return true;
        });
    }

    /**
     * Os avisos entram na fila junto com a conclusão: a fila é uma tabela do mesmo banco, então um processo que morre logo depois
     * não deixa um envelope concluído de que ninguém fica sabendo. Noutra fila (testes, Redis), saem depois do commit.
     */
    protected function queueAnnouncement(Envelope $envelope): void
    {
        $job = new AnnounceCompletion($envelope->id);
        $sameDatabase = config('queue.connections.'.config('queue.default').'.driver') === 'database';
        dispatch($sameDatabase ? $job->beforeCommit() : $job->afterCommit());
    }

    /** Avisa a conclusão. Repetida depois de uma falha no meio, pula quem já foi avisado. */
    public function announce(Envelope $envelope): void
    {
        $envelope->loadMissing(['recipients', 'sender', 'account']);
        $told = $envelope->auditEvents()->where('action', 'copy_sent')->pluck('recipient_id')->filter()->all();
        // Além da trilha, uma marca por pessoa: o aviso pelo celular só entra na trilha quando sai, e o de quem enviou, nunca.
        $once = function (string|int $who, \Closure $tell) use ($envelope): void {
            if (! Cache::has($mark = "completion-told:{$envelope->id}:{$who}")) {
                $tell();
                Cache::put($mark, true, now()->addDay());
            }
        };
        $until = Dates::local($envelope->completed_at->copy()->addDays(self::LINK_DAYS))->endOfDay()->utc();
        // Os links sem validade (envelope sem prazo) e os que venceram entre a assinatura e a conclusão, o do convite e o copiado por
        // quem enviou, passam a valer pelos mesmos dias, agora só para baixar o documento. De todos: quem enviou e também assina e
        // quem divide o contato com outra pessoa não recebem um link novo abaixo.
        foreach (['token', 'share_token'] as $link) {
            Recipient::where('envelope_id', $envelope->id)->whereNotNull("{$link}_hash")->where(fn ($q) => $q->whereNull("{$link}_expires_at")->orWhere("{$link}_expires_at", '<', now()))
                ->update(["{$link}_expires_at" => $until]);
        }
        // Um aviso por e-mail ou celular: o remetente que também assina recebe só o dele, e destinatários repetidos, uma vez.
        $notified = [$envelope->watcher()?->email];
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
            if (in_array($r->id, $told, true)) {
                continue;
            }
            $once($r->id, function () use ($envelope, $r, $until) {
                // O link atual continua valendo: quem acabou de assinar segue na mesma página até ver o documento concluído.
                $token = $r->issueToken($until, keepCurrent: true);
                $url = $r->signingUrl($token);
                $r->type === 'cc' ? $this->notifier->carbonCopy($envelope, $r, $url, $token) : $this->notifier->completed($envelope, $r, $url, $token);
            });
        }

        $once('sender', fn () => $this->notifier->completed($envelope, null, Notifier::url('envelopes.show', $envelope)));
        $this->webhooks->envelope($envelope, 'envelope.completed');
        // Sino: "concluído" para o remetente; os avisos "para você assinar" deste envelope saem das não lidas.
        app(EnvelopeAlerts::class)->completed($envelope);
        // Funil: o 1º envelope concluído da conta (os seguintes não mudam a linha).
        if (! $envelope->is_template && $envelope->account) {
            ConversionTracker::safely(fn (ConversionTracker $t) => $t->record($envelope->account, 'conclusao_1', 'primeiro', null, $envelope->completed_at));
        }
    }
}
