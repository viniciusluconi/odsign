<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Auth\AppLogins;
use App\Services\Auth\GoogleLogin;
use App\Services\Auth\GoogleOAuth;
use App\Services\Auth\GoogleProfile;
use App\Services\Auth\LoginHandoffs;
use App\Services\Sms\FirebasePhoneAuth;
use App\Services\Sms\SmsCodes;
use App\Services\Sms\SmsService;
use App\Support\Phone;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use RuntimeException;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

/**
 * Continuar com o Google, no login e no cadastro (regras em GoogleLogin). A ida ao Google e a volta são páginas
 * inteiras; quem entra segue pelo LoginHandoffs, como no login com senha.
 */
class GoogleController extends Controller
{
    /** Sessão: o andamento da ida ao Google (state do OAuth, verificador do PKCE, de onde veio). */
    public const OAUTH = 'google.oauth';

    /** Sessão: vínculo esperando a confirmação (senha ou código por SMS). */
    public const PENDING = 'google.pending';

    /** Sessão: cadastro com nome e e-mail vindos do Google (lido pelo SignupController). */
    public const SIGNUP = 'signup.google';

    public const PENDING_MINUTES = 10;

    /** Google sem conta do ODSign no login do app (sem caminho de cadastro nem de contratação, como MobileApp::refusalMessage). */
    public const APP_WITHOUT_ACCOUNT = 'Não há um usuário do ODSign com este e-mail do Google. O app é para os usuários das contas do ODSign: entre com o e-mail de um usuário da sua conta.';

    public function __construct(protected GoogleOAuth $google, protected GoogleLogin $logins, protected LoginHandoffs $handoffs) {}

    /** GET /google: vai ao Google. ?para=cadastro volta ao cadastro quando a recusa for lá. */
    public function redirect(Request $request): RedirectResponse
    {
        $from = $request->query('para') === 'cadastro' ? 'signup' : 'login';
        if (! $this->google->configured()) {
            return redirect()->route($from)->with('error', 'Entrar com o Google não está disponível no momento.');
        }
        // Login aberto pelo app do iPhone: o Google não aparece lá (regra 4.8 da App Store) e o endereço direto também
        // não leva ao Google. No app do Android, o Google vale (docs/modulos/app-android.md).
        $platform = app(AppLogins::class)->pendingPlatform($request);
        if ($platform !== null && $platform !== 'android') {
            return redirect()->route('login')->with('error', 'Entrar com o Google não está disponível no app. Entre com o e-mail e a senha.');
        }
        $state = Str::random(32);
        $verifier = Str::random(64);
        $request->session()->put(self::OAUTH, ['state' => $state, 'verifier' => $verifier, 'from' => $from, 'at' => now()->getTimestamp()]);

        // Sem o e-mail digitado como sugestão (login_hint): ao Google vai só o pedido de login.
        return redirect()->away($this->google->authorizationUrl($state, $verifier));
    }

    /** GET /google/retorno: o Google devolve o código; decide entre entrar, confirmar o vínculo, cadastrar ou recusar. */
    public function callback(Request $request): HttpResponse
    {
        $oauth = $request->session()->pull(self::OAUTH);
        $from = is_array($oauth) && ($oauth['from'] ?? null) === 'signup' ? 'signup' : 'login';
        if (! is_array($oauth) || ! is_string($request->query('state')) || ! hash_equals((string) ($oauth['state'] ?? ''), $request->query('state'))
            || (int) ($oauth['at'] ?? 0) < now()->subMinutes(self::PENDING_MINUTES)->getTimestamp()) {
            return redirect()->route($from)->with('error', 'A conexão com o Google expirou. Tente de novo.');
        }
        if ($request->filled('error') || ! is_string($request->query('code'))) {
            return redirect()->route($from)->with('error', $request->query('error') === 'access_denied' ? 'Entrada com o Google cancelada.' : 'O Google não confirmou a entrada. Tente de novo.');
        }
        try {
            $profile = $this->google->profile($request->query('code'), (string) $oauth['verifier']);
        } catch (RuntimeException $e) {
            return redirect()->route($from)->with('error', $e->getMessage());
        }
        [$result, $user, $message] = $this->logins->resolve($profile);
        // No app não há cadastro: e-mail do Google sem conta do ODSign volta ao login com a explicação neutra.
        if (app(AppLogins::class)->pending($request) && ($result === GoogleLogin::SIGNUP || $message === GoogleLogin::SIGNUP_OFF)) {
            return redirect()->route('login')->with('error', self::APP_WITHOUT_ACCOUNT);
        }

        return match ($result) {
            GoogleLogin::LOGIN => $this->enter($request, $user),
            GoogleLogin::CONFIRM => $this->askConfirmation($request, $user, $profile),
            GoogleLogin::SIGNUP => $this->startSignup($request, $profile),
            default => redirect()->route($from)->with('error', $message),
        };
    }

    /** GET /google/vincular: confirmação única antes de ligar o Google a uma conta já usada. */
    public function confirmForm(Request $request, SmsService $sms): Response|RedirectResponse
    {
        [$user, $profile] = $this->pending($request) ?? [null, null];
        if (! $user) {
            return redirect()->route('login')->with('error', 'A confirmação expirou. Entre de novo com o Google.');
        }

        return Inertia::render('Auth/GoogleConfirm', [
            'email' => $user->email,
            'googleEmail' => $profile->email,
            'sms' => $this->smsAvailable($user, $sms) ? Phone::mask($user->phone) : null,
            'ttl' => app(SmsCodes::class)->ttl('login'),
            'resendIn' => $this->smsAvailable($user, $sms) ? app(SmsCodes::class)->cooldown('login', $user) : 0,
            'captcha' => $this->smsAvailable($user, $sms) ? app(FirebasePhoneAuth::class)->captchaConfig('login') : null,
        ]);
    }

