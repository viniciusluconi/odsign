<?php

namespace App\Jobs;

use App\Models\SmsMessage;
use App\Services\Notifications\QueuedNotices;
use App\Services\Sms\SmsException;
use App\Services\Sms\SmsService;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Envia um SMS registrado como "Na fila" (avisos de envelope e lembretes de cobrança) pelos provedores na ordem,
 * com a reserva na hora quando o principal recusa ou está fora do ar. Falha passageira em todos é tentada de novo
 * (3 vezes, com espera). "Sem confirmação" é conferido pela consulta da situação antes de qualquer novo envio,
 * nunca reenviado às cegas. O que perdeu o sentido na fila não sai (QueuedNotices). O payload vai cifrado: leva o texto
 * completo (link pessoal, código).
 */
class SendSmsMessage implements ShouldBeEncrypted, ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $timeout = 60;

    public array $backoff = [30, 120, 600];

    /**
     * @param  string|null  $notice  o que o aviso é, para a trilha (QueuedNotices)
     * @param  int|null  $minutes  quanto vale o código (cada canal tem o seu prazo), para não sair de novo depois de vencido
     */
    public function __construct(public int $messageId, public string $text, public ?string $notice = null, public ?int $minutes = null) {}

    public function handle(SmsService $sms): void
    {
        $message = SmsMessage::find($this->messageId);
        $notices = app(QueuedNotices::class);
        $notice = $this->notice ?? null; // `??`: aviso posto na fila antes desta versão
        $retry = $this->attempts() < $this->tries;
        // Já aceito (reentrega da fila), cancelado, com falha final ou removido: nada a fazer.
        if (! in_array($message?->status, ['queued', 'uncertain'], true) || ($message->status === 'queued' && $notices->drops($message, $notice))) {
            return;
        }
        $message->status === 'queued' ? $sms->deliver($message, $this->text, retry: $retry) : $sms->reconcile($message, $this->text, retry: $retry, minutes: $this->minutes ?? null);
        $notices->left($message, $notice);
    }

    public function failed(?\Throwable $e): void
    {
        $message = SmsMessage::find($this->messageId);
        // "Sem confirmação" continua assim: não dá para saber se saiu (a consulta de hora em hora segue conferindo).
        if ($message && $message->status === 'queued') {
            $message->update(['status' => 'failed', 'failed_at' => now(), 'error' => $e instanceof SmsException ? $e->getMessage() : 'Falha no envio: '.($e?->getMessage() ?? 'erro desconhecido')]);
        }
    }
}
