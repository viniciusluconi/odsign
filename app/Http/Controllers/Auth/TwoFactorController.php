<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Services\Auth\LoginHandoffs;
use App\Services\Auth\TwoFactor;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

/**
 * Entrar, segundo passo: o código do app autenticador (ou um código de recuperação) de quem ativou a verificação em duas
 * etapas. A entrada já conferida (senha, Google, Apple ou código por SMS) espera na sessão (TwoFactor::hold).
 */
class TwoFactorController extends Controller
{
    public function show(Request $request, TwoFactor $twoFactor): Response|RedirectResponse
    {
        $held = $twoFactor->held($request);
        if (! $held) {
            return redirect()->route('login');
        }

        return Inertia::render('Auth/TwoFactor', ['email' => $held['user']->email]);
    }

    public function verify(Request $request, TwoFactor $twoFactor, LoginHandoffs $handoffs): HttpResponse
    {
        $request->validate(['code' => ['required', 'string', 'max:20']], [], ['code' => 'código']);
        $held = $twoFactor->held($request);
        if (! $held) {
            return redirect()->route('login')->withErrors(['email' => 'O tempo para digitar o código acabou. Entre de novo.']);
        }
        $twoFactor->verify($held['user'], (string) $request->input('code'));
        $twoFactor->release($request);
        $flash = $held['flash'];
        if (TwoFactor::enabled($held['user']->refresh()) && $twoFactor->recoveryCodesLeft($held['user']) <= 2) {
            $flash['error'] = 'Restam poucos códigos de recuperação. Gere novos em Configurações › Segurança.';
        }

        return $handoffs->finish($request, $held['user'], $held['method'], $held['remember'], $held['intended'], $flash);
    }
}
