<?php

namespace App\Services\Mail;

use Symfony\Component\Mailer\Exception\TransportException;

/** Envio pela Mail API que com certeza não saiu: o HostingerTransport tenta o SMTP de reserva. */
class MailApiNotSentException extends TransportException
{
    public function __construct(string $message, public readonly int $status = 0)
    {
        parent::__construct($message);
    }
}
