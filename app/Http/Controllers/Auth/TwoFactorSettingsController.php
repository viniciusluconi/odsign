<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Services\Auth\TwoFactor;
use App\Support\Phone;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * Configurações › Segurança › Verificação em duas etapas: ativar pela forma escolhida (QR Code do app autenticador ou
 * código pelo WhatsApp, e o primeiro código), trocar a forma, desativar e gerar novos códigos de recuperação. Trocar a
 * forma, desativar e gerar códigos pedem um código válido da forma em uso (no WhatsApp, pedido por sendCode) ou de
 * recuperação; nada disso vale no "acessar como". O Superadmin não desativa (é obrigatória para ele): pode gerar códigos
 * novos e trocar a forma.
 */
class TwoFactorSettingsController extends Controller
{
    public function __construct(protected TwoFactor $twoFactor) {}

    /**
     * Ativar (ou trocar para) o app autenticador: o QR Code novo fica na sessão até o primeiro código. Com a senha, o app
     * autenticador é cadastrado também no Firebase (TwoFactor::startSetup).
     */
    public function start(Request $request): RedirectResponse
    {
        $this->own($request);
        $request->validate(['password' => ['nullable', 'string', 'max:200']], [], ['password' => 'senha']);
        $this->switching($request);
        $this->twoFactor->startSetup($request, $request->user(), $request->filled('password') ? (string) $request->input('password') : null);

        return back();
    }

    /** Ativar (ou trocar para) o WhatsApp: o primeiro código vai ao celular confirmado (chamar de novo reenvia). */
    public function startWhatsApp(Request $request): RedirectResponse
    {
        $this->own($request);
        // Reenviar durante a ativação: o código atual já foi conferido ao começar a troca.
        if (! $this->twoFactor->setupPending($request, TwoFactor::WHATSAPP)) {
            $this->switching($request);
        }
        $this->twoFactor->startWhatsAppSetup($request, $request->user());

        return back()->with('success', 'Enviamos um código pelo WhatsApp para '.Phone::mask((string) $request->user()->phone).'.');
    }

    /** Código pelo WhatsApp para confirmar a troca da forma, a desativação ou os códigos novos (quem usa o WhatsApp). */
    public function sendCode(Request $request): RedirectResponse
    {
        $this->own($request);
        $user = $request->user();
        if (TwoFactor::method($user) !== TwoFactor::WHATSAPP) {
            return back();
        }
        $error = $this->twoFactor->sendWhatsApp($user);

        return $error ? back()->withErrors(['code' => $error]) : back()->with('success', 'Enviamos um código pelo WhatsApp para '.TwoFactor::destination($user).'.');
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
        $request->validate(['code' => ['required', 'string', 'max:20']], [], ['code' => 'código']);
        $codes = $this->twoFactor->confirm($request, $request->user(), (string) $request->input('code'));
        // Troca de forma: os códigos de recuperação de antes continuam valendo.
        if ($codes === []) {
            return back()->with('success', 'Forma da verificação em duas etapas alterada. Os códigos de recuperação continuam os mesmos.');
        }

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

    /**
     * Trocar a forma de quem já usa a verificação pede antes um código válido (a sessão aberta sozinha não muda para onde
     * vai o código). Na primeira ativação, não.
     */
    protected function switching(Request $request): void
    {
        if (TwoFactor::enabled($request->user())) {
            $this->checked($request);
        }
    }

    /** Um código válido (do app, do WhatsApp ou de recuperação) antes de trocar a forma, desativar ou trocar os códigos. */
    protected function checked(Request $request): void
    {
        $request->validate(['code' => ['required', 'string', 'max:20']], [], ['code' => 'código']);
        if (! TwoFactor::enabled($request->user())) {
            throw ValidationException::withMessages(['code' => 'A verificação em duas etapas não está ativa.']);
        }
        $this->twoFactor->verify($request->user(), (string) $request->input('code'));
    }
}
