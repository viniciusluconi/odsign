<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Auth\AppLogins;
use App\Services\Auth\GoogleLogin;
use App\Services\Auth\LoginHandoffs;
use App\Services\Notifications\NotificationCenter;
use App\Services\Notifications\PlatformAlerts;
use App\Services\SignupService;
use App\Services\Sms\SmsCodes;
use App\Services\Sms\SmsService;
use App\Services\Verification\VerificationCodes;
use App\Support\AuthDomain;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use RuntimeException;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

/**
 * Entrar com e-mail e senha ou com código por SMS (no celular confirmado da conta do e-mail digitado). Com o endereço do
 * login (AUTH_DOMAIN), a tela fica no secure. e a pessoa é só conferida lá: quem entra é o app, pelo repasse de uso
 * único (LoginHandoffs). O Superadmin entra só com e-mail e senha.
 */
class LoginController extends Controller
{
    /** Sessão: o e-mail do login por código (a tela do código não revela se ele existe). */
    public const SMS_SESSION = 'login.sms';

    /** Pedidos de código para entrar por conexão (IP) e hora, existindo ou não a conta. */
    public const SMS_PER_IP_HOUR = 10;

    /** Avisos que chegam pela URL (?aviso=), quando a mensagem vem de outro endereço (o app ou o retorno do login). */
    public const NOTICES = [
        'expirou' => 'Sua tentativa de entrar expirou. Entre de novo.',
        'suspensa' => 'Conta suspensa. Fale com o suporte.',
        'bloqueado' => 'Usuário bloqueado.',
        // Conta suspensa aguardando um plano pago: só o administrador entra (para contratar).
        'plano' => 'A conta está suspensa até contratar um plano. Peça ao administrador da conta para contratar um plano.',
        // Link de confirmação do e-mail novo aberto sem estar logado (EmailChangeController).
        'email' => 'E-mail de login trocado. Entre com o novo endereço.',
        'email-invalido' => 'O link de confirmação do e-mail venceu, já foi usado ou foi substituído por um pedido mais novo. Entre e peça a troca de novo em Meu perfil.',
        'email-em-uso' => 'O novo e-mail passou a ser usado por outra pessoa. Entre e peça a troca com outro endereço em Meu perfil.',
    ];

    public function show(Request $request): Response
    {
        $email = $request->query('email');
        // Aviso fixo no cartão, não um toast que some em segundos: o ?aviso= (tentativa expirada, conta suspensa,
        // bloqueada ou aguardando plano) ou o motivo que outro fluxo trouxe para cá (ex.: Continuar com o Google recusado).
        $notice = $request->query('aviso');
        $text = is_string($notice) && isset(self::NOTICES[$notice]) ? self::NOTICES[$notice] : null;
        $flashed = $request->session()->pull('error');
        $text ??= is_string($flashed) && $flashed !== '' ? $flashed : null;

        // Login aberto pelo app do celular (AppLogins): sem o cadastro e sem o Google (no app, a regra 4.8 da App Store
        // pediria também "Iniciar sessão com a Apple"; ver docs/estrategia-app-ios.md).
        $fromApp = app(AppLogins::class)->pending($request) !== null;

        return Inertia::render('Auth/Login', [
            'status' => session('status'),
            'notice' => $text ? ['text' => $text, 'tone' => in_array($notice, ['expirou', 'email'], true) ? 'info' : 'warning'] : null,
            'email' => is_string($email) && filter_var($email, FILTER_VALIDATE_EMAIL) ? $email : null,
            // Cadastro público disponível: o login mostra o "Experimente grátis".
            'signup' => ! $fromApp && app(SignupService::class)->available(),
            // Outras formas de entrar, quando prontas (cada conta ainda passa pelas funcionalidades login.google e login.sms).
            'google' => ! $fromApp && app(GoogleLogin::class)->offered(),
            'sms' => app(SmsService::class)->ready('login_code'),
        ]);
    }

    public function store(Request $request, LoginHandoffs $handoffs): HttpResponse
    {
        $credentials = $request->validate(['email' => ['required', 'email'], 'password' => ['required', 'string']]);
        $guard = Auth::guard('web');
        // Só confere a senha: a sessão é aberta pelo LoginHandoffs (aqui mesmo ou, no secure., no app).
        if (! $guard->validate($credentials + ['status' => 'active'])) {
            $alertKey = 'security-login:'.hash('sha256', mb_strtolower(trim($credentials['email'])));
            if (RateLimiter::hit($alertKey, 600) === 5) {
                NotificationCenter::safely(fn () => app(PlatformAlerts::class)->security('login'));
            }
            throw ValidationException::withMessages(['email' => 'E-mail ou senha incorretos.']);
        }
        $user = $guard->getLastAttempted();
        if (! $user instanceof User || ! $user->canSignIn()) {
            throw ValidationException::withMessages(['email' => self::NOTICES[$user instanceof User ? ($user->signInRefusal() ?? 'suspensa') : 'suspensa'] ?? self::NOTICES['suspensa']]);
        }
        $guard->getProvider()->rehashPasswordIfRequired($user, $credentials);

        return $handoffs->complete($request, $user, 'password', $request->boolean('remember'));
    }

