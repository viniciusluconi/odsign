<?php

namespace App\Jobs;

use App\Jobs\Concerns\ProcessesProof;
use App\Models\EnvelopeProof;
use App\Services\Proofs\ProofException;
use App\Services\Proofs\TimestampService;
use App\Support\Queues;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/** Carimbo do tempo do contrato final, pela FreeTSA ou pela reserva (limite global de 1 requisição por segundo, tentativas crescentes). */
class IssueTimestamp implements ShouldBeUnique, ShouldQueue
{
    use ProcessesProof, Queueable;

    public int $tries = 0; // as tentativas são contadas na própria prova (release() não esgota o job)

    public int $timeout = 120;

    public function __construct(public int $proofId)
    {
        $this->onQueue(Queues::SLOW);
    }

    public function handle(TimestampService $timestamps): void
    {
        $this->process(function (EnvelopeProof $proof) use ($timestamps) {
            if (! TimestampService::enabled()) {
                // Religada dentro do prazo das tentativas, a prova sai.
                throw ProofException::transient('FreeTSA e DigiCert desligadas em Superadmin › Integrações.');
            }
            $timestamps->issue($proof);
        });
    }

    protected function backoffSchedule(): array
    {
        return (array) config('proofs.freetsa.backoff');
    }

    protected function maxAttempts(): int
    {
        return max(1, (int) config('proofs.freetsa.tries', 10));
    }
}
