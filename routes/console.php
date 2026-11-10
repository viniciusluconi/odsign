<?php

use App\Services\Billing\BillingService;
use Illuminate\Support\Facades\Artisan;

Artisan::command('billing:suspend-overdue', function (BillingService $billing) {
    $days = (int) config('services.asaas.overdue_days', 0);
    $this->info('Contas suspensas: '.$billing->suspendOverdue($days));
})->purpose('Suspende contas com cobranças vencidas há mais de N dias (0 desliga)');
