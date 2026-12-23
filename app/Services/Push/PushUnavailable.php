<?php

namespace App\Services\Push;

use RuntimeException;

/** Falha passageira da Apple ou do Google (fora do ar, sobrecarga, token de acesso vencido): vale tentar o push de novo. */
class PushUnavailable extends RuntimeException {}
