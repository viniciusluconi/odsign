<?php

namespace App\Http\Middleware;

use App\Support\SuperadminModules;
use App\Support\Tenant;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Painel Superadmin do app do iPhone (02/12/2026): só o Superadmin completo (todos os módulos), pelo token do aparelho,
 * e sem o escopo por conta (o token fica preso à conta do Superadmin).
 */
class EnsureAppSuperadmin
{
    public function handle(Request $request, Closure $next): Response
    {
        abort_unless(SuperadminModules::full($request->user()), 403, 'Disponível só para o Superadmin com todos os módulos.');
        Tenant::clear();

        return $next($request);
    }
}
