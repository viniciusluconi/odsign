<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Auth\LoginHandoffs;
use App\Services\OAuth\OAuthServer;
use App\Support\AuthDomain;
use App\Support\SignupOrigin;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Lado do app do login no endereço próprio (AUTH_DOMAIN): cria o estado e manda ao secure. (/entrar e /cadastro, também
 * pelos endereços antigos) e, na volta, troca o código de uso único pela sessão do app (/entrar/retorno).
 */
class LoginEntryController extends Controller
{
    public function __construct(protected LoginHandoffs $handoffs) {}

    /** /entrar (e o /login antigo): quem já está no app segue para o início. */
    public function login(Request $request): Response
    {
        if ($request->user()) {
            return redirect()->route('home');
        }
        $email = $request->query('email');
        $notice = $request->query('aviso');

        return AuthDomain::away(route('login', array_filter([
            'state' => $this->handoffs->newState($request),
            'email' => is_string($email) && filter_var($email, FILTER_VALIDATE_EMAIL) ? $email : null,
            'aviso' => is_string($notice) && isset(LoginController::NOTICES[$notice]) ? $notice : null,
        ])));
    }

    /**
     * /cadastro no app (site, contratação, links salvos): o plano escolhido no site segue junto, com a origem (campanha
     * UTM e endereço de onde a pessoa chegou, App\Support\SignupOrigin).
     */
    public function signup(Request $request): Response
    {
        if ($request->user()) {
            return redirect()->route('home');
        }
        $plan = $request->query('plano');

        return AuthDomain::away(route('signup', array_filter([
            'state' => $this->handoffs->newState($request),
            'plano' => is_string($plan) && ctype_digit($plan) ? $plan : null,
        ]) + SignupOrigin::query($request)));
    }

    /** /entrar/retorno: o código do secure. abre a sessão no app, na página pedida. */
    public function back(Request $request): RedirectResponse
    {
        $handoff = $this->handoffs->consume($request);
        if (! $handoff) {
            return redirect()->to(AuthDomain::entryUrl('login', ['aviso' => 'expirou']));
        }
        $user = User::find($handoff->user_id);
        if (! $user || ! $user->canSignIn()) {
            return redirect()->to(AuthDomain::entryUrl('login', ['aviso' => $user?->signInRefusal() ?? 'suspensa']));
        }
        $request->attributes->set('login_method', $handoff->method);
        Auth::guard('web')->login($user, $handoff->remember);
        $request->session()->regenerate();
        foreach ($handoff->flash ?? [] as $key => $message) {
            if (in_array($key, ['success', 'error'], true) && is_string($message)) {
                $request->session()->flash($key, $message);
            }
        }
        // Pedido de autorização de um aplicativo (OAuth) feito antes de entrar ou de criar a conta: volta ao
        // consentimento, à frente do destino do cadastro, do Google e do código por SMS (a mensagem de boas-vindas segue).
        if ($pending = app(OAuthServer::class)->takePending($request)) {
            $request->session()->forget('url.intended');

            return redirect()->to($pending);
        }
        if ($handoff->intended) {
            $request->session()->forget('url.intended');

            return redirect()->to(AuthDomain::appUrl($handoff->intended));
        }

        return redirect()->intended(route('home'));
    }

    /** Endereços antigos do esqueci a senha e da nova senha (e-mails já enviados): o mesmo caminho no secure. */
    public function legacy(Request $request): RedirectResponse
    {
        return redirect()->away(AuthDomain::root().$request->getRequestUri());
    }
}
