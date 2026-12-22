<?php

namespace App\Jobs;

use App\Models\WhatsappMessage;
use App\Services\Notifications\QueuedNotices;
use App\Services\WhatsApp\Qr\QrSender;
use App\Services\WhatsApp\Qr\WahaException;
use DateTimeInterface;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Jobs\SyncJob;
use Illuminate\Queue\MaxAttemptsExceededException;

/**
 * Aviso de envelope (convite, lembrete, documento concluído) pelo WhatsApp por QR Code, no horário reservado pelo
 * QrSender::nextSlot e na vez dele (claimTurn). Com o freio (sessão fora, 463, 475) ou os limites por hora e por dia, volta
 * para a fila e espera, por até 24 h; o que perdeu o sentido na espera não sai (QueuedNotices). Falhas de rede são tentadas
 * de novo (3 vezes), o envio sem resposta não, e o resto fica como "Falhou" em Envios com falha. O payload vai cifrado: leva
 * o texto completo, com o link pessoal.
 */
class SendWhatsAppQrMessage implements ShouldBeEncrypted, ShouldQueue
{
    use Queueable;

    public int $maxExceptions = 3;

    public int $timeout = 90;

    public array $backoff = [30, 120, 600];

    /** Segundos até olhar de novo um convite parado pela correção do envelope. */
    protected const CORRECTION_WAIT = 300;

    /** @param  string|null  $notice  o que o aviso é, para a trilha (QueuedNotices) */
    public function __construct(public int $messageId, public string $text, public ?string $notice = null) {}

    public function retryUntil(): DateTimeInterface
    {
        return now()->addDay();
    }

    public function handle(QrSender $sender): void
    {
        $message = WhatsappMessage::find($this->messageId);
        $notices = app(QueuedNotices::class);
        $notice = $this->notice ?? null; // `??`: aviso posto na fila antes desta versão
        if (! $message || $message->wamid || $message->status !== 'queued' || $notices->drops($message, $notice)) {
            return;
        }
        if ($notices->waitsForCorrection($message)) {
            $this->release(self::CORRECTION_WAIT);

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
        // A fila síncrona (testes) não tem como esperar.
        if ($this->job && ! $this->job instanceof SyncJob && $wait = $sender->claimTurn($message)) {
            $this->release($wait);

            return;
        }
        try {
            $sender->deliver($message, $this->text, notice: true);
        } catch (WahaException $e) {
            if ($e->restriction || $e->sessionDown) {
                $this->release($sender->retryIn());

                return;
            }
            if ($e->transient()) {
                throw $e;
            }
            if (! $e->unconfirmed) {
                $message->update(['status' => 'failed', 'failed_at' => now()]);
            }

            return;
        }
        $notices->left($message, $notice);
    }

    public function failed(?\Throwable $e): void
    {
        $message = WhatsappMessage::find($this->messageId);
        if ($message && $message->status === 'queued') {
            $message->update(['status' => 'failed', 'failed_at' => now(), 'error' => $message->error ?: ($e instanceof MaxAttemptsExceededException ? 'O envio demorou demais e foi cancelado.' : 'Falha no envio: '.($e?->getMessage() ?? 'erro desconhecido'))]);
        }
    }
}
