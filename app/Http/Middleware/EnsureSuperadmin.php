<?php

namespace App\Http\Middleware;

use App\Services\Auth\TwoFactor;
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
        // Verificação em duas etapas obrigatória (com o app autenticador): sem ela, a área não abre e a pessoa vai ativar
        // em Segurança.
        if (TwoFactor::missing($user)) {
            if ($request->expectsJson() && ! $request->header('X-Inertia')) {
                abort(403, 'Ative a verificação em duas etapas com o app autenticador em Configurações › Segurança para abrir o Superadmin.');
            }

            return redirect()->route('settings.security')->with('error', 'Ative a verificação em duas etapas com o app autenticador para abrir o Superadmin.');
        }
        if ($module) {
            abort_unless(feature('superadmin.'.$module, $user), 403, 'Módulo desativado.');
        }
        Tenant::clear();

        return $next($request);
    }
}
