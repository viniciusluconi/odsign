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

    /** Põe na fila as provas pendentes (carimbo primeiro, para o comprovante já sair com a hora do carimbo). */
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
        $waiting = $proof->status === 'pending' && $proof->next_attempt_at?->isFuture();
        // A fila pode ter emitido a prova desde que o controller a consultou.
        $updated = $proof->newQueryWithoutScopes()->whereKey($proof->id)
            ->where('account_id', $proof->account_id)
            ->whereIn('status', ['failed', 'pending'])
            ->update(['status' => 'pending', 'attempts' => 0, 'next_attempt_at' => null]);
        if (! $updated) {
            return false;
        }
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

    /**
     * Provas pendentes sem tentativa recente (fila perdida, worker reiniciado): de volta à fila. E as já resolvidas cujo comprovante
     * não pôde ser refeito, por uma semana (ProcessesProof::updateCertificate).
     */
    public function sweep(): int
    {
        $n = 0;
        EnvelopeProof::withoutGlobalScopes()
            ->where(fn ($q) => $q
                ->where(fn ($q) => $q->where('status', 'pending')
                    ->where(fn ($q) => $q->whereNull('next_attempt_at')->where('updated_at', '<', now()->subMinutes(10))->orWhere('next_attempt_at', '<', now()->subMinutes(10))))
                ->orWhere(fn ($q) => $q->where('status', '!=', 'pending')->where('next_attempt_at', '<', now())->where('created_at', '>', now()->subWeek())))
            ->each(function (EnvelopeProof $p) use (&$n) {
                $this->queue($p);
                $n++;
            });

        return $n;
    }
}
