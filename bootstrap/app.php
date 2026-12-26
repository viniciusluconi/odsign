<?php

use App\Http\Controllers\Mobile\AssetLinksController;
use App\Http\Controllers\Mobile\SiteAssociationController;
use App\Http\Middleware\AppHeaders;
use App\Http\Middleware\AuthenticateToken;
use App\Http\Middleware\CompleteForm;
use App\Http\Middleware\ComposeAccents;
use App\Http\Middleware\EnsureAppVersion;
use App\Http\Middleware\EnsureFeature;
use App\Http\Middleware\EnsureInstalled;
use App\Http\Middleware\EnsurePhoneVerified;
use App\Http\Middleware\EnsureSuperadmin;
use App\Http\Middleware\EnsureTokenScope;
use App\Http\Middleware\ExpireImpersonation;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\ReadOnlyImpersonation;
use App\Http\Middleware\RecordAccess;
use App\Http\Middleware\RetiredFirebaseSession;
use App\Http\Middleware\ScanUploads;
use App\Http\Middleware\SetTenant;
use App\Http\Middleware\SuperadminViteDevServer;
use App\Http\Middleware\ThrottleEachRoute;
use App\Http\Middleware\ValidText;
use App\Models\ActivityLog;
use App\Models\ApiToken;
use App\Models\AppLogin;
use App\Models\Contact;
use App\Models\DeletedEnvelopeSend;
use App\Models\Document;
use App\Models\EmailCode;
use App\Models\ErasedDocument;
use App\Models\ErasedPayment;
use App\Models\FreeLinkUse;
use App\Models\OauthAuthorization;
use App\Models\OauthRefreshToken;
use App\Models\SmsCode;
use App\Models\SmsMessage;
use App\Models\WebhookDelivery;
use App\Models\WhatsappCode;
use App\Models\WhatsappMessage;
use App\Models\WhatsappWindow;
use App\Services\Storage\DocumentStorageException;
use App\Services\SystemInfo;
use App\Support\ErrorPage;
use App\Support\Hosting;
use App\Support\Queues;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Contracts\Auth\Middleware\AuthenticatesRequests;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Foundation\Http\HealthCheck;
use Illuminate\Foundation\Http\Middleware\PreventRequestsDuringMaintenance;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Route;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\MethodNotAllowedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        // Rotas por domínio primeiro, cada grupo com um "pega-tudo" no fim, para que nenhuma rota do app responda nesses
        // domínios; depois, API, /up e as rotas do app (que respondem em qualquer outro domínio, como app.odsign.com.br).
        // O site e a central de ajuda ficam fora deste app (consomem a API pública: routes/api.php).
        using: function () {
            // Domínio curto (ods.li): só redireciona, sem sessão, cookie, CSRF nem conta (routes/short.php). Sem o domínio, não existe.
            if (filled(config('site.short_domain'))) {
                Route::middleware(AppHeaders::class)->domain(config('site.short_domain'))->name('short.')->group(base_path('routes/short.php'));
            }
            // Verificação pública no domínio próprio (verificar.odsign.com.br), com o grupo 'web' e o próprio "pega-tudo";
            // sem o domínio, em /verificar no APP_URL (routes/verify.php).
            if (filled(config('site.verify_domain'))) {
                Route::middleware('web')->domain(config('site.verify_domain'))->group(base_path('routes/verify.php'));
            } else {
                Route::middleware('web')->prefix('verificar')->group(base_path('routes/verify.php'));
            }
            Route::middleware('api')->prefix('api')->group(base_path('routes/api.php'));
            // Troca de código, renovação e revogação do OAuth (aplicativos conectados): servidor a servidor, sem sessão.
            Route::middleware('api')->group(base_path('routes/oauth.php'));
            Route::get('/up', HealthCheck::class);
            // Universal Links do app do iPhone (endereços de envelope abrem no app); sem o Team ID, 404.
            Route::get('/.well-known/apple-app-site-association', SiteAssociationController::class)->name('mobile.aasa');
            // App Links do app Android (o mesmo papel no Android); sem o certificado do app, 404.
            Route::get('/.well-known/assetlinks.json', AssetLinksController::class)->name('mobile.assetlinks');
            Route::middleware('web')->group(base_path('routes/web.php'));
        },
        commands: __DIR__.'/../routes/console.php',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Antes de tudo: nenhum texto fora do UTF-8 chega ao resto do app.
        $middleware->prepend(ValidText::class);
        PreventRequestsDuringMaintenance::except('/up');
        // Um formulário maior que o PHP lê volta com o motivo, em vez de seguir com o que coube.
        $middleware->appendToGroup('web', [CompleteForm::class, ScanUploads::class]);
        $middleware->appendToGroup('api', [CompleteForm::class, ScanUploads::class]);
        // Atrás do proxy reverso: do que ele repassa, só o IP, o host, a porta e o protocolo. O caminho dos links é sempre o do app.
        $middleware->trustProxies(at: '*', headers: Request::HEADER_X_FORWARDED_FOR | Request::HEADER_X_FORWARDED_HOST | Request::HEADER_X_FORWARDED_PORT | Request::HEADER_X_FORWARDED_PROTO);
        // Registros de acesso do Marco Civil (IP, porta, rota e usuário), em todas as rotas, depois da resposta.
        $middleware->append(RecordAccess::class);
        // Acento separado da letra (texto colado do Mac) vira uma letra só, em todo texto que chega.
        $middleware->append(ComposeAccents::class);
        // AppHeaders na frente do grupo: o Authenticate sobe na ordem de prioridade e, depois dele, o redirecionamento de
        // quem não entrou saía sem os cabeçalhos (nem o X-Robots-Tag).
        $middleware->web(prepend: [AppHeaders::class], append: [
            EnsureInstalled::class,
            // Quem ainda traz o cookie da sessão do Firebase passa à do ODSign (transição, até janeiro de 2027).
            RetiredFirebaseSession::class,
            ExpireImpersonation::class,
            ReadOnlyImpersonation::class,
            SuperadminViteDevServer::class,
            SetTenant::class,
            HandleInertiaRequests::class,
        ]);
        // O escopo por conta precisa existir antes do route model binding (isolamento entre contas).
        $middleware->prependToPriorityList(before: SubstituteBindings::class, prepend: SetTenant::class);
        $middleware->validateCsrfTokens(except: ['webhooks/*', 'email/descadastrar/*']);
        // A chave do HMR vai pura no cookie: o nginx do host compara o valor (SuperadminViteDevServer). O passe da manutenção
        // é conferido antes da descriptografia (PreventRequestsDuringMaintenance) e já sai assinado com o segredo dela.
        $middleware->encryptCookies(except: [SuperadminViteDevServer::COOKIE, 'laravel_maintenance']);
        $middleware->alias([
            'superadmin' => EnsureSuperadmin::class,
            'feature' => EnsureFeature::class,
            'tenant' => SetTenant::class,
            'auth.token' => AuthenticateToken::class,
            'scope' => EnsureTokenScope::class,
            'phone.verified' => EnsurePhoneVerified::class,
            'throttle' => ThrottleEachRoute::class,
        ]);
        $middleware->prependToPriorityList(before: SubstituteBindings::class, prepend: AuthenticateToken::class);
        // A versão mínima dos apps (Fase 4) vem antes do token: a versão antiga sempre recebe a mensagem para atualizar.
        $middleware->prependToPriorityList(before: AuthenticateToken::class, prepend: EnsureAppVersion::class);
        // Antes do Authenticate: a sessão reaberta pelo cookie antigo do Firebase já chega a ele com a pessoa.
        $middleware->prependToPriorityList(before: AuthenticatesRequests::class, prepend: RetiredFirebaseSession::class);
        $middleware->redirectGuestsTo(fn () => route('login'));
        $middleware->redirectUsersTo(fn () => route('home'));
    })
    ->withSchedule(function (Schedule $schedule): void {
        // Sinal de vida do agendador (Superadmin › Painel e scripts/security-monitor.sh).
        $schedule->call(fn () => Cache::forever(SystemInfo::SCHEDULER_SEEN, now()->getTimestamp()))->everyMinute()->name('system:scheduler');
        // O que só cresce e não serve mais: cache vencido, falhas antigas da fila, links de senha vencidos e temporários.
        $schedule->command('system:prune')->hourlyAt(20);
        $schedule->command('envelopes:process-schedules')->hourly();
        $schedule->command('billing:suspend-overdue')->dailyAt('03:00');
        // Plano menor marcado pela conta: começa à meia-noite de Brasília do dia do vencimento.
        $schedule->command('billing:plan-changes')->dailyAt('03:00')->withoutOverlapping();
        // Pague pelo uso e excedente: o mês fecha às 0h05 de Brasília do dia 1º (todo dia, para o que tiver ficado); a cobrança sai às
        // 9h, e a rotina também confere as que ficaram sem resposta e faz as novas tentativas.
        $schedule->command('billing:usage-close')->dailyAt('03:05')->withoutOverlapping();
        $schedule->command('billing:usage-charge')->everyTenMinutes()->withoutOverlapping();
        // Links curtos: o mês de cada final personalizado do Pague pelo uso, logo depois da virada, e a conferência dos destinos no Google.
        $schedule->command('links:renew')->dailyAt('03:10')->withoutOverlapping();
        $schedule->command('links:check')->hourlyAt(40)->withoutOverlapping();
        // Pedidos de plano sem resposta do Asaas ou não pagos (7 dias depois do vencimento, saem aqui e lá).
        $schedule->command('billing:pending-orders')->hourlyAt(25)->withoutOverlapping();
        // Situação dos modelos e números do WhatsApp também sem webhook (o webhook atualiza na hora).
        $schedule->command('whatsapp:sync')->hourly();
        // WhatsApp por QR Code: situação da sessão e limites do número também sem o webhook.
        $schedule->command('whatsapp:qr-check')->everyFiveMinutes()->withoutOverlapping();
        // Conversa aberta na Cloud API: o número (em hash) e a hora da última mensagem somem 24 h depois.
        $schedule->command('model:prune', ['--model' => [WhatsappWindow::class]])->hourly();
        // Lembretes de cobrança por SMS às 09:00 de Brasília (12:00 UTC); de hora em hora, saldo dos provedores de SMS
        // e, na SMS Mais, as situações que não chegaram pelo webhook e as respostas.
        $schedule->command('billing:sms-reminders')->dailyAt('12:00');
        // Teste grátis, dias grátis do plano gratuito e planos cancelados pelo cliente: terminam à meia-noite de Brasília
        // (03:00 UTC), no fim do último dia; às 9h saem os avisos, o de encerramento e o de 3 dias antes.
        foreach (['billing:trials', 'billing:free-plans', 'billing:canceled-plans'] as $command) {
            $schedule->command($command, ['--end-only'])->dailyAt('03:00')->withoutOverlapping();
            $schedule->command($command)->dailyAt('12:00')->withoutOverlapping();
        }
        $schedule->command('sms:sync')->hourly();
        $schedule->command('signup:prune')->dailyAt('04:00');
        // Logins do app do celular e pedidos de autorização
        // OAuth com mais de um dia; tokens do app do celular parados há 180 dias, access tokens OAuth vencidos e refresh
        // tokens vencidos, gastos ou revogados; envios de envelopes excluídos de meses que já não contam no limite; códigos
        // de verificação com mais de 30 dias; pagamentos de contas excluídas com mais de 5 anos; SHA-256 de documentos excluídos com mais de 10;
        // contas vencidas dos links grátis do site. Históricos (23/12/2026): entregas de webhook com mais de 90 dias; mensagens do
        // WhatsApp e SMS e registro de atividades com mais de 1 ano (a trilha do envelope é outra tabela e não sai).
        $schedule->command('model:prune', ['--model' => [
            AppLogin::class, ApiToken::class, OauthAuthorization::class, OauthRefreshToken::class, DeletedEnvelopeSend::class,
            EmailCode::class, SmsCode::class, WhatsappCode::class, WebhookDelivery::class, SmsMessage::class, WhatsappMessage::class, ActivityLog::class, ErasedPayment::class, ErasedDocument::class, FreeLinkUse::class,
        ]])->dailyAt('04:10');
        // Fotos do documento pessoal e selfies de quem não assinou, 30 dias depois do fim do envelope, em lotes por noite.
        $schedule->command('identity:prune')->dailyAt('04:20')->withoutOverlapping();
        // Sino: convites pelo celular que não chegaram e certificado do selo vencendo; de madrugada, a limpeza (90 dias).
        $schedule->command('notifications:sweep')->everyFiveMinutes()->withoutOverlapping();
        $schedule->command('notifications:prune')->dailyAt('04:30');
        // Provas pendentes (carimbo do tempo e selo) sem tentativa recente voltam para a fila.
        $schedule->command('proofs:sweep')->everyTenMinutes()->withoutOverlapping();

        // Hospedagem compartilhada (HOSTING=shared, docs/hostinger.md): sem workers permanentes nem agentes do systemd,
        // o cron da hospedagem chama este agendador a cada minuto e ele roda as filas (cada execução por até
        // hosting.queue_max_time segundos; a seguinte só começa quando a anterior termina): dois workers da default
        // (avisos, para um lote de e-mails não segurar os outros) e um da slow e, com ela vazia, da webhooks
        // (App\Support\Queues). Roda também o agente da hospedagem (troca de versão) e o backup diário do banco às
        // 06:00 UTC (03:00 de Brasília), como na VPS.
        if (Hosting::shared()) {
            $max = '--max-time='.max(10, (int) config('hosting.queue_max_time', 55));
            foreach (['default-1', 'default-2'] as $name) {
                $schedule->command('queue:work', ['--queue='.Queues::CODES.',default', '--name='.$name, '--tries=3', '--sleep=1', $max])->everyMinute()->withoutOverlapping(10)->runInBackground();
            }
            $schedule->command('queue:work', ['--queue='.Queues::SLOW.','.Queues::WEBHOOKS, '--tries=3', '--timeout=200', '--sleep=2', $max])->everyMinute()->withoutOverlapping(10)->runInBackground();
            $schedule->exec('bash '.escapeshellarg(base_path('scripts/hostinger/agent.sh')))->everyMinute()->withoutOverlapping(60)->runInBackground();
            $schedule->exec('bash '.escapeshellarg(base_path('scripts/hostinger/backup-db.sh')))->dailyAt('06:00')->withoutOverlapping(60)->runInBackground();
        }
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // Dados do cartão da página de pagamento nunca voltam para a sessão (old input).
        $exceptions->dontFlash(['card_number', 'card_expiry', 'card_cvv', 'card_name']);
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
        // API: mensagens em português e sem nomes internos (classe do model, caminho da rota). Os códigos e os
        // cabeçalhos (Allow, Retry-After, X-RateLimit-*) continuam os do Laravel.
        $exceptions->render(function (NotFoundHttpException $e, Request $request) {
            if ($request->is('api/*') && ($e->getPrevious() instanceof ModelNotFoundException || $e->getMessage() === '' || str_starts_with($e->getMessage(), 'The route '))) {
                $missing = $e->getPrevious() instanceof ModelNotFoundException ? $e->getPrevious()->getModel() : null;
                $message = match (true) {
                    $missing === null => 'Endpoint não encontrado. Confira o método e o caminho na referência da API.',
                    // Modelo que não existe ou é de outra conta (o binding `{template}` só resolve modelos da conta).
                    $request->is('api/*/templates/*') => 'Modelo não encontrado.',
                    $missing === Contact::class => 'Contato não encontrado.',
                    $missing === Document::class => 'Documento não encontrado.',
                    default => 'Envelope não encontrado.',
                };

                return response()->json(['message' => $message], 404, $e->getHeaders());
            }
        });
        $exceptions->render(function (MethodNotAllowedHttpException $e, Request $request) {
            if ($request->is('api/*')) {
                return response()->json(['message' => 'Método não aceito neste endpoint. Aceitos: '.($e->getHeaders()['Allow'] ?? '').'.'], 405, $e->getHeaders());
            }
        });
        $exceptions->render(function (ThrottleRequestsException $e, Request $request) {
            if ($request->is('api/*')) {
                $wait = (int) ($e->getHeaders()['Retry-After'] ?? 60);

                return response()->json(['message' => "Limite de requisições atingido. Tente de novo em {$wait} s."], 429, $e->getHeaders());
            }
        });
        // Armazenamento de documentos (S3) fora do ar numa ação de formulário: volta para a tela com o erro em toast
        // (nada foi gravado). Downloads e API seguem como 503 com a mensagem.
        $exceptions->render(function (DocumentStorageException $e, Request $request) {
            if ($request->header('X-Inertia') && ! $request->isMethod('GET')) {
                return back()->with('error', $e->getMessage());
            }
        });
        // Telas: páginas de erro em português (App\Support\ErrorPage), no lugar das do Laravel em inglês.
        $exceptions->respond(fn (Response $response, Throwable $e, Request $request) => ErrorPage::respond($response, $e, $request));
    })->create();
