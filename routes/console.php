<?php

use App\Models\OauthClient;
use App\Models\User;
use App\Services\Ai\UploadedReadings;
use App\Services\Auth\TwoFactor;
use App\Services\Billing\BillingReminders;
use App\Services\Billing\BillingService;
use App\Services\Billing\FreePlanService;
use App\Services\Billing\PlanCancellation;
use App\Services\Billing\PlanChange;
use App\Services\Billing\TrialService;
use App\Services\Billing\UsageBilling;
use App\Services\Billing\UsageCharging;
use App\Services\Billing\UsageClosing;
use App\Services\Docs\OpenApiSpec;
use App\Services\Identity\IdDocumentService;
use App\Services\Links\ShortUrls;
use App\Services\Mobile\ReviewAccount;
use App\Services\Notifications\EnvelopeAlerts;
use App\Services\Notifications\NotificationCenter;
use App\Services\Notifications\PlatformAlerts;
use App\Services\OAuth\OAuthServer;
use App\Services\Proofs\ProofManager;
use App\Services\Proofs\Seal\DevPki;
use App\Services\Proofs\SealService;
use App\Services\SignupService;
use App\Services\Sms\SmsProviders;
use App\Services\Sms\SmsService;
use App\Services\SystemInfo;
use App\Services\WhatsApp\Qr\QrConnection;
use App\Services\WhatsApp\WhatsAppService;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;

// Quem perdeu o celular e os códigos de recuperação: o suporte desativa a verificação em duas etapas depois de conferir a
// identidade por fora (fica no log de atividades). Com SUPERADMIN_TWO_FACTOR=true, o Superadmin ativa de novo ao entrar.
Artisan::command('user:two-factor-off {email}', function (TwoFactor $twoFactor, string $email) {
    $user = User::where('email', mb_strtolower(trim($email)))->first();
    if (! $user || ! TwoFactor::enabled($user)) {
        $this->error($user ? 'A verificação em duas etapas já está desativada.' : 'Usuário não encontrado.');

        return 1;
    }
    $twoFactor->disable($user, 'support');
    $this->info("Verificação em duas etapas desativada para {$user->email}.");

    return 0;
})->purpose('Desativa a verificação em duas etapas de um usuário (perdeu o celular e os códigos)');

Artisan::command('billing:suspend-overdue', function (BillingService $billing) {
    $days = (int) config('services.asaas.overdue_days', 0);
    $this->info('Contas suspensas: '.$billing->suspendOverdue($days));
})->purpose('Suspende contas com cobranças vencidas há mais de N dias (0 desliga)');

Artisan::command('billing:pending-orders', function (BillingService $billing) {
    $r = $billing->sweepOrders();
    $this->info("Pedidos: {$r['found']} achado(s) no Asaas e {$r['expired']} não pago(s) cancelado(s).");
})->purpose('Pedidos de plano: confere no Asaas os que ficaram sem resposta e cancela os não pagos há mais de 7 dias');

Artisan::command('whatsapp:sync', function (WhatsAppService $whatsapp) {
    if (! $whatsapp->configured()) {
        $this->info('WhatsApp não configurado.');

        return;
    }
    $snapshot = $whatsapp->refreshSnapshot();
    $this->info('Modelos: '.$whatsapp->syncTemplates().' · números: '.count($snapshot['numbers']).($snapshot['error'] ? ' · erro: '.$snapshot['error'] : ''));
})->purpose('Atualiza modelos, números e situação da conta WhatsApp Business da plataforma');

Artisan::command('billing:trials {--end-only : Só encerra, sem o aviso de que está acabando}', function (TrialService $trials) {
    $r = $trials->sweep((bool) $this->option('end-only'));
    $this->info("Teste grátis: {$r['reminded']} aviso(s) de fim e {$r['ended']} teste(s) encerrado(s).");
})->purpose('Teste grátis dos planos: avisa os administradores 3 dias antes do fim e encerra os testes que acabaram');

