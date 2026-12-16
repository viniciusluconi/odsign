<?php

namespace App\Http\Controllers\Mobile;

use App\Http\Controllers\Controller;
use App\Models\ApiToken;
use App\Services\Auth\Totp;
use App\Services\Auth\TwoFactor;
use App\Support\Phone;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Session\CacheBasedSessionHandler;
use Illuminate\Session\Store;
use Illuminate\Validation\ValidationException;

/**
 * Segurança › Verificação em duas etapas no app do celular (16/12/2026), com as mesmas regras e o mesmo serviço do site
 * (TwoFactor): ativar pelo app autenticador (a chave e o endereço otpauth, que o app abre no autenticador do aparelho) ou
 * pelo código no WhatsApp, confirmar com o primeiro código, trocar a forma, gerar códigos de recuperação e desativar,
 * sempre com um código válido da forma em uso quando ela já está ativa. A ativação em andamento, que o site guarda na
 * sessão do navegador, fica aqui numa sessão própria do aparelho (cache, 15 minutos).
 */
class TwoFactorController extends Controller
{
    public const SETUP_MINUTES = 15;

    public function __construct(protected TwoFactor $twoFactor) {}

    /** Ativar (ou trocar para) o app autenticador: devolve a chave e o endereço otpauth. */
    public function totp(Request $request): JsonResponse
    {
        return $this->withSession($request, function () use ($request) {
            $this->switching($request);
            $this->twoFactor->startSetup($request);

            return response()->json(['data' => ['setup' => $this->setup($request)] + ProfileController::payload($request->user())]);
        });
    }

    /** Ativar (ou trocar para) o WhatsApp: o primeiro código vai ao celular confirmado (chamar de novo reenvia). */
    public function whatsapp(Request $request): JsonResponse
    {
        return $this->withSession($request, function () use ($request) {
            if (! $this->twoFactor->setupPending($request, TwoFactor::WHATSAPP)) {
                $this->switching($request);
            }
            $this->twoFactor->startWhatsAppSetup($request, $request->user());

            return response()->json([
                'message' => 'Enviamos um código pelo WhatsApp para '.Phone::mask((string) $request->user()->phone).'.',
                'data' => ['setup' => $this->setup($request)] + ProfileController::payload($request->user()),
            ]);
        });
    }

    /** Código pelo WhatsApp para confirmar a troca, a desativação ou os códigos novos (quem usa o WhatsApp). */
    public function code(Request $request): JsonResponse
    {
        $user = $request->user();
        if (TwoFactor::method($user) !== TwoFactor::WHATSAPP) {
            return response()->json(['message' => 'Use o código do app autenticador.']);
        }
        if ($error = $this->twoFactor->sendWhatsApp($user)) {
            throw ValidationException::withMessages(['code' => $error]);
        }

        return response()->json(['message' => 'Enviamos um código pelo WhatsApp para '.TwoFactor::destination($user).'.']);
    }

    /** Confirma o primeiro código e ativa a forma escolhida; na primeira ativação, devolve os códigos de recuperação. */
    public function confirm(Request $request): JsonResponse
    {
        return $this->withSession($request, function () use ($request) {
            $request->validate(['code' => ['required', 'string', 'max:20']], [], ['code' => 'código']);
            $codes = $this->twoFactor->confirm($request, $request->user(), (string) $request->input('code'));

            return response()->json([
                'message' => $codes === [] ? 'Forma da verificação em duas etapas alterada. Os códigos de recuperação continuam os mesmos.' : 'Verificação em duas etapas ativada. Guarde os códigos de recuperação.',
                'data' => ['recovery_codes' => $codes] + ProfileController::payload($request->user()->fresh()),
            ]);
        });
    }

    public function cancel(Request $request): JsonResponse
    {
        return $this->withSession($request, function () use ($request) {
            $this->twoFactor->cancelSetup($request);

            return response()->json(['data' => ProfileController::payload($request->user())]);
        });
    }

    /** Códigos de recuperação novos (os anteriores deixam de valer). */
    public function recoveryCodes(Request $request): JsonResponse
    {
        $this->checked($request);
        $codes = $this->twoFactor->regenerateRecoveryCodes($request->user());

        return response()->json([
            'message' => 'Códigos de recuperação novos gerados. Os anteriores deixaram de valer.',
            'data' => ['recovery_codes' => $codes] + ProfileController::payload($request->user()->fresh()),
        ]);
    }

    public function destroy(Request $request): JsonResponse
    {
        $user = $request->user();
        if (TwoFactor::required($user)) {
            throw ValidationException::withMessages(['code' => 'A verificação em duas etapas é obrigatória para o Superadmin.']);
        }
        $this->checked($request);
        $this->twoFactor->disable($user);

        return response()->json(['message' => 'Verificação em duas etapas desativada.', 'data' => ProfileController::payload($user->fresh())]);
    }

    /** A ativação em andamento, sem o QR Code (o app mostra a chave e abre o endereço otpauth no autenticador). */
    protected function setup(Request $request): ?array
    {
        $setup = $this->twoFactor->setup($request, $request->user());
        if ($setup === null) {
            return null;
        }
        unset($setup['qr']);
        if ($setup['method'] === TwoFactor::TOTP) {
            $setup['uri'] = Totp::uri(str_replace(' ', '', $setup['secret']), (string) config('app.name'), $request->user()->email);
        }

        return $setup;
    }

    /** Trocar a forma de quem já usa a verificação pede antes um código válido; na primeira ativação, não. */
    protected function switching(Request $request): void
    {
        if (TwoFactor::enabled($request->user())) {
            $this->checked($request);
        }
    }

    protected function checked(Request $request): void
    {
        $request->validate(['code' => ['required', 'string', 'max:20']], ['code.required' => 'Digite o código da verificação em duas etapas.'], ['code' => 'código']);
        if (! TwoFactor::enabled($request->user())) {
            throw ValidationException::withMessages(['code' => 'A verificação em duas etapas não está ativa.']);
        }
        $this->twoFactor->verify($request->user(), (string) $request->input('code'));
    }

    /**
     * A sessão do aparelho para a ativação (o serviço guarda nela a chave até o primeiro código): uma por token, no cache,
     * gravada no fim mesmo quando a resposta é um erro de validação.
     */
    protected function withSession(Request $request, Closure $next): JsonResponse
    {
        $token = $request->attributes->get('api_token');
        $id = sha1('app-two-factor:'.($token instanceof ApiToken ? $token->id : $request->user()->id));
        $store = new Store('app_two_factor', new CacheBasedSessionHandler(cache()->store(), self::SETUP_MINUTES), $id);
        $store->start();
        $request->setLaravelSession($store);
        try {
            return $next();
        } finally {
            $store->save();
        }
    }
}
