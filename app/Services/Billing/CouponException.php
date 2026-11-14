<?php

namespace App\Services\Billing;

use RuntimeException;

/** Cupom que não pode ser usado agora; a mensagem vai direto para a pessoa (campo do cupom na página de pagamento). */
class CouponException extends RuntimeException {}
