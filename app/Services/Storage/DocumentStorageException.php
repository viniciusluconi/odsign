<?php

namespace App\Services\Storage;

use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * Falha do disco de documentos (S3 fora do ar, credencial errada, bucket inexistente, arquivo ausente).
 * A mensagem é genérica e segura para o usuário; o detalhe (sem credenciais) vai para o log.
 * É uma HttpException 503 (e, portanto, RuntimeException): telas mostram o erro em vez de um 500 genérico.
 */
class DocumentStorageException extends HttpException
{
    public function __construct(string $message)
    {
        parent::__construct(503, $message);
    }
}
