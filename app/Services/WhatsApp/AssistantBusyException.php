<?php

namespace App\Services\WhatsApp;

use RuntimeException;

/**
 * A conversa estava travada por outra resposta da IA ou pelo lembrete de inatividade (SupportAssistant::answer devolveu
 * busy): a mensagem ficou sem resposta, sem ser marcada, e a fila tenta de novo daqui a pouco (AnswerWhatsAppReply).
 */
class AssistantBusyException extends RuntimeException
{
    public function __construct(public readonly int $replyId)
    {
        parent::__construct("A conversa do WhatsApp está ocupada: a resposta à mensagem {$replyId} tenta de novo.");
    }
}
