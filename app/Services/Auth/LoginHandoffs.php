<?php

namespace App\Services\Auth;

use App\Models\User;
use App\Services\Firebase\FirebaseSessions;
use App\Services\OAuth\OAuthServer;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Entrada de quem já foi conferido (senha, Google, código por SMS ou WhatsApp ou cadastro): toda entrada passa por complete(), nunca
 * por Auth::login direto. Com a verificação em duas etapas ativa, complete() guarda a entrada e leva ao código; o
 * TwoFactorController termina por finish(). O login aberto pelo app do celular volta ao app com um código próprio
 * (AppLogins); o pedido de autorização de um aplicativo conectado (OAuth) feito antes de entrar volta ao consentimento.
 */
class LoginHandoffs
{
    /** Formas de entrar, como aparecem no log de atividades. */
    public const METHODS = ['password' => 'senha', 'google' => 'Google', 'sms' => 'código por SMS', 'whatsapp' => 'código pelo WhatsApp', 'signup' => 'cadastro', 'resume' => 'sessão do Firebase retomada'];

    /**
     * Conclui a entrada: abre a sessão do app e leva à página pedida.
     *
     * @param  string|null  $intended  página do app depois de entrar, como caminho (route(..., false)); sem ela, a que a
     *                                 pessoa queria ou o início
     * @param  array<string, string>  $flash  mensagens para a primeira tela do app (success, error)
     * @param  bool  $secondFactor  a segunda etapa já foi conferida nesta entrada (PhoneLogin::coversSecondStep)
     */
    public function complete(Request $request, User $user, string $method, bool $remember, ?string $intended = null, array $flash = [], bool $secondFactor = false): Response
    {
        // Verificação em duas etapas: a entrada fica guardada até o código do app autenticador ou do WhatsApp (TwoFactorController).
        // O cadastro nunca pede: a conta acabou de nascer sem ela.
        if ($method !== 'signup' && ! $secondFactor && TwoFactor::enabled($user)) {
            app(TwoFactor::class)->hold($request, $user, $method, $remember, $intended, $flash);

            return redirect()->route('login.two-factor');
        }

        return $this->finish($request, $user, $method, $remember, $intended, $flash);
    }

    /**
     * A entrada depois de todas as conferências (inclusive a do código da verificação em duas etapas).
     *
     * @param  array<string, string>  $flash
     */
    public function finish(Request $request, User $user, string $method, bool $remember, ?string $intended = null, array $flash = []): Response
    {
        // Login aberto pelo app do celular: a pessoa volta ao app com um código próprio, trocado por um token do
        // aparelho (AppLogins), e não abre sessão no site.
        $apps = app(AppLogins::class);
        if ($app = $apps->pending($request)) {
            return $apps->complete($request, $app, $user, $method);
        }
        $request->attributes->set('login_method', $method);
        // Sessão pelo Firebase (auth.firebase.web): o cookie do Firebase faz o papel do "Manter conectado" e decide se a
        // sessão vale (FirebaseSession). Sem ele (funcionalidade desligada ou falha do Firebase), a sessão de antes.
        $viaFirebase = app(FirebaseSessions::class)->open($request, $user, $remember);
        Auth::guard('web')->login($user, $remember && ! $viaFirebase);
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

    /**
     * Reabre a sessão do site a partir do cookie do Firebase ainda válido, quando a sessão do Laravel expirou antes dele
     * (middleware FirebaseSession). A pessoa já passou por todas as conferências, inclusive a verificação em duas etapas,
     * quando o cookie foi criado.
     */
    public function resume(Request $request, User $user): void
    {
        $request->attributes->set('login_method', 'resume');
        Auth::guard('web')->login($user);
        $request->session()->regenerate();
        $request->session()->put(FirebaseSessions::SESSION_KEY, $user->firebase_uid);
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
