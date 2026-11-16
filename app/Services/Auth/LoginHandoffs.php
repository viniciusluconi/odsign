<?php

namespace App\Services\Auth;

use App\Models\LoginHandoff;
use App\Models\User;
use App\Services\OAuth\OAuthServer;
use App\Support\AuthDomain;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * Login no endereço próprio (secure.odsign.com.br) e entrada no app:
 *
 * 1. O app (/entrar ou /cadastro) cria um estado aleatório, guarda o hash na própria sessão (os últimos, por causa das
 *    várias abas) e manda ao secure. com o estado na URL.
 * 2. O secure. guarda o estado na sessão dele e confere a pessoa (senha, Google, código por SMS ou cadastro) sem abrir
 *    sessão logada. Depois grava um repasse: código aleatório de uso único, válido por TTL_SECONDS e preso ao estado.
 * 3. O app troca o código pela própria sessão (/entrar/retorno) só se o estado estiver na sessão dele. Assim um link
 *    de retorno com o código de outra pessoa não faz ninguém entrar na conta errada (login CSRF).
 *
 * Sem o endereço do login (AUTH_DOMAIN vazio), complete() entra direto, como antes.
 */
class LoginHandoffs
{
    public const TTL_SECONDS = 60;

    /** Sessão do app: hash do estado => quando foi criado. */
    public const STATES = 'login.states';

    /** Sessão do secure.: estado que veio do app. */
    public const STATE = 'login.state';

    public const MAX_STATES = 5;

    public const STATE_HOURS = 2;

    /** Formas de entrar, como aparecem no log de atividades. */
    public const METHODS = ['password' => 'senha', 'google' => 'Google', 'sms' => 'código por SMS', 'signup' => 'cadastro'];

    /** App: novo estado do login, guardado (só o hash) na sessão do app. */
    public function newState(Request $request): string
    {
        $state = Str::random(40);
        $min = now()->subHours(self::STATE_HOURS)->getTimestamp();
        $states = collect((array) $request->session()->get(self::STATES, []))
            ->filter(fn ($at) => is_int($at) && $at >= $min)
            ->put(hash('sha256', $state), now()->getTimestamp())
            ->sortDesc()
            ->take(self::MAX_STATES)
            ->all();
        $request->session()->put(self::STATES, $states);

        return $state;
    }

    /**
     * secure.: estado que veio do app na URL das telas de entrada (fica na sessão para as telas seguintes) ou o já
     * guardado. Só as telas do login.state leem a URL: no retorno do Google, o "state" da URL é o do OAuth.
     */
    public function rememberState(Request $request): ?string
    {
        $query = $request->query('state');
        if (is_string($query) && self::validState($query)) {
            $request->session()->put(self::STATE, $query);

            return $query;
        }

        return $this->state($request);
    }

    /** secure.: estado guardado nesta sessão. */
    public function state(Request $request): ?string
    {
        $state = $request->session()->get(self::STATE);

        return is_string($state) && self::validState($state) ? $state : null;
    }

    public static function validState(string $state): bool
    {
        return (bool) preg_match('/^[A-Za-z0-9]{40}$/', $state);
    }

