<?php

namespace App\Http\Controllers\Mobile;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Models\UserIdentity;
use App\Services\Auth\AppleLogin;
use App\Services\Auth\AppleSignIn;
use App\Services\Auth\AppLogins;
use App\Services\Auth\GoogleLogin;
use App\Services\Auth\GoogleOAuth;
use App\Services\Auth\GoogleProfile;
use App\Services\Auth\IdTokens;
use App\Services\Auth\PasswordCheck;
use App\Services\Auth\PhoneLogin;
use App\Services\Auth\TwoFactor;
use App\Services\Auth\UserSessions;
use App\Services\Mobile\DeviceSessions;
use App\Services\Notifications\NotificationCenter;
use App\Services\Notifications\PlatformAlerts;
use App\Services\PhoneVerification;
use App\Services\SignupService;
use App\Services\Verification\EmailCodes;
use App\Services\Verification\VerificationCodes;
use App\Support\MobileApp;
use App\Support\Phone;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use RuntimeException;

/**
 * Login nas telas do próprio app do celular, sem abrir o navegador (docs/modulos/app-login.md): e-mail e senha,
 * o celular confirmado com o código pelo WhatsApp ou por SMS (PhoneLogin),
 * Continuar com o Google, Iniciar sessão com a Apple (iPhone) e Esqueci minha senha com código por e-mail. Toda entrada
 * termina no DeviceSessions::open, com as mesmas recusas do login antigo (AppLogins::refusal). O cadastro fica no
 * Mobile\SignupController.
 */
class AuthController extends Controller
{
    /** Validade do `identity` (Google ou Apple sem conta) para começar o cadastro. */
    public const IDENTITY_MINUTES = 60;

    public function __construct(protected DeviceSessions $sessions) {}

    /** GET /api/app/auth/options: o que a tela de login mostra. */
    public function options(Request $request, GoogleLogin $google, GoogleOAuth $oauth, AppleSignIn $apple, SignupService $signups, PhoneLogin $phones): JsonResponse
    {
        $platform = $request->query('platform') === 'android' ? 'android' : 'ios';
        $ids = $oauth->nativeClientIds();
        $client = $platform === 'android' ? $ids['web'] : $ids['ios'];

        return response()->json(['data' => [
            'signup' => $signups->available(),
            'password_reset' => true,
            'google' => $client && $google->offered() ? ['client_id' => $client] : null,
            'apple' => $platform === 'ios' && $apple->offered(),
            // Entrar com o celular (24/12/2026): os canais prontos, o padrão primeiro; null quando a entrada não o aceita.
            'phone' => $phones->offered() ? ['channels' => $phones->channels()] : null,
            'terms_url' => $signups->termsUrl(),
            'privacy_url' => $signups->privacyUrl(),
            'password_min' => 6,
        ]]);
    }

    /** POST /api/app/auth/login: e-mail e senha. */
    public function login(Request $request): JsonResponse
    {
        $data = $request->validate(['email' => ['required', 'email', 'max:190'], 'password' => ['required', 'string', 'max:200']] + DeviceSessions::rules(), [], ['email' => 'e-mail', 'password' => 'senha']);
        $guard = Auth::guard('web');
        $credentials = ['email' => mb_strtolower(trim($data['email'])), 'password' => $data['password']];
        try {
            // Com a entrada pelo Firebase nos apps (auth.firebase.apps), a senha é conferida no Firebase (PasswordCheck).
            $user = app(PasswordCheck::class)->user($credentials, 'auth.firebase.apps');
        } catch (RuntimeException $e) {
            throw ValidationException::withMessages(['email' => $e->getMessage()]);
        }
        if (! $user) {
            $user = User::where('email', $credentials['email'])->first();
            // Usuário bloqueado com a senha certa: diz o motivo, como o site.
            if ($user && $user->status === 'blocked' && Hash::check($credentials['password'], (string) $user->password)) {
                return $this->refused('bloqueado');
            }
            $alertKey = 'security-login:'.hash('sha256', mb_strtolower($credentials['email']));
            if (RateLimiter::hit($alertKey, 600) === 5) {
                NotificationCenter::safely(fn () => app(PlatformAlerts::class)->security('login'));
            }
            throw ValidationException::withMessages(['email' => 'E-mail ou senha incorretos.']);
        }
        $guard->getProvider()->rehashPasswordIfRequired($user, $credentials);

        return $this->enter($user, 'password', $data['device'] ?? []);
    }

