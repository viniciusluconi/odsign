<?php

namespace App\Jobs;

use App\Jobs\Concerns\WaitsForAsaas;
use App\Models\Payment;
use App\Services\Billing\AsaasClient;
use App\Services\Billing\AsaasRequestException;
use App\Services\Billing\BillingService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Cobrança em aberto que não vale mais aqui sai do Asaas (conta excluída, Erasure::account), com as mesmas novas tentativas e
 * a mesma espera de CancelAsaasSubscription. A que foi paga nesse meio tempo fica: não há mais o que cancelar.
 */
class CancelAsaasPayment implements ShouldQueue
{
    use Queueable, WaitsForAsaas;

    public int $tries = 7;

    public array $backoff = [60, 600, 3600, 21600, 43200, 86400];

    public int $timeout = 60;

    /**
     * @param  string  $paymentId  id do Asaas ou, sem ele (a resposta da criação se perdeu), a nossa referência "pay:ID"
     * @param  string|null  $customer  cliente do Asaas, para achar pela referência
     */
    public function __construct(public string $paymentId, public ?string $customer = null) {}

    /** O que tirar do Asaas de uma cobrança daqui, ou null se ela nunca foi para lá. */
    public static function of(Payment $payment, ?string $customer): ?self
    {
        return match (true) {
            (bool) $payment->asaas_payment_id => new self($payment->asaas_payment_id),
            $customer && $payment->isUnconfirmed() => new self($payment->asaas_reference, $customer),
            default => null,
        };
    }

    public function handle(AsaasClient $asaas): void
    {
        if ($this->waitsForAsaas($asaas, new self($this->paymentId, $this->customer))) {
            return;
        }
        $id = str_starts_with($this->paymentId, 'pay:')
            ? $asaas->paymentByReference((string) $this->customer, $this->paymentId)['id'] ?? null
            : $this->paymentId;
        if (! $id) {
            return;
        }
        try {
            $asaas->removePayment($id);
        } catch (AsaasRequestException $e) {
            $status = $asaas->getPayment($id)['status'] ?? null;
            if (! in_array(BillingService::REMOTE_STATUS[$status] ?? 'pending', ['received', 'refunded'], true)) {
                throw $e;
            }
        }
    }
}
