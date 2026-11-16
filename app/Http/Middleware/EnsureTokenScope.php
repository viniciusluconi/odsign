<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Escopo exigido pela rota da API v1 (`scope:envelopes:write`), conferido no access token de um aplicativo conectado
 * (App\Services\OAuth\OAuthServer::SCOPES). O token pessoal vale por todos os escopos. Sem o escopo, 403 com
 * `code: insufficient_scope` e o WWW-Authenticate do RFC 6750 §3.1.
 */
class EnsureTokenScope
{
    public function handle(Request $request, Closure $next, string $scope): Response
    {
        $scopes = $request->attributes->get('token_scopes');
        if (is_array($scopes) && ! in_array($scope, $scopes, true)) {
            return response()->json([
                'message' => "Este aplicativo não tem permissão para esta operação (escopo {$scope}). Conecte de novo autorizando a permissão.",
                'code' => 'insufficient_scope',
            ], 403, ['WWW-Authenticate' => 'Bearer error="insufficient_scope", scope="'.$scope.'"']);
        }

        return $next($request);
    }
}
