<?php

namespace App\Http\Middleware;

use Illuminate\Routing\Middleware\ThrottleRequests;

/**
 * O limite por minuto (`throttle:20,1`) de cada rota conta só os pedidos dela. O do Laravel soma, numa conta só por pessoa ou
 * por endereço de rede, os de todas as rotas com limite: vinte pesquisas em um minuto bloqueavam o Lembrar, e quem assinava ao
 * lado, o código de quem entrava. Os limites com nome (AppServiceProvider) já têm a própria conta.
 */
class ThrottleEachRoute extends ThrottleRequests
{
    protected function resolveRequestSignature($request)
    {
        return sha1(parent::resolveRequestSignature($request).'|'.$request->method().' '.$request->route()->uri());
    }
}