Artisan::command('billing:canceled-plans {--end-only : Só encerra, sem o aviso de que está acabando}', function (PlanCancellation $plans) {
    $r = $plans->sweep((bool) $this->option('end-only'));
    $this->info("Planos cancelados: {$r['reminded']} aviso(s) de fim e {$r['ended']} encerrado(s).");
})->purpose('Planos cancelados pelo cliente: avisa os administradores 3 dias antes do fim do período pago e encerra os que acabaram');

Artisan::command('billing:plan-changes', function (PlanChange $changes) {
    $this->info('Mudanças de plano que começaram: '.$changes->apply());
})->purpose('Mudança para um plano menor marcada pela conta: passa a valer no próximo vencimento');

// As tabelas do uso entram com a migration, e as rotinas podem começar antes dela.
Artisan::command('billing:usage-close', function (UsageClosing $closing) {
    if (! UsageBilling::installed()) {
        return;
    }
    $r = $closing->run();
    $this->info("Pague pelo uso: {$r['closed']} fatura(s) fechada(s) e {$r['failed']} conta(s) com falha.");
})->purpose('Fecha as faturas do Pague pelo uso e do excedente dos meses que já terminaram (repetir não muda nada)');

Artisan::command('billing:usage-charge', function (UsageCharging $charging) {
    if (UsageBilling::installed()) {
        $this->info('Faturas do uso mandadas para a cobrança: '.$charging->due());
    }
})->purpose('Cobra no cartão guardado as faturas do uso que estão na hora: dia 1º às 9h, novas tentativas e conferências');

// Os links curtos também entram com a migration.
Artisan::command('links:renew', function (ShortUrls $links) {
    if (ShortUrls::installed()) {
        $this->info('Finais personalizados na conta do mês: '.$links->renew());
    }
})->purpose('Pague pelo uso: põe na conta do mês cada final personalizado de link curto (repetir não cobra de novo)');

Artisan::command('links:check', function (ShortUrls $links) {
    if (ShortUrls::installed()) {
        $r = $links->recheck();
        $this->info("Links curtos: {$r['checked']} conferido(s) e {$r['blocked']} bloqueado(s).");
    }
})->purpose('Confere no Google Web Risk os links curtos e o próprio domínio, e bloqueia o que ficou perigoso');

Artisan::command('billing:free-plans {--end-only : Só encerra, sem o aviso de que está acabando}', function (FreePlanService $free) {
    $r = $free->sweep((bool) $this->option('end-only'));
    $this->info("Plano gratuito: {$r['reminded']} aviso(s) de fim e {$r['ended']} encerrado(s).");
})->purpose('Plano gratuito (uma vez por conta, sem renovação): avisa os administradores 3 dias antes do fim e no encerramento');

// WhatsApp por QR Code: relê a sessão, o bloqueio temporário e a cota do número (só leitura; nunca reinicia nem pareia)
// e avisa o Superadmin quando a sessão cai.
Artisan::command('whatsapp:qr-check', function (QrConnection $qr) {
    if (! $qr->configured() || (! $qr->active() && ! $qr->paired())) {
        return;
    }
    $state = $qr->refresh();
    $this->info('Sessão: '.($state['status']).($state['error'] ? ' · erro: '.$state['error'] : ''));
    if ($state['stores']) {
        $this->warn('O WAHA guarda as mensagens que passam por este número. Desconecte e conecte de novo em Superadmin › WhatsApp › Conexão: o que ele guardou sai, e nada mais fica.');
    }
})->purpose('Confere o número do WhatsApp por QR Code');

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

Artisan::command('notifications:sweep', function (EnvelopeAlerts $envelopes, PlatformAlerts $platform) {
    $this->info('Sino: '.($envelopes->deliveryFailures() + $envelopes->stillWaiting()).' aviso(s) de convite não entregue · '.$platform->sealExpiring().' do certificado do selo · '.$platform->failedJobs().' de jobs com falha.');
})->purpose('Sino: avisos pelo WhatsApp ou SMS que não chegaram ou esperam na fila, certificado do selo perto de vencer e jobs com falha na fila');

