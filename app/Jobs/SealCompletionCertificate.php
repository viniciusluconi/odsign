<?php

namespace App\Jobs;

use App\Jobs\Concerns\ProcessesProof;
use App\Models\EnvelopeProof;
use App\Models\Integration;
use App\Models\SealCertificate;
use App\Services\Proofs\ProofException;
use App\Services\Proofs\SealService;
use App\Support\Queues;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/** Selo eletrônico ICP-Brasil do comprovante de conclusão (independente do carimbo). Payload só com o ID. */
class SealCompletionCertificate implements ShouldBeUnique, ShouldQueue
{
    use ProcessesProof, Queueable;

    public int $tries = 0;

    public int $timeout = 180;

    public function __construct(public int $proofId)
    {
        $this->onQueue(Queues::SLOW);
    }

    public function handle(SealService $seals): void
    {
        $this->process(function (EnvelopeProof $proof) use ($seals) {
            if (! Integration::active('icp_seal')) {
                // Desligada com o certificado guardado, a prova espera e sai quando religarem; sem o certificado, falha.
                throw new ProofException('Integração do selo eletrônico desligada em Superadmin › Integrações.', (bool) SealCertificate::current()?->hasSecrets());
            }
            $seals->sealEnvelope($proof);
        });
    }

    protected function backoffSchedule(): array
    {
        return (array) config('proofs.seal.backoff');
    }

    protected function maxAttempts(): int
    {
        return max(1, (int) config('proofs.seal.tries', 6));
    }
}
