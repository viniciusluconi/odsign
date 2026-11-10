<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;

/**
 * Receptor de teste dos webhooks de saída (Superadmin › Integrações › Webhooks).
 * Confere a assinatura X-Signature no mesmo formato das entregas reais (HMAC-SHA256 do corpo)
 * e responde 200, para o teste validar rede, tempo limite e assinatura sem depender de um sistema externo.
 */
class WebhookTestController extends Controller
{
    public function __invoke(Request $request)
    {
        $expected = hash_hmac('sha256', $request->getContent(), self::secret());
        abort_unless(hash_equals($expected, (string) $request->header('X-Signature')), 401, 'Assinatura inválida.');

        return response()->json(['ok' => true, 'event' => $request->header('X-Event'), 'received_at' => now()->toIso8601String()]);
    }

    /** Segredo do receptor de teste, derivado da APP_KEY (nunca exposto). */
    public static function secret(): string
    {
        return hash_hmac('sha256', 'webhooks.test-receiver', (string) config('app.key'));
    }
}
