<?php

namespace App\Http\Middleware;

use App\Http\Controllers\ImpersonationController;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * "Acessar como" termina sozinho depois de ImpersonationController::MINUTES minutos: a sessão volta para quem acessava,
 * na tela do Superadmin de onde saiu, com o aviso. Acesso começado antes desta regra conta a partir do primeiro pedido.
 */
class ExpireImpersonation
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->hasSession() && $request->session()->has('impersonator_id')) {
            $started = ImpersonationController::startedAt($request);
            if (! $started) {
                $request->session()->put('impersonation_started_at', now()->toIso8601String());
            } elseif ($started->diffInMinutes(now()) >= ImpersonationController::MINUTES) {
                $redirect = ImpersonationController::end($request, true);
                $message = 'O acesso como outro usuário terminou depois de '.ImpersonationController::MINUTES.' minutos.';
                if ($request->expectsJson() && ! $request->header('X-Inertia')) {
                    return response()->json(['message' => $message], 409);
                }

                return $redirect->with('success', $message);
            }
        }

        return $next($request);
    }
}
