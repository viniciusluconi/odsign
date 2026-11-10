<?php

namespace App\Http\Middleware;

use App\Support\Tenant;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Libera a área do Superadmin (e um módulo, se informado) e remove o escopo por conta. */
class EnsureSuperadmin
{
    public function handle(Request $request, Closure $next, ?string $module = null): Response
    {
        $user = $request->user();
        abort_unless($user && $user->is_superadmin && ! $request->session()->has('impersonator_id'), 403);
        if ($module) {
            abort_unless(feature('superadmin.'.$module, $user), 403, 'Módulo desativado.');
        }
        Tenant::clear();

        return $next($request);
    }
}