    /**
     * Conclui a entrada de quem já foi conferido. No secure.: grava o repasse e devolve ao app (o secure. não guarda
     * login). Sem o endereço do login: entra aqui mesmo, como antes.
     *
     * @param  string|null  $intended  página do app depois de entrar, como caminho (route(..., false)); sem ela, a que a
     *                                 pessoa queria ou o início
     * @param  array<string, string>  $flash  mensagens para a primeira tela do app (success, error)
     */
    public function complete(Request $request, User $user, string $method, bool $remember, ?string $intended = null, array $flash = []): Response
    {
        // Login aberto pelo app do celular: a pessoa volta ao app com um código próprio, trocado por um token do
        // aparelho (AppLogins), e não abre sessão no site.
        $apps = app(AppLogins::class);
        if ($app = $apps->pending($request)) {
            return $apps->complete($request, $app, $user, $method);
        }
        if (! AuthDomain::current($request)) {
            $request->attributes->set('login_method', $method);
            Auth::guard('web')->login($user, $remember);
            $request->session()->regenerate();
            foreach ($flash as $key => $message) {
                $request->session()->flash($key, $message);
            }
            // Pedido de autorização de um aplicativo (OAuth) feito antes de entrar: volta ao consentimento.
            if ($pending = app(OAuthServer::class)->takePending($request)) {
                $request->session()->forget('url.intended');

                return redirect()->to($pending);
            }
            if ($intended !== null) {
                $request->session()->forget('url.intended');

                return redirect()->to($intended);
            }

            return redirect()->intended(route('home'));
        }
        $state = $this->state($request);
        if (! $state) {
            return AuthDomain::away(AuthDomain::entryUrl('login', ['aviso' => 'expirou']));
        }
        $code = Str::random(48);
        LoginHandoff::create([
            'code_hash' => hash('sha256', $code),
            'state_hash' => hash('sha256', $state),
            'user_id' => $user->id,
            'method' => $method,
            'remember' => $remember,
            'intended' => $intended !== null ? self::appPath($intended) : null,
            'flash' => $flash ?: null,
            'ip' => $request->ip(),
            'user_agent' => mb_substr((string) $request->userAgent(), 0, 255),
            'expires_at' => now()->addSeconds(self::TTL_SECONDS),
        ]);
        // O estado vale uma vez: a próxima entrada nesta sessão do secure. passa de novo pelo app.
        $request->session()->forget(self::STATE);

        return AuthDomain::away(AuthDomain::appUrl('/entrar/retorno', ['code' => $code, 'state' => $state]));
    }

    /**
     * App: confere o código do retorno contra o estado da própria sessão e o consome (uso único, atômico). Devolve o
     * repasse ou null (inválido, vencido, já usado ou aberto em outro navegador).
     */
    public function consume(Request $request): ?LoginHandoff
    {
        $code = $request->query('code');
        $state = $request->query('state');
        if (! is_string($code) || ! preg_match('/^[A-Za-z0-9]{48}$/', $code) || ! is_string($state) || ! self::validState($state)) {
            return null;
        }
        $stateHash = hash('sha256', $state);
        $states = (array) $request->session()->get(self::STATES, []);
        if (! isset($states[$stateHash])) {
            return null;
        }
        $handoff = LoginHandoff::where('code_hash', hash('sha256', $code))->first();
        if (! $handoff || ! hash_equals($handoff->state_hash, $stateHash)) {
            return null;
        }
        // Uso único: só um pedido consome o código, e só dentro do prazo.
        $used = LoginHandoff::whereKey($handoff->id)->whereNull('consumed_at')->where('expires_at', '>', now())->update(['consumed_at' => now()]);
        if (! $used) {
            return null;
        }
        unset($states[$stateHash]);
        $request->session()->put(self::STATES, $states);

        return $handoff->refresh();
    }

    /**
     * Caminho no app (com a consulta) a partir de um caminho ou de um endereço do próprio app. Endereço de outro host,
     * caminho com "//" ou com barra invertida vira null (a página pedida nunca leva para fora do app).
     */
    public static function appPath(string $target): ?string
    {
        $parts = parse_url($target);
        if ($parts === false) {
            return null;
        }
        $appHost = strtolower((string) parse_url((string) config('app.url'), PHP_URL_HOST));
        if (isset($parts['host']) && strtolower($parts['host']) !== $appHost) {
            return null;
        }
        $path = $parts['path'] ?? '/';
        if (! str_starts_with($path, '/') || str_starts_with($path, '//') || str_contains($target, '\\')) {
            return null;
        }

        return $path.(isset($parts['query']) ? '?'.$parts['query'] : '');
    }
}
