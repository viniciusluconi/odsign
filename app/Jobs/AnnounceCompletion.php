<?php

namespace App\Jobs;

use App\Models\Envelope;
use App\Services\CompletionService;
use App\Support\Tenant;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Avisos do envelope concluído (remetente, quem assinou, cópias, webhook e sino). Entra na fila na mesma transação da
 * conclusão: ou os dois ficam gravados, ou nenhum. Repetido, só avisa quem ainda não foi avisado. Payload só com o ID.
 */
class AnnounceCompletion implements ShouldQueue
{
    use Queueable;

    public int $tries = 5;

    public int $timeout = 120;

    public function __construct(public string $envelopeId) {}

    /** @return list<int> */
    public function backoff(): array
    {
        return [30, 120, 600, 3600];
    }

    public function handle(CompletionService $completion): void
    {
        Tenant::withoutScope(function () use ($completion) {
            $envelope = Envelope::withoutGlobalScopes()->find($this->envelopeId);
            if ($envelope?->status === 'completed') {
                $completion->announce($envelope);
            }
        });
    }
}
