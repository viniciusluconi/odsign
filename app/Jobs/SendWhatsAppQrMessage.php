<?php

namespace App\Jobs;

use App\Models\Recipient;
use App\Models\WhatsappMessage;
use App\Services\Notifications\QueuedNotices;
use App\Services\WhatsApp\Qr\QrSender;
use App\Services\WhatsApp\Qr\WahaException;
use App\Support\Dates;
use App\Support\Queues;
use DateTimeInterface;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Jobs\SyncJob;
use Illuminate\Queue\MaxAttemptsExceededException;

/**
 * Aviso de envelope (convite, lembrete, documento concluído) pelo WhatsApp por QR Code, no horário reservado pelo
 * QrSender::nextSlot e na vez dele (claimTurn). Com o freio (sessão fora, 463, 475) ou os limites por hora e por dia, volta
 * para a fila e espera, por até 24 h; se o número só volta depois disso, falha já, para quem enviou saber (sino). O que perdeu
 * o sentido na espera não sai (QueuedNotices). Falhas de rede são tentadas
 * de novo (3 vezes), o envio sem resposta não, e o resto fica como "Falhou" em Envios com falha. O payload vai cifrado: leva
 * o texto completo, com o link pessoal.
 *
 * Os de um envio em massa (WhatsappMessage::$bulk) vão pela fila slow, com o ritmo e os limites deles (QrSender::bulkWait), e
 * esperam BULK_WAIT_HOURS: com muitos convites, o que passa do limite do dia sai nos dias seguintes.
 */
class SendWhatsAppQrMessage implements ShouldBeEncrypted, ShouldQueue
{
    use Queueable;

    /** Quanto um aviso espera pelo número. */
    public const WAIT_HOURS = 24;

    public const BULK_WAIT_HOURS = 24 * 14;

    public int $maxExceptions = 3;

    public int $timeout = 90;

    public array $backoff = [30, 120, 600];

    /** Segundos até olhar de novo um convite parado pela correção do envelope. */
    protected const CORRECTION_WAIT = 300;

    /** @param  string|null  $notice  o que o aviso é, para a trilha (QueuedNotices) */
    public function __construct(public int $messageId, public string $text, public ?string $notice = null, public int $waitHours = self::WAIT_HOURS)
    {
        if ($waitHours === self::BULK_WAIT_HOURS) {
            $this->onQueue(Queues::SLOW);
        }
    }

    public function retryUntil(): DateTimeInterface
    {
        return now()->addHours($this->waitHours);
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
        // A fila síncrona (testes) não tem como esperar.
        $waits = $this->job && ! $this->job instanceof SyncJob;
        // Lembrete automático e aviso de prazo que esperaram a vez até a noite: saem de manhã (Dates::daytime).
        if ($waits && in_array($notice, [QueuedNotices::SCHEDULED, QueuedNotices::EXPIRING], true) && ! Dates::isDaytime(now())) {
            $this->release((int) ceil(now()->diffInSeconds(Dates::daytime(now()))) + random_int(0, 60));

            return;
        }
        if ($waits && $message->bulk && $wait = $sender->bulkWait($message)) {
            $this->release($wait);

            return;
        }
        if ($reason = $sender->blocked()) {
            $this->wait($message, $sender, $reason);

            return;
        }
        if ($waits && $wait = $sender->claimTurn($message)) {
            $this->release($wait);

            return;
        }
        try {
            $sender->deliver($message, $this->text, notice: true);
        } catch (WahaException $e) {
            if ($e->restriction || $e->sessionDown) {
                $this->wait($message, $sender, $sender->blocked() ?? $e->getMessage());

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
        // O convite de um envio em massa pode sair dias depois do envelope: os lembretes contam de quando ele saiu.
        if ($message->bulk && $message->action === 'signing_invite') {
            Recipient::whereKey($message->recipient_id)->update(['sent_at' => now()]);
        }
        $notices->left($message, $notice);
    }

    /** O número parou: o aviso volta para a fila ou, se ele só volta depois do prazo do aviso, falha agora, e não daqui a dias. */
    protected function wait(WhatsappMessage $message, QrSender $sender, string $reason): void
    {
        if ($sender->stoppedPast($message->created_at->copy()->addHours($message->bulk ? self::BULK_WAIT_HOURS : self::WAIT_HOURS))) {
            $message->update(['status' => 'failed', 'failed_at' => now(), 'error' => $reason]);

            return;
        }
        $message->update(['error' => $reason]);
        $this->release($sender->retryIn() + ($message->bulk ? $sender->bulkAhead($message) : 0));
    }

    public function failed(?\Throwable $e): void
    {
        $message = WhatsappMessage::find($this->messageId);
        // O que perdeu o sentido na espera (o convite já foi por e-mail, a pessoa assinou) fica cancelado, sem aviso de falha.
        if ($message && $message->status === 'queued' && ! app(QueuedNotices::class)->drops($message, $this->notice ?? null)) {
            $message->update(['status' => 'failed', 'failed_at' => now(), 'error' => $message->error ?: ($e instanceof MaxAttemptsExceededException ? 'O envio demorou demais e foi cancelado.' : 'Falha no envio: '.($e?->getMessage() ?? 'erro desconhecido'))]);
        }
    }
}
