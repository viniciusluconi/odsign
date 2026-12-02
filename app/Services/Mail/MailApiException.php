<?php

namespace App\Services\Mail;

use RuntimeException;

/** Erro da Mail API da Hostinger com a mensagem em português e o status HTTP que a tela deve receber. */
class MailApiException extends RuntimeException
{
    public function __construct(public readonly int $status, string $message)
    {
        parent::__construct($message);
    }
}
