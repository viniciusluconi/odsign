<?php

namespace App\Services\Billing;

use App\Models\Subscription;
use RuntimeException;

/** O pedido em aberto que ia ser trocado já foi pago: o plano dele está ativo e nada mais é cobrado. */
class OrderPaidException extends RuntimeException
{
    public function __construct(public readonly Subscription $order)
    {
        parent::__construct('O pagamento anterior foi aprovado e o plano '.$order->plan?->name.' já está ativo.');
    }
}
