<?php

namespace App\Jobs;

use App\Services\Mail\InboxSync;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/** Lê as mensagens novas da caixa da Mail API (devoluções e atendimento): pelo webhook e a cada 10 minutos. */
class SyncMailInbox implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $uniqueFor = 60;

    public int $tries = 3;

    public function handle(InboxSync $sync): void
    {
        $sync->run();
    }
}
