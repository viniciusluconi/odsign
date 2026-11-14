<?php

namespace App\Http\Middleware;

use App\Services\Auth\LoginHandoffs;
use App\Support\AuthDomain;
use App\Support\SignupOrigin;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Symfony\Component\HttpFoundation\Response;

/**
 * Telas do secure. que terminam no app (login, cadastro, Google): sem o estado criado pelo app (endereço aberto direto
 * ou salvo), passam antes pelo app, que cria um e devolve a pessoa, num redirecionamento que ela não percebe. Sem o
 * endereço do login, não faz nada.
 */
class RequireLoginState
{
    public function __construct(protected LoginHandoffs $handoffs) {}

    public function handle(Request $request, Closure $next, string $entry = 'login'): Response
    {
        if (! AuthDomain::current($request) || $this->handoffs->rememberState($request)) {
            return $next($request);
        }
        // Mensagens da tela anterior (ex.: "Senha alterada") sobrevivem ao desvio.
        $request->session()->reflash();

        // No cadastro, a origem (campanha UTM e endereço de chegada) também sobrevive ao desvio.
        return AuthDomain::away(AuthDomain::entryUrl($entry === 'signup' ? 'signup' : 'login', Arr::only($request->query(), ['email', 'aviso', 'plano']) + ($entry === 'signup' ? SignupOrigin::query($request) : [])));
    }
}
