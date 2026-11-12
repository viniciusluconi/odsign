<?php

namespace App\Jobs;

use App\Models\WhatsappReply;
use App\Services\WhatsApp\WhatsAppInbound;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Responde em segundo plano a uma mensagem recebida (o webhook da Meta precisa de resposta rápida). Com o assistente
 * de IA, a resposta pode levar até um minuto (SupportAssistant::DEADLINE_SECONDS): o limite do trabalho é maior que o
 * padrão da fila.
 */
class AnswerWhatsAppReply implements ShouldQueue
{
    use Queueable;

    public int $tries = 2;

    public array $backoff = [60];

    public int $timeout = 120;

    public function __construct(public int $replyId) {}

    public function handle(WhatsAppInbound $inbound): void
    {
        if ($reply = WhatsappReply::find($this->replyId)) {
            $inbound->answer($reply);
        }
    }
}
