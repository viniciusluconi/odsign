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
 * Entrar, segundo passo: o código do app autenticador ou o enviado por SMS (ou um código de recuperação) de quem ativou a
 * verificação em duas etapas. A entrada já conferida (senha, Google, Apple ou código por SMS) espera na sessão
 * (TwoFactor::hold). No SMS, abrir a página envia o código, se ainda não há um valendo; Reenviar pede outro.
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
        $sms = TwoFactor::method($user) === TwoFactor::SMS;
        $error = $sms ? $twoFactor->sendSmsIfNone($user) : null;

        return Inertia::render('Auth/TwoFactor', [
            'email' => $user->email,
            'method' => TwoFactor::method($user),
            'phone' => TwoFactor::smsDestination($user),
            'cooldown' => $sms ? $twoFactor->smsCooldown($user) : 0,
            'smsError' => $error,
            // Quem usa o app autenticador: o celular para o Receber código por SMS (null sem a alternativa).
            'smsFallback' => $twoFactor->smsFallbackDestination($user, $held['method']),
        ]);
    }

    /** POST /login/verificacao/sms: outro código por SMS (depois do intervalo de reenvio) ou o da alternativa ao app. */
    public function resend(Request $request, TwoFactor $twoFactor): RedirectResponse
    {
        $held = $twoFactor->held($request);
        if (! $held) {
            return redirect()->route('login');
        }
        $fallback = $twoFactor->smsFallback($held['user'], $held['method']);
        if (TwoFactor::method($held['user']) !== TwoFactor::SMS && ! $fallback) {
            return back();
        }
        $error = $twoFactor->sendSms($held['user']);

        return $error ? back()->withErrors(['code' => $error]) : back()->with('success', $fallback ? 'Enviamos um código por SMS.' : 'Enviamos um novo código por SMS.');
    }

    public function verify(Request $request, TwoFactor $twoFactor, LoginHandoffs $handoffs): HttpResponse
    {
        $request->validate(['code' => ['required', 'string', 'max:8192']], [], ['code' => 'código']);
        $held = $twoFactor->held($request);
        if (! $held) {
            return redirect()->route('login')->withErrors(['email' => 'O tempo para digitar o código acabou. Entre de novo.']);
        }
        $twoFactor->verify($held['user'], (string) $request->input('code'), $twoFactor->smsFallback($held['user'], $held['method']));
        $twoFactor->release($request);
        $flash = $held['flash'];
        if (TwoFactor::enabled($held['user']->refresh()) && $twoFactor->recoveryCodesLeft($held['user']) <= 2) {
            $flash['error'] = 'Restam poucos códigos de recuperação. Gere novos em Configurações › Segurança.';
        }

        return $handoffs->finish($request, $held['user'], $held['method'], $held['remember'], $held['intended'], $flash);
    }
}
