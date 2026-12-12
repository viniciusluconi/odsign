<?php

namespace App\Http\Controllers;

use App\Services\WhatsApp\WhatsAppSigning;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Aceite via WhatsApp (12/12/2026): a página do item do menu lateral, com a apresentação, a área de envio e o "Como
 * funciona". O documento solto ou escolhido nela cria o envelope no modo WhatsApp (`envelopes.store` com `mode=whatsapp`)
 * e abre Preparar, que vai direto para o envio. Se a forma não está disponível, a página diz o motivo pelo `sendModes`
 * compartilhado (o mesmo que esconde o item do menu ou põe o cadeado).
 */
class WhatsAppAcceptController extends Controller
{
    public function __invoke(): Response
    {
        return Inertia::render('Envelopes/WhatsApp', [
            'maxMb' => intdiv(WhatsAppSigning::MAX_BYTES, 1024 * 1024),
        ]);
    }
}