    /**
     * POST /api/app/auth/phone/code: código no celular digitado, pelo WhatsApp (padrão) ou por SMS. A resposta é sempre a
     * mesma e sai antes do envio, como no site: nem o texto nem a espera dizem se o número tem conta.
     */
    public function phoneCode(Request $request, PhoneLogin $logins, PhoneVerification $verification): JsonResponse
    {
        $data = $request->validate(['phone' => ['required', 'string', 'max:30', Phone::rule()], 'channel' => ['nullable', 'in:whatsapp,sms']], [], ['phone' => 'número de telefone']);
        if (! $logins->offered()) {
            return $this->refusedWith('Entrar com o número de telefone não está disponível. Use o e-mail.');
        }
        $phone = (string) Phone::normalize($data['phone']);
        try {
            $logins->hitConnection($request->ip());
            $logins->hit($phone);
        } catch (RuntimeException $e) {
            throw ValidationException::withMessages(['phone' => $e->getMessage()]);
        }
        $channel = $logins->channel($data['channel'] ?? null);
        defer(fn () => $logins->send($phone, $channel))->always();
        $response = response()->json([
            'phone' => Phone::mask($phone),
            'channel' => $channel,
            'channels' => $logins->channels(),
            // O canal de verdade diria se a conta existe: o texto do app cita a reserva sempre que ela pode entrar.
            'sms_reserve' => $channel === 'whatsapp' && $verification->smsReserve(PhoneLogin::ACTION),
            'ttl' => $verification->codes($channel)->ttl(PhoneLogin::PURPOSE),
            'resend_in' => VerificationCodes::RESEND_SECONDS,
        ]);
        // Com o tamanho dito, o app não espera o fim do processo: o envio, só feito quando há conta, não aparece.
        $response->headers->set('Content-Length', (string) strlen((string) $response->getContent()));

        return $response;
    }

    /** POST /api/app/auth/phone/verify: o código certo entra; o app autenticador do Superadmin vem depois dele. */
    public function phoneVerify(Request $request, PhoneLogin $logins): JsonResponse
    {
        $data = $request->validate(['phone' => ['required', 'string', 'max:30', Phone::rule()], 'code' => ['required', 'string', 'max:12']] + DeviceSessions::rules(), [], ['phone' => 'número de telefone', 'code' => 'código']);
        $entry = $logins->offered() ? $logins->verify((string) Phone::normalize($data['phone']), $data['code']) : null;
        if (! $entry) {
            throw ValidationException::withMessages(['code' => 'Código incorreto ou expirado. Confira o código ou peça um novo.']);
        }

        return $this->enter($entry[0], $entry[1], $data['device'] ?? [], PhoneLogin::coversSecondStep($entry[0]));
    }

    /** POST /api/app/auth/google: id_token do Google recebido pelo app. */
    public function google(Request $request, IdTokens $tokens, GoogleOAuth $oauth, GoogleLogin $google): JsonResponse
    {
        $data = $request->validate(['id_token' => ['required', 'string', 'max:8192'], 'password' => ['nullable', 'string', 'max:200']] + DeviceSessions::rules());
        $ids = $oauth->nativeClientIds();
        if (! $google->offered() || ! ($ids['web'] || $ids['ios'])) {
            return $this->refusedWith('Entrar com o Google não está disponível no momento. Entre com o e-mail e a senha.');
        }
        try {
            $profile = GoogleProfile::fromClaims($tokens->google($data['id_token'], array_values(array_filter($ids))));
        } catch (RuntimeException $e) {
            return $this->refusedWith($e->getMessage());
        }

        return $this->external($google, $profile, UserIdentity::GOOGLE, $data);
    }

