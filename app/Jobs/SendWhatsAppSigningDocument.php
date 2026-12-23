<?php

namespace App\Jobs;

use App\Models\Recipient;
use App\Services\WhatsApp\WhatsAppSigning;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Assinatura pelo WhatsApp: sobe o PDF à Meta e envia o modelo, o pedido de assinatura ("request", com o link pessoal só
 * para o convite de reserva) ou o documento assinado ("signed"). Limites e falhas de rede são tentados de novo (3 vezes);
 * os demais erros, e o fim das tentativas, caem para o aviso com o link. O payload vai cifrado, pelo link pessoal.
 */
class SendWhatsAppSigningDocument implements ShouldBeEncrypted, ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $timeout = 180; // envia o PDF à Meta antes da mensagem

    public array $backoff = [30, 120, 600];

    /** @param  string|null  $audit  o que o aviso é (QueuedNotices) */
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

    public function failed(?\Throwable $e): void
    {
        app(WhatsAppSigning::class)->gaveUp($this->operation, $this->recipientId, (string) $this->token, $this->audit);
    }
}
