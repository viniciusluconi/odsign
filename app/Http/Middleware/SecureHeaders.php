<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Vite;
use Symfony\Component\HttpFoundation\Response;

/**
 * Cabeçalhos do endereço do login (secure.odsign.com.br): CSP rígida (scripts só do próprio endereço e com o nonce do
 * Vite e do Ziggy; nada de script de terceiro, nem do Google, que entra só pelo redirecionamento), sem moldura (iframe),
 * sem câmera nem microfone. O HSTS vem do Caddy. Com o Vite em modo de desenvolvimento (public/hot), sem CSP.
 */
class SecureHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        $hot = Vite::isRunningHot();
        if (! $hot) {
            Vite::useCspNonce();
        }
        $response = $next($request);
        $headers = $response->headers;
        if (! $hot) {
            // Imagens do app (logotipo enviado no Superadmin, servido por /marca no APP_URL).
            $app = parse_url((string) config('app.url'), PHP_URL_HOST);
            $headers->set('Content-Security-Policy', implode('; ', [
                "default-src 'self'",
                "script-src 'self' 'nonce-".Vite::cspNonce()."'",
                "style-src 'self' 'unsafe-inline'",
                "img-src 'self' data: blob:".($app ? " https://{$app}" : ''),
                "font-src 'self' data:",
                "connect-src 'self'",
                "object-src 'none'",
                "base-uri 'none'",
                "form-action 'self'",
                "frame-ancestors 'none'",
            ]));
        }
        $headers->set('X-Content-Type-Options', 'nosniff');
        $headers->set('X-Frame-Options', 'DENY');
        $headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');
        $headers->set('Permissions-Policy', 'camera=(), microphone=(), geolocation=()');

        return $response;
    }
}
