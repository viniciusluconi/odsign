<?php

namespace App\Jobs;

use App\Models\WhatsappMessage;
use App\Services\Notifications\QueuedNotices;
use App\Services\WhatsApp\MetaApiException;
use App\Services\WhatsApp\WhatsAppService;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Envia uma mensagem do WhatsApp registrada como "Na fila" (avisos de envelope), se ela ainda faz sentido (QueuedNotices).
 * Limites de envio e falhas de rede são tentados de novo (3 vezes, com espera), o envio sem resposta não; os demais erros
 * ficam como "Falhou" no histórico do Superadmin. O payload vai cifrado: leva o link pessoal.
 */
class SendWhatsAppMessage implements ShouldBeEncrypted, ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $timeout = 60;

    public array $backoff = [30, 120, 600];

    /**
     * @param  list<array<string, mixed>>  $components
     * @param  string|null  $text  texto comum, com a conversa aberta (WhatsAppService::sessionText); o modelo é a reserva
     * @param  string|null  $notice  o que o aviso é, para a trilha (QueuedNotices)
     */
    public function __construct(public int $messageId, public array $components = [], public ?string $text = null, public ?string $notice = null) {}

    public function handle(WhatsAppService $whatsapp): void
    {
        $message = WhatsappMessage::find($this->messageId);
        $notices = app(QueuedNotices::class);
        $notice = $this->notice ?? null; // `??`: aviso posto na fila antes desta versão
        // Já aceita pela Meta (reentrega da fila), sem confirmação, cancelada ou removida: nada a fazer.
        if (! $message || $message->wamid || $message->status !== 'queued' || $notices->drops($message, $notice)) {
            return;
        }
        $whatsapp->deliver($message, $this->components, retry: $this->attempts() < $this->tries, text: $this->text);
        $notices->left($message, $notice);
    }

    public function failed(?\Throwable $e): void
    {
        $message = WhatsappMessage::find($this->messageId);
        if ($message && $message->status === 'queued') {
            $message->update(['status' => 'failed', 'failed_at' => now(), 'error' => $e instanceof MetaApiException ? $e->getMessage() : 'Falha no envio: '.($e?->getMessage() ?? 'erro desconhecido')]);
        }
    }
}
