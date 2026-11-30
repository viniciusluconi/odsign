<?php

namespace App\Http\Controllers\Mobile;

use App\Http\Controllers\Controller;
use App\Services\Auth\AppLogins;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * /app/entrar: começo do login do app do celular, aberto por ele no navegador do sistema com o desafio PKCE
 * (?challenge=...&method=S256&aparelho=...&plataforma=android). Daqui a pessoa vai à tela de login de sempre
 * (App\Services\Auth\AppLogins); sem a plataforma, o login é o do iPhone.
 */
class LoginController extends Controller
{
    public function start(Request $request, AppLogins $logins): RedirectResponse
    {
        $challenge = $request->query('challenge');
        abort_unless(AppLogins::validChallenge($challenge) && $request->query('method', 'S256') === 'S256', 400, 'Pedido de login inválido. Feche esta janela e toque em Entrar no app de novo.');
        $device = $request->query('aparelho');
        $platform = $request->query('plataforma') === 'android' ? 'android' : 'ios';

        return redirect()->away($logins->start($request, $challenge, is_string($device) ? $device : null, $platform));
    }
}
