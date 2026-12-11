<?php

namespace App\Jobs;

use App\Models\Recipient;
use App\Services\WhatsApp\WhatsAppSigning;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Assinatura pelo WhatsApp: sobe o PDF à Meta e envia o modelo, o pedido de assinatura ("request", com o link pessoal só
 * para o convite de reserva) ou o documento assinado ("signed"). Limites e falhas de rede são tentados de novo (3 vezes);
 * os demais erros caem para o convite com link.
 */
class SendWhatsAppSigningDocument implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public array $backoff = [30, 120, 600];

    public function __construct(public string $operation, public int $recipientId, public ?string $token = null, public ?string $audit = null) {}

    public function handle(WhatsAppSigning $signing): void
    {
        $r = Recipient::find($this->recipientId);
        if (! $r) {
            return;
        }
        $retry = $this->attempts() < $this->tries;
        $this->operation === 'signed'
            ? $signing->deliverSigned($r, $retry)
            : $signing->deliverRequest($r, (string) $this->token, $this->audit, $retry);
    }
}
