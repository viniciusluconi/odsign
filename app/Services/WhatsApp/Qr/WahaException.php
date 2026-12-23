<?php

namespace App\Services\WhatsApp\Qr;

use RuntimeException;

/**
 * Erro do WAHA (WhatsApp por QR Code). $status: o HTTP da resposta (0 = sem resposta). $restriction: 463 (o WhatsApp
 * bloqueou por um tempo o envio a contatos novos) ou 475 (o número atingiu a cota de mensagens): nos dois, insistir
 * piora a situação do número, por isso o envio para (QrConnection::pause) e o código vai pela reserva. $unconfirmed: o WAHA
 * recebeu o pedido e não respondeu, ou respondeu sem o ID da mensagem; ela pode ter saído e não é mandada de novo.
 * $sessionDown: o número não está conectado agora; o aviso espera na fila.
 */
class WahaException extends RuntimeException
{
    public function __construct(string $message, public readonly int $status = 0, public readonly ?int $restriction = null, public readonly bool $noWhatsApp = false, public readonly bool $unconfirmed = false, public readonly bool $sessionDown = false)
    {
        parent::__construct($message);
    }

    /** Rede, tempo esgotado ou erro do servidor do WAHA: a fila tenta de novo. */
    public function transient(): bool
    {
        return ! $this->restriction && ! $this->noWhatsApp && ! $this->unconfirmed && ($this->status === 0 || $this->status === 429 || $this->status >= 500);
    }

    /** Mensagem para a pessoa (sem detalhes técnicos). */
    public function publicMessage(): string
    {
        return $this->noWhatsApp ? 'Este celular não tem WhatsApp. Confira o número.' : 'O envio pelo WhatsApp não está disponível no momento. Tente mais tarde ou fale com o suporte.';
    }

    /** Erro 463/475 no texto da resposta do WAHA ("server returned error 463"). */
    public static function restrictionIn(string $text): ?int
    {
        return preg_match('/\b(463|475)\b/', $text, $m) ? (int) $m[1] : null;
    }
}
