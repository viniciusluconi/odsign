<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Cabeçalhos básicos das telas do app (grupo web): sem adivinhar o tipo do arquivo (nosniff), moldura (iframe) só do
 * próprio app e sem o endereço inteiro no Referer para outros sites (os links de assinatura levam o token no caminho).
 * Só preenche o que a resposta ainda não trouxe (os arquivos servidos têm os próprios). A câmera continua
 * liberada: a assinatura usa a câmera para o documento pessoal e a selfie. O HSTS vem de quem termina o HTTPS (o nginx do
 * host, na produção). Fora de INDEXABLE, o X-Robots-Tag tira a página dos buscadores.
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
        // Buscadores: o app fica fora, menos o cadastro, o login e a verificação sem código (a
        // verificação com o hash mostra o assunto e os nomes de quem assinou: dado pessoal, nunca indexado).
        if (! self::indexable($request)) {
            $headers->set('X-Robots-Tag', 'noindex, nofollow');
        }

        return $response;
    }

    /** Caminhos do app que os buscadores podem indexar (a verificação, sem o domínio próprio, em /verificar). */
    public const INDEXABLE = ['/cadastro', '/login', '/entrar', '/verificar'];

    /** Página que os buscadores podem indexar: um dos INDEXABLE ou a raiz do domínio da verificação (verificar.odsign.com.br). */
    protected static function indexable(Request $request): bool
    {
        $path = '/'.trim($request->getPathInfo(), '/');
        $verifyDomain = (string) config('site.verify_domain');

        return $verifyDomain !== '' && strcasecmp($request->getHost(), $verifyDomain) === 0 ? $path === '/' : in_array($path, self::INDEXABLE, true);
    }
}
