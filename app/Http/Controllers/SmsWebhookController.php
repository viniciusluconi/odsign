<?php

namespace App\Http\Controllers;

use App\Services\Sms\SmsService;
use App\Support\Tenant;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Callbacks dos provedores de SMS, com um token secreto gerado ao salvar cada integração na URL (comparado em
 * tempo constante; sem token configurado, tudo é recusado):
 *
 * - Comtele (Painel Novo): situação de entrega ("Status") e respostas ("Replies"). A Comtele não assina os
 *   callbacks: o token da URL é a autenticação.
 * - SMS Mais: lista com a situação de entrega de cada SMS. Quando o Superadmin cadastra um token no painel da SMS
 *   Mais, ela o manda em "Authorization: Bearer"; ele precisa ser o mesmo da URL.
 */
class SmsWebhookController extends Controller
{
    public function __invoke(Request $request, string $token, SmsService $sms): Response
    {
        $this->authorizeToken($sms->webhookToken('comtele'), $token);
        foreach ($this->events($request) as $event) {
            $sms->handleWebhook($event);
        }

        return response()->noContent();
    }

    public function smsMais(Request $request, string $token, SmsService $sms): Response
    {
        $expected = $sms->webhookToken('smsmais');
        $this->authorizeToken($expected, $token);
        $bearer = $request->bearerToken();
        abort_if($bearer !== null && ! hash_equals($expected, $bearer), 401);
        $events = $this->events($request);
        if ($events) {
            $sms->handleSmsMaisWebhook($events);
        }

        return response()->noContent();
    }

    protected function authorizeToken(string $expected, string $token): void
    {
        abort_if($expected === '' || ! hash_equals($expected, $token), 404);
        Tenant::clear();
    }

    /** Um lote (lista) ou um evento só; itens que não são objetos são ignorados. @return list<array<string, mixed>> */
    protected function events(Request $request): array
    {
        $payload = $request->json()->all();
        if (! is_array($payload) || $payload === []) {
            return [];
        }

        return array_values(array_filter(array_is_list($payload) ? $payload : [$payload], 'is_array'));
    }
}
