<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Cabeçalhos básicos das telas do app (grupo web): sem adivinhar o tipo do arquivo (nosniff), moldura (iframe) só do
 * próprio app e sem o endereço inteiro no Referer para outros sites (os links de assinatura levam o token no caminho).
 * Só preenche o que a resposta ainda não trouxe (o secure. e os arquivos servidos têm os próprios). A câmera continua
 * liberada: a assinatura usa a câmera para o documento pessoal e a selfie. O HSTS vem do Caddy.
 */
class AppHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);
        $headers = $response->headers;
        foreach (['X-Content-Type-Options' => 'nosniff', 'X-Frame-Options' => 'SAMEORIGIN', 'Referrer-Policy' => 'strict-origin-when-cross-origin'] as $name => $value) {
            if (! $headers->has($name)) {
                $headers->set($name, $value);
            }
        }

        return $response;
    }
}
