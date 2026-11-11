<?php

namespace App\Http\Middleware;

use App\Services\PhoneVerification;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Antes de liberar o app, o usuário confirma o celular com um código enviado pelo WhatsApp ou por SMS da
 * plataforma. Só vale quando o Superadmin deixou a confirmação obrigatória e o envio do código está pronto (sem
 * canal configurado ninguém fica preso). Superadmins e o "acessar como" não passam pela exigência.
 */
class EnsurePhoneVerified
{
    public function __construct(protected PhoneVerification $verification) {}

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if (! $user || $user->phone_verified_at || $user->is_superadmin || $request->session()->has('impersonator_id')
            || $request->routeIs('logout', 'impersonate.stop', 'phone.*') || ! $this->verification->required()) {
            return $next($request);
        }
        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            abort(403, 'Confirme seu celular para continuar.');
        }

        return redirect()->guest(route('phone.show'));
    }
}
