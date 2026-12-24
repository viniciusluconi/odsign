<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\FeatureOverride;
use App\Models\User;
use App\Services\Auth\AppLogins;
use App\Services\Auth\GoogleLogin;
use App\Services\Auth\LoginHandoffs;
use App\Services\Auth\PasswordCheck;
use App\Services\Auth\PhoneLogin;
use App\Services\Auth\TwoFactor;
use App\Services\FeatureManager;
use App\Services\Firebase\FirebaseSessions;
use App\Services\Notifications\NotificationCenter;
use App\Services\Notifications\PlatformAlerts;
use App\Services\PhoneVerification;
use App\Services\SignupService;
use App\Services\Sms\FirebasePhoneAuth;
use App\Services\Sms\SmsCodes;
use App\Services\Sms\SmsService;
use App\Services\Verification\VerificationCodes;
use App\Support\Phone;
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
 * Entrar com e-mail e senha, com o celular confirmado (código pelo WhatsApp ou SMS, PhoneLogin) ou com código por SMS (no
 * celular confirmado da conta do e-mail digitado). A sessão é aberta pelo LoginHandoffs. O código por SMS pedido pelo e-mail
 * não vale para o Superadmin; o celular, o Google e a Apple valem.
 */
class LoginController extends Controller
{
    /** Sessão: o e-mail ou o celular do login por código (a tela do código não revela se ele existe). */
    public const SMS_SESSION = 'login.sms';

    /** Pedidos de código para entrar por conexão (IP) e hora, existindo ou não a conta. */
    public const SMS_PER_IP_HOUR = 10;

    /** Avisos que chegam pela URL (?aviso=), como o link de troca de e-mail. */
    public const NOTICES = [
        'expirou' => 'Sua tentativa de entrar expirou. Entre de novo.',
        'suspensa' => 'Conta suspensa. Fale com o suporte.',
        'bloqueado' => 'Usuário bloqueado.',
        // Link de confirmação do e-mail novo aberto sem estar logado (EmailChangeController).
        'email' => 'E-mail de login trocado. Entre com o novo endereço.',
        'email-invalido' => 'O link de confirmação do e-mail venceu, já foi usado ou foi substituído por um pedido mais novo. Entre e peça a troca de novo em Meu perfil.',
        'email-em-uso' => 'O novo e-mail passou a ser usado por outra pessoa. Entre e peça a troca com outro endereço em Meu perfil.',
    ];

    public function show(Request $request): Response
    {
        $email = $request->query('email');
        // Aviso fixo no cartão, não um toast que some em segundos: o ?aviso= (tentativa expirada, conta suspensa ou
        // bloqueada) ou o motivo que outro fluxo trouxe para cá (ex.: Continuar com o Google recusado).
        $notice = $request->query('aviso');
        $text = is_string($notice) && isset(self::NOTICES[$notice]) ? self::NOTICES[$notice] : null;
        $flashed = $request->session()->pull('error');
        $text ??= is_string($flashed) && $flashed !== '' ? $flashed : null;

        // Login aberto pelo app do celular (AppLogins): sem o cadastro. No iPhone, sem o Google (a regra 4.8 da App Store
        // pediria também "Iniciar sessão com a Apple"; ver docs/estrategia-app-ios.md); no Android, com o Google e sem o
        // código por SMS (docs/modulos/app-android.md).
        $platform = app(AppLogins::class)->pendingPlatform($request);
        $fromApp = $platform !== null;
        $bySms = $platform !== 'android' && self::smsOffered(app(SmsService::class));
        $byPhone = $platform !== 'android' && app(PhoneLogin::class)->offered() ? (app(PhoneLogin::class)->channels()[0] ?? null) : null;

        return Inertia::render('Auth/Login', [
            'status' => session('status'),
            'notice' => $text ? ['text' => $text, 'tone' => in_array($notice, ['expirou', 'email'], true) ? 'info' : 'warning'] : null,
            'email' => is_string($email) && filter_var($email, FILTER_VALIDATE_EMAIL) ? $email : null,
            // Cadastro público disponível: o login mostra o "Experimente grátis".
            'signup' => ! $fromApp && app(SignupService::class)->available(),
            // Outras formas de entrar, quando prontas (cada conta ainda passa pelas funcionalidades login.google e login.sms).
            'google' => ($platform === null || $platform === 'android') && app(GoogleLogin::class)->offered(),
            'sms' => $bySms,
            // O campo aceita também o celular (PhoneLogin): o canal do código, WhatsApp ou, sem ele, SMS; null: só o e-mail.
            'phone' => $byPhone,
            // reCAPTCHA do código por SMS pelo Firebase (FirebasePhoneAuth::SERVER_PURPOSES); null: sai pela SMS Mais.
            'captcha' => $bySms || $byPhone === 'sms' ? app(FirebasePhoneAuth::class)->config() : null,
        ]);
    }

