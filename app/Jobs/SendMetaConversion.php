<?php

namespace App\Jobs;

use App\Models\MarketingConversion;
use App\Services\Marketing\MetaConversions;
use App\Support\Queues;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

/**
 * Envia um marco do funil à Conversions API da Meta, com novas tentativas (1 min, 5 min, 30 min, 2 h). Na última falha a
 * linha fica "failed" com o motivo, sem nada do token. Nunca roda dentro do cadastro, do envio ou do pagamento.
 */
class SendMetaConversion implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 5;

    public int $timeout = 30;

    public function __construct(public int $conversionId)
    {
        // Só depois de gravado o que disparou o marco (cadastro, envio, pagamento).
        $this->afterCommit = true;
        $this->onQueue(Queues::SLOW);
    }

    /** @return list<int> */
    public function backoff(): array
    {
        return [60, 300, 1800, 7200];
    }

    public function handle(MetaConversions $meta): void
    {
        $conversion = MarketingConversion::find($this->conversionId);
        if (! $conversion || ! in_array($conversion->status, ['pending', 'failed'], true)) {
            return;
        }
        $conversion->increment('attempts');
        try {
            $meta->send($conversion);
        } catch (\Throwable $e) {
            $conversion->forceFill(['last_response' => mb_substr($e->getMessage(), 0, 500), 'status' => $this->attempts() >= $this->tries ? 'failed' : 'pending'])->save();
            if ($this->attempts() < $this->tries) {
                throw $e;
            }
        }
    }

    public function failed(\Throwable $e): void
    {
        MarketingConversion::whereKey($this->conversionId)->where('status', 'pending')->update(['status' => 'failed', 'last_response' => mb_substr($e->getMessage(), 0, 500)]);
    }
}
