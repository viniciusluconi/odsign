<?php

namespace App\Jobs;

use App\Models\Envelope;
use App\Services\CompletionService;
use App\Support\Tenant;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Jobs\SyncJob;

/**
 * Conclusão do envelope depois da última assinatura: documento assinado, trilha, selo e comprovante. Fora do site, porque leva
 * de segundos a minutos com muita gente, fotos ou páginas, e com tentativas próprias: o envelope que não conclui nunca segura
 * os outros. Repetir não conclui duas vezes (CompletionService::claim). Payload só com o ID.
 */
class CompleteEnvelope implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $tries = 4;

    public int $timeout = 300;

    /** Segundos em que outro pedido do mesmo envelope é ignorado: passa disto quando o processo morre sem soltar a trava. */
    public int $uniqueFor = 1800;

    public function __construct(public string $envelopeId) {}

    public function uniqueId(): string
    {
        return $this->envelopeId;
    }

    /** @return list<int> */
    public function backoff(): array
    {
        return [30, 120, 600];
    }

    public function handle(CompletionService $completion): void
    {
        // Fora da fila (sync), roda dentro da requisição: a conta dela volta a valer no fim.
        Tenant::withoutScope(function () use ($completion) {
            if ($envelope = Envelope::withoutGlobalScopes()->find($this->envelopeId)) {
                // Selo com a autoridade certificadora fora do ar: espera as próximas tentativas; na última, o documento sai sem ele.
                $completion->complete($envelope, waitForSeal: $this->attempts() < $this->tries && ! $this->job instanceof SyncJob);
            }
        });
    }
}
