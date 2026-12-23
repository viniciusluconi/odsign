<?php

namespace App\Http\Middleware;

use App\Http\Controllers\Mobile\EnvelopeController;
use App\Models\Envelope;
use Closure;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Symfony\Component\HttpFoundation\Response;

/**
 * Envio pelos apps: cada um leva uma chave (Idempotency-Key), a mesma quando a pessoa tenta de novo o mesmo envelope. Se a
 * resposta da primeira vez se perdeu no caminho, a nova tentativa recebe o envelope que já saiu, em vez de mandar outro igual.
 */
class SendOnce
{
    /** Segundos à espera de uma tentativa ainda em curso: o servidor segue com ela mesmo sem o aparelho. */
    protected const WAIT = 20;

    /** O nome da chave no pedido, para quem cria o envelope. */
    protected const NAME = 'app_send';

    /**
     * O envelope deste envio, anotado assim que nasce: se o servidor falhar depois de gravar o envio e antes de responder, a nova
     * tentativa o encontra. O que não chegou a sair não conta, e ela começa de novo.
     */
    public static function began(Request $request, Envelope $envelope): void
    {
        if ($name = $request->attributes->get(self::NAME)) {
            Cache::put($name, $envelope->id, now()->addDay());
        }
    }

    public function handle(Request $request, Closure $next): Response
    {
        $key = (string) $request->header('Idempotency-Key');
        if (! preg_match('/^[\w-]{16,100}$/', $key)) {
            return $next($request);
        }
        $name = 'app-send:'.$request->user()->id.':'.hash('sha256', $request->path().' '.$key);
        try {
            return Cache::lock($name.':lock', 300)->block(self::WAIT, function () use ($request, $next, $name) {
                $envelope = Envelope::find(Cache::get($name));
                if ($envelope && ($envelope->sent_at || Cache::has($name.':done'))) {
                    return app(EnvelopeController::class)->show($request, $envelope);
                }
                $request->attributes->set(self::NAME, $name);
                $response = $next($request);
                if ($response instanceof JsonResponse && $response->getStatusCode() === 201) {
                    Cache::put($name.':done', true, now()->addDay());
                }

                return $response;
            });
        } catch (LockTimeoutException) {
            return response()->json(['message' => 'Este envio ainda está em andamento. Espere um pouco e confira em Envelopes.'], 409);
        }
    }
}
