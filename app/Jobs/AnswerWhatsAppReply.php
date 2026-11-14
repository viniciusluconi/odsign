<?php

namespace App\Jobs;

use App\Models\WhatsappReply;
use App\Services\WhatsApp\AssistantBusyException;
use App\Services\WhatsApp\WhatsAppInbound;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;

/**
 * Responde em segundo plano a uma mensagem recebida (o webhook da Meta precisa de resposta rápida). Com o assistente
 * de IA, a resposta leva até cerca de um minuto (SupportAssistant::DEADLINE_SECONDS, com o limite imposto em cada
 * chamada ao modelo): o limite do trabalho é maior que o padrão da fila.
 *
 * Conversa travada por outra resposta da IA ou pelo lembrete (AssistantBusyException): volta para a fila em BUSY_DELAY
 * segundos, sem contar como erro, nas primeiras BUSY_RETRIES tentativas (cobrem a trava inteira, que vale
 * SupportAssistant::LOCK_SECONDS); depois, segue sem a IA. Erro de verdade: uma nova tentativa depois de
 * 60 s ($maxExceptions), mesmo depois das voltas pela trava. Tempo esgotado: falha na hora ($failOnTimeout). Ao
 * desistir (failed), a mensagem que ficou sem resposta recebe a confirmação automática e a equipe, o aviso
 * (WhatsAppInbound::giveUp).
 *
 * Fila própria (QUEUE), atendida só pelo worker queue-assistant (docker-compose.yml): e-mails e envios da fila default
 * não esperam a IA, e a IA não espera por eles. A conexão segue a padrão (database; sync nos testes).
 */
class AnswerWhatsAppReply implements ShouldQueue
{
    use Queueable;

    public const QUEUE = 'assistant';

    /** Espera na fila antes de tentar de novo com a conversa travada. */
    public const BUSY_DELAY = 15;

    /**
     * Tentativas que voltam para a fila com a conversa travada: cada volta espera SupportAssistant::LOCK_WAIT_SECONDS
     * pela trava e BUSY_DELAY na fila, e as 9 somam mais que a trava inteira (SupportAssistant::LOCK_SECONDS).
     */
    public const BUSY_RETRIES = 9;

    /** A primeira, as voltas pela trava e a nova tentativa depois de um erro de verdade. */
    public int $tries = self::BUSY_RETRIES + 2;

    /** Erros de verdade antes de desistir: uma nova tentativa, como antes das voltas pela trava. */
    public int $maxExceptions = 2;

    public array $backoff = [60];

    /**
     * No pior caso: trava, rodadas com o limite imposto (cerca de 90 s), envio à Meta e, se ele falhar, a confirmação
     * automática (cerca de 135 s). O worker queue-assistant tem --timeout 160 e stop_grace_period 170 s, e o
     * retry_after da fila (210 s) fica acima dos dois.
     */
    public int $timeout = 150;

    /** Estourou o tempo: falha na hora (sem voltar depois do retry_after), com a confirmação e o aviso (failed). */
    public bool $failOnTimeout = true;

    public function __construct(public int $replyId)
    {
        $this->onQueue(self::QUEUE);
    }

    public function handle(WhatsAppInbound $inbound): void
    {
        $reply = WhatsappReply::find($this->replyId);
        if (! $reply) {
            return;
        }
        try {
            $inbound->answer($reply);
        } catch (AssistantBusyException) {
            // Conversa travada por outra resposta ou pelo lembrete: tenta de novo daqui a pouco, sem contar como erro.
            if ($this->attempts() <= self::BUSY_RETRIES) {
                $this->release(self::BUSY_DELAY);

                return;
            }
            // Travada demais: segue sem a IA (confirmação automática e aviso à equipe).
            $inbound->giveUp($reply);
        }
    }

    /** A fila desistiu (erro, tempo esgotado ou tentativas esgotadas): confirmação e aviso se a mensagem ficou sem resposta. */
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
