<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Vite;
use Symfony\Component\HttpFoundation\Cookie;
use Symfony\Component\HttpFoundation\Response;

/**
 * Ajuste de design ao vivo (HMR) só para o superadmin, com todos os outros no public/build (docs/instalacao.md).
 *
 * O Vite do profile `hmr` grava o endereço em storage/framework/vite.hot (nunca public/hot, que valeria para todos).
 * Com ele de pé, o superadmin (ou quem acessa como outro usuário a partir dele) recebe as telas pelo Vite e o cookie
 * ods_hmr com a chave HMR_KEY; o nginx do host só encaminha ao Vite os pedidos que trazem esse cookie.
 */
class SuperadminViteDevServer
{
    public const COOKIE = 'ods_hmr';

    public const HOT_FILE = 'framework/vite.hot';

    public function handle(Request $request, Closure $next): Response
    {
        $live = $this->live($request);
        if ($live) {
            Vite::useHotFile(storage_path(self::HOT_FILE));
        }

        $response = $next($request);

        $key = (string) config('hosting.hmr.key');
        if ($live && $request->cookie(self::COOKIE) !== $key) {
            $response->headers->setCookie(new Cookie(self::COOKIE, $key, 0, '/', null, true, true, false, Cookie::SAMESITE_LAX));
        } elseif (! $live && $request->cookies->has(self::COOKIE)) {
            $response->headers->clearCookie(self::COOKIE, '/', null, true, true, Cookie::SAMESITE_LAX);
        }

        return $response;
    }

    private function live(Request $request): bool
    {
        if (strlen((string) config('hosting.hmr.key')) < 32 || ! is_file(storage_path(self::HOT_FILE))) {
            return false;
        }
        $superadmin = $request->user()?->is_superadmin || ($request->hasSession() && $request->session()->has('impersonator_id'));

        return $superadmin && $this->reachable();
    }

    // O vite.hot pode sobrar de um Vite parado à força: sem o servidor de pé, segue no public/build.
    private function reachable(): bool
    {
        [$host, $port] = array_pad(explode(':', (string) config('hosting.hmr.server')), 2, '5173');
        $socket = @fsockopen($host, (int) $port, $errno, $error, 0.3);
        if (! $socket) {
            return false;
        }
        fclose($socket);

        return true;
    }
}
