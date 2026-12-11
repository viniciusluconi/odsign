<?php

namespace App\Services\Ai;

/** A leitura pela IA não deu certo. A mensagem vai para o registro do Superadmin, nunca com nada do documento. */
class AiReadingFailed extends \RuntimeException {}
