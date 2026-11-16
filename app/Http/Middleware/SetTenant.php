<?php

namespace App\Http\Middleware;

use App\Http\Controllers\Auth\LoginController;
use App\Support\AuthDomain;
use App\Support\Tenant;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Define a conta corrente e bloqueia usuários bloqueados ou contas suspensas. Conta suspensa aguardando um plano pago (fim
 * do período grátis ou do teste sem assinatura): o administrador entra só para contratar, ou seja, Plano e cobrança com o
 * pagamento, sair, o chat de ajuda e o sino; o resto leva a Plano e cobrança.
 */
class SetTenant
{
    /** Rotas abertas ao administrador de conta suspensa aguardando um plano pago. */
    // oauth.*: a tela de consentimento mostra ao administrador por que o aplicativo não pode ser conectado (e volta a ele).
    public const AWAITING_PLAN_ROUTES = ['settings.plan', 'settings.plan.*', 'logout', 'support.*', 'notifications.*', 'impersonate.stop', 'oauth.*'];

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if ($user) {
            if (! $user->canSignIn()) {
                $refusal = $user->signInRefusal() ?? 'suspensa';
                Auth::guard('web')->logout();
                $request->session()->invalidate();
                // Com o endereço do login (outra sessão), o aviso vai pela URL.
                if (AuthDomain::enabled()) {
                    return AuthDomain::away(AuthDomain::entryUrl('login', ['aviso' => $refusal]));
                }

                return redirect()->route('login')->with('error', LoginController::NOTICES[$refusal] ?? LoginController::NOTICES['suspensa']);
            }
            Tenant::set($user->account_id);
            if ($user->account?->awaitingPlan() && self::needsLogin($request) && ! $request->routeIs(self::AWAITING_PLAN_ROUTES)) {
                $message = 'A conta está suspensa porque o período grátis terminou. Contrate um plano para reativá-la.';
                if ($request->expectsJson() && ! $request->header('X-Inertia')) {
                    return response()->json(['message' => $message], 403);
                }

                return redirect()->route('settings.plan')->with('error', $message);
            }
        }

        return $next($request);
    }

    /** Rota do app que exige login (as públicas, como o link de assinatura e os webhooks, seguem abertas). */
    protected static function needsLogin(Request $request): bool
    {
        $middleware = $request->route()?->gatherMiddleware() ?? [];

        return collect($middleware)->contains(fn ($m) => is_string($m) && ($m === 'auth' || str_starts_with($m, 'auth:')));
    }
}
