<?php

namespace App\Services\Proofs;

use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Support\Facades\Cache;

/**
 * Limite global de requisições a um serviço externo por IP de saída (todas as filas e processos do servidor
 * compartilham o cache): uma de cada vez e, entre o início de duas, pelo menos o intervalo mínimo.
 */
class EgressThrottle
{
    public function __construct(protected string $service, protected int $minIntervalMs, protected string $egressKey = 'default') {}

    public static function freeTsa(): self
    {
        return new self('freetsa', max(0, (int) config('proofs.freetsa.min_interval_ms', 1000)), (string) config('proofs.freetsa.egress_key', 'default'));
    }

    protected function key(string $suffix): string
    {
        return "proofs:egress:{$this->service}:{$this->egressKey}:{$suffix}";
    }

    /**
     * @template T
     *
     * @param  callable(): T  $fn
     * @return T
     */
    public function run(callable $fn, int $waitSeconds = 20): mixed
    {
        try {
            return Cache::lock($this->key('lock'), 60)->block($waitSeconds, function () use ($fn) {
                $last = (float) Cache::get($this->key('last'), 0);
                $wait = $last + $this->minIntervalMs / 1000 - microtime(true);
                if ($wait > 0) {
                    usleep((int) ceil($wait * 1_000_000));
                }
                try {
                    return $fn();
                } finally {
                    Cache::put($this->key('last'), microtime(true), 300);
                }
            });
        } catch (LockTimeoutException $e) {
            throw ProofException::transient('Fila de requisições à '.($this->service === 'freetsa' ? 'FreeTSA' : $this->service).' ocupada; nova tentativa em instantes.', $e);
        }
    }
}
