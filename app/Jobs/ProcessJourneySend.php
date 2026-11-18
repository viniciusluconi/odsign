<?php

namespace App\Jobs;

use App\Models\JourneySend;
use App\Services\Journeys\JourneyService;
use App\Support\Queues;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/** Processa já uma etapa de jornada criada por um gatilho do app (boas-vindas, plano ativo...), sem esperar o agendador. */
class ProcessJourneySend implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public function __construct(public int $journeySendId)
    {
        $this->onQueue(Queues::SLOW);
    }

    public function handle(JourneyService $journeys): void
    {
        $journeys->process(JourneySend::find($this->journeySendId));
    }
}