    /** POST /google/vincular/senha */
    public function confirmPassword(Request $request): HttpResponse
    {
        [$user, $profile] = $this->pending($request) ?? [null, null];
        if (! $user) {
            return redirect()->route('login')->with('error', 'A confirmação expirou. Entre de novo com o Google.');
        }
        $request->validate(['password' => ['required', 'string']], [], ['password' => 'senha']);
        if (! Hash::check((string) $request->input('password'), (string) $user->password)) {
            throw ValidationException::withMessages(['password' => 'Senha incorreta.']);
        }

        return $this->confirmLink($request, $user, $profile);
    }

    /** POST /google/vincular/sms: código no celular confirmado da conta. */
    public function sendSms(Request $request, SmsService $sms, SmsCodes $codes): RedirectResponse
    {
        [$user] = $this->pending($request) ?? [null];
        if (! $user || ! $this->smsAvailable($user, $sms)) {
            return redirect()->route('google.confirm')->with('error', 'O código por SMS não está disponível para esta conta. Use a senha.');
        }
        try {
            $codes->send('login', $user, (string) $user->phone, ['account_id' => $user->account_id, 'user_id' => $user->id], ['nome' => $user->name]);
        } catch (RuntimeException $e) {
            return back()->withErrors(['code' => $e->getMessage()]);
        }

        return back()->with('success', 'Código enviado por SMS para '.Phone::mask((string) $user->phone).'.');
    }

    /** POST /google/vincular/codigo */
    public function confirmCode(Request $request, SmsCodes $codes, SmsService $sms): HttpResponse
    {
        [$user, $profile] = $this->pending($request) ?? [null, null];
        if (! $user) {
            return redirect()->route('login')->with('error', 'A confirmação expirou. Entre de novo com o Google.');
        }
        $request->validate(['code' => ['required', 'string', 'max:12']], [], ['code' => 'código']);
        try {
            // Código pedido antes de o SMS deixar de valer para esta pessoa (login.sms desligada, celular trocado) não confirma.
            if (! $this->smsAvailable($user, $sms)) {
                throw new RuntimeException('O código por SMS não está disponível para esta conta. Use a senha.');
            }
            $row = $codes->verify('login', $user, (string) $request->input('code'));
            // Como no login por código (LoginController::verifyCode): o código vale só no celular que o recebeu. Trocado
            // o celular depois do envio, o código que foi para o número antigo não confirma o vínculo.
            if ((string) $row->getAttribute('phone') !== (string) $user->phone) {
                throw new RuntimeException('O celular da conta mudou depois do envio. Peça um novo código.');
            }
        } catch (RuntimeException $e) {
            throw ValidationException::withMessages(['code' => $e->getMessage()]);
        }

        return $this->confirmLink($request, $user, $profile);
    }

    /** POST /google/vincular/cancelar */
    public function cancel(Request $request): RedirectResponse
    {
        $request->session()->forget(self::PENDING);

        return redirect()->route('login');
    }

    protected function enter(Request $request, User $user): HttpResponse
    {
        $this->logins->touch($user);

        return $this->handoffs->complete($request, $user, 'google', true);
    }

    protected function askConfirmation(Request $request, User $user, GoogleProfile $profile): RedirectResponse
    {
        $request->session()->put(self::PENDING, ['user_id' => $user->id, 'profile' => $profile->toArray(), 'at' => now()->getTimestamp()]);

        return redirect()->route('google.confirm');
    }

    protected function startSignup(Request $request, GoogleProfile $profile): RedirectResponse
    {
        $request->session()->put(self::SIGNUP, $profile->toArray() + ['at' => now()->getTimestamp()]);
        $request->session()->forget('signup.id');

        return redirect()->route('signup');
    }

    protected function confirmLink(Request $request, User $user, GoogleProfile $profile): HttpResponse
    {
        $request->session()->forget(self::PENDING);
        // Conferido de novo: a conta pode ter mudado (bloqueio, outro vínculo) durante a confirmação.
        if ($refusal = $this->logins->confirm($user, $profile)) {
            return redirect()->route('login')->with('error', $refusal);
        }

        return $this->enter($request, $user);
    }

    /** @return array{0: User, 1: GoogleProfile}|null */
    protected function pending(Request $request): ?array
    {
        $pending = $request->session()->get(self::PENDING);
        if (! is_array($pending) || (int) ($pending['at'] ?? 0) < now()->subMinutes(self::PENDING_MINUTES)->getTimestamp()) {
            return null;
        }
        $user = User::find($pending['user_id'] ?? 0);

        return $user ? [$user, GoogleProfile::fromArray((array) ($pending['profile'] ?? []))] : null;
    }

    /** O código por SMS confirma só quando ele mesmo valeria para entrar (LoginController::smsAllowed, com login.sms). */
    /** O código por SMS confirma o vínculo, menos no login do app do Android (que não tem o código por SMS). */
    protected function smsAvailable(User $user, SmsService $sms): bool
    {
        if (app(AppLogins::class)->pendingPlatform(request()) === 'android') {
            return false;
        }

        return LoginController::smsAllowed($user, $sms);
    }
}
