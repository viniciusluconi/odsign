<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Services\Auth\TwoFactor;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * Configurações › Segurança › Verificação em duas etapas: ativar (QR Code do app autenticador ou código por SMS, e o
 * primeiro código), desativar e gerar novos códigos de recuperação. Desativar e gerar códigos pedem um código válido
 * (no SMS, pedido por sendCode); nada disso vale no "acessar como". O Superadmin não desativa (é obrigatória para ele):
 * pode só gerar códigos novos ou ativar de novo noutro celular, e não usa o SMS.
 */
class TwoFactorSettingsController extends Controller
{
    public function __construct(protected TwoFactor $twoFactor) {}

    public function start(Request $request): RedirectResponse
    {
        $this->own($request);
        $this->twoFactor->startSetup($request);

        return back();
    }

    /** Ativar por SMS: o primeiro código vai ao celular confirmado. */
    public function startSms(Request $request): RedirectResponse
    {
        $this->own($request);
        $this->twoFactor->startSmsSetup($request, $request->user());

        return back()->with('success', 'Enviamos um código por SMS.');
    }

    /** Código por SMS para desativar ou gerar códigos novos (quem usa o SMS). */
    public function sendCode(Request $request): RedirectResponse
    {
        $this->own($request);
        $user = $request->user();
        if (TwoFactor::method($user) !== TwoFactor::SMS) {
            return back();
        }
        $error = $this->twoFactor->sendSms($user);

        return $error ? back()->withErrors(['code' => $error]) : back()->with('success', 'Enviamos um código por SMS.');
    }

    public function cancel(Request $request): RedirectResponse
    {
        $this->own($request);
        $this->twoFactor->cancelSetup($request);

        return back();
    }

    public function confirm(Request $request): RedirectResponse
    {
        $this->own($request);
        $request->validate(['code' => ['required', 'string', 'max:8192']], [], ['code' => 'código']);
        $codes = $this->twoFactor->confirm($request, $request->user(), (string) $request->input('code'));

        return back()->with('two_factor_codes', $codes)->with('success', 'Verificação em duas etapas ativada. Guarde os códigos de recuperação.');
    }

    public function codes(Request $request): RedirectResponse
    {
        $this->own($request);
        $user = $request->user();
        $this->checked($request);
        $codes = $this->twoFactor->regenerateRecoveryCodes($user);

        return back()->with('two_factor_codes', $codes)->with('success', 'Códigos de recuperação novos gerados. Os anteriores deixaram de valer.');
    }

    public function destroy(Request $request): RedirectResponse
    {
        $this->own($request);
        $user = $request->user();
        if (TwoFactor::required($user)) {
            throw ValidationException::withMessages(['code' => 'A verificação em duas etapas é obrigatória para o Superadmin.']);
        }
        $this->checked($request);
        $this->twoFactor->disable($user);

        return back()->with('success', 'Verificação em duas etapas desativada.');
    }

    /** Ativar, desativar e os códigos são da própria pessoa: nunca no "acessar como". */
    protected function own(Request $request): void
    {
        abort_if($request->session()->has('impersonator_id'), 403, 'A verificação em duas etapas é da própria pessoa: não pode ser alterada no "acessar como".');
    }

    /** Um código válido (do app, do SMS ou de recuperação) antes de desativar ou trocar os códigos. */
    protected function checked(Request $request): void
    {
        $request->validate(['code' => ['required', 'string', 'max:8192']], [], ['code' => 'código']);
        if (! TwoFactor::enabled($request->user())) {
            throw ValidationException::withMessages(['code' => 'A verificação em duas etapas não está ativa.']);
        }
        $this->twoFactor->verify($request->user(), (string) $request->input('code'));
    }
}
