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

    public function handle(Request $request, Closure $next): Response
    {
        $key = (string) $request->header('Idempotency-Key');
        if (! preg_match('/^[\w-]{16,100}$/', $key)) {
            return $next($request);
        }
        $name = 'app-send:'.$request->user()->id.':'.hash('sha256', $request->path().' '.$key);
        try {
            return Cache::lock($name.':lock', 300)->block(self::WAIT, function () use ($request, $next, $name) {
                if ($sent = Envelope::find(Cache::get($name))) {
                    return app(EnvelopeController::class)->show($request, $sent);
                }
                $response = $next($request);
                if ($response instanceof JsonResponse && $response->getStatusCode() === 201) {
                    Cache::put($name, $response->getData(true)['data']['id'], now()->addDay());
                }

                return $response;
            });
        } catch (LockTimeoutException) {
            return response()->json(['message' => 'Este envio ainda está em andamento. Espere um pouco e confira em Envelopes.'], 409);
        }
    }
}
