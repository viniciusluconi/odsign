<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;

/**
 * Formulário inteiro ou nenhum: no limite de valores do PHP (`max_input_vars`), o resto do pedido é descartado sem aviso, e
 * um envio grande pela API sairia com destinatários ou campos a menos. No limite, o pedido volta com o motivo. O corpo em
 * JSON não tem esse corte.
 */
class CompleteForm
{
    public function handle(Request $request, Closure $next): Response
    {
        $limit = (int) ini_get('max_input_vars');
        if ($limit > 0 && ! $request->isJson() && $request->request->count()) {
            $values = 0;
            $all = $request->request->all();
            array_walk_recursive($all, function () use (&$values): void {
                $values++;
            });
            if ($values >= $limit) {
                throw ValidationException::withMessages(['envelope' => 'O pedido passou do limite de '.number_format($limit, 0, ',', '.').' valores e chegaria incompleto. Envie menos destinatários ou campos por vez.']);
            }
        }

        return $next($request);
    }
}
