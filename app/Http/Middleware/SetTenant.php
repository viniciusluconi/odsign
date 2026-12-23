<?php

namespace App\Http\Middleware;

use App\Http\Controllers\Auth\LoginController;
use App\Support\Tenant;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Define a conta corrente e barra o usuário bloqueado e a conta suspensa pela equipe. A que está sem plano em dia entra: só o
 * envio para (Account::sendingPaused).
 */
class SetTenant
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if ($user) {
            if (! $user->isActive()) {
                $refusal = $user->signInRefusal() ?? 'suspensa';
                Auth::guard('web')->logout();
                $request->session()->invalidate();

                return redirect()->route('login')->with('error', LoginController::NOTICES[$refusal] ?? LoginController::NOTICES['suspensa']);
            }
            Tenant::set($user->account_id);
        }

        return $next($request);
    }
}
