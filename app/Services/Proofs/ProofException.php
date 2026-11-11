<?php

namespace App\Services\Proofs;

/**
 * Falha ao emitir ou conferir uma prova. `transient` = vale tentar de novo (rede, tempo esgotado, serviço fora do
 * ar, limite de requisições); caso contrário a prova fica com falha e o motivo aparece para reprocessar à mão.
 * A mensagem vai para a tela e o banco: nunca inclua segredos.
 */
class ProofException extends \RuntimeException
{
    public function __construct(string $message, public readonly bool $transient = false, ?\Throwable $previous = null)
    {
        parent::__construct($message, 0, $previous);
    }

    public static function transient(string $message, ?\Throwable $previous = null): self
    {
        return new self($message, true, $previous);
    }
}
