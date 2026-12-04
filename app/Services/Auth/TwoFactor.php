<?php

namespace App\Services\Auth;

use App\Models\ActivityLog;
use App\Models\User;
use App\Services\Sms\FirebasePhoneAuth;
use App\Services\Sms\SmsCodes;
use App\Services\Sms\SmsService;
use App\Support\Phone;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;

/**
 * Verificação em duas etapas (03/12/2026, docs/estrategia-login.md): depois da senha, do Google, da Apple ou do código
 * por SMS, quem ativou digita o código do app autenticador (TOTP) ou um dos códigos de recuperação. Vale no site
 * (LoginHandoffs::complete) e nos apps do celular (Mobile\AuthController); nunca no cadastro (a conta acabou de nascer
 * sem ela) nem no "acessar como". Obrigatória para o Superadmin (config auth.two_factor.superadmin, EnsureSuperadmin).
 *
 * Também por SMS (04/12/2026): no lugar do app autenticador, um código de 6 dígitos no celular confirmado, pelo
 * SmsService (SMS Mais) e pela ação `two_factor_code`, que nasce desligada. Quem escolhe o SMS
 * não entra só com o código por SMS (seriam dois passos no mesmo celular) e o Superadmin fica no app autenticador.
 *
 * SMS como alternativa (04/12/2026): quem usa o app autenticador (inclusive o Superadmin) e tem celular confirmado pode
 * pedir "Receber código por SMS" na tela do código, menos quando entrou pelo próprio código por SMS (smsFallback).
 */
class TwoFactor
{
    /** Minutos para digitar o código depois da senha (no site e no app). */
    public const TTL_MINUTES = 10;

    /** Tentativas erradas por pessoa antes de esperar (a cada 5 minutos). */
    public const MAX_ATTEMPTS = 5;

    public const RECOVERY_CODES = 8;

    private const SETUP_SESSION = 'two_factor.setup';

    private const LOGIN_SESSION = 'two_factor.login';

    /** Formas da verificação: app autenticador ou código por SMS. */
    public const TOTP = 'totp';

    public const SMS = 'sms';

    public function __construct(protected SmsCodes $smsCodes, protected SmsService $sms) {}

    public static function enabled(User $user): bool
    {
        return $user->two_factor_confirmed_at !== null && (self::storedMethod($user) === self::SMS || (string) $user->two_factor_secret !== '');
    }

    /** Forma em uso (null: desativada). */
    public static function method(User $user): ?string
    {
        return self::enabled($user) ? self::storedMethod($user) : null;
    }

    /** O Superadmin precisa ativar antes de abrir a área dele. */
    public static function required(User $user): bool
    {
        return $user->is_superadmin && (bool) config('auth.two_factor.superadmin', true);
    }

    /** Obrigatória e ainda não cumprida: o Superadmin só cumpre com o app autenticador. */
    public static function missing(User $user): bool
    {
        return self::required($user) && self::method($user) !== self::TOTP;
    }

    /** O SMS pode ser escolhido: celular confirmado, a ação pronta e fora do Superadmin. */
    public function smsAvailable(User $user): bool
    {
        return ! $user->is_superadmin && $user->phone && $user->phone_verified_at && $this->sms->ready('two_factor_code');
    }

    /**
     * SMS como alternativa ao app autenticador na tela do código: celular confirmado, a ação pronta e a entrada não ter
     * sido pelo código por SMS (os dois passos no mesmo celular).
     */
    public function smsFallback(User $user, string $loginMethod): bool
    {
        return self::method($user) === self::TOTP && $loginMethod !== 'sms' && $user->phone && $user->phone_verified_at
            && $this->sms->ready('two_factor_code');
    }

    /** Celular mascarado da alternativa por SMS (null sem ela). */
    public function smsFallbackDestination(User $user, string $loginMethod): ?string
    {
        return $this->smsFallback($user, $loginMethod) ? Phone::mask((string) $user->phone) : null;
    }

    /** Celular mascarado para onde vai o código (null fora do SMS). */
    public static function smsDestination(User $user): ?string
    {
        return self::method($user) === self::SMS && $user->phone ? Phone::mask($user->phone) : null;
    }

    private static function storedMethod(User $user): string
    {
        return $user->two_factor_method === self::SMS ? self::SMS : self::TOTP;
    }

    // ── Ativar (Configurações › Segurança) ───────────────────────────────────────────────────────────────────────────

    /** Começa a ativação: o segredo fica só na sessão até a pessoa digitar o primeiro código. */
    public function startSetup(Request $request): void
    {
        $request->session()->put(self::SETUP_SESSION, ['method' => self::TOTP, 'secret' => Totp::secret(), 'at' => time()]);
    }

