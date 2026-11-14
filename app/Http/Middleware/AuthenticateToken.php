<?php

namespace App\Http\Middleware;

use App\Models\ApiToken;
use App\Support\Tenant;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Token da API: `auth.token` aceita o token pessoal (API REST v1) e `auth.token:device`, o token do aparelho (rotas do
 * app do celular). Um não abre as rotas do outro.
 */
class AuthenticateToken
{
    public function handle(Request $request, Closure $next, string $kind = 'personal'): Response
    {
        $plain = $request->bearerToken();
        $token = $plain ? ApiToken::with('user.account')->where('token_hash', hash('sha256', $plain))->first() : null;
        if (! $token || $token->kind !== $kind || ! $token->user) {
            return response()->json(['message' => 'Não autenticado.'], 401);
        }
        // A API é sempre de uma conta: sem ela (ex.: Superadmin da plataforma) não haveria escopo do tenant.
        if (! $token->user->account_id || ! $token->user->isActive()) {
            // No app, a conta ou o usuário parado não desconecta o aparelho: o app mostra o aviso e volta quando reativar.
            return $kind === 'device' && $token->user->account_id
                ? response()->json(['message' => 'O acesso a esta conta está suspenso no momento. Fale com o administrador da conta.', 'code' => 'inactive'], 403)
                : response()->json(['message' => 'Não autenticado.'], 401);
        }
        $token->forceFill(['last_used_at' => now()])->saveQuietly();
        Auth::setUser($token->user);
        Tenant::set($token->user->account_id);
        $request->attributes->set('api_token', $token);

        return $next($request);
    }
}
