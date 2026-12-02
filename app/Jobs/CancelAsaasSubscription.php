<?php

namespace App\Jobs;

use App\Services\Billing\AsaasClient;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Conta excluída de vez (Erasure::account): a assinatura no Asaas deixa de cobrar. Sem a integração configurada, ou
 * assinatura já removida lá, não há nada a fazer; outras falhas tentam de novo pela fila.
 */
class CancelAsaasSubscription implements ShouldQueue
{
    use Queueable;

    public int $tries = 5;

    public array $backoff = [60, 600, 3600, 21600];

    public int $timeout = 60;

    public function __construct(public string $subscriptionId) {}

    public function handle(AsaasClient $asaas): void
    {
        if (! $asaas->configured()) {
            return;
        }
        try {
            $asaas->cancelSubscription($this->subscriptionId);
        } catch (\Throwable $e) {
            // Removida lá antes (ou numa tentativa sem resposta): pronto.
            if (($asaas->getSubscription($this->subscriptionId)['deleted'] ?? false) === true) {
                return;
            }

            throw $e;
        }
    }
}
