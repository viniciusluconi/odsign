<?php

namespace App\Jobs;

use App\Services\BulkSend;
use App\Support\Queues;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Cache;

/**
 * Envio em massa: manda o próximo bloco de linhas do lote (BulkSend::CHUNK) e, se ainda faltar, agenda o próximo. Uma
 * trava por lote impede dois blocos ao mesmo tempo (o mesmo envelope nunca sai duas vezes).
 */
class SendEnvelopeBatch implements ShouldQueue
{
    use Queueable;

    public int $tries = 5;

    public int $timeout = 120;

    public function __construct(public int $batchId)
    {
        $this->onQueue(Queues::SLOW);
    }

    public function handle(BulkSend $bulk): void
    {
        $lock = Cache::lock("envelope-batch:{$this->batchId}", 180);
        if (! $lock->get()) {
            $this->release(15);

            return;
        }
        try {
            $more = $bulk->process($this->batchId);
        } finally {
            $lock->release();
        }
        if ($more) {
            self::dispatch($this->batchId)->delay(now()->addSecond());
        }
    }

    /**
     * Interrompido em todas as tentativas: o lote termina com o motivo. Sem a trava, que pode ser a deste mesmo processo,
     * encerrado pelo tempo limite.
     */
    public function failed(?\Throwable $e): void
    {
        app(BulkSend::class)->giveUp($this->batchId);
    }

    /** @return list<int> */
    public function backoff(): array
    {
        return [15, 60, 180, 600];
    }
}
