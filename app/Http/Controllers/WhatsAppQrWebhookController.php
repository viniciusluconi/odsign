<?php

namespace App\Http\Controllers;

use App\Services\WhatsApp\Qr\QrConnection;
use App\Support\Tenant;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

/**
 * Webhook do WAHA (WhatsApp por QR Code): só a situação da sessão e a das mensagens enviadas pelo ODSign, assinadas com
 * HMAC SHA-512 sobre o corpo (X-Webhook-Hmac) com o segredo da integração. As mensagens que chegam ao número não são
 * assinadas no WAHA (WahaClient::EVENTS) e, se viessem, seriam ignoradas sem leitura.
 */
class WhatsAppQrWebhookController extends Controller
{
    public function __invoke(Request $request, QrConnection $qr)
    {
        $body = $request->getContent();
        $secret = (string) $qr->settings()['webhook_secret'];
        $signature = strtolower((string) $request->header('X-Webhook-Hmac'));
        abort_unless($secret !== '' && $signature !== '' && hash_equals(hash_hmac('sha512', $body, $secret), $signature), 401);
        Tenant::clear();
        $event = json_decode($body, true);
        try {
            $qr->handleEvent(is_array($event) ? $event : []);
        } catch (\Throwable $e) {
            // O WAHA reenvia o que não recebe 2xx; um evento com problema não pode travar os seguintes.
            Log::error('Falha ao processar webhook do WhatsApp por QR Code', ['error' => $e->getMessage()]);
        }

        return response()->json(['received' => true]);
    }
}
