<?php

namespace App\Http\Middleware;

use App\Models\ApiToken;
use App\Support\Tenant;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class AuthenticateToken
{
    public function handle(Request $request, Closure $next): Response
    {
        $plain = $request->bearerToken();
        $token = $plain ? ApiToken::with('user.account')->where('token_hash', hash('sha256', $plain))->first() : null;
        // A API é sempre de uma conta: sem ela (ex.: Superadmin da plataforma) não haveria escopo do tenant.
        if (! $token || ! $token->user || ! $token->user->account_id || ! $token->user->isActive()) {
            return response()->json(['message' => 'Não autenticado.'], 401);
        }
        $token->forceFill(['last_used_at' => now()])->saveQuietly();
        Auth::setUser($token->user);
        Tenant::set($token->user->account_id);

        return $next($request);
    }
}
