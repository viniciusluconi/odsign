<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * "Acessar como" só consulta (decisão de 23/12/2026): a equipe vê o que a pessoa vê e não grava nada no lugar dela. Todo pedido
 * que muda algo é recusado, em qualquer tela, menos os de ALLOWED. A página de assinatura também não abre: só de abrir, a trilha
 * diria que a pessoa viu o documento.
 */
class ReadOnlyImpersonation
{
    public const MESSAGE = 'O "Acessar como" é só para consulta: nada pode ser feito no lugar do cliente.';

    /**
     * Sair dele e o que não grava nada: a consulta pública, a conferência de um cupom, abrir o sino, que ali não zera o contador
     * (NotificationController), e a tela de conexão, que ali só sabe recusar (AuthorizeController).
     */
    public const ALLOWED = ['impersonate.stop', 'logout', 'verify.*', 'settings.plan.coupon', 'notifications.seen', 'oauth.*'];

    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->hasSession() || ! $request->session()->has('impersonator_id') || $request->routeIs(self::ALLOWED)
            || ($request->isMethodSafe() && ! $request->routeIs('signing.*'))) {
            return $next($request);
        }
        if ($request->header('X-Inertia') && ! $request->isMethodSafe()) {
            return back(303)->with('error', self::MESSAGE);
        }
        abort(403, self::MESSAGE);
    }
}