    /** POST /api/app/auth/apple: identityToken e authorizationCode da Apple (iPhone). */
    public function apple(Request $request, IdTokens $tokens, AppleSignIn $apple, AppleLogin $login): JsonResponse
    {
        $data = $request->validate([
            'identity_token' => ['required', 'string', 'max:8192'],
            'authorization_code' => ['nullable', 'string', 'max:512'],
            'first_name' => ['nullable', 'string', 'max:60'],
            'last_name' => ['nullable', 'string', 'max:80'],
            'password' => ['nullable', 'string', 'max:200'],
        ] + DeviceSessions::rules());
        if (! $apple->offered()) {
            return $this->refusedWith('Iniciar sessão com a Apple não está disponível no momento. Entre com o e-mail e a senha.');
        }
        try {
            $claims = $tokens->apple($data['identity_token'], $apple->bundleId());
        } catch (RuntimeException $e) {
            return $this->refusedWith($e->getMessage());
        }
        $given = trim((string) ($data['first_name'] ?? ''));
        $family = trim((string) ($data['last_name'] ?? ''));
        $profile = GoogleProfile::fromClaims([
            'sub' => $claims['sub'],
            'email' => $claims['email'] ?? '',
            // A Apple só entrega e-mails confirmados (o de retransmissão inclusive); sem e-mail no token, não há como achar a conta.
            'email_verified' => ! empty($claims['email']) && in_array($claims['email_verified'] ?? true, [true, 'true'], true),
            'name' => trim("{$given} {$family}"),
            'given_name' => $given,
            'family_name' => $family,
        ]);

        return $this->external($login, $profile, UserIdentity::APPLE, $data);
    }

    /** POST /api/app/auth/password/code: código para criar uma nova senha, no e-mail (resposta sempre igual). */
    public function passwordCode(Request $request, EmailCodes $codes): JsonResponse
    {
        $data = $request->validate(['email' => ['required', 'email', 'max:190']], [], ['email' => 'e-mail']);
        $user = $this->activeUser($data['email']);
        if ($user) {
            try {
                $codes->send('password', $user, (string) $user->email, ['account_id' => $user->account_id, 'user_id' => $user->id], ['nome' => Str::before((string) $user->name, ' ')]);
            } catch (RuntimeException) {
                // Mesma resposta de sempre: intervalo de reenvio, limite ou falha do e-mail.
            }
        }

        return response()->json([
            'message' => 'Se o e-mail estiver cadastrado, enviamos para ele um código de 6 dígitos.',
            'ttl' => VerificationCodes::TTL_MINUTES,
            'resend_in' => VerificationCodes::RESEND_SECONDS,
        ]);
    }

    /** POST /api/app/auth/password/reset: confere o código, grava a nova senha, encerra as outras sessões e entra. */
    public function passwordReset(Request $request, EmailCodes $codes, UserSessions $userSessions): JsonResponse
    {
        $data = $request->validate([
            'email' => ['required', 'email', 'max:190'],
            'code' => ['required', 'string', 'max:12'],
            'password' => ['required', 'string', 'max:200', Password::defaults()],
        ] + DeviceSessions::rules(), [], ['email' => 'e-mail', 'code' => 'código', 'password' => 'senha']);
        $user = $this->activeUser($data['email']);
        try {
            if (! $user) {
                throw new RuntimeException('invalid');
            }
            $codes->verify('password', $user, $data['code']);
        } catch (RuntimeException) {
            throw ValidationException::withMessages(['code' => 'Código incorreto ou expirado. Confira o código ou peça um novo.']);
        }
        $user->forceFill(['password' => $data['password'], 'email_verified_at' => $user->email_verified_at ?? now()])->save();
        $userSessions->end($user);
        event(new PasswordReset($user));

        return $this->enter($user, 'password', $data['device'] ?? []);
    }

