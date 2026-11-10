<?php

use App\Http\Middleware\AuthenticateToken;
use App\Http\Middleware\EnsureFeature;
use App\Http\Middleware\EnsureInstalled;
use App\Http\Middleware\EnsurePhoneVerified;
use App\Http\Middleware\EnsureSuperadmin;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\SetTenant;
use App\Services\Storage\DocumentStorageException;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\SubstituteBindings;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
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
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
        // Armazenamento de documentos (S3) fora do ar numa ação de formulário: volta para a tela com o erro em toast
        // (nada foi gravado). Downloads e API seguem como 503 com a mensagem.
        $exceptions->render(function (DocumentStorageException $e, Request $request) {
            if ($request->header('X-Inertia') && ! $request->isMethod('GET')) {
                return back()->with('error', $e->getMessage());
            }
        });
    })->create();
