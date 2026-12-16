<?php

namespace App\Http\Middleware;

use App\Services\Mobile\AppVersions;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Atualização obrigatória dos apps do celular (AppVersions, Fase 4): abaixo da versão mínima da plataforma, a rota do app
 * responde 403 com `code: inactive` (a tela cheia que todas as versões publicadas já mostram, com Tentar de novo e Sair),
 * `update: true` e a mensagem para atualizar na loja.
 */
class EnsureAppVersion
{
    public function __construct(protected AppVersions $versions) {}

    public function handle(Request $request, Closure $next): Response
    {
        if ($outdated = $this->versions->outdated($request)) {
            return response()->json([
                'message' => AppVersions::message($outdated['platform']),
                'code' => 'inactive',
                'update' => true,
                'minimum' => $outdated['minimum'],
            ], 403);
        }

        return $next($request);
    }
}
