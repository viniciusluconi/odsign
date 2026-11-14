<?php

namespace App\Jobs;

use App\Models\SupportMessage;
use App\Services\Support\AppSupport;
use App\Services\WhatsApp\SupportAssistant;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/**
 * Responde em segundo plano a uma mensagem do chat do app (painel Ajuda) ou do site, com as mesmas regras de AnswerWhatsAppReply:
 * fila assistant (só o worker queue-assistant), conversa travada (BUSY) volta para a fila em BUSY_DELAY segundos nas
 * primeiras BUSY_RETRIES tentativas e, depois, segue sem a IA; erro de verdade tenta de novo uma vez; tempo esgotado
 * falha na hora. A IA não conseguiu (FAILED) ou a fila desistiu: confirmação automática no painel e aviso à equipe
 * (AppSupport::fallback). O chat foi desligado (ou a API key saiu, ou o site chegou ao teto do dia) enquanto a mensagem
 * esperava: segue sem a IA.
 * Ao terminar (menos na volta pela trava), o painel deixa de mostrar "escrevendo…" (AppSupport::pendingKey).
 */
class AnswerSupportMessage implements ShouldQueue
{
    use Queueable;

    public int $tries = AnswerWhatsAppReply::BUSY_RETRIES + 2;

    public int $maxExceptions = 2;

    public array $backoff = [60];

    public int $timeout = 150;

    public bool $failOnTimeout = true;

    public function __construct(public int $messageId)
    {
        $this->onQueue(AnswerWhatsAppReply::QUEUE);
    }

    public function handle(SupportAssistant $assistant, AppSupport $support): void
    {
        $message = SupportMessage::find($this->messageId);
        if (! $message || ! $message->inbound() || ! ($c = $message->conversation)) {
            return;
        }
        if (! $assistant->activeFor($c)) {
            $this->done($message);
            $support->fallback($message);

            return;
        }
        $outcome = $assistant->answer($message);
        if ($outcome === SupportAssistant::BUSY && $this->attempts() <= AnswerWhatsAppReply::BUSY_RETRIES) {
            $this->release(AnswerWhatsAppReply::BUSY_DELAY);

            return;
        }
        $this->done($message);
        if ($outcome === SupportAssistant::BUSY || $outcome === SupportAssistant::FAILED) {
            $support->fallback($message);
        }
    }

    /** O painel deixa de esperar a resposta desta mensagem (se nenhuma mais nova estiver na fila). */
    protected function done(SupportMessage $message): void
    {
        if ($c = $message->conversation) {
            if ((int) Cache::get(AppSupport::pendingKey($c)) <= $message->id) {
                Cache::forget(AppSupport::pendingKey($c));
            }
        }
    }

    /** A fila desistiu (erro, tempo esgotado ou tentativas esgotadas): confirmação e aviso, se a mensagem ficou sem resposta. */
    public function failed(?\Throwable $e = null): void
    {
        try {
            if ($message = SupportMessage::find($this->messageId)) {
                $this->done($message);
                app(AppSupport::class)->fallback($message);
            }
        } catch (\Throwable $error) {
            Log::warning('Falha ao mandar a confirmação da mensagem do chat do app que ficou sem resposta', ['message_id' => $this->messageId, 'error' => $error->getMessage(), 'cause' => $e?->getMessage()]);
        }
    }
}
