<?php

namespace App\Jobs;

use App\Models\WhatsappReply;
use App\Services\WhatsApp\WhatsAppInbound;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;

/**
 * Trata em segundo plano uma mensagem recebida (o webhook da Meta precisa de resposta rápida): o aviso à equipe e, nas
 * jornadas e no SAIR, a resposta automática (WhatsAppInbound::answer). Erro: uma nova tentativa depois de 60 s. Ao
 * desistir (failed), a equipe recebe o aviso da mensagem que não foi tratada (WhatsAppInbound::giveUp).
 */
class AnswerWhatsAppReply implements ShouldQueue
{
    use Queueable;

    public int $tries = 2;

    public array $backoff = [60];

    public function __construct(public int $replyId) {}

    public function handle(WhatsAppInbound $inbound): void
    {
        if ($reply = WhatsappReply::find($this->replyId)) {
            $inbound->answer($reply);
        }
    }

    /** A fila desistiu (erro ou tentativas esgotadas): aviso à equipe se a mensagem não foi tratada. */
    public function failed(?\Throwable $e = null): void
    {
        try {
            if ($reply = WhatsappReply::find($this->replyId)) {
                app(WhatsAppInbound::class)->giveUp($reply);
            }
        } catch (\Throwable $error) {
            Log::warning('Falha ao avisar a equipe da mensagem do WhatsApp que não foi tratada', ['reply_id' => $this->replyId, 'error' => $error->getMessage(), 'cause' => $e?->getMessage()]);
        }
    }
}
