<?php

namespace App\Http\Controllers\OAuth;

use App\Http\Controllers\Controller;
use App\Services\OAuth\OAuthError;
use App\Services\OAuth\OAuthProvisioning;
use App\Services\OAuth\OAuthServer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Pontos do servidor de autorização chamados pelo aplicativo, servidor a servidor (sem sessão, cookie nem CSRF): o
 * /oauth/token (troca do código e renovação), o /oauth/provision (criação da conta pelo aplicativo), o /oauth/revoke
 * (RFC 7009) e os metadados (RFC 8414). Toda resposta com token sai com no-store.
 */
class TokenController extends Controller
{
    public function __construct(protected OAuthServer $server, protected OAuthProvisioning $provisioning) {}

    /** POST /oauth/token */
    public function token(Request $request): JsonResponse
    {
        try {
            $client = $this->server->authenticateClient($request);
            $input = $request->request->all();
            $body = match ($request->request->get('grant_type')) {
                'authorization_code' => $this->server->exchangeCode($client, $input),
                'refresh_token' => $this->server->refresh($client, $input),
                null, '' => throw OAuthError::token('invalid_request', 'Informe o grant_type.'),
                default => throw OAuthError::token('unsupported_grant_type', 'Use grant_type=authorization_code ou refresh_token.'),
            };
        } catch (OAuthError $e) {
            return $e->toResponse();
        }

        return response()->json($body, 200, OAuthServer::NO_STORE, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    /**
     * POST /oauth/provision: o aplicativo com permissão de provisão cria a conta no ODSign com os dados do cadastro
     * dele e recebe os tokens da conexão, sem a tela de consentimento (App\Services\OAuth\OAuthProvisioning).
     */
    public function provision(Request $request): JsonResponse
    {
        try {
            $client = $this->server->authenticateClient($request);
            $body = $this->provisioning->provision($client, $request->request->all());
        } catch (OAuthError $e) {
            return $e->toResponse();
        }

        return response()->json($body, 200, OAuthServer::NO_STORE, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    /** POST /oauth/revoke: sempre 200 para token desconhecido (RFC 7009 §2.2). */
    public function revoke(Request $request): JsonResponse
    {
        try {
            $client = $this->server->authenticateClient($request);
            $this->server->revoke($client, $request->request->all());
        } catch (OAuthError $e) {
            return $e->toResponse();
        }

        return response()->json((object) [], 200, OAuthServer::NO_STORE);
    }

    /** GET /.well-known/oauth-authorization-server */
    public function metadata(): JsonResponse
    {
        return response()->json(array_filter($this->server->metadata(), fn ($v) => $v !== null), 200, ['Cache-Control' => 'public, max-age=3600'], JSON_UNESCAPED_SLASHES);
    }
}