// Fora do agendador, que pode ser o que parou: quem chama é o timer do servidor (scripts/security-monitor.sh).
Artisan::command('system:check', function (SystemInfo $info) {
    // Sem registro (a troca de versão limpa o cache), a contagem começa agora: se o agendador não voltar, a próxima vez já diz.
    $info->scheduler()['ok'] === null && rescue(fn () => Cache::add(SystemInfo::SCHEDULER_SEEN, now()->getTimestamp()), report: false);
    $problems = array_filter(['Fila' => $info->queue(), 'Agendador' => $info->scheduler()], fn (array $s) => $s['ok'] === false);
    foreach ($problems as $name => $state) {
        $this->error("{$name}: {$state['error']}");
    }
    $problems ?: $this->info('Fila e agendador em dia.');

    return $problems ? 1 : 0;
})->purpose('Confere se a fila e o agendador estão rodando (código 1 se não estiverem)');

Artisan::command('system:prune', function () {
    $cache = config('cache.stores.'.config('cache.default'));
    $expired = ($cache['driver'] ?? null) === 'database'
        ? DB::connection($cache['connection'] ?? null)->table($cache['table'] ?? 'cache')->where('expiration', '<=', now()->getTimestamp())->delete() : 0;
    $this->callSilently('queue:prune-failed', ['--hours' => 24 * 30]);
    $this->callSilently('auth:clear-resets');
    // O que um processo interrompido deixou para trás, sem cifra: as cópias de documentos (od*), as fotos e as imagens que o
    // DomPDF e o TCPDF abrem para montar os PDFs e os envios recebidos pela metade (php*). Nenhum trabalho passa de minutos.
    $files = 0;
    $ours = '/^(?:od[a-z].{6,}|__tcpdf_.+|[a-z]+_dompdf_.+|dompdf-font-.+|cpdf_.+|php[A-Za-z0-9]{6,})$/';
    foreach (array_filter(scandir(sys_get_temp_dir()) ?: [], fn (string $name) => preg_match($ours, $name)) as $name) {
        $path = sys_get_temp_dir().'/'.$name;
        if ((str_starts_with($name, 'od') || ! is_dir($path)) && @filemtime($path) < now()->subHours(3)->getTimestamp()) {
            $files += (int) (is_dir($path) ? File::deleteDirectory($path) : @unlink($path));
        }
    }
    // Documentos que os apps mandaram para a IA ler e que uma fila parada deixou para trás.
    $files += app(UploadedReadings::class)->prune();
    $this->info("Limpeza: {$expired} linha(s) do cache e {$files} temporário(s).");
})->purpose('Apaga o que só cresce: cache vencido, falhas da fila com mais de 30 dias, links de senha vencidos e temporários');

Artisan::command('identity:prune {--limite=500 : Quantas fotos no máximo nesta vez}', function (IdDocumentService $photos) {
    ['erased' => $erased, 'left' => $left] = $photos->forgetUnsigned(max(1, (int) $this->option('limite')));
    $message = "Fotos de quem não assinou: {$erased} apagada(s), {$left} para as próximas noites.";
    $erased || $left ? Log::info($message) : null;
    $this->info($message);
})->purpose('Apaga as fotos do documento pessoal e as selfies de quem não assinou, 30 dias depois da recusa, da anulação ou do vencimento');

Artisan::command('notifications:prune', function (NotificationCenter $center) {
    $this->info('Notificações removidas: '.$center->prune().' (mais de '.NotificationCenter::RETENTION_DAYS.' dias).');
})->purpose('Remove as notificações do sino com mais de 90 dias');

Artisan::command('signup:prune', function (SignupService $signups) {
    $this->info('Cadastros não concluídos removidos: '.$signups->prune());
})->purpose('Remove cadastros públicos não concluídos com mais de 7 dias');

