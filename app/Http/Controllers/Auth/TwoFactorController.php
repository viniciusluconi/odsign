<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Services\Auth\LoginHandoffs;
use App\Services\Auth\TwoFactor;
use App\Services\Sms\FirebasePhoneAuth;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

/**
 * Entrar, segundo passo: o código enviado por SMS (ou um código de recuperação) de quem ativou a verificação em duas
 * etapas. A entrada já conferida (senha, Google ou Apple) espera na sessão (TwoFactor::hold). Abrir a página envia o
 * código, se ainda não há um valendo; Reenviar pede outro. Aberta por carregamento completo (a volta do Google ou da
 * Apple), a página chega sem o aviso de que o navegador sabe pedir o SMS ao Firebase: o envio espera a página recarregar
 * os dados pelo Inertia (`sendOnOpen`), já com o aviso, para o código sair pelo Firebase e não pela SMS Mais.
 */
class TwoFactorController extends Controller
{
    public function show(Request $request, TwoFactor $twoFactor, FirebasePhoneAuth $firebase): Response|RedirectResponse
    {
        $held = $twoFactor->held($request);
        if (! $held) {
            return redirect()->route('login');
        }

        $user = $held['user'];
        $later = ! $twoFactor->smsPending($user) && $user->phone && $user->phone_verified_at && $firebase->awaitsBrowser('two_factor');
        $error = $later ? null : $twoFactor->sendSmsIfNone($user);

        return Inertia::render('Auth/TwoFactor', [
            'email' => $user->email,
            'phone' => TwoFactor::smsDestination($user),
            'cooldown' => $twoFactor->smsCooldown($user),
            'smsError' => $error,
            'sendOnOpen' => $later,
        ]);
    }

    /** POST /login/verificacao/sms: outro código por SMS (depois do intervalo de reenvio). */
    public function resend(Request $request, TwoFactor $twoFactor): RedirectResponse
    {
        $held = $twoFactor->held($request);
        if (! $held) {
            return redirect()->route('login');
        }
        $error = $twoFactor->sendSms($held['user']);

        return $error ? back()->withErrors(['code' => $error]) : back()->with('success', 'Enviamos um novo código por SMS.');
    }

    public function verify(Request $request, TwoFactor $twoFactor, LoginHandoffs $handoffs): HttpResponse
    {
        $request->validate(['code' => ['required', 'string', 'max:8192']], [], ['code' => 'código']);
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
