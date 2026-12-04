<?php

namespace App\Services\Auth;

use App\Models\ActivityLog;
use App\Models\User;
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
 * Verificação em duas etapas (docs/estrategia-login.md, seção 11): depois da senha, do Google ou da Apple, quem ativou
 * digita o código de 6 dígitos enviado por SMS ao celular confirmado (SmsCodes, finalidade `two_factor`, ação
 * `two_factor_code`; no site pelo Firebase, com a SMS Mais de reserva) ou um dos códigos de recuperação. Vale no site
 * (LoginHandoffs::complete) e nos apps do celular (Mobile\AuthController); nunca no cadastro (a conta acabou de nascer
 * sem ela) nem no "acessar como". Obrigatória para o Superadmin (config auth.two_factor.superadmin, EnsureSuperadmin).
 *
 * Só por SMS desde 04/12/2026 (o app autenticador saiu; quem o usava passou para o SMS com o celular confirmado, pela
 * migração `two_factor_sms_only`). Quem usa a verificação não entra só com o código por SMS (os dois passos no mesmo
 * celular: LoginController::smsOffered).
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

    /** A única forma da verificação (o valor de `users.two_factor_method` e do `method` da API dos apps). */
    public const SMS = 'sms';

    public function __construct(protected SmsCodes $smsCodes, protected SmsService $sms) {}

    public static function enabled(User $user): bool
    {
        return $user->two_factor_confirmed_at !== null;
    }

    /** Forma em uso (null: desativada). */
    public static function method(User $user): ?string
    {
        return self::enabled($user) ? self::SMS : null;
    }

    /** O Superadmin precisa ativar antes de abrir a área dele. */
    public static function required(User $user): bool
    {
        return $user->is_superadmin && (bool) config('auth.two_factor.superadmin', true);
    }

    /** Obrigatória e ainda não ativada. */
    public static function missing(User $user): bool
    {
        return self::required($user) && ! self::enabled($user);
    }

    /** Pode ativar: celular confirmado e a ação do SMS pronta. */
    public function smsAvailable(User $user): bool
    {
        return $this->unavailableReason($user) === null;
    }

    /** O que falta para ativar (null: pode ativar). */
    public function unavailableReason(User $user): ?string
    {
        if (! $user->phone || ! $user->phone_verified_at) {
            return 'Confirme o seu celular em Meu perfil para ativar a verificação em duas etapas.';
        }

        return $this->sms->ready('two_factor_code') ? null : 'O envio de códigos por SMS está indisponível no momento. Tente mais tarde ou fale com o suporte.';
    }

    /** Celular mascarado para onde vai o código (null desativada). */
    public static function smsDestination(User $user): ?string
    {
        return self::enabled($user) && $user->phone ? Phone::mask($user->phone) : null;
    }

    // ── Ativar (Configurações › Segurança) ───────────────────────────────────────────────────────────────────────────

    /**
     * Começa a ativação: o código vai ao celular confirmado e a ativação espera na sessão.
     *
     * @throws ValidationException no campo `code` (sem o SMS ou o envio recusado)
     */
    public function startSetup(Request $request, User $user): void
    {
        if ($reason = $this->unavailableReason($user)) {
            throw ValidationException::withMessages(['code' => $reason]);
        }
        $this->sendSmsOrFail($user);
        $request->session()->put(self::SETUP_SESSION, ['at' => time()]);
    }

    /** A ativação em andamento: o celular que recebeu o código. @return array{method: string, phone: string}|null */
    public function setup(Request $request, User $user): ?array
    {
        return $this->pendingSetup($request) ? ['method' => self::SMS, 'phone' => Phone::mask((string) $user->phone)] : null;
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
        if (! $this->pendingSetup($request)) {
            throw ValidationException::withMessages(['code' => 'O tempo para ativar acabou. Comece de novo.']);
        }
        $this->throttle($user);
        $this->checkSms($user, $code);
        $this->cleared($user);
        $codes = self::newRecoveryCodes();
        $user->forceFill([
            'two_factor_method' => self::SMS,
            'two_factor_recovery_codes' => self::hashCodes($codes),
            'two_factor_confirmed_at' => now(),
        ])->save();
        $this->cancelSetup($request);
        ActivityLog::record('two_factor_enabled', $user, ['method' => self::SMS], $user->activityLabel());

        return $codes;
    }

    /** Desativa (pede um código válido antes, no controller). */
    public function disable(User $user, string $by = 'self'): void
    {
        $user->forceFill(['two_factor_method' => null, 'two_factor_recovery_codes' => null, 'two_factor_confirmed_at' => null])->save();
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

    // ── Código por SMS ───────────────────────────────────────────────────────────────────────────────────────────────

    /**
     * Envia o código da verificação ao celular confirmado (login, ativar, desativar e códigos novos).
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
        return $this->smsPending($user) ? null : $this->sendSms($user);
    }

    /** Já há um código por SMS valendo. */
    public function smsPending(User $user): bool
    {
        return (bool) $this->smsCodes->pending('two_factor', $user);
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

    /** Confere o código por SMS (os 6 dígitos ou o token do Firebase); errado, a mensagem do código. */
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
     * Confere o código enviado por SMS ou um código de recuperação (que deixa de valer). Erra demais, espera.
     *
     * @throws ValidationException no campo `code`
     */
    public function verify(User $user, string $code): void
    {
        $this->throttle($user);
        if (! self::enabled($user)) {
            throw ValidationException::withMessages(['code' => 'A verificação em duas etapas não está ativa.']);
        }
        if (self::isRecoveryCode($code)) {
            $this->useRecoveryCode($user, $code);
        } else {
            $this->checkSms($user, $code);
        }
        $this->cleared($user);
    }

    /** Formato do código de recuperação ("xxxxx-xxxxx"): nem os 6 dígitos nem o token do Firebase. */
    public static function isRecoveryCode(string $code): bool
    {
        $code = trim($code);

        return $code !== '' && strlen($code) <= 40 && ! preg_match('/^\d[\d\s]*$/', $code);
    }

    /** Confere e gasta o código de recuperação. @throws ValidationException errado */
    protected function useRecoveryCode(User $user, string $code): void
    {
        $used = DB::transaction(function () use ($user, $code) {
            $fresh = User::whereKey($user->id)->lockForUpdate()->first();
            $hash = self::hashCode(trim($code));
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
        if (! $used) {
            $this->failed($user);
            throw ValidationException::withMessages(['code' => 'Código de recuperação incorreto.']);
        }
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

    private function pendingSetup(Request $request): bool
    {
        $setup = $request->session()->get(self::SETUP_SESSION);

        return is_array($setup) && time() - (int) ($setup['at'] ?? 0) <= self::TTL_MINUTES * 60;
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
