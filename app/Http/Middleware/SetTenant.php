<?php

namespace App\Http\Middleware;

use App\Support\Tenant;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/** Define a conta corrente e bloqueia usuários bloqueados ou contas suspensas. */
class SetTenant
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if ($user) {
            if (! $user->isActive()) {
                Auth::guard('web')->logout();
                $request->session()->invalidate();

                return redirect()->route('login')->with('error', $user->status === 'blocked' ? 'Usuário bloqueado.' : 'Conta suspensa. Fale com o suporte.');
            }
            Tenant::set($user->account_id);
        }

        return $next($request);
    }
}
