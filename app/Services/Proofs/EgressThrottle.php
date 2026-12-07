<?php

namespace App\Services\Proofs;

use App\Services\Proofs\Timestamp\TimestampAuthority;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Support\Facades\Cache;

/**
 * Limite global de requisições a um serviço externo por IP de saída (todas as filas e processos do servidor
 * compartilham o cache): uma de cada vez e, entre o início de duas, pelo menos o intervalo mínimo.
 */
class EgressThrottle
{
    public function __construct(protected string $service, protected int $minIntervalMs, protected string $egressKey = 'default', protected ?string $label = null) {}

    /** @param class-string<TimestampAuthority> $authority */
    public static function for(string $authority): self
    {
        $key = $authority::KEY;

        return new self($key, max(0, (int) config("proofs.{$key}.min_interval_ms", 1000)), (string) config("proofs.{$key}.egress_key", 'default'), $authority::NAME);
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
            throw ProofException::transient('Fila de requisições à '.($this->label ?? $this->service).' ocupada; nova tentativa em instantes.', $e);
        }
    }
}
