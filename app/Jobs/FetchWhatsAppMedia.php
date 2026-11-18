<?php

namespace App\Jobs;

use App\Models\WhatsappReply;
use App\Services\WhatsApp\WhatsAppChat;
use App\Support\Queues;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Baixa da Meta o arquivo recebido no WhatsApp (imagem, vídeo, áudio, documento, figurinha) assim que a mensagem chega
 * e guarda a cópia cifrada para o Chat: a Meta só guarda os arquivos recebidos por 7 dias.
 */
class FetchWhatsAppMedia implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public array $backoff = [60, 600];

    public int $timeout = 120;

    public function __construct(public int $replyId)
    {
        $this->onQueue(Queues::SLOW);
    }

    public function handle(WhatsAppChat $chat): void
    {
        if ($reply = WhatsappReply::find($this->replyId)) {
            $chat->fetchMedia($reply, retry: true);
        }
    }
}
