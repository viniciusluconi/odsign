<?php

namespace App\Http\Middleware;

use App\Services\Auth\TwoFactor;
use App\Support\SuperadminModules;
use App\Support\Tenant;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Libera a área do Superadmin e remove o escopo por conta. Com módulos (`superadmin:accounts,users`), só para quem tem um
 * deles.
 */
class EnsureSuperadmin
{
    public function handle(Request $request, Closure $next, string ...$modules): Response
    {
        $user = $request->user();
        abort_unless($user && $user->is_superadmin && ! $request->session()->has('impersonator_id'), 403);
        // Verificação em duas etapas obrigatória (app autenticador ou WhatsApp): sem ela, a área não abre e a pessoa vai ativar em Segurança.
        if (TwoFactor::missing($user)) {
            if ($request->expectsJson() && ! $request->header('X-Inertia')) {
                abort(403, 'Ative a verificação em duas etapas em Configurações › Segurança para abrir o Superadmin.');
            }

            return redirect()->route('settings.security')->with('error', 'Ative a verificação em duas etapas para abrir o Superadmin.');
        }
        if ($modules) {
            abort_unless(SuperadminModules::any($user, ...$modules), 403, 'Módulo desativado.');
        }
        Tenant::clear();
        // Todo filtro das listas do Superadmin é um texto só: uma lista no lugar dele no endereço é ignorada.
        if ($request->isMethod('GET')) {
            $request->query->replace(array_filter($request->query->all(), 'is_scalar'));
        }

        return $next($request);
    }
}
