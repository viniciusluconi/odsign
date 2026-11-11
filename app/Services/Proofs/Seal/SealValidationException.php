<?php

namespace App\Services\Proofs\Seal;

/** Certificado de selo recusado; `check` diz qual conferência falhou (senha, chave, cnpj, validade, cadeia, revogação, política...). */
class SealValidationException extends \RuntimeException
{
    public function __construct(public readonly string $check, string $message, public readonly array $report = [])
    {
        parent::__construct($message);
    }
}
