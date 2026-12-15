<?php

namespace App\Jobs;

use App\Models\WhatsappMessage;
use App\Services\WhatsApp\Qr\QrSender;
use App\Services\WhatsApp\Qr\WahaException;
use DateTimeInterface;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Aviso de envelope (convite, lembrete, documento concluído) pelo WhatsApp por QR Code, no horário reservado pelo
 * QrSender::nextSlot. Com o freio (sessão fora, 463, 475) ou os limites por hora e por dia, volta para a fila e espera,
 * por até 24 h; falhas de rede são tentadas de novo (3 vezes); o resto fica como "Falhou" em Envios com falha.
 */
class SendWhatsAppQrMessage implements ShouldQueue
{
    use Queueable;

    public int $maxExceptions = 3;

    public array $backoff = [30, 120, 600];

    public function __construct(public int $messageId, public string $text) {}

    public function retryUntil(): DateTimeInterface
    {
        return now()->addDay();
    }

    public function handle(QrSender $sender): void
    {
        $message = WhatsappMessage::find($this->messageId);
        if (! $message || $message->wamid || $message->status !== 'queued') {
            return;
        }
        // O Superadmin voltou para a Cloud API com o aviso na fila: ele não sai por um número desligado.
        if (! $sender->connection()->active()) {
            $message->update(['status' => 'failed', 'failed_at' => now(), 'error' => 'O WhatsApp por QR Code foi desligado antes do envio.']);

            return;
        }
        if ($reason = $sender->blocked()) {
            $message->update(['error' => $reason]);
            $this->release($sender->retryIn());

            return;
        }
        try {
            $sender->deliver($message, $this->text, notice: true);
        } catch (WahaException $e) {
            if ($e->restriction) {
                $this->release($sender->retryIn());

                return;
            }
            if ($e->transient()) {
                throw $e;
            }
            $message->update(['status' => 'failed', 'failed_at' => now()]);
        }
    }

    public function failed(?\Throwable $e): void
    {
        $message = WhatsappMessage::find($this->messageId);
        if ($message && $message->status === 'queued') {
            $message->update(['status' => 'failed', 'failed_at' => now(), 'error' => $message->error ?: 'Falha no envio: '.($e?->getMessage() ?? 'erro desconhecido')]);
        }
    }
}
