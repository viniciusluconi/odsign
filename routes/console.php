<?php

use App\Services\Billing\BillingService;
use App\Services\WhatsApp\WhatsAppService;
use Illuminate\Support\Facades\Artisan;

Artisan::command('billing:suspend-overdue', function (BillingService $billing) {
    $days = (int) config('services.asaas.overdue_days', 0);
    $this->info('Contas suspensas: '.$billing->suspendOverdue($days));
})->purpose('Suspende contas com cobranças vencidas há mais de N dias (0 desliga)');

Artisan::command('whatsapp:sync', function (WhatsAppService $whatsapp) {
    if (! $whatsapp->configured()) {
        $this->info('WhatsApp não configurado.');

        return;
    }
    $snapshot = $whatsapp->refreshSnapshot();
    $this->info('Modelos: '.$whatsapp->syncTemplates().' · números: '.count($snapshot['numbers']).($snapshot['error'] ? ' · erro: '.$snapshot['error'] : ''));
})->purpose('Atualiza modelos, números e situação da conta WhatsApp Business da plataforma');
