<?php

namespace App\Services\Billing;

use RuntimeException;

/** O Asaas não respondeu (ou respondeu 5xx) a uma operação que pode ter sido processada lá: não repetir sem conferir. */
class AsaasUncertainException extends RuntimeException {}
