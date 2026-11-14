<?php

namespace App\Services\Billing;

use RuntimeException;

/**
 * O Asaas respondeu com erro (4xx ou 5xx; sem resposta, `status` = 0). Quem chama distingue a recusa de uma regra do
 * Asaas (4xx: não adianta repetir) da falta de resposta (0 ou 5xx: tentar de novo). A mensagem é a do RuntimeException
 * de sempre (sem a API key).
 */
class AsaasRequestException extends RuntimeException
{
    public function __construct(string $message, public readonly int $status = 0)
    {
        parent::__construct($message);
    }

    /** Recusa definitiva do Asaas (regra de negócio, registro inexistente): repetir não muda. */
    public function refused(): bool
    {
        return $this->status >= 400 && $this->status < 500 && $this->status !== 429;
    }
}
