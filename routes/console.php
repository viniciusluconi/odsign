<?php

use App\Services\Billing\BillingReminders;
use App\Services\Billing\BillingService;
use App\Services\Proofs\ProofManager;
use App\Services\Proofs\Seal\DevPki;
use App\Services\Proofs\SealService;
use App\Services\SignupService;
use App\Services\Sms\SmsProviders;
use App\Services\Sms\SmsService;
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

Artisan::command('billing:sms-reminders', function (BillingReminders $reminders) {
    $sent = $reminders->run();
    $this->info("Lembretes por SMS: {$sent['before']} antes do vencimento, {$sent['overdue']} em atraso.");
})->purpose('Envia os lembretes de cobrança por SMS (antes do vencimento e em atraso)');

Artisan::command('sms:sync', function (SmsService $sms) {
    $any = false;
    foreach (SmsProviders::PROVIDERS as $key => $def) {
        if (! $sms->providers()->client($key)->hasKey()) {
            continue;
        }
        $any = true;
        $snapshot = $sms->refreshSnapshot($key);
        $this->info($def['label'].': saldo '.($snapshot['balance'] ?? '—').(isset($snapshot['routes']) ? ' · rotas: '.count($snapshot['routes']) : '').($snapshot['error'] ? ' · erro: '.$snapshot['error'] : ''));
    }
    if (! $any) {
        $this->info('SMS não configurado.');

        return;
    }
    $this->info('Situações atualizadas pela consulta: '.$sms->syncStatuses().' · respostas: '.$sms->syncReplies());
})->purpose('Atualiza saldo e rotas dos provedores de SMS e, na SMS Mais, as situações sem webhook e as respostas');

Artisan::command('signup:prune', function (SignupService $signups) {
    $this->info('Cadastros não concluídos removidos: '.$signups->prune());
})->purpose('Remove cadastros públicos não concluídos com mais de 7 dias');

Artisan::command('proofs:sweep', function (ProofManager $proofs) {
    $this->info('Provas pendentes devolvidas à fila: '.$proofs->sweep());
})->purpose('Reenfileira carimbos FreeTSA e selos pendentes sem tentativa recente');

Artisan::command('seal:dev-credential {--cnpj=} {--password=senha-dev-123} {--out=}', function (DevPki $pki) {
    if (app()->environment('production')) {
        $this->error('Recusado em produção: a credencial de desenvolvimento é fictícia e a raiz dela nunca é confiável aqui.');

        return 1;
    }
    $cnpj = preg_replace('/\D/', '', (string) ($this->option('cnpj') ?: SealService::operatorCnpj() ?: DevPki::DEFAULT_CNPJ));
    $out = $this->option('out') ?: storage_path('app/seal-dev');
    $files = $pki->generate($out.'/pki', $cnpj, (string) $this->option('password'));
    @mkdir(config('proofs.seal.dev_roots_dir'), 0700, true);
    copy($files['root.crt'], rtrim(config('proofs.seal.dev_roots_dir'), '/').'/dev-root.crt');
    $this->warn('CREDENCIAL DE DESENVOLVIMENTO (fictícia, não é ICP-Brasil, só vale fora de produção).');
    $this->line('PFX: '.$files['seal.p12'].' · senha: '.$this->option('password').' · CNPJ: '.$cnpj);
    $this->line('LCRs e AIA ficam em '.DevPki::HOST.' (endereço fictício): sirva '.$out.'/pki por HTTP ou use os testes automatizados.');
})->purpose('Gera uma PKI fictícia de desenvolvimento para testar o selo (recusado em produção)');
