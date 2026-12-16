<?php

namespace App\Http\Middleware;

use App\Models\ApiToken;
use App\Services\Firebase\FirebaseDeviceSessions;
use App\Support\Tenant;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Token da API: `auth.token` aceita o token pessoal, `auth.token:device` o token do aparelho (rotas do app do celular) e
 * `auth.token:personal,oauth` também o access token de um aplicativo conectado (API REST v1). Um tipo não abre as rotas
 * do outro.
 *
 * O token OAuth vale até `expires_at`, só com a conexão ativa e enquanto quem autorizou for administrador da conta; os
 * escopos e a conexão ficam na requisição (EnsureTokenScope e o limitador da API). Conta ou usuário parados respondem
 * 403 com `code` (inactive ou awaiting_plan), sem invalidar a conexão; token inválido, vencido ou revogado, 401 com
 * `WWW-Authenticate: Bearer error="invalid_token"`. O pessoal e o do aparelho seguem como antes.
 */
class AuthenticateToken
{
    public function handle(Request $request, Closure $next, string ...$kinds): Response
    {
        $kinds = $kinds ?: ['personal'];
        $bearer = in_array('oauth', $kinds, true);
        $plain = $request->bearerToken();
        $token = $plain ? ApiToken::with('user.account')->where('token_hash', hash('sha256', $plain))->first() : null;
        if (! $token || ! in_array($token->kind, $kinds, true) || ! $token->user) {
            return self::unauthorized($bearer);
        }
        if ($token->isOauth()) {
            $connection = $token->connection()->withoutGlobalScopes()->with('client')->first();
            if (! $token->expires_at || $token->expires_at->isPast() || ! $connection || ! $connection->isActive() || ! $connection->authorizedBy($token->user)) {
                return self::unauthorized(true);
            }
            if (! $token->user->isActive()) {
                $awaiting = (bool) $token->user->account?->awaitingPlan();

                return response()->json($awaiting
                    ? ['message' => 'A conta está aguardando a contratação de um plano no '.config('app.name').'. Um administrador da conta precisa contratar um plano para voltar a usar a API.', 'code' => 'awaiting_plan']
                    : ['message' => 'O acesso a esta conta está suspenso no momento. Fale com um administrador da conta.', 'code' => 'inactive'], 403);
            }
            // O uso da conexão (Aplicativos conectados) é gravado no máximo uma vez por minuto, sem eventos.
            if (! $connection->last_used_at || $connection->last_used_at->lt(now()->subMinute())) {
                $connection->newQueryWithoutScopes()->whereKey($connection->id)->update(['last_used_at' => now()]);
            }
            $request->attributes->set('oauth_connection', $connection);
        } elseif (! $token->user->account_id || ! $token->user->isActive()) {
            // A API é sempre de uma conta: sem ela (ex.: Superadmin da plataforma) não haveria escopo do tenant.
            // No app, a conta ou o usuário parado não desconecta o aparelho: o app mostra o aviso e volta quando reativar.
            return $token->kind === 'device' && $token->user->account_id
                ? response()->json(['message' => 'O acesso a esta conta está suspenso no momento. Fale com o administrador da conta.', 'code' => 'inactive'], 403)
                : self::unauthorized($bearer);
        }
        // Aparelho com a sessão do Firebase (Fase 3): o token só vale com o ID token do Firebase. O app renova e repete.
        if ($token->kind === 'device' && ! app(FirebaseDeviceSessions::class)->check($request, $token, $token->user)) {
            return response()->json(['message' => 'Sua sessão precisa ser renovada.', 'code' => 'firebase_session'], 401);
        }
        $token->forceFill(['last_used_at' => now()])->saveQuietly();
        Auth::setUser($token->user);
        Tenant::set($token->user->account_id);
        $request->attributes->set('api_token', $token);
        // Escopos do aplicativo conectado; null = todos (token pessoal e do aparelho).
        $request->attributes->set('token_scopes', $token->isOauth() ? ($token->scopes ?? []) : null);

        return $next($request);
    }

    /** 401 de sempre; nas rotas que aceitam OAuth, com o WWW-Authenticate do RFC 6750 §3.1. */
    protected static function unauthorized(bool $bearer): JsonResponse
    {
        return response()->json(['message' => 'Não autenticado.'], 401, $bearer ? ['WWW-Authenticate' => 'Bearer error="invalid_token"'] : []);
    }
}
