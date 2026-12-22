<?php

namespace App\Http\Middleware;

use Illuminate\Routing\Middleware\ThrottleRequests;

/**
 * Limite por minuto de uma rota (throttle:20,1), contado por rota. O do Laravel junta numa conta só tudo o que sai da mesma rede:
 * num escritório, as sessões dos apps de uns, renovadas sozinhas, gastavam as tentativas do código de entrar de outro. Na página
 * de assinatura, conta por link: numa assembleia, muita gente assina pela mesma internet (o teto da rede é o do limitador
 * signing). Entra no lugar do ThrottleRequests pelo AppServiceProvider.
 */
class RouteThrottle extends ThrottleRequests
{
    protected function resolveRequestSignature($request)
    {
        $route = $request->route();
        $link = $route?->named('signing.*') ? (string) $route->parameter('token') : '';

        return sha1(parent::resolveRequestSignature($request).'|'.($route?->getName() ?? $route?->uri()).'|'.$link);
    }
}
