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
 * Entrar, segundo passo: o código do app autenticador ou o enviado pelo WhatsApp (ou um código de recuperação) de quem
 * ativou a verificação em duas etapas. A entrada já conferida (senha, Google ou Apple) espera na sessão
 * (TwoFactor::hold). No WhatsApp, abrir a página envia o código, se ainda não há um valendo; Reenviar pede outro.
 */
class TwoFactorController extends Controller
{
    public function show(Request $request, TwoFactor $twoFactor): Response|RedirectResponse
    {
        $held = $twoFactor->held($request);
        if (! $held) {
            return redirect()->route('login');
        }

        $user = $held['user'];
        $whatsapp = TwoFactor::method($user) === TwoFactor::WHATSAPP;
        $error = $whatsapp ? $twoFactor->sendWhatsAppIfNone($user) : null;

        return Inertia::render('Auth/TwoFactor', [
            'email' => $user->email,
            'method' => TwoFactor::method($user) ?? TwoFactor::TOTP,
            'phone' => TwoFactor::destination($user),
            'resendIn' => $whatsapp ? $twoFactor->whatsappCooldown($user) : 0,
            'sendError' => $error,
        ]);
    }

    /** POST /login/verificacao/whatsapp: outro código pelo WhatsApp (depois do intervalo de reenvio). */
    public function resend(Request $request, TwoFactor $twoFactor): RedirectResponse
    {
        $held = $twoFactor->held($request);
        if (! $held) {
            return redirect()->route('login');
        }
        if (TwoFactor::method($held['user']) !== TwoFactor::WHATSAPP) {
            return back();
        }
        $error = $twoFactor->sendWhatsApp($held['user']);

        return $error ? back()->withErrors(['code' => $error]) : back()->with('success', 'Enviamos um novo código pelo WhatsApp.');
    }

    public function verify(Request $request, TwoFactor $twoFactor, LoginHandoffs $handoffs): HttpResponse
    {
        $request->validate(['code' => ['required', 'string', 'max:20']], [], ['code' => 'código']);
        $held = $twoFactor->held($request);
        if (! $held) {
            return redirect()->route('login')->withErrors(['email' => 'O tempo para digitar o código acabou. Entre de novo.']);
        }
        $twoFactor->verify($held['user'], (string) $request->input('code'), $held['firebase']);
        $twoFactor->release($request);
        $flash = $held['flash'];
        if (TwoFactor::enabled($held['user']->refresh()) && $twoFactor->recoveryCodesLeft($held['user']) <= 2) {
            $flash['error'] = 'Restam poucos códigos de recuperação. Gere novos em Configurações › Segurança.';
        }

        return $handoffs->finish($request, $held['user'], $held['method'], $held['remember'], $held['intended'], $flash);
    }
}
