<?php

use App\Http\Middleware\AuthenticateToken;
use App\Http\Middleware\EnsureFeature;
use App\Http\Middleware\EnsureInstalled;
use App\Http\Middleware\EnsurePhoneVerified;
use App\Http\Middleware\EnsureSuperadmin;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\SetTenant;
use App\Http\Middleware\SiteHeaders;
use App\Services\Storage\DocumentStorageException;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Foundation\Http\HealthCheck;
use Illuminate\Foundation\Http\Middleware\PreventRequestsDuringMaintenance;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Support\Facades\Route;
use Symfony\Component\HttpKernel\Exception\MethodNotAllowedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        // Site (odsign.com.br) e central de ajuda (docs.odsign.com.br) primeiro: são rotas por domínio, com um
        // "pega-tudo" no fim de cada grupo, para que nenhuma rota do app responda nesses domínios. Depois, como antes:
        // API, /up e as rotas do app (que respondem em qualquer outro domínio, como app.odsign.com.br).
        using: function () {
            if (config('site.enabled')) {
                Route::middleware('site')->domain(config('site.domain'))->name('site.')->group(base_path('routes/site.php'));
                Route::middleware('site')->domain(config('site.docs_domain'))->name('docs.')->group(base_path('routes/docs.php'));
            }
            // Domínio curto dos links da assinatura (ods.li): só redirecionamentos para o app (routes/short.php).
            if (trim((string) config('site.short_domain')) !== '') {
                Route::middleware('site')->domain(config('site.short_domain'))->name('short.')->group(base_path('routes/short.php'));
            }
            Route::middleware('api')->prefix('api')->group(base_path('routes/api.php'));
            Route::get('/up', HealthCheck::class);
            Route::middleware('web')->group(base_path('routes/web.php'));
        },
        commands: __DIR__.'/../routes/console.php',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        PreventRequestsDuringMaintenance::except('/up');
        // Site e ajuda: sem sessão, cookies, CSRF nem tenant (páginas públicas e cacheáveis).
        $middleware->group('site', [SubstituteBindings::class, SiteHeaders::class]);
        // Atrás do proxy reverso (Caddy) — respeita X-Forwarded-Proto/Host para gerar URLs https.
        $middleware->trustProxies(at: '*');
        $middleware->web(append: [
            EnsureInstalled::class,
            SetTenant::class,
            HandleInertiaRequests::class,
        ]);
        // O escopo por conta precisa existir antes do route model binding (isolamento entre contas).
        $middleware->prependToPriorityList(before: SubstituteBindings::class, prepend: SetTenant::class);
        $middleware->validateCsrfTokens(except: ['webhooks/*']);
        $middleware->alias([
            'superadmin' => EnsureSuperadmin::class,
            'feature' => EnsureFeature::class,
            'tenant' => SetTenant::class,
            'auth.token' => AuthenticateToken::class,
            'phone.verified' => EnsurePhoneVerified::class,
        ]);
        $middleware->prependToPriorityList(before: SubstituteBindings::class, prepend: AuthenticateToken::class);
        $middleware->redirectGuestsTo(fn () => route('login'));
        $middleware->redirectUsersTo(fn () => route('home'));
    })
    ->withSchedule(function (Schedule $schedule): void {
        $schedule->command('envelopes:process-schedules')->hourly();
        $schedule->command('billing:suspend-overdue')->dailyAt('03:00');
        // Situação dos modelos e números do WhatsApp também sem webhook (o webhook atualiza na hora).
        $schedule->command('whatsapp:sync')->hourly();
        // Jornadas de relacionamento (boas-vindas, ativação, limite do plano, pedido): descobre e envia as etapas vencidas.
        $schedule->command('whatsapp:journeys')->everyFiveMinutes()->withoutOverlapping();
        // Assistente do WhatsApp: lembrete único de inatividade e encerramento dos atendimentos parados; de madrugada, a
        // referência do produto refeita a partir do código (só as áreas que mudaram).
        $schedule->command('whatsapp:assistant-followups')->everyFiveMinutes()->withoutOverlapping();
        $schedule->command('assistant:reference')->dailyAt('05:00')->withoutOverlapping()->runInBackground();
        // Lembretes de cobrança por SMS às 09:00 de Brasília (12:00 UTC); de hora em hora, saldo dos provedores de SMS
        // e, na SMS Mais, as situações que não chegaram pelo webhook e as respostas.
        $schedule->command('billing:sms-reminders')->dailyAt('12:00');
        $schedule->command('sms:sync')->hourly();
        $schedule->command('signup:prune')->dailyAt('04:00');
        // Sino: convites pelo celular que não chegaram e certificado do selo vencendo; de madrugada, a limpeza (90 dias).
        $schedule->command('notifications:sweep')->everyFiveMinutes()->withoutOverlapping();
        $schedule->command('notifications:prune')->dailyAt('04:30');
        // Provas pendentes (carimbo FreeTSA e selo) sem tentativa recente voltam para a fila.
        $schedule->command('proofs:sweep')->everyTenMinutes()->withoutOverlapping();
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
                return response()->json(['message' => $e->getPrevious() instanceof ModelNotFoundException ? 'Envelope não encontrado.' : 'Endpoint não encontrado. Confira o método e o caminho na referência da API.'], 404, $e->getHeaders());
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
    })->create();
