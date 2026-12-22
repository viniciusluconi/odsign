<?php

namespace App\Jobs\Concerns;

use App\Models\EnvelopeProof;
use App\Services\Notifications\PlatformAlerts;
use App\Services\Proofs\CompletionCertificate;
use App\Services\Proofs\ProofException;
use Illuminate\Support\Str;

/**
 * Execução de uma prova na fila: falha passageira (rede, serviço fora do ar) mantém a prova pendente e tenta de
 * novo com espera crescente; falha definitiva ou fim das tentativas marca "failed" com o motivo próprio.
 */
trait ProcessesProof
{
    public function uniqueId(): string
    {
        return (string) $this->proofId;
    }

    public int $uniqueFor = 3600;

    abstract protected function backoffSchedule(): array;

    abstract protected function maxAttempts(): int;

    /** @param callable(EnvelopeProof): void $run */
    protected function process(callable $run): void
    {
        $proof = EnvelopeProof::withoutGlobalScopes()->find($this->proofId);
        if (! $proof || $proof->status !== 'pending') {
            return;
        }
        $proof->forceFill(['attempts' => $proof->attempts + 1, 'last_attempt_at' => now()])->save();
        try {
            $run($proof);
        } catch (\Throwable $e) {
            $transient = $e instanceof ProofException ? $e->transient : ! ($e instanceof \InvalidArgumentException || $e instanceof \LogicException);
            $message = $e instanceof ProofException ? Str::limit($e->getMessage(), 480) : 'Ocorreu um erro inesperado durante a emissão da prova.';
            $schedule = $this->backoffSchedule();
            if ($transient && $proof->attempts < $this->maxAttempts()) {
                $delay = $schedule[min($proof->attempts - 1, count($schedule) - 1)] ?? 60;
                $proof->forceFill(['last_error' => $message, 'next_attempt_at' => now()->addSeconds($delay)])->save();
                $this->release($delay);

                return;
            }
            $proof->forceFill([
                'status' => 'failed',
                // Cabe na coluna (500) com o número de tentativas na frente.
                'last_error' => Str::limit($transient ? "Sem sucesso após {$proof->attempts} tentativas. Último motivo: {$message}" : $message, 490),
                'next_attempt_at' => null,
            ])->save();
            // Falhou de vez: a equipe (módulo Sistema) é avisada no sino para reemitir no Painel.
            app(PlatformAlerts::class)->proofFailed($proof);
        }
        // Emitida ou falhou de vez: o comprovante sem selo passa a dizer isso. A prova já está gravada e não depende dele.
        rescue(fn () => app(CompletionCertificate::class)->refresh($proof));
    }
}