    /**
     * Google ou Apple já conferidos: as regras de vínculo do site (GoogleLogin::resolve). Conta existente ainda sem o
     * vínculo pede a senha dela (o app repete a chamada com `password`); e-mail sem conta leva ao cadastro.
     *
     * @param  array<string, mixed>  $data
     */
    protected function external(GoogleLogin $login, GoogleProfile $profile, string $provider, array $data): JsonResponse
    {
        [$result, $user, $message] = $login->resolve($profile);
        if ($result === GoogleLogin::REFUSE || ! in_array($result, [GoogleLogin::LOGIN, GoogleLogin::CONFIRM, GoogleLogin::SIGNUP], true)) {
            return $this->refusedWith((string) $message);
        }
        if ($result === GoogleLogin::SIGNUP) {
            $secret = $provider === UserIdentity::APPLE ? app(AppleSignIn::class)->exchange((string) ($data['authorization_code'] ?? '')) : null;

            return response()->json([
                'status' => 'signup',
                'identity' => self::encodeIdentity($provider, $profile, $secret),
                'email' => $profile->email,
                'first_name' => $profile->givenName ?: Str::before($profile->name, ' '),
                'last_name' => $profile->familyName ?: trim(Str::after($profile->name, ' ')),
            ]);
        }
        if ($result === GoogleLogin::CONFIRM) {
            $password = (string) ($data['password'] ?? '');
            $name = $provider === UserIdentity::APPLE ? 'à Apple ID' : 'ao Google';
            if ($password === '') {
                return response()->json([
                    'status' => 'confirm',
                    'email' => $user->email,
                    'message' => "O e-mail {$user->email} já tem conta no ODSign. Digite a senha dessa conta para ligá-la {$name}; depois, é só entrar assim.",
                ]);
            }
            $key = 'app-link:'.$user->id;
            if (RateLimiter::tooManyAttempts($key, 5)) {
                throw ValidationException::withMessages(['password' => 'Muitas tentativas. Tente de novo em alguns minutos.']);
            }
            if (! Hash::check($password, (string) $user->password)) {
                RateLimiter::hit($key, 600);

                throw ValidationException::withMessages(['password' => 'Senha incorreta.']);
            }
            RateLimiter::clear($key);
            if ($refusal = $login->confirm($user, $profile)) {
                return $this->refusedWith($refusal);
            }
        } else {
            $login->touch($user);
        }
        if ($provider === UserIdentity::APPLE && ! empty($data['authorization_code'])) {
            self::storeAppleSecret($user, fn () => app(AppleSignIn::class)->exchange((string) $data['authorization_code']));
        }

        return $this->enter($user, $provider, $data['device'] ?? []);
    }

    /**
     * POST /api/app/auth/two-factor: o código do app autenticador ou do WhatsApp (ou de recuperação) com o `challenge`
     * recebido no login de quem ativou a verificação em duas etapas.
     */
    public function twoFactor(Request $request, TwoFactor $twoFactor): JsonResponse
    {
        $data = $request->validate(['challenge' => ['required', 'string', 'max:64'], 'code' => ['required', 'string', 'max:20']] + DeviceSessions::rules(), [], ['code' => 'código']);
        $held = $twoFactor->challenged($data['challenge']);
        if (! $held) {
            return $this->refusedWith('O tempo para digitar o código acabou. Entre de novo.');
        }
        $twoFactor->verify($held['user'], $data['code'], $held['firebase']);
        $twoFactor->forgetChallenge($data['challenge']);

        return $this->enter($held['user'], $held['method'], ($data['device'] ?? []) ?: $held['device'], true);
    }

    /**
     * POST /api/app/auth/two-factor/whatsapp: outro código pelo WhatsApp de quem usa o WhatsApp na verificação em duas
     * etapas, com o `challenge` do login (o primeiro já sai com o desafio; este é o Reenviar).
     */
    public function twoFactorWhatsApp(Request $request, TwoFactor $twoFactor): JsonResponse
    {
        $data = $request->validate(['challenge' => ['required', 'string', 'max:64']]);
        $held = $twoFactor->challenged($data['challenge']);
        if (! $held) {
            return $this->refusedWith('O tempo para digitar o código acabou. Entre de novo.');
        }
        if (TwoFactor::method($held['user']) !== TwoFactor::WHATSAPP) {
            return response()->json(['message' => 'Sua conta usa o código do app autenticador.', 'errors' => ['code' => ['Sua conta usa o código do app autenticador.']]], 422);
        }
        if ($error = $twoFactor->sendWhatsApp($held['user'])) {
            return response()->json(['message' => $error, 'errors' => ['code' => [$error]]], 422);
        }

        return response()->json(['status' => 'sent', 'phone' => TwoFactor::destination($held['user']), 'resend_in' => $twoFactor->whatsappCooldown($held['user'])]);
    }

