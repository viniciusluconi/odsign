<?php

namespace App\Jobs;

use App\Models\WhatsappMessage;
use App\Services\WhatsApp\MetaApiException;
use App\Services\WhatsApp\WhatsAppService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Envia uma mensagem do WhatsApp registrada como "Na fila" (avisos de envelope). Limites de envio e falhas de rede
 * são tentados de novo (3 vezes, com espera); os demais erros ficam como "Falhou" no histórico do Superadmin.
 */
class SendWhatsAppMessage implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public array $backoff = [30, 120, 600];

    /**
     * @param  list<array<string, mixed>>  $components
     * @param  string|null  $text  texto comum, com a conversa aberta (WhatsAppService::sessionText); o modelo é a reserva
     */
    public function __construct(public int $messageId, public array $components = [], public ?string $text = null) {}

    public function handle(WhatsAppService $whatsapp): void
    {
        $message = WhatsappMessage::find($this->messageId);
        // Já aceita pela Meta (reentrega da fila) ou removida: nada a fazer.
        if (! $message || $message->wamid || ! in_array($message->status, ['queued'], true)) {
            return;
        }
        $whatsapp->deliver($message, $this->components, retry: $this->attempts() < $this->tries, text: $this->text);
    }

    public function failed(?\Throwable $e): void
    {
        $message = WhatsappMessage::find($this->messageId);
        if ($message && $message->status === 'queued') {
            $message->update(['status' => 'failed', 'failed_at' => now(), 'error' => $e instanceof MetaApiException ? $e->getMessage() : 'Falha no envio: '.($e?->getMessage() ?? 'erro desconhecido')]);
        }
    }
}
