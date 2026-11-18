<?php

namespace App\Jobs;

use App\Models\Integration;
use App\Services\Proofs\TimestampService;
use App\Support\Queues;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/** Botão "Testar" da FreeTSA: passa pela mesma fila e pelo mesmo limite de 1 requisição por segundo. */
class TestFreeTsa implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public const PENDING_KEY = 'proofs:freetsa:test-pending';

    public int $tries = 1;

    public int $timeout = 90;

    // Bloqueio de job único com validade (um pouco além do aviso "na fila" de 5 min): se o job se perder, o
    // botão Testar volta a funcionar em vez de ficar descartando os novos testes indefinidamente.
    public int $uniqueFor = 360;

    public function __construct()
    {
        $this->onQueue(Queues::SLOW);
    }

    public function handle(TimestampService $timestamps): void
    {
        $i = Integration::firstOrNew(['type' => 'freetsa']);
        try {
            $msg = $timestamps->test();
            $i->forceFill(['last_tested_at' => now(), 'last_test_ok' => true, 'last_error' => null])->save();
            Cache::put('proofs:freetsa:test-result', $msg, 3600);
        } catch (\Throwable $e) {
            $i->forceFill(['last_tested_at' => now(), 'last_test_ok' => false, 'last_error' => Str::limit($e->getMessage(), 500)])->save();
        } finally {
            Cache::forget(self::PENDING_KEY);
        }
    }

    public function failed(?\Throwable $e): void
    {
        Cache::forget(self::PENDING_KEY);
    }
}
