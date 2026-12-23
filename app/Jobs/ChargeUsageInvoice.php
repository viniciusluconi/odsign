<?php

namespace App\Jobs;

use App\Services\Billing\UsageCharging;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/** Uma tentativa de cobrar a fatura do uso (UsageCharging). Sem repetição pela fila: a próxima hora fica na própria fatura. */
class ChargeUsageInvoice implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    /** As chamadas ao Asaas desta tentativa, com a do cartão (60 s) e as conferências antes e depois dela. */
    public int $timeout = 200;

    public function __construct(public int $invoiceId) {}

    public function handle(UsageCharging $charging): void
    {
        $charging->attempt($this->invoiceId);
    }
}
