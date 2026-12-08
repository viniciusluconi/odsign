<?php

namespace App\Http\Controllers;

use App\Services\WhatsApp\ChatwootForwarder;
use App\Services\WhatsApp\MetaClient;
use App\Services\WhatsApp\WhatsAppService;
use App\Support\Tenant;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

/**
 * Webhook da Meta (WhatsApp Business): GET é a verificação do endereço (hub.challenge com o token de verificação);
 * POST traz status das mensagens e mudanças em modelos e números, assinado com o segredo do app (X-Hub-Signature-256).
 * O que é do atendimento segue para o Chatwoot, quando ligado (ChatwootForwarder).
 */
class WhatsAppWebhookController extends Controller
{
    public function verify(Request $request, WhatsAppService $whatsapp)
    {
        // O PHP troca "." por "_" nos nomes dos parâmetros: hub.mode chega como hub_mode.
        $expected = $whatsapp->webhookSecrets()['verify_token'];
        if ($expected === '' || $request->query('hub_mode') !== 'subscribe' || ! hash_equals($expected, (string) $request->query('hub_verify_token'))) {
            abort(403);
        }

        return response((string) $request->query('hub_challenge'), 200, ['Content-Type' => 'text/plain']);
    }

    public function handle(Request $request, WhatsAppService $whatsapp, ChatwootForwarder $chatwoot)
    {
        $body = $request->getContent();
        abort_unless(MetaClient::validSignature($body, $request->header('X-Hub-Signature-256'), $whatsapp->webhookSecrets()['app_secret']), 401);
        Tenant::clear();
        $payload = json_decode($body, true);
        $payload = is_array($payload) ? $payload : [];
        try {
            $whatsapp->handleWebhook($payload);
        } catch (\Throwable $e) {
            // A Meta reenvia o que não recebe 200; um evento com problema não pode travar os seguintes.
            Log::error('Falha ao processar webhook do WhatsApp', ['error' => $e->getMessage()]);
        }
        try {
            $chatwoot->forward($body, (string) $request->header('X-Hub-Signature-256'), $payload);
        } catch (\Throwable $e) {
            // Só a classe: a mensagem de um erro de banco traria o conteúdo do job.
            Log::error('Falha ao pôr na fila o repasse do WhatsApp ao Chatwoot', ['error' => $e::class]);
        }

        return response()->json(['received' => true]);
    }
}