    /**
     * Começa a ativação por SMS: o código vai ao celular confirmado e a ativação espera na sessão.
     *
     * @throws ValidationException no campo `code` (sem o SMS ou o envio recusado)
     */
    public function startSmsSetup(Request $request, User $user): void
    {
        if (! $this->smsAvailable($user)) {
            throw ValidationException::withMessages(['code' => 'O código por SMS precisa de um celular confirmado no seu perfil.']);
        }
        $this->sendSmsOrFail($user);
        $request->session()->put(self::SETUP_SESSION, ['method' => self::SMS, 'at' => time()]);
    }

    /**
     * A ativação em andamento: o QR Code (SVG) do app autenticador ou o celular do SMS.
     *
     * @return array{method: string, secret?: string, uri?: string, qr?: string, phone?: string}|null
     */
    public function setup(Request $request, User $user): ?array
    {
        $setup = $this->pendingSetup($request);
        if ($setup === null) {
            return null;
        }
        if ($setup['method'] === self::SMS) {
            return ['method' => self::SMS, 'phone' => Phone::mask((string) $user->phone)];
        }
        $secret = (string) $setup['secret'];
        $uri = Totp::uri($secret, (string) config('app.name'), $user->email);
        $svg = (new \TCPDF2DBarcode($uri, 'QRCODE,M'))->getBarcodeSVGcode(4, 4, '#0E132F');

        return ['method' => self::TOTP, 'secret' => trim(chunk_split($secret, 4, ' ')), 'uri' => $uri, 'qr' => 'data:image/svg+xml;base64,'.base64_encode($svg)];
    }

    public function cancelSetup(Request $request): void
    {
        $request->session()->forget(self::SETUP_SESSION);
    }

    /**
     * Confere o primeiro código e ativa.
     *
     * @return list<string> os códigos de recuperação (mostrados uma vez só)
     */
    public function confirm(Request $request, User $user, string $code): array
    {
        $setup = $this->pendingSetup($request);
        if ($setup === null) {
            throw ValidationException::withMessages(['code' => 'O tempo para ativar acabou. Comece de novo.']);
        }
        $this->throttle($user);
        if ($setup['method'] === self::SMS) {
            $this->checkSms($user, $code);
            $secret = null;
            $step = null;
        } else {
            $secret = (string) $setup['secret'];
            $step = Totp::verify($secret, $code);
            if ($step === null) {
                $this->failed($user);
                throw ValidationException::withMessages(['code' => 'Código incorreto. Confira o código no app autenticador e o horário do celular.']);
            }
        }
        $this->cleared($user);
        $codes = self::newRecoveryCodes();
        $user->forceFill([
            'two_factor_method' => $setup['method'],
            'two_factor_secret' => $secret,
            'two_factor_recovery_codes' => self::hashCodes($codes),
            'two_factor_confirmed_at' => now(),
            'two_factor_last_step' => $step,
        ])->save();
        $this->cancelSetup($request);
        ActivityLog::record('two_factor_enabled', $user, ['method' => $setup['method']], $user->activityLabel());

        return $codes;
    }

    /** Desativa (pede um código válido antes, no controller). */
    public function disable(User $user, string $by = 'self'): void
    {
        $user->forceFill(['two_factor_method' => null, 'two_factor_secret' => null, 'two_factor_recovery_codes' => null, 'two_factor_confirmed_at' => null, 'two_factor_last_step' => null])->save();
        ActivityLog::record('two_factor_disabled', $user, ['by' => $by], $user->activityLabel());
    }

    /** @return list<string> códigos de recuperação novos (os antigos deixam de valer) */
    public function regenerateRecoveryCodes(User $user): array
    {
        $codes = self::newRecoveryCodes();
        $user->forceFill(['two_factor_recovery_codes' => self::hashCodes($codes)])->save();
        ActivityLog::record('two_factor_codes', $user, [], $user->activityLabel());

        return $codes;
    }

    public function recoveryCodesLeft(User $user): int
    {
        return count((array) $user->two_factor_recovery_codes);
    }

    // ── Conferir o código ─────────────────────────────────────────────────────────────────────────────────────────────

    // ── Código por SMS ───────────────────────────────────────────────────────────────────────────────────────────────

