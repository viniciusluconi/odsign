<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * Sessão própria do endereço do login (secure.odsign.com.br), antes do StartSession: cookie só do host e, com HTTPS,
 * com o prefixo __Host-. O navegador recusa um cookie __Host- com domínio, então nenhum outro subdomínio consegue
 * criar ou trocar o cookie da sessão do login (cookie tossing). O secure. nunca guarda login, só o andamento das telas.
 */
class SecureSession
{
    public function handle(Request $request, Closure $next): Response
    {
        $name = Str::slug((string) config('app.name', 'laravel'), '_').'_secure';
        if (config('session.secure')) {
            $name = '__Host-'.$name;
        }
        config(['session.cookie' => $name, 'session.domain' => null, 'session.path' => '/']);
        app('session')->driver()->setName($name);

        return $next($request);
    }
}
