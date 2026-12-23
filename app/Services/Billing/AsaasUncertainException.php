<?php

namespace App\Services\Billing;

use RuntimeException;

/** O Asaas não respondeu (ou respondeu 5xx) a um pedido que pode ter sido feito lá: não é recusa nem confirmação, e só se repete depois de conferir. */
class AsaasUncertainException extends RuntimeException {}