    /**
     * Envia o código da verificação ao celular confirmado (login, desativar e códigos novos).
     *
     * @return string|null a mensagem para a tela quando não saiu
     */
    public function sendSms(User $user): ?string
    {
        if (! $user->phone || ! $user->phone_verified_at) {
            return 'Não há celular confirmado para receber o código. Use um código de recuperação.';
        }
        try {
            $this->smsCodes->send('two_factor', $user, (string) $user->phone, ['user_id' => $user->id, 'account_id' => $user->account_id]);

            return null;
        } catch (RuntimeException $e) {
            return $e->getMessage();
        }
    }

    /** Envia o código, se ainda não há um valendo (a página do código pode ser recarregada sem gastar outro SMS). */
    public function sendSmsIfNone(User $user): ?string
    {
        return $this->smsCodes->pending('two_factor', $user) ? null : $this->sendSms($user);
    }

    /** Segundos até poder pedir outro código por SMS. */
    public function smsCooldown(User $user): int
    {
        return $this->smsCodes->cooldown('two_factor', $user);
    }

    private function sendSmsOrFail(User $user): void
    {
        if ($error = $this->sendSms($user)) {
            throw ValidationException::withMessages(['code' => $error]);
        }
    }

    /** Confere o código por SMS; errado, a mensagem do código (tentativas restantes, expirado). */
    private function checkSms(User $user, string $code): void
    {
        try {
            $this->smsCodes->verify('two_factor', $user, $code);
        } catch (RuntimeException $e) {
            $this->failed($user);
            throw ValidationException::withMessages(['code' => $e->getMessage()]);
        }
    }

    // ── Conferir o código ─────────────────────────────────────────────────────────────────────────────────────────────

    /**
     * Confere o código do app autenticador, o enviado por SMS ou um código de recuperação (que deixa de valer). Erra
     * demais, espera.
     *
     * @throws ValidationException no campo `code`
     */
    public function verify(User $user, string $code, bool $smsFallback = false): void
    {
        $this->throttle($user);
        $digits = (bool) preg_match('/^\d[\d\s]*$/', trim($code));
        // Código por SMS pelo Firebase: chega como o token do Firebase (SmsCodes::verify confere).
        if (FirebasePhoneAuth::looksLikeToken($code) && (self::method($user) === self::SMS || ($smsFallback && $this->smsCodes->pending('two_factor', $user)))) {
            $this->checkSms($user, $code);
            $this->cleared($user);

            return;
        }
        if ($digits && self::method($user) === self::SMS) {
            $this->checkSms($user, $code);
            $this->cleared($user);

            return;
        }
        // Alternativa por SMS pedida: vale o código do app ou o do SMS.
        if ($digits && $smsFallback && $this->smsCodes->pending('two_factor', $user)) {
            if (! $this->accepts($user, $code)) {
                $this->checkSms($user, $code);
            }
            $this->cleared($user);

            return;
        }
        if (! $this->accepts($user, $code)) {
            $this->failed($user);
            throw ValidationException::withMessages(['code' => self::method($user) === self::SMS ? 'Código incorreto. Confira o código de recuperação.' : 'Código incorreto. Confira o código no app autenticador ou use um código de recuperação.']);
        }
        $this->cleared($user);
    }

    protected function accepts(User $user, string $code): bool
    {
        if (! self::enabled($user)) {
            return false;
        }
        $code = trim($code);
        if (self::method($user) === self::TOTP && preg_match('/^\d[\d\s]*$/', $code)) {
            // Trava a linha: dois pedidos com o mesmo código ao mesmo tempo não entram os dois.
            return DB::transaction(function () use ($user, $code) {
                $fresh = User::whereKey($user->id)->lockForUpdate()->first();
                $step = $fresh ? Totp::verify((string) $fresh->two_factor_secret, $code, $fresh->two_factor_last_step) : null;
                if ($step === null) {
                    return false;
                }
                $fresh->forceFill(['two_factor_last_step' => $step])->save();
                $user->setRawAttributes($fresh->getAttributes(), true);

                return true;
            });
        }

        return DB::transaction(function () use ($user, $code) {
            $fresh = User::whereKey($user->id)->lockForUpdate()->first();
            $hash = self::hashCode($code);
            $codes = array_values((array) $fresh?->two_factor_recovery_codes);
            foreach ($codes as $i => $stored) {
                if (hash_equals((string) $stored, $hash)) {
                    unset($codes[$i]);
                    $fresh->forceFill(['two_factor_recovery_codes' => array_values($codes)])->save();
                    $user->setRawAttributes($fresh->getAttributes(), true);
                    ActivityLog::record('two_factor_recovery_used', $fresh, ['left' => count($codes)], $fresh->activityLabel());

                    return true;
                }
            }

            return false;
        });
    }

