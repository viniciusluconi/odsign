<?php

namespace App\Http\Controllers;

use App\Services\Journeys\JourneyService;
use Illuminate\Http\RedirectResponse;

/**
 * Link de acompanhamento dos botões das mensagens de relacionamento (APP_URL/w/{código}{botão}): registra o clique e
 * leva ao destino da etapa (app, central de ajuda, Plano e cobrança) com UTM. Código desconhecido leva ao app.
 * O destino fica guardado no servidor (nada vem da URL), então não há redirecionamento aberto.
 */
class JourneyLinkController extends Controller
{
    public function __invoke(string $code, JourneyService $journeys): RedirectResponse
    {
        try {
            $target = $journeys->click($code);
        } catch (\Throwable) {
            $target = null;
        }

        return $target ? redirect()->away($target) : redirect()->route('home');
    }
}