Artisan::command('api:spec {--check : Só confere se docs/openapi.yaml está em dia (código 1 se não estiver)}', function () {
    $file = base_path('docs/openapi.yaml');
    $yaml = OpenApiSpec::repositoryYaml();
    if ($this->option('check')) {
        $ok = is_file($file) && file_get_contents($file) === $yaml;
        $ok ? $this->info('docs/openapi.yaml em dia.') : $this->error('docs/openapi.yaml desatualizado: rode php artisan api:spec.');

        return $ok ? 0 : 1;
    }
    file_put_contents($file, $yaml);
    $this->info('docs/openapi.yaml gravado ('.number_format(strlen($yaml) / 1024, 1).' KB). O mesmo contrato é servido em '.rtrim((string) config('app.url'), '/').'/api/openapi.yaml.');
})->purpose('Grava docs/openapi.yaml a partir do contrato da API (App\Services\Docs\OpenApiSpec)');

Artisan::command('proofs:sweep', function (ProofManager $proofs) {
    $this->info('Provas pendentes devolvidas à fila: '.$proofs->sweep());
})->purpose('Reenfileira carimbos do tempo e selos pendentes sem tentativa recente');

Artisan::command('ios:review-account {--email= : E-mail de login (padrão: revisao-apple@odsign.com.br)} {--senha : Gera uma nova senha} {--plano= : Plano da cortesia (padrão: Business)}', function (ReviewAccount $review) {
    try {
        $result = $review->ensure((string) ($this->option('email') ?: ReviewAccount::EMAIL), (bool) $this->option('senha'), (string) ($this->option('plano') ?: ReviewAccount::PLAN));
    } catch (InvalidArgumentException $e) {
        $this->error($e->getMessage());

        return 1;
    }
    $user = $result['user'];
    $this->info($result['created'] ? 'Conta de demonstração criada.' : 'Conta de demonstração pronta para a revisão.');
    $this->line("Conta: {$user->account->name} (#{$user->account_id}), cortesia do plano {$user->account->plan?->name}");
    $this->line("E-mail: {$user->email}");
    $this->line($result['password'] ? "Senha: {$result['password']}" : 'Senha: a mesma de antes (--senha gera outra).');
    if ($result['examples']) {
        $this->line("Envelopes de exemplo criados: {$result['examples']}");
    }
    $this->line(($result['task'] ? 'Novo documento' : 'Documento').' aguardando a assinatura do revisor: '.ReviewAccount::TASK);
    $this->line('E-mail e senha vão só para o App Store Connect › Informações para a revisão do app (ios/metadata/revisao.md).');

    return 0;
})->purpose('Cria ou prepara a conta de demonstração da revisão da App Store (app do iPhone)');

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

