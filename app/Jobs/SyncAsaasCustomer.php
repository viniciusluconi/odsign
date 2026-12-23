<?php

namespace App\Jobs;

use App\Models\Account;
use App\Services\Billing\AsaasRequestException;
use App\Services\Billing\BillingService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Nome, CPF ou CNPJ e e-mail de cobrança trocados na conta vão para o cliente do Asaas, que emite e envia as cobranças por
 * eles. A conta é lida na hora: várias trocas seguidas mandam sempre a última. Recusado pelo Asaas, repetir não adianta: fica
 * no log.
 */
class SyncAsaasCustomer implements ShouldQueue
{
    use Queueable;

    public int $tries = 5;

    public array $backoff = [60, 600, 3600, 21600];

    public int $timeout = 60;

    public function __construct(public int $accountId) {}

    public function handle(BillingService $billing): void
    {
        $account = Account::find($this->accountId);
        try {
            $account && $billing->syncCustomer($account);
        } catch (AsaasRequestException $e) {
            if (! $e->refused()) {
                throw $e;
            }
            report($e);
        }
    }
}