    public function store(Request $request, LoginHandoffs $handoffs): HttpResponse
    {
        $credentials = $request->validate(['email' => ['required', 'email'], 'password' => ['required', 'string']]);
        $guard = Auth::guard('web');
        // Só confere a senha: a sessão é aberta pelo LoginHandoffs.
        try {
            $user = app(PasswordCheck::class)->user($credentials, 'auth.firebase.web');
        } catch (RuntimeException $e) {
            throw ValidationException::withMessages(['email' => $e->getMessage()]);
        }
        if (! $user) {
            $alertKey = 'security-login:'.hash('sha256', mb_strtolower(trim($credentials['email'])));
            if (RateLimiter::hit($alertKey, 600) === 5) {
                NotificationCenter::safely(fn () => app(PlatformAlerts::class)->security('login'));
            }
            throw ValidationException::withMessages(['email' => 'E-mail ou senha incorretos.']);
        }
        if (! $user instanceof User || ! $user->isActive()) {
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
        if (app(AppLogins::class)->pendingPlatform($request) === 'android') {
            throw ValidationException::withMessages(['email' => 'O código por SMS não está disponível no app. Entre com a senha ou com o Google.']);
        }
        $this->hitConnection($request, 'email');
        $email = mb_strtolower(trim($data['email']));
        // O reenvio da tela do código não traz o "Manter conectado": vale o escolhido no login para o mesmo e-mail.
        $previous = $this->codePending($request);
        $remember = $request->has('remember') ? $request->boolean('remember')
            : ($previous && ($previous['email'] ?? null) === $email ? (bool) ($previous['remember'] ?? true) : true);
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

    /**
     * POST /login/telefone: código no celular digitado, pelo WhatsApp (padrão) ou por SMS. A resposta é sempre a mesma e sai
     * antes do envio: nem o texto nem a espera dizem se o número tem conta.
     */
    public function sendPhone(Request $request, PhoneLogin $logins): RedirectResponse
    {
        // A tela do código pede outro sem mandar o número de novo: vale o do pedido em andamento.
        $previous = $this->codePending($request);
        if (! $request->has('phone') && ! isset($previous['phone'])) {
            return redirect()->route('login');
        }
        $data = $request->validate(['phone' => ['sometimes', 'required', 'string', 'max:30', Phone::rule()], 'channel' => ['nullable', 'in:whatsapp,sms']], [], ['phone' => 'número de telefone']);
        if (! $logins->offered() || app(AppLogins::class)->pendingPlatform($request) === 'android') {
            throw ValidationException::withMessages(['phone' => 'Entrar com o número de telefone não está disponível. Use o e-mail.']);
        }
        $phone = isset($data['phone']) ? (string) Phone::normalize($data['phone']) : $previous['phone'];
        $this->hitConnection($request, 'phone');
        try {
            $logins->hit($phone);
        } catch (RuntimeException $e) {
            throw ValidationException::withMessages(['phone' => $e->getMessage()]);
        }
        $channels = $logins->channels();
        $channel = in_array($data['channel'] ?? null, $channels, true) ? $data['channel'] : $channels[0];
        $remember = $request->has('remember') ? $request->boolean('remember')
            : ($previous && ($previous['phone'] ?? null) === $phone ? (bool) ($previous['remember'] ?? true) : true);
        $request->session()->put(self::SMS_SESSION, ['phone' => $phone, 'channel' => $channel, 'remember' => $remember, 'at' => now()->getTimestamp()]);
        defer(fn () => $logins->send($phone, $channel))->always();
        // Com o tamanho dito, o navegador não espera o fim do processo (php -S): o envio, só feito quando há conta, não aparece.
        $response = redirect()->route('login.code');
        $response->headers->set('Content-Length', (string) strlen((string) $response->getContent()));

        return $response;
    }

    /** Limite de pedidos de código por conexão, igual para o que existe e o que não existe. */
    protected function hitConnection(Request $request, string $field): void
    {
        $key = 'login-sms:'.($request->ip() ?: 'sem-ip');
        if (RateLimiter::tooManyAttempts($key, self::SMS_PER_IP_HOUR)) {
            throw ValidationException::withMessages([$field => 'Muitos códigos pedidos a partir desta conexão. Tente de novo em uma hora ou entre com '.($field === 'phone' ? 'o e-mail e a senha.' : 'a senha.')]);
        }
        RateLimiter::hit($key, 3600);
    }

    /** GET /login/codigo */
    public function codeForm(Request $request): Response|RedirectResponse
    {
        $pending = $this->codePending($request);
        if (! $pending) {
            return redirect()->route('login');
        }

        if (isset($pending['phone'])) {
            $channels = app(PhoneLogin::class)->channels();

            return Inertia::render('Auth/LoginCode', [
                'phone' => Phone::mask($pending['phone']), 'channel' => $pending['channel'], 'channels' => $channels,
                // O canal de verdade diria se a conta existe: o texto cita a reserva sempre que ela pode entrar.
                'smsReserve' => $pending['channel'] === 'whatsapp' && app(PhoneVerification::class)->smsReserve(PhoneLogin::ACTION),
                'ttl' => VerificationCodes::TTL_MINUTES, 'resendIn' => VerificationCodes::RESEND_SECONDS,
                'captcha' => in_array('sms', $channels, true) ? app(FirebasePhoneAuth::class)->config() : null,
            ]);
        }

        return Inertia::render('Auth/LoginCode', ['email' => $pending['email'], 'ttl' => VerificationCodes::TTL_MINUTES, 'resendIn' => VerificationCodes::RESEND_SECONDS, 'captcha' => app(FirebasePhoneAuth::class)->config()]);
    }

    /** POST /login/codigo: o código certo entra (pelo repasse ao app, com o "Manter conectado" escolhido). */
    public function verifyCode(Request $request, LoginHandoffs $handoffs, SmsService $sms, SmsCodes $codes): HttpResponse
    {
        $request->validate(['code' => ['required', 'string', 'max:12']], [], ['code' => 'código']);
        $pending = $this->codePending($request);
        if (isset($pending['phone'])) {
            $entry = app(PhoneLogin::class)->verify($pending['phone'], (string) $request->input('code'));
            if (! $entry) {
                return back()->withErrors(['code' => 'Código incorreto ou expirado. Confira o código ou peça um novo.']);
            }
            $request->session()->forget(self::SMS_SESSION);

            return $handoffs->complete($request, $entry[0], $entry[1], (bool) ($pending['remember'] ?? true), secondFactor: PhoneLogin::coversSecondStep($entry[0]));
        }
        $user = $pending ? User::where('email', $pending['email'])->where('status', 'active')->first() : null;
        try {
            if (! $user || ! self::smsAllowed($user, $sms)) {
                throw new RuntimeException('invalid');
            }
            $row = $codes->verify('login', $user, (string) $request->input('code'));
            // O código vale só no celular que o recebeu: trocado o celular depois do envio (chip perdido, outro número
            // confirmado), o código que foi para o número antigo não entra.
            if ((string) $row->getAttribute('phone') !== (string) $user->phone) {
                throw new RuntimeException('invalid');
            }
        } catch (RuntimeException) {
            return back()->withErrors(['code' => 'Código incorreto ou expirado. Confira o código ou peça um novo.']);
        }
        $request->session()->forget(self::SMS_SESSION);

        return $handoffs->complete($request, $user, 'sms', (bool) ($pending['remember'] ?? true));
    }

    /**
     * Entrar com código por SMS vale para quem tem celular confirmado e a funcionalidade ligada; nunca o Superadmin nem
     * quem usa a verificação em duas etapas (só pelo app autenticador, sem SMS).
     */
    public static function smsAllowed(User $user, SmsService $sms): bool
    {
        return ! $user->is_superadmin && $user->isActive() && $user->phone && $user->phone_verified_at
            && ! TwoFactor::enabled($user) && feature('login.sms', $user) && $sms->ready('login_code');
    }

    /**
     * Botão Receber código por SMS na tela de entrada (ninguém identificado ainda): ação pronta e a funcionalidade ligada
     * no padrão global ou em alguma conta ou usuário, como o Continuar com o Google (GoogleLogin::offered).
     */
    public static function smsOffered(SmsService $sms): bool
    {
        return $sms->ready('login_code') && (app(FeatureManager::class)->enabledForAccount('login.sms', null)
            || FeatureOverride::where('feature_key', 'login.sms')->whereIn('scope', ['account', 'user'])->where('enabled', true)->exists());
    }

    /** @return array{email?: string, phone?: string, channel?: string, remember: bool, at: int}|null */
    protected function codePending(Request $request): ?array
    {
        $pending = $request->session()->get(self::SMS_SESSION);
        if (! is_array($pending) || ! is_string($pending['email'] ?? $pending['phone'] ?? null) || (int) ($pending['at'] ?? 0) < now()->subMinutes(VerificationCodes::TTL_MINUTES + 5)->getTimestamp()) {
            return null;
        }

        return $pending;
    }

    public function destroy(Request $request): HttpResponse
    {
        app(FirebaseSessions::class)->close($request);
        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        // Recarrega a página inteira (no Inertia, 409 com X-Inertia-Location): quem saiu do Superadmin com o ajuste ao
        // vivo (HMR) tinha as telas do Vite, que deixam de valer junto com a sessão, e o login montado por elas não
        // carregava (o Sair "não fazia nada").
        return Inertia::location(route('login'));
    }
}
