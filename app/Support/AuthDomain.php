<?php

namespace App\Support;

use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

/**
 * Endereço próprio do login (secure.odsign.com.br, `config('site.auth_domain')`): entrar, cadastro e recuperação de
 * senha ficam lá (routes/secure.php) e devolvem a pessoa ao app com um código de uso único
 * (App\Services\Auth\LoginHandoffs). Vazio, as mesmas telas ficam no APP_URL, como antes.
 *
 * No secure. o `route()` de uma rota do app sairia com o host da requisição: os endereços do app são montados aqui, a
 * partir do APP_URL.
 */
class AuthDomain
{
    public static function host(): ?string
    {
        $host = strtolower(trim((string) config('site.auth_domain')));

        return $host !== '' ? $host : null;
    }

    public static function enabled(): bool
    {
        return self::host() !== null;
    }

    /** A requisição chegou pelo endereço do login. */
    public static function current(?Request $request = null): bool
    {
        $request ??= request();

        return self::enabled() && strtolower($request->getHost()) === self::host();
    }

    /** Endereço absoluto no app (APP_URL), com a consulta. */
    public static function appUrl(string $path = '/', array $query = []): string
    {
        $path = ltrim($path, '/');
        $url = rtrim((string) config('app.url'), '/').($path !== '' ? '/'.$path : '');
        $query = array_filter($query, fn ($v) => $v !== null && $v !== '');

        return $query ? $url.(str_contains($url, '?') ? '&' : '?').http_build_query($query) : $url;
    }

    /** Raiz do endereço do login, com o esquema do APP_URL (sem o domínio, a do próprio app). */
    public static function root(): string
    {
        $host = self::host();
        if (! $host) {
            return rtrim((string) config('app.url'), '/');
        }

        return (parse_url((string) config('app.url'), PHP_URL_SCHEME) ?: 'https').'://'.$host;
    }

    /**
     * Onde começa o login (ou o cadastro). Com o endereço próprio, pelo app: ele cria o estado do login na própria
     * sessão e manda ao secure. Sem ele, a própria tela.
     *
     * @param  'login'|'signup'  $kind
     */
    public static function entryUrl(string $kind = 'login', array $query = []): string
    {
        $query = array_filter($query, fn ($v) => $v !== null && $v !== '');
        if (! self::enabled()) {
            return route($kind === 'signup' ? 'signup' : 'login', $query);
        }

        return self::appUrl($kind === 'signup' ? '/cadastro' : '/entrar', $query);
    }

    /**
     * Leva a outro endereço também a partir de um pedido do Inertia (XHR): um redirecionamento comum para outro host
     * falharia no navegador, então o Inertia recebe o endereço (409) e abre a página inteira.
     */
    public static function away(string $url): Response
    {
        return Inertia::location($url);
    }
}