    // ── Entrada no site: o passo entre a senha e a sessão ────────────────────────────────────────────────────────────

    /**
     * Guarda a entrada conferida na sessão (sem logar) até o código.
     *
     * @param  array<string, string>  $flash
     */
    public function hold(Request $request, User $user, string $method, bool $remember, ?string $intended, array $flash): void
    {
        $request->session()->put(self::LOGIN_SESSION, ['user' => $user->id, 'method' => $method, 'remember' => $remember, 'intended' => $intended, 'flash' => $flash, 'at' => time()]);
    }

    /** @return array{user: User, method: string, remember: bool, intended: ?string, flash: array<string, string>}|null */
    public function held(Request $request): ?array
    {
        $held = $request->session()->get(self::LOGIN_SESSION);
        if (! is_array($held) || time() - (int) ($held['at'] ?? 0) > self::TTL_MINUTES * 60) {
            return null;
        }
        $user = User::whereKey($held['user'] ?? 0)->where('status', 'active')->first();

        return $user ? ['user' => $user, 'method' => (string) $held['method'], 'remember' => (bool) $held['remember'], 'intended' => $held['intended'] ?? null, 'flash' => (array) ($held['flash'] ?? [])] : null;
    }

    public function release(Request $request): void
    {
        $request->session()->forget(self::LOGIN_SESSION);
    }

    // ── Entrada nos apps do celular ──────────────────────────────────────────────────────────────────────────────────

    /**
     * Desafio do app: um código opaco que o app devolve com o código de 6 dígitos (POST /api/app/auth/two-factor).
     *
     * @param  array<string, mixed>  $device
     */
    public function challenge(User $user, string $method, array $device): string
    {
        $token = Str::random(48);
        Cache::put('app-2fa:'.hash('sha256', $token), ['user' => $user->id, 'method' => $method, 'device' => $device], now()->addMinutes(self::TTL_MINUTES));

        return $token;
    }

    /** @return array{user: User, method: string, device: array<string, mixed>}|null */
    public function challenged(string $token): ?array
    {
        $held = Cache::get('app-2fa:'.hash('sha256', $token));
        if (! is_array($held)) {
            return null;
        }
        $user = User::whereKey($held['user'] ?? 0)->where('status', 'active')->first();

        return $user ? ['user' => $user, 'method' => (string) $held['method'], 'device' => (array) ($held['device'] ?? [])] : null;
    }

    public function forgetChallenge(string $token): void
    {
        Cache::forget('app-2fa:'.hash('sha256', $token));
    }

    // ── Apoio ─────────────────────────────────────────────────────────────────────────────────────────────────────────

    /** @return array{method: string, secret?: string}|null */
    private function pendingSetup(Request $request): ?array
    {
        $setup = $request->session()->get(self::SETUP_SESSION);
        if (! is_array($setup) || time() - (int) ($setup['at'] ?? 0) > self::TTL_MINUTES * 60) {
            return null;
        }
        $method = ($setup['method'] ?? self::TOTP) === self::SMS ? self::SMS : self::TOTP;
        if ($method === self::TOTP && (string) ($setup['secret'] ?? '') === '') {
            return null;
        }

        return $method === self::SMS ? ['method' => self::SMS] : ['method' => self::TOTP, 'secret' => (string) $setup['secret']];
    }

    private function throttle(User $user): void
    {
        $key = 'two-factor:'.$user->id;
        if (RateLimiter::tooManyAttempts($key, self::MAX_ATTEMPTS)) {
            $minutes = max(1, (int) ceil(RateLimiter::availableIn($key) / 60));
            throw ValidationException::withMessages(['code' => "Muitas tentativas. Tente de novo em {$minutes} min."]);
        }
    }

    private function failed(User $user): void
    {
        RateLimiter::hit('two-factor:'.$user->id, 300);
    }

    private function cleared(User $user): void
    {
        RateLimiter::clear('two-factor:'.$user->id);
    }

    /** @return list<string> */
    private static function newRecoveryCodes(): array
    {
        return array_map(fn () => strtolower(Str::random(5).'-'.Str::random(5)), range(1, self::RECOVERY_CODES));
    }

    /**
     * @param  list<string>  $codes
     * @return list<string>
     */
    private static function hashCodes(array $codes): array
    {
        return array_map(self::hashCode(...), $codes);
    }

    private static function hashCode(string $code): string
    {
        return hash_hmac('sha256', strtolower(preg_replace('/\s+/', '', $code) ?? ''), (string) config('app.key'));
    }
}
