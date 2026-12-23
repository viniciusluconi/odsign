<?php

namespace App\Jobs;

use App\Jobs\Concerns\WaitsForAsaas;
use App\Models\Subscription;
use App\Services\Billing\AsaasClient;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Assinatura que não vale mais aqui (trocada, cancelada ou de conta excluída) deixa de cobrar no Asaas. Já removida lá conta
 * como pronta; sem resposta ou com recusa, a fila tenta de novo por cerca de dois dias; com a integração desligada, espera ela
 * voltar (WaitsForAsaas). A que está valendo aqui, com renovação, fica: um desfazer pode tê-la aproveitado nesse meio tempo.
 */
class CancelAsaasSubscription implements ShouldQueue
{
    use Queueable, WaitsForAsaas;

    public int $tries = 7;

    public array $backoff = [60, 600, 3600, 21600, 43200, 86400];

    public int $timeout = 60;

    /**
     * @param  string  $subscriptionId  id do Asaas ou, sem ele (a resposta da criação se perdeu), a nossa referência "sub:ID"
     * @param  string|null  $customer  cliente do Asaas, para achar pela referência
     */
    public function __construct(public string $subscriptionId, public ?string $customer = null) {}

    /** O que tirar do Asaas de uma assinatura daqui, ou null se ela nunca foi para lá. */
    public static function of(Subscription $sub, ?string $customer): ?self
    {
        return match (true) {
            (bool) $sub->asaas_subscription_id => new self($sub->asaas_subscription_id),
            $customer && $sub->effectiveValue() > 0 => new self('sub:'.$sub->id, $customer),
            default => null,
        };
    }

    public function handle(AsaasClient $asaas): void
    {
        $customer = $this->customer ?? null; // `??`: também a remoção posta na fila antes de 23/12/2026
        if ($this->waitsForAsaas($asaas, new self($this->subscriptionId, $customer))) {
            return;
        }
        $ids = str_starts_with($this->subscriptionId, 'sub:')
            ? $asaas->subscriptionsByReference((string) $customer, $this->subscriptionId)->pluck('id')
            : collect([$this->subscriptionId]);
        foreach ($ids as $id) {
            if (! Subscription::where('asaas_subscription_id', $id)->where('status', '<>', 'canceled')->whereNull('canceled_at')->exists()) {
                $asaas->removeSubscription($id);
            }
        }
    }
}
