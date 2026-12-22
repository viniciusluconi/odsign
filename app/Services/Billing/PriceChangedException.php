<?php

namespace App\Services\Billing;

use RuntimeException;

/** O valor que a pessoa viu e confirmou não é mais o do plano: nada foi cobrado, e ela confere o novo antes de pagar. */
class PriceChangedException extends RuntimeException
{
    public function __construct(float $value, bool $withCoupon)
    {
        parent::__construct('O preço deste plano mudou para '.PlanCatalog::money($value).($withCoupon ? ' com o cupom' : '').'. Confira e confirme de novo.');
    }
}
