<?php

namespace App\Jobs;

use App\Services\Billing\AsaasClient;
use App\Services\Billing\AsaasRequestException;
use App\Services\Billing\BillingService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Cobrança em aberto que não vale mais aqui sai do Asaas (conta excluída, Erasure::account), com as mesmas novas tentativas
 * de CancelAsaasSubscription. A que foi paga nesse meio tempo fica: não há mais o que cancelar.
 */
class CancelAsaasPayment implements ShouldQueue
{
    use Queueable;

    public int $tries = 7;

    public array $backoff = [60, 600, 3600, 21600, 43200, 86400];

    public int $timeout = 60;

    public function __construct(public string $paymentId) {}

    public function handle(AsaasClient $asaas): void
    {
        if (! $asaas->configured()) {
            return;
        }
        try {
            $asaas->removePayment($this->paymentId);
        } catch (AsaasRequestException $e) {
            $status = $asaas->getPayment($this->paymentId)['status'] ?? null;
            if (! in_array(BillingService::REMOTE_STATUS[$status] ?? 'pending', ['received', 'refunded'], true)) {
                throw $e;
            }
        }
    }
}
