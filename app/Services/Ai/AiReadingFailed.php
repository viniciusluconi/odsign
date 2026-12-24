<?php

namespace App\Services\Ai;

/** A leitura pela IA não deu certo. A mensagem vai para o registro do Superadmin, nunca com nada do documento. */
class AiReadingFailed extends \RuntimeException
{
    /** O motivo que vai para o registro: a frase desta falha ou só o tipo do erro inesperado, cuja mensagem pode citar o documento. */
    public static function reason(\Throwable $e): string
    {
        return $e instanceof self ? $e->getMessage() : 'Erro inesperado: '.class_basename($e);
    }
}