Artisan::command('oauth:client {name? : Nome do aplicativo, como aparece na tela de consentimento}
    {--redirect=* : Endereço de retorno exato (repita a opção para mais de um)}
    {--scopes= : Escopos separados por vírgula (padrão: todos)}
    {--events-url= : URL dos eventos do aplicativo (opcional; gera o segredo dos eventos)}
    {--provision : Permite ao aplicativo criar contas pelo /oauth/provision (hoje só o Orvya)}
    {--logo= : URL https do logotipo} {--homepage= : Página do aplicativo} {--privacy= : Política de privacidade} {--terms= : Termos de uso}
    {--list : Lista os aplicativos cadastrados}
    {--rotate= : client_id do aplicativo cujo segredo será trocado}
    {--allow-provision= : client_id do aplicativo que passa a criar contas pelo /oauth/provision}
    {--deny-provision= : client_id do aplicativo que deixa de criar contas}', function () {
    if ($this->option('list')) {
        $clients = OauthClient::withCount(['connections' => fn ($q) => $q->whereNull('revoked_at')])->orderBy('name')->get();
        $this->table(['Aplicativo', 'client_id', 'Ativo', 'Cria contas', 'Conexões', 'Retorno', 'Eventos'], $clients->map(fn (OauthClient $c) => [
            $c->name, $c->client_id, $c->active ? 'sim' : 'não', $c->can_provision ? 'sim' : 'não', $c->connections_count, implode("\n", $c->redirect_uris ?? []), $c->events_url ?? '—',
        ]));

        return 0;
    }
    foreach (['allow-provision' => true, 'deny-provision' => false] as $option => $allowed) {
        if (! ($id = $this->option($option))) {
            continue;
        }
        $client = OauthClient::where('client_id', $id)->first();
        if (! $client) {
            $this->error('Aplicativo não encontrado.');

            return 1;
        }
        $client->update(['can_provision' => $allowed]);
        $this->info("Aplicativo {$client->name} ".($allowed ? 'passa a criar' : 'deixa de criar').' contas pelo /oauth/provision.');

        return 0;
    }
    if ($id = $this->option('rotate')) {
        $client = OauthClient::where('client_id', $id)->first();
        if (! $client) {
            $this->error('Aplicativo não encontrado.');

            return 1;
        }
        $this->warn('Novo client_secret (mostrado só agora; o anterior parou de valer): '.$client->rotateSecret());

        return 0;
    }
    // Endereços públicos em https (http só para localhost, no desenvolvimento), sem usuário, senha nem fragmento.
    $url = function (?string $value, bool $local = false): ?string {
        $parts = $value !== null ? parse_url($value) : false;
        $scheme = strtolower((string) ($parts['scheme'] ?? ''));
        $host = strtolower((string) ($parts['host'] ?? ''));
        $ok = is_array($parts) && $host !== '' && ! isset($parts['user']) && ! isset($parts['pass']) && ! isset($parts['fragment'])
            && ($scheme === 'https' || ($local && $scheme === 'http' && in_array($host, ['localhost', '127.0.0.1'], true)));

        return $ok ? $value : null;
    };
    $name = trim((string) $this->argument('name'));
    $redirects = array_values(array_unique(array_filter((array) $this->option('redirect'))));
    $scopes = $this->option('scopes') ? array_values(array_unique(array_map('trim', explode(',', (string) $this->option('scopes'))))) : array_keys(OAuthServer::SCOPES);
    $errors = array_filter([
        $name === '' || mb_strlen($name) > 100 ? 'Informe o nome do aplicativo (até 100 caracteres).' : null,
        ! $redirects ? 'Informe ao menos um --redirect.' : null,
        array_filter($redirects, fn ($r) => $url($r, true) === null) ? 'Endereço de retorno inválido: use https (http só para localhost), sem fragmento.' : null,
        array_diff($scopes, array_keys(OAuthServer::SCOPES)) ? 'Escopo desconhecido. Use: '.implode(', ', array_keys(OAuthServer::SCOPES)).'.' : null,
        $this->option('events-url') && $url($this->option('events-url')) === null ? 'URL dos eventos inválida: use https.' : null,
        array_filter(['logo', 'homepage', 'privacy', 'terms'], fn ($o) => $this->option($o) && $url($this->option($o)) === null) ? 'Logotipo e páginas precisam ser endereços https.' : null,
    ]);
    if ($errors) {
        foreach ($errors as $error) {
            $this->error($error);
        }

        return 1;
    }
    [$client, $secret, $eventsSecret] = OauthClient::register([
        'name' => $name, 'redirect_uris' => $redirects, 'scopes' => $scopes, 'events_url' => $this->option('events-url') ?: null,
        'can_provision' => (bool) $this->option('provision'),
        'logo_url' => $this->option('logo') ?: null, 'homepage_url' => $this->option('homepage') ?: null,
        'privacy_url' => $this->option('privacy') ?: null, 'terms_url' => $this->option('terms') ?: null,
    ]);
    $this->info("Aplicativo {$client->name} cadastrado.");
    $this->line('client_id: '.$client->client_id);
    $this->warn('client_secret (mostrado só agora): '.$secret);
    if ($eventsSecret) {
        $this->warn('Segredo dos eventos do aplicativo (mostrado só agora): '.$eventsSecret);
    }
    $this->line('Guarde os segredos no cofre do aplicativo. Ativar e desativar: Superadmin › Integrações › Aplicativos OAuth.');

    return 0;
})->purpose('Cadastra um aplicativo OAuth (aplicativos conectados), lista os cadastrados ou troca o segredo');
