<?php

namespace App\Services\Mail;

use RuntimeException;

/**
 * Falha no envio pela Mail API. `$notSent`: com certeza não saiu. Só nesse caso ela vira MailApiNotSentException, e o SMTP
 * de reserva entra no lugar sem risco de a mensagem chegar duas vezes.
 */
class MailApiTransportException extends RuntimeException
{
    public function __construct(string $message, public readonly bool $notSent, public readonly int $status = 0)
    {
        parent::__construct($message);
    }

    public function forMailer(): \Throwable
    {
        return $this->notSent ? new MailApiNotSentException($this->getMessage(), $this->status) : $this;
    }
}
