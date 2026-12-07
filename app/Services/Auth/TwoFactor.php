<?php

namespace App\Services\Auth;

use App\Models\ActivityLog;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Verificação em duas etapas (docs/estrategia-login.md, seção 11): depois da senha, do Google ou da Apple, quem ativou
 * digita o código do app autenticador (Totp) ou um dos códigos de recuperação. Vale no site (LoginHandoffs::complete) e
 * nos apps do celular (Mobile\AuthController); nunca no cadastro (a conta acabou de nascer sem ela) nem no "acessar
 * como". Obrigatória para o Superadmin (config auth.two_factor.superadmin, EnsureSuperadmin).
 *
 * Só pelo app autenticador desde 07/12/2026, sem SMS: quem usa a verificação também não entra só com o código por SMS
 * (LoginController::smsAllowed).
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

    /** O `method` do desafio na API dos apps: o código vem do app autenticador. */
    public const METHOD = 'totp';

    public static function enabled(User $user): bool
    {
        return $user->two_factor_confirmed_at !== null && (string) $user->two_factor_secret !== '';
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

    // ── Ativar (Configurações › Segurança) ───────────────────────────────────────────────────────────────────────────

    /** Começa a ativação: o segredo fica só na sessão até a pessoa digitar o primeiro código. */
    public function startSetup(Request $request): void
    {
        $request->session()->put(self::SETUP_SESSION, ['secret' => Totp::secret(), 'at' => time()]);
    }

    /** @return array{secret: string, qr: string}|null a ativação em andamento (chave para digitar e QR Code em SVG) */
    public function setup(Request $request, User $user): ?array
    {
        $secret = $this->setupSecret($request);
        if ($secret === null) {
            return null;
        }
        $uri = Totp::uri($secret, (string) config('app.name'), $user->email);
        $svg = (new \TCPDF2DBarcode($uri, 'QRCODE,M'))->getBarcodeSVGcode(4, 4, '#0E132F');

        return ['secret' => trim(chunk_split($secret, 4, ' ')), 'qr' => 'data:image/svg+xml;base64,'.base64_encode($svg)];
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
        $secret = $this->setupSecret($request);
        if ($secret === null) {
            throw ValidationException::withMessages(['code' => 'O tempo para ativar acabou. Comece de novo.']);
        }
        $this->throttle($user);
        $step = Totp::verify($secret, $code);
        if ($step === null) {
            $this->failed($user);
            throw ValidationException::withMessages(['code' => 'Código incorreto. Confira o código no app autenticador e o horário do celular.']);
        }
        $this->cleared($user);
        $codes = self::newRecoveryCodes();
        $user->forceFill([
            'two_factor_secret' => $secret,
            'two_factor_recovery_codes' => self::hashCodes($codes),
            'two_factor_confirmed_at' => now(),
            'two_factor_last_step' => $step,
        ])->save();
        $this->cancelSetup($request);
        ActivityLog::record('two_factor_enabled', $user, [], $user->activityLabel());

        return $codes;
    }

    /** Desativa (pede um código válido antes, no controller). */
    public function disable(User $user, string $by = 'self'): void
    {
        $user->forceFill(['two_factor_secret' => null, 'two_factor_recovery_codes' => null, 'two_factor_confirmed_at' => null, 'two_factor_last_step' => null])->save();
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

    /**
     * Confere o código do app autenticador ou um código de recuperação (que deixa de valer). Erra demais, espera.
     *
     * @throws ValidationException no campo `code`
     */
    public function verify(User $user, string $code): void
    {
        $this->throttle($user);
        if (! $this->accepts($user, $code)) {
            $this->failed($user);
            throw ValidationException::withMessages(['code' => 'Código incorreto. Confira o código no app autenticador ou use um código de recuperação.']);
        }
        $this->cleared($user);
    }

    protected function accepts(User $user, string $code): bool
    {
        if (! self::enabled($user)) {
            return false;
        }
        $code = trim($code);
        if (preg_match('/^\d[\d\s]*$/', $code)) {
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

    private function setupSecret(Request $request): ?string
    {
        $setup = $request->session()->get(self::SETUP_SESSION);

        return is_array($setup) && time() - (int) ($setup['at'] ?? 0) <= self::TTL_MINUTES * 60 ? (string) $setup['secret'] : null;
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
