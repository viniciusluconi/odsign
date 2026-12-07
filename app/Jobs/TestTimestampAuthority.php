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

/** Botão "Testar" da FreeTSA e da DigiCert: passa pela mesma fila e pelo mesmo limite de 1 requisição por segundo. */
class TestTimestampAuthority implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 90;

    // Bloqueio de job único com validade (um pouco além do aviso "na fila" de 5 min): se o job se perder, o
    // botão Testar volta a funcionar em vez de ficar descartando os novos testes indefinidamente.
    public int $uniqueFor = 360;

    /** @param string $type integração: freetsa ou digicert */
    public function __construct(public string $type)
    {
        $this->onQueue(Queues::SLOW);
    }

    public function uniqueId(): string
    {
        return $this->type;
    }

    public static function pendingKey(string $type): string
    {
        return "proofs:{$type}:test-pending";
    }

    public static function resultKey(string $type): string
    {
        return "proofs:{$type}:test-result";
    }

    public function handle(TimestampService $timestamps): void
    {
        $i = Integration::firstOrNew(['type' => $this->type]);
        try {
            $msg = $timestamps->test($this->type);
            $i->forceFill(['last_tested_at' => now(), 'last_test_ok' => true, 'last_error' => null])->save();
            Cache::put(self::resultKey($this->type), $msg, 3600);
        } catch (\Throwable $e) {
            $i->forceFill(['last_tested_at' => now(), 'last_test_ok' => false, 'last_error' => Str::limit($e->getMessage(), 500)])->save();
        } finally {
            Cache::forget(self::pendingKey($this->type));
        }
    }

    public function failed(?\Throwable $e): void
    {
        Cache::forget(self::pendingKey($this->type));
    }
}
