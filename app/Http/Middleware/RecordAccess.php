<?php

namespace App\Http\Middleware;

use App\Support\Hosting;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * Registros de acesso à aplicação (Marco Civil da Internet, art. 15; Decreto 8.771/2016, com a porta de origem do
 * Decreto 12.975/2026): data e hora com fuso, IP e porta de quem acessou, o método, a rota (o nome, nunca o endereço:
 * os links pessoais da assinatura levam token), a resposta e, se houver, o usuário e a conta. Guardados por
 * config logging.channels.access.days (200 dias, acima dos 6 meses da lei) no canal `access`, longe do log do app.
 * Sem navegador, corpo, consulta nem cabeçalhos (LGPD, necessidade). Uma falha aqui nunca derruba a resposta.
 *
 * O link curto grátis chega pelo servidor do site, e o IP dele não diz quem o publicou: nessa rota vai também o de quem está no site
 * (VISITOR). No Fale conosco e na medição do site, não.
 */
class RecordAccess
{
    /** Cabeçalho com a porta de origem, posto pelo proxy da borda (nginx do host ou Caddy) e repassado pelo WAF. */
    public const PORT_HEADER = 'X-ODSign-Client-Port';

    /** Atributo do pedido com o IP de quem está no site, posto pela rota que precisa dele no registro. */
    public const VISITOR = 'access.visitor_ip';

    public function handle(Request $request, Closure $next): Response
    {
        return $next($request);
    }

    public function terminate(Request $request, Response $response): void
    {
        if (! config('logging.access_enabled', true)) {
            return;
        }
        try {
            $user = $request->user();
            $route = $request->route();
            Log::channel('access')->info('access', array_filter([
                'at' => now()->format('Y-m-d\TH:i:s.vP'),
                'ip' => $request->ip(),
                'port' => self::port($request),
                'visitor' => $request->attributes->get(self::VISITOR),
                'method' => $request->method(),
                'host' => $request->getHost(),
                'route' => $route?->getName() ?? ($route ? 'sem-nome' : 'sem-rota'),
                'status' => $response->getStatusCode(),
                'user' => $user?->getKey(),
                'account' => $user?->account_id ?? null,
                'impersonator' => $request->hasSession() ? $request->session()->get('impersonator_id') : null,
            ], fn ($v) => $v !== null));
        } catch (Throwable) {
            // O registro nunca interrompe o acesso.
        }
    }

    /** Porta de origem: a do cabeçalho do proxy; na hospedagem compartilhada, sem proxy nosso, a da conexão. */
    public static function port(Request $request): ?int
    {
        $value = $request->headers->get(self::PORT_HEADER);
        if ($value === null && Hosting::shared()) {
            $value = $request->server('REMOTE_PORT');
        }
        $port = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 65535]]);

        return $port === false ? null : $port;
    }
}
