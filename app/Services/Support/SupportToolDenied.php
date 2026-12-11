<?php

namespace App\Services\Support;

use RuntimeException;

/** Ferramenta do atendimento recusada: a mensagem vai ao assistente, que explica à pessoa. */
class SupportToolDenied extends RuntimeException {}
