<?php

namespace App\Jobs;

use App\Services\Billing\AsaasClient;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Assinatura que não vale mais aqui deixa de cobrar no Asaas (conta excluída, Erasure::account). Já removida lá conta como
 * pronta; sem resposta ou com recusa, a fila tenta de novo por cerca de dois dias. Sem a integração configurada, não há o
 * que fazer.
 */
class CancelAsaasSubscription implements ShouldQueue
{
    use Queueable;

    public int $tries = 7;

    public array $backoff = [60, 600, 3600, 21600, 43200, 86400];

    public int $timeout = 60;

    public function __construct(public string $subscriptionId) {}

    public function handle(AsaasClient $asaas): void
    {
        if ($asaas->configured()) {
            $asaas->removeSubscription($this->subscriptionId);
        }
    }
}