    /**
     * Pessoa conferida: as recusas do app (as mesmas do login antigo), o desafio da verificação em duas etapas ou o
     * token do aparelho. O desafio sai como 403 com `code: two_factor` e o `challenge`: os apps antigos mostram a
     * mensagem (pedem para atualizar) e os novos pedem o código. `method` diz qual: `totp` (app autenticador) ou
     * `whatsapp` (11/12/2026), com o celular mascarado em `phone` e o código já enviado (`resend_in` até o Reenviar,
     * `send_error` quando não saiu). Os apps publicados até a 1.3 tratam a forma desconhecida como o app autenticador e
     * aceitam o código do WhatsApp na mesma tela, porque ele já foi enviado.
     */
    protected function enter(User $user, string $method, array $device, bool $secondFactor = false): JsonResponse
    {
        $user->loadMissing('account');
        if ($refusal = AppLogins::refusal($user)) {
            return $this->refused($refusal);
        }
        if (! $secondFactor && TwoFactor::enabled($user)) {
            $twoFactor = app(TwoFactor::class);
            if (TwoFactor::method($user) === TwoFactor::WHATSAPP) {
                $error = $twoFactor->sendWhatsAppIfNone($user);

                return response()->json([
                    'message' => $error ?? 'Enviamos um código pelo WhatsApp para '.TwoFactor::destination($user).'. Digite-o para entrar.',
                    'code' => 'two_factor',
                    'challenge' => $twoFactor->challenge($user, $method, $device),
                    'expires_in' => TwoFactor::TTL_MINUTES * 60,
                    'method' => TwoFactor::WHATSAPP,
                    'phone' => TwoFactor::destination($user),
                    'resend_in' => $twoFactor->whatsappCooldown($user),
                    'send_error' => $error,
                ], 403);
            }

            return response()->json([
                'message' => 'Sua conta usa a verificação em duas etapas. Atualize o app para entrar com o código do app autenticador.',
                'code' => 'two_factor',
                'challenge' => $twoFactor->challenge($user, $method, $device),
                'expires_in' => TwoFactor::TTL_MINUTES * 60,
                'method' => TwoFactor::TOTP,
            ], 403);
        }

        return response()->json(['status' => 'signed_in'] + $this->sessions->open($user, $method, $device));
    }

    protected function refused(string $code): JsonResponse
    {
        return response()->json(['message' => MobileApp::refusalMessage($code), 'code' => $code], 403);
    }

    protected function refusedWith(string $message): JsonResponse
    {
        return response()->json(['message' => $message !== '' ? $message : 'Não foi possível entrar. Tente de novo.', 'code' => 'refused'], 403);
    }

    protected function activeUser(string $email): ?User
    {
        $email = mb_strtolower(trim($email));

        return User::where('email', $email)->where('status', 'active')->first()
            ?? User::whereRaw('lower(email) = ?', [$email])->where('status', 'active')->first();
    }

    /** `identity` do cadastro: quem o Google ou a Apple confirmou (e o refresh token da Apple), cifrado com a APP_KEY. */
    public static function encodeIdentity(string $provider, GoogleProfile $profile, ?string $secret = null): string
    {
        return Crypt::encryptString(json_encode(['provider' => $provider, 'profile' => $profile->toArray(), 'secret' => $secret, 'at' => now()->getTimestamp()]));
    }

    /**
     * @return array{provider: string, profile: GoogleProfile, secret: string|null, at: int}|null o `identity` válido
     *                                                                                            (dentro do prazo) ou null
     */
    public static function decodeIdentity(mixed $value, int $minutes = self::IDENTITY_MINUTES): ?array
    {
        if (! is_string($value) || $value === '' || strlen($value) > 8192) {
            return null;
        }
        try {
            $data = json_decode(Crypt::decryptString($value), true);
        } catch (\Throwable) {
            return null;
        }
        if (! is_array($data) || ! in_array($data['provider'] ?? null, [UserIdentity::GOOGLE, UserIdentity::APPLE], true) || ! is_array($data['profile'] ?? null)
            || (int) ($data['at'] ?? 0) < now()->subMinutes($minutes)->getTimestamp()) {
            return null;
        }
        $profile = GoogleProfile::fromArray($data['profile']);
        if ($profile->subject === '' || $profile->email === '') {
            return null;
        }

        return ['provider' => $data['provider'], 'profile' => $profile, 'secret' => is_string($data['secret'] ?? null) ? $data['secret'] : null, 'at' => (int) $data['at']];
    }

    /** Guarda o refresh token da Apple no vínculo que ainda não tem (para revogar na exclusão da conta). */
    public static function storeAppleSecret(User $user, callable|string|null $secret): void
    {
        $identity = $user->identities()->where('provider', UserIdentity::APPLE)->first();
        if (! $identity || $identity->secret) {
            return;
        }
        $value = is_callable($secret) ? $secret() : $secret;
        if (is_string($value) && $value !== '') {
            $identity->forceFill(['secret' => $value])->save();
        }
    }
}
