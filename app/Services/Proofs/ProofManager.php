<?php

namespace App\Services\Proofs;

use App\Jobs\IssueTimestamp;
use App\Jobs\SealCompletionCertificate;
use App\Models\Envelope;
use App\Models\EnvelopeProof;
use Illuminate\Bus\UniqueLock;
use Illuminate\Contracts\Cache\Repository as Cache;

/**
 * Registro e fila das provas de um envelope concluído. As duas são independentes: o selo pode sair com o
 * carimbo pendente e vice-versa; cada uma guarda o próprio motivo de falha e pode ser reprocessada.
 */
class ProofManager
{
    /** Cria (uma vez) as provas pendentes das integrações ativas no momento da conclusão. */
    public function register(Envelope $envelope): void
    {
        $kinds = array_keys(array_filter(['timestamp' => TimestampService::enabled(), 'seal' => SealService::enabled()]));
        foreach ($kinds as $kind) {
            EnvelopeProof::firstOrCreate(
                ['envelope_id' => $envelope->id, 'kind' => $kind],
                ['account_id' => $envelope->account_id, 'status' => 'pending', 'subject_sha256' => $envelope->final_sha256],
            );
        }
    }

    /** Põe na fila as provas pendentes (carimbo primeiro, para o comprovante já sair com a hora da FreeTSA). */
    public function dispatch(Envelope $envelope): void
    {
        $envelope->load('proofs');
        foreach (['timestamp', 'seal'] as $kind) {
            $proof = $envelope->proof($kind);
            if ($proof && $proof->status === 'pending') {
                $this->queue($proof);
            }
        }
    }

    public function queue(EnvelopeProof $proof): void
    {
        $proof->kind === 'timestamp' ? IssueTimestamp::dispatch($proof->id) : SealCompletionCertificate::dispatch($proof->id);
    }

    /** Reprocessar (falhou ou ficou pendente): volta para pendente e entra na fila; a emitida não muda. */
    public function retry(EnvelopeProof $proof): bool
    {
        if ($proof->status === 'issued') {
            return false;
        }
        // Pendente à espera da próxima tentativa: o job devolvido à fila com atraso (release) segura o bloqueio de
        // job único até rodar (até 2 h); sem soltá-lo, o novo envio seria descartado em silêncio. Se o job atrasado
        // ainda rodar depois, encontra a prova emitida (ou a trava da emissão) e não carimba de novo.
        $waiting = $proof->status === 'pending' && $proof->next_attempt_at?->isFuture();
        $proof->forceFill(['status' => 'pending', 'attempts' => 0, 'next_attempt_at' => null])->save();
        if ($waiting) {
            (new UniqueLock(app(Cache::class)))->release($this->job($proof));
        }
        $this->queue($proof);

        return true;
    }

    protected function job(EnvelopeProof $proof): IssueTimestamp|SealCompletionCertificate
    {
        return $proof->kind === 'timestamp' ? new IssueTimestamp($proof->id) : new SealCompletionCertificate($proof->id);
    }

    /** Provas pendentes sem tentativa recente (fila perdida, worker reiniciado): de volta à fila. */
    public function sweep(): int
    {
        $n = 0;
        EnvelopeProof::withoutGlobalScopes()->where('status', 'pending')
            ->where(fn ($q) => $q->whereNull('next_attempt_at')->where('updated_at', '<', now()->subMinutes(10))->orWhere('next_attempt_at', '<', now()->subMinutes(10)))
            ->each(function (EnvelopeProof $p) use (&$n) {
                $this->queue($p);
                $n++;
            });

        return $n;
    }
}
