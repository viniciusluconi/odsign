<?php

namespace App\Jobs;

use App\Models\WhatsappReply;
use App\Services\WhatsApp\WhatsAppInbound;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;

/**
 * Responde em segundo plano a uma mensagem recebida (o webhook da Meta precisa de resposta rápida): a resposta
 * automática e o aviso à equipe (WhatsAppInbound::answer). Erro: uma nova tentativa depois de 60 s. Ao desistir
 * (failed), a mensagem que ficou sem resposta recebe a confirmação automática e a equipe, o aviso
 * (WhatsAppInbound::giveUp).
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

    /** A fila desistiu (erro ou tentativas esgotadas): confirmação e aviso se a mensagem ficou sem resposta. */
    public function failed(?\Throwable $e = null): void
    {
        try {
            if ($reply = WhatsappReply::find($this->replyId)) {
                app(WhatsAppInbound::class)->giveUp($reply);
            }
        } catch (\Throwable $error) {
            Log::warning('Falha ao mandar a confirmação da mensagem do WhatsApp que ficou sem resposta', ['reply_id' => $this->replyId, 'error' => $error->getMessage(), 'cause' => $e?->getMessage()]);
        }
    }
}