    /**
     * POST /login/sms: código no celular confirmado da conta do e-mail digitado. A resposta é sempre a mesma (não revela
     * quais e-mails existem nem se têm celular), como na recuperação de senha; o limite por conexão vale para todos.
     */
    public function sendSms(Request $request, SmsService $sms, SmsCodes $codes): RedirectResponse
    {
        $data = $request->validate(['email' => ['required', 'email']], [], ['email' => 'e-mail']);
        $key = 'login-sms:'.($request->ip() ?: 'sem-ip');
        if (RateLimiter::tooManyAttempts($key, self::SMS_PER_IP_HOUR)) {
            throw ValidationException::withMessages(['email' => 'Muitos códigos pedidos a partir desta conexão. Tente de novo em uma hora ou entre com a senha.']);
        }
        RateLimiter::hit($key, 3600);
        $email = mb_strtolower(trim($data['email']));
        // O reenvio da tela do código não traz o "Manter conectado": vale o escolhido no login para o mesmo e-mail.
        $previous = $this->smsPending($request);
        $remember = $request->has('remember') ? $request->boolean('remember')
            : ($previous && $previous['email'] === $email ? (bool) ($previous['remember'] ?? true) : true);
        $request->session()->put(self::SMS_SESSION, ['email' => $email, 'remember' => $remember, 'at' => now()->getTimestamp()]);
        $user = User::where('email', $email)->where('status', 'active')->first();
        if ($user && self::smsAllowed($user, $sms)) {
            try {
                $codes->send('login', $user, (string) $user->phone, ['account_id' => $user->account_id, 'user_id' => $user->id], ['nome' => $user->name]);
            } catch (RuntimeException) {
                // Mesma tela de sempre: a falha (intervalo de reenvio, limite ou envio) fica no histórico do Superadmin.
            }
        }

        return redirect()->route('login.code');
    }

    /** GET /login/codigo */
    public function codeForm(Request $request): Response|RedirectResponse
    {
        $pending = $this->smsPending($request);
        if (! $pending) {
            return redirect()->route('login');
        }

        return Inertia::render('Auth/LoginCode', ['email' => $pending['email'], 'ttl' => VerificationCodes::TTL_MINUTES, 'resendIn' => VerificationCodes::RESEND_SECONDS]);
    }

    /** POST /login/codigo: o código certo entra (pelo repasse ao app, com o "Manter conectado" escolhido). */
    public function verifyCode(Request $request, LoginHandoffs $handoffs, SmsService $sms, SmsCodes $codes): HttpResponse
    {
        $request->validate(['code' => ['required', 'string', 'max:12']], [], ['code' => 'código']);
        $pending = $this->smsPending($request);
        $user = $pending ? User::where('email', $pending['email'])->where('status', 'active')->first() : null;
        try {
            if (! $user || ! self::smsAllowed($user, $sms)) {
                throw new RuntimeException('invalid');
            }
            $codes->verify('login', $user, (string) $request->input('code'));
        } catch (RuntimeException) {
            return back()->withErrors(['code' => 'Código incorreto ou expirado. Confira o código ou peça um novo.']);
        }
        $request->session()->forget(self::SMS_SESSION);

        return $handoffs->complete($request, $user, 'sms', (bool) ($pending['remember'] ?? true));
    }

    /** Entrar com código por SMS vale para quem tem celular confirmado e a funcionalidade ligada; nunca o Superadmin. */
    public static function smsAllowed(User $user, SmsService $sms): bool
    {
        return ! $user->is_superadmin && $user->canSignIn() && $user->phone && $user->phone_verified_at
            && feature('login.sms', $user) && $sms->ready('login_code');
    }

    /** @return array{email: string, remember: bool, at: int}|null */
    protected function smsPending(Request $request): ?array
    {
        $pending = $request->session()->get(self::SMS_SESSION);
        if (! is_array($pending) || ! is_string($pending['email'] ?? null) || (int) ($pending['at'] ?? 0) < now()->subMinutes(VerificationCodes::TTL_MINUTES + 5)->getTimestamp()) {
            return null;
        }

        return $pending;
    }

    public function destroy(Request $request): HttpResponse
    {
        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return AuthDomain::enabled() ? AuthDomain::away(AuthDomain::entryUrl()) : redirect()->route('login');
    }
}
