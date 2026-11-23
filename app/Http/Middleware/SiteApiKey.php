<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Pedidos do site (odsign.com.br e a central de ajuda, que ficam fora deste app) à API pública que muda alguma coisa:
 * contato, chat do atendimento e medição. Só com a chave compartilhada (cabeçalho X-Site-Key, SITE_API_KEY). Sem a chave
 * configurada aqui, 503; chave errada ou ausente, 401. Respostas sempre em JSON e fora de cache.
 */
class SiteApiKey
{
    public function handle(Request $request, Closure $next): Response
    {
        $request->headers->set('Accept', 'application/json');
        $key = (string) config('site.key');
        if ($key === '') {
            return response()->json(['message' => 'A integração com o site não está configurada.'], 503, ['Cache-Control' => 'no-store, private']);
        }
        if (! hash_equals($key, (string) $request->header('X-Site-Key'))) {
            return response()->json(['message' => 'Chave do site inválida.'], 401, ['Cache-Control' => 'no-store, private']);
        }

        $response = $next($request);
        $response->headers->set('Cache-Control', 'no-store, private');

        return $response;
    }

    /** IP de quem está no site (X-Visitor-Ip, repassado pelo site); sem ele ou inválido, o do pedido. */
    public static function visitorIp(Request $request): string
    {
        $ip = trim((string) $request->header('X-Visitor-Ip'));

        return filter_var($ip, FILTER_VALIDATE_IP) ? $ip : (string) $request->ip();
    }

    /** Navegador de quem está no site (X-Visitor-Agent), até 500 caracteres. */
    public static function visitorAgent(Request $request): ?string
    {
        $agent = mb_substr(trim((string) $request->header('X-Visitor-Agent')), 0, 500);

        return $agent !== '' ? $agent : null;
    }
}
