<?php

namespace App\Services\Auth;

use App\Models\ActivityLog;
use App\Models\User;
use App\Services\Firebase\FirebaseAuth;
use App\Services\WhatsApp\WhatsAppCodes;
use App\Services\WhatsApp\WhatsAppService;
use App\Support\Phone;
use App\Support\RowLock;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;

/**
 * Verificação em duas etapas (docs/estrategia-login.md, seção 11): depois da senha, do Google ou da Apple, quem ativou
 * digita o código do app autenticador (Totp) ou um dos códigos de recuperação. Vale no site (LoginHandoffs::complete) e
 * nos apps do celular (Mobile\AuthController); nunca no cadastro (a conta acabou de nascer sem ela) nem no "acessar
 * como". Obrigatória para o Superadmin (config auth.two_factor.superadmin, EnsureSuperadmin).
 *
 * Duas formas, uma por pessoa (11/12/2026): o app autenticador ou o código de 6 dígitos pelo WhatsApp no celular
 * confirmado (WhatsAppCodes, finalidade two_factor, ação two_factor_code com o modelo de autenticação da Meta), com os
 * mesmos códigos de recuperação; vale também para o Superadmin. O WhatsApp só é oferecido com a funcionalidade
 * `two_factor.whatsapp` (nasce desligada) e a ação pronta; quem já o usa segue recebendo enquanto a ação estiver pronta.
 * Sem SMS desde 07/12/2026: quem usa a verificação também não entra só com o código por SMS (LoginController::smsAllowed).
 *
 * App autenticador no Firebase (Fase 6, 16/12/2026, funcionalidade `auth.firebase.mfa`; docs/integracoes/firebase-auth.md):
 * com a senha confirmada na ativação, o app autenticador vira o fator TOTP do Firebase (users.two_factor_firebase_id) e,
 * na entrada com a senha, o código é conferido pelo Firebase, que devolve a sessão já com a segunda etapa. O segredo
 * continua guardado no ODSign, que confere o código quando o Firebase não pode (entrada pelo Google ou pela Apple, troca
 * da forma, desativar, códigos novos) ou não responde. O WhatsApp e os códigos de recuperação seguem só no ODSign; a
 * sessão aberta depois deles leva a declaração ods_2fa do ODSign.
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

    /** Formas da verificação (o `method` do desafio na API dos apps): app autenticador ou código pelo WhatsApp. */
    public const TOTP = 'totp';

    public const WHATSAPP = 'whatsapp';

    /** A forma de antes do WhatsApp (os apps publicados até a 1.3 conhecem só esta e o SMS). */
    public const METHOD = self::TOTP;

    /** Finalidade dos códigos pelo WhatsApp (WhatsAppCodes::PURPOSES => ação two_factor_code). */
    public const PURPOSE = 'two_factor';

    /** Funcionalidade do app autenticador no Firebase (Fase 6). */
    public const FIREBASE_FEATURE = 'auth.firebase.mfa';

    /** No pedido: a segunda etapa que o Firebase pediu na conferência da senha (FirebaseAuth::$pending). */
    public const PENDING_ATTRIBUTE = 'firebase_mfa_pending';

    /** No pedido: a sessão do Firebase que já vem com a segunda etapa (ID token e refresh token do mfaSignIn). */
    public const TOKENS_ATTRIBUTE = 'firebase_mfa_tokens';

    /** No pedido: a segunda etapa conferida agora (totp, whatsapp, recovery ou sms, só do PhoneLogin), para a declaração ods_2fa da sessão. */
    public const VERIFIED_ATTRIBUTE = 'two_factor_verified';

    public function __construct(protected WhatsAppCodes $codes, protected WhatsAppService $whatsapp, protected FirebaseAuth $firebase) {}

    /** O app autenticador desta pessoa pode ser cadastrado no Firebase. */
    public function firebaseWanted(User $user): bool
    {
        return (bool) $user->firebase_uid && feature(self::FIREBASE_FEATURE, $user) && $this->firebase->configured() && $this->firebase->apiKey() !== null;
    }

    /** O app autenticador em uso está cadastrado no Firebase. */
    public static function inFirebase(User $user): bool
    {
        return self::method($user) === self::TOTP && (string) $user->two_factor_firebase_id !== '';
    }

    public static function enabled(User $user): bool
    {
        return $user->two_factor_confirmed_at !== null && (self::storedMethod($user) === self::WHATSAPP || (string) $user->two_factor_secret !== '');
    }

    /** Forma em uso (null: desativada). */
    public static function method(User $user): ?string
    {
        return self::enabled($user) ? self::storedMethod($user) : null;
    }

    /** Celular mascarado para onde vai o código (null fora do WhatsApp). */
    public static function destination(User $user): ?string
    {
        return self::method($user) === self::WHATSAPP && $user->phone ? Phone::mask((string) $user->phone) : null;
    }

    /**
     * O WhatsApp pode ser escolhido: a funcionalidade ligada para a pessoa, o celular confirmado e a ação pronta (modelo de
     * autenticação aprovado na Meta).
     */
    public function whatsappAvailable(User $user): bool
    {
        return feature('two_factor.whatsapp', $user) && $user->phone && $user->phone_verified_at && $this->whatsapp->ready('two_factor_code');
    }

    private static function storedMethod(User $user): string
    {
        return $user->two_factor_method === self::WHATSAPP ? self::WHATSAPP : self::TOTP;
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

    /**
     * Começa a ativação pelo app: o segredo fica só na sessão até a pessoa digitar o primeiro código. Com a senha e o
     * Firebase (auth.firebase.mfa), o segredo vem do cadastro do fator TOTP no Firebase; sem a senha (quem entra só pelo
     * Google ou pela Apple) ou sem resposta do Firebase, o segredo é só do ODSign, como antes.
     *
     * @throws ValidationException no campo `password` (senha errada)
     */
    public function startSetup(Request $request, ?User $user = null, #[\SensitiveParameter] ?string $password = null): void
    {
        $setup = ['method' => self::TOTP, 'secret' => Totp::secret(), 'at' => time()];
        if ($user && (string) $password !== '' && $this->firebaseWanted($user)) {
            try {
                $started = $this->firebase->startTotpEnrollment((string) $user->firebase_uid, (string) $user->email, (string) $password);
            } catch (RuntimeException $e) {
                Log::warning('Firebase: app autenticador ativado só no ODSign', ['user' => $user->id, 'error' => $e->getMessage()]);
                $started = false;
            }
            if ($started === null) {
                throw ValidationException::withMessages(['password' => 'Senha incorreta.']);
            }
            if ($started) {
                $setup = ['method' => self::TOTP, 'secret' => $started['secret'], 'firebase' => ['session' => $started['session'], 'id_token' => $started['id_token']], 'at' => time()];
            }
        }
        $request->session()->put(self::SETUP_SESSION, $setup);
    }

    /**
     * Começa a ativação pelo WhatsApp: o código vai ao celular confirmado e a ativação espera na sessão. Reenviar é chamar
     * de novo (com o intervalo e o limite por hora de VerificationCodes).
     *
     * @throws ValidationException no campo `code` (WhatsApp indisponível ou o envio recusado)
     */
    public function startWhatsAppSetup(Request $request, User $user): void
    {
        if (! $this->whatsappAvailable($user)) {
            throw ValidationException::withMessages(['code' => 'O código pelo WhatsApp precisa de um celular confirmado no seu perfil e do envio pelo WhatsApp disponível.']);
        }
        if ($error = $this->sendWhatsApp($user)) {
            throw ValidationException::withMessages(['code' => $error]);
        }
        $request->session()->put(self::SETUP_SESSION, ['method' => self::WHATSAPP, 'at' => time()]);
    }

    /**
     * A ativação em andamento: o QR Code (SVG) e a chave do app autenticador, ou o celular do WhatsApp.
     *
     * @return array{method: string, secret?: string, qr?: string, phone?: string, resend_in?: int}|null
     */
    public function setup(Request $request, User $user): ?array
    {
        $setup = $this->pendingSetup($request);
        if ($setup === null) {
            return null;
        }
        if ($setup['method'] === self::WHATSAPP) {
            return ['method' => self::WHATSAPP, 'phone' => Phone::mask((string) $user->phone), 'resend_in' => $this->whatsappCooldown($user)];
        }
        $secret = (string) $setup['secret'];
        $uri = Totp::uri($secret, (string) config('app.name'), $user->email);
        $svg = (new \TCPDF2DBarcode($uri, 'QRCODE,M'))->getBarcodeSVGcode(4, 4, '#0E132F');

        return ['method' => self::TOTP, 'secret' => trim(chunk_split($secret, 4, ' ')), 'qr' => 'data:image/svg+xml;base64,'.base64_encode($svg)];
    }

    /** Há uma ativação em andamento pela forma informada (o Reenviar do WhatsApp não pede o código atual de novo). */
    public function setupPending(Request $request, string $method): bool
    {
        return ($this->pendingSetup($request)['method'] ?? null) === $method;
    }

    public function cancelSetup(Request $request): void
    {
        $request->session()->forget(self::SETUP_SESSION);
    }

    /**
     * Confere o primeiro código e ativa a forma escolhida. Quem já usava a verificação e trocou de forma (ou de celular no
     * app) mantém os códigos de recuperação.
     *
     * @return list<string> os códigos de recuperação novos (mostrados uma vez só; vazio na troca de forma)
     */
    public function confirm(Request $request, User $user, string $code): array
    {
        $setup = $this->pendingSetup($request);
        if ($setup === null) {
            throw ValidationException::withMessages(['code' => 'O tempo para ativar acabou. Comece de novo.']);
        }
        $this->throttle($user);
        $secret = null;
        $step = null;
        $enrollment = null;
        if ($setup['method'] === self::WHATSAPP) {
            $this->checkWhatsApp($user, $code);
        } else {
            $secret = (string) $setup['secret'];
            $step = Totp::verify($secret, $code);
            $digits = (string) preg_replace('/\s+/', '', $code);
            if (isset($setup['firebase'])) {
                try {
                    $enrollment = $this->firebase->finishTotpEnrollment($setup['firebase']['id_token'], $setup['firebase']['session'], $digits);
                    $accepted = $enrollment !== null;
                } catch (RuntimeException $e) {
                    Log::warning('Firebase: app autenticador ativado só no ODSign', ['user' => $user->id, 'error' => $e->getMessage()]);
                    $accepted = $step !== null;
                }
            } else {
                $accepted = $step !== null;
            }
            if (! $accepted) {
                $this->failed($user);
                throw ValidationException::withMessages(['code' => 'Código incorreto. Confira o código no app autenticador e o horário do celular.']);
            }
        }
        $this->cleared($user);
        $switching = self::enabled($user);
        if ($enrollment === null && (string) $user->two_factor_firebase_id !== '') {
            $this->forgetFirebaseFactors($user);
        }
        $codes = $switching ? [] : self::newRecoveryCodes();
        $user->forceFill([
            'two_factor_method' => $setup['method'],
            'two_factor_secret' => $secret,
            'two_factor_firebase_id' => $enrollment,
            'two_factor_confirmed_at' => now(),
            'two_factor_last_step' => $step,
        ] + ($switching ? [] : ['two_factor_recovery_codes' => self::hashCodes($codes)]))->save();
        $this->cancelSetup($request);
        ActivityLog::record('two_factor_enabled', $user, ['method' => $setup['method']] + ($enrollment ? ['firebase' => true] : []) + ($switching ? ['switched' => true] : []), $user->activityLabel());

        return $codes;
    }

    /** Desativa (pede um código válido antes, no controller). */
    public function disable(User $user, string $by = 'self'): void
    {
        if ((string) $user->two_factor_firebase_id !== '') {
            $this->forgetFirebaseFactors($user);
        }
        $user->forceFill(['two_factor_method' => null, 'two_factor_secret' => null, 'two_factor_firebase_id' => null, 'two_factor_recovery_codes' => null, 'two_factor_confirmed_at' => null, 'two_factor_last_step' => null])->save();
        ActivityLog::record('two_factor_disabled', $user, ['by' => $by], $user->activityLabel());
    }

    /** Retira o fator do Firebase (falha só no log: o ODSign deixa de pedir o código de qualquer forma). */
    protected function forgetFirebaseFactors(User $user): void
    {
        if (! $user->firebase_uid) {
            return;
        }
        try {
            $this->firebase->removeFactors((string) $user->firebase_uid);
        } catch (RuntimeException $e) {
            Log::warning('Firebase: fator de duas etapas não foi retirado', ['user' => $user->id, 'error' => $e->getMessage()]);
        }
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

    // ── Código pelo WhatsApp ─────────────────────────────────────────────────────────────────────────────────────────

    /**
     * Envia o código ao celular confirmado pelo WhatsApp (login, ativar, trocar a forma, desativar e códigos novos), com as
     * regras de VerificationCodes (10 min, 5 tentativas, reenvio a cada 60 s, 5 por hora). Não conta na cota do plano.
     *
     * @return string|null a mensagem para a tela quando não saiu
     */
    public function sendWhatsApp(User $user): ?string
    {
        if (! $user->phone || ! $user->phone_verified_at) {
            return 'Não há celular confirmado para receber o código. Use um código de recuperação.';
        }
        try {
            $this->codes->send(self::PURPOSE, $user, (string) $user->phone, ['user_id' => $user->id, 'account_id' => $user->account_id]);

            return null;
        } catch (QueryException $e) {
            throw $e; // erro do banco não vira mensagem na tela
        } catch (RuntimeException $e) {
            return $e->getMessage();
        }
    }

    /**
     * Envia o código ao abrir o passo do login, se ainda não há um valendo (a tela pode ser aberta de novo sem gastar outra
     * mensagem). Sem o intervalo de reenvio: o código anterior já foi usado (entrar logo depois de ativar ou de outro
     * login); o limite por hora continua.
     */
    public function sendWhatsAppIfNone(User $user): ?string
    {
        if ($this->codes->pending(self::PURPOSE, $user)) {
            return null;
        }
        if (! $user->phone || ! $user->phone_verified_at) {
            return 'Não há celular confirmado para receber o código. Use um código de recuperação.';
        }
        try {
            $this->codes->sendFirst(self::PURPOSE, $user, (string) $user->phone, ['user_id' => $user->id, 'account_id' => $user->account_id]);

            return null;
        } catch (QueryException $e) {
            throw $e; // erro do banco não vira mensagem na tela
        } catch (RuntimeException $e) {
            return $e->getMessage();
        }
    }

    /** Segundos até poder pedir outro código pelo WhatsApp. */
    public function whatsappCooldown(User $user): int
    {
        return $this->codes->cooldown(self::PURPOSE, $user);
    }

    /** Confere o código do WhatsApp (só o enviado ao celular confirmado de agora); errado, a mensagem do código. */
    private function checkWhatsApp(User $user, string $code): void
    {
        try {
            $row = $this->codes->verify(self::PURPOSE, $user, $code);
            if ((string) $row->getAttribute('phone') !== (string) $user->phone || ! $user->phone_verified_at) {
                throw new RuntimeException('O celular mudou depois do envio. Peça um novo código.');
            }
        } catch (RuntimeException $e) {
            $this->failed($user);
            throw ValidationException::withMessages(['code' => $e->getMessage()]);
        }
    }

    // ── Conferir o código ─────────────────────────────────────────────────────────────────────────────────────────────

    /**
     * Confere o código da forma em uso (app autenticador ou WhatsApp) ou um código de recuperação (que deixa de valer).
     * Erra demais, espera. Com o app autenticador no Firebase e a segunda etapa pedida por ele na entrada com a senha
     * ($firebase), o código é conferido pelo Firebase, que devolve a sessão (TOKENS_ATTRIBUTE); sem resposta dele, pelo
     * ODSign.
     *
     * @param  array{credential: string, enrollment: string}|null  $firebase
     *
     * @throws ValidationException no campo `code`
     */
    public function verify(User $user, string $code, ?array $firebase = null): void
    {
        $this->throttle($user);
        if (self::method($user) === self::WHATSAPP && preg_match('/^\d[\d\s]*$/', trim($code))) {
            $this->checkWhatsApp($user, $code);
            $this->cleared($user);
            request()->attributes->set(self::VERIFIED_ATTRIBUTE, self::WHATSAPP);

            return;
        }
        if ($firebase && self::inFirebase($user) && preg_match('/^\d[\d\s]*$/', trim($code))) {
            $digits = (string) preg_replace('/\s+/', '', $code);
            try {
                $tokens = $this->firebase->finishTotpSignIn($firebase, $digits);
            } catch (RuntimeException $e) {
                Log::warning('Firebase: código do app autenticador conferido só no ODSign', ['user' => $user->id, 'error' => $e->getMessage()]);
                $tokens = false;
            }
            if ($tokens === null) {
                $this->failed($user);
                throw ValidationException::withMessages(['code' => 'Código incorreto. Confira o código no app autenticador ou use um código de recuperação.']);
            }
            if ($tokens) {
                // O mesmo código não vale de novo no ODSign (entrada sem o Firebase logo depois).
                $step = Totp::verify((string) $user->two_factor_secret, $digits, $user->two_factor_last_step);
                if ($step !== null) {
                    $user->forceFill(['two_factor_last_step' => $step])->save();
                }
                $this->cleared($user);
                request()->attributes->set(self::TOKENS_ATTRIBUTE, $tokens);
                request()->attributes->set(self::VERIFIED_ATTRIBUTE, self::TOTP);

                return;
            }
        }
        if (! $this->accepts($user, $code)) {
            $this->failed($user);
            throw ValidationException::withMessages(['code' => self::method($user) === self::WHATSAPP
                ? 'Código incorreto. Confira o código de recuperação.'
                : 'Código incorreto. Confira o código no app autenticador ou use um código de recuperação.']);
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
                $fresh = RowLock::on(User::whereKey($user->id))->first();
                $step = $fresh ? Totp::verify((string) $fresh->two_factor_secret, $code, $fresh->two_factor_last_step) : null;
                if ($step === null) {
                    return false;
                }
                $fresh->forceFill(['two_factor_last_step' => $step])->save();
                $user->setRawAttributes($fresh->getAttributes(), true);
                request()->attributes->set(self::VERIFIED_ATTRIBUTE, self::TOTP);

                return true;
            });
        }

        return DB::transaction(function () use ($user, $code) {
            $fresh = RowLock::on(User::whereKey($user->id))->first();
            $hash = self::hashCode($code);
            $codes = array_values((array) $fresh?->two_factor_recovery_codes);
            foreach ($codes as $i => $stored) {
                if (hash_equals((string) $stored, $hash)) {
                    unset($codes[$i]);
                    $fresh->forceFill(['two_factor_recovery_codes' => array_values($codes)])->save();
                    $user->setRawAttributes($fresh->getAttributes(), true);
                    ActivityLog::record('two_factor_recovery_used', $fresh, ['left' => count($codes)], $fresh->activityLabel());
                    request()->attributes->set(self::VERIFIED_ATTRIBUTE, 'recovery');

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
        $request->session()->put(self::LOGIN_SESSION, ['user' => $user->id, 'method' => $method, 'remember' => $remember, 'intended' => $intended, 'flash' => $flash, 'firebase' => self::pendingOf($request), 'at' => time()]);
    }

    /** @return array{user: User, method: string, remember: bool, intended: ?string, flash: array<string, string>, firebase: array{credential: string, enrollment: string}|null}|null */
    public function held(Request $request): ?array
    {
        $held = $request->session()->get(self::LOGIN_SESSION);
        if (! is_array($held) || time() - (int) ($held['at'] ?? 0) > self::TTL_MINUTES * 60) {
            return null;
        }
        $user = User::whereKey($held['user'] ?? 0)->where('status', 'active')->first();

        return $user ? ['user' => $user, 'method' => (string) $held['method'], 'remember' => (bool) $held['remember'], 'intended' => $held['intended'] ?? null, 'flash' => (array) ($held['flash'] ?? []), 'firebase' => self::pendingFrom($held['firebase'] ?? null)] : null;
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
        Cache::put('app-2fa:'.hash('sha256', $token), ['user' => $user->id, 'method' => $method, 'device' => $device, 'firebase' => self::pendingOf(request())], now()->addMinutes(self::TTL_MINUTES));

        return $token;
    }

    /** @return array{user: User, method: string, device: array<string, mixed>, firebase: array{credential: string, enrollment: string}|null}|null */
    public function challenged(string $token): ?array
    {
        $held = Cache::get('app-2fa:'.hash('sha256', $token));
        if (! is_array($held)) {
            return null;
        }
        $user = User::whereKey($held['user'] ?? 0)->where('status', 'active')->first();

        return $user ? ['user' => $user, 'method' => (string) $held['method'], 'device' => (array) ($held['device'] ?? []), 'firebase' => self::pendingFrom($held['firebase'] ?? null)] : null;
    }

    public function forgetChallenge(string $token): void
    {
        Cache::forget('app-2fa:'.hash('sha256', $token));
    }

    // ── Sessão do Firebase depois da segunda etapa ────────────────────────────────────────────────────────────────────

    /**
     * A sessão que o Firebase devolveu ao conferir o código do app autenticador neste pedido (já com o
     * sign_in_second_factor), para abrir o cookie do site ou a sessão do aparelho.
     *
     * @return array{id_token: string, refresh_token: string, expires_in: int}|null
     */
    public static function firebaseTokens(Request $request): ?array
    {
        $tokens = $request->attributes->get(self::TOKENS_ATTRIBUTE);

        return is_array($tokens) && is_string($tokens['id_token'] ?? null) && is_string($tokens['refresh_token'] ?? null)
            ? ['id_token' => $tokens['id_token'], 'refresh_token' => $tokens['refresh_token'], 'expires_in' => (int) ($tokens['expires_in'] ?? 3600)]
            : null;
    }

    /**
     * Declarações do ODSign na sessão aberta pelo custom token: a segunda etapa conferida pelo ODSign neste pedido
     * (ods_2fa: totp, whatsapp, recovery ou, só na entrada com o celular, sms).
     *
     * @return array<string, string>
     */
    public static function claims(Request $request): array
    {
        $verified = $request->attributes->get(self::VERIFIED_ATTRIBUTE);

        return is_string($verified) && $verified !== '' ? ['ods_2fa' => $verified] : [];
    }

    /**
     * A sessão que substitui a atual (troca da senha) leva a segunda etapa já conferida nela.
     *
     * @param  array<string, mixed>  $claims  declarações do cookie ou do ID token da sessão atual
     */
    public static function carry(Request $request, array $claims): void
    {
        $verified = $claims['ods_2fa'] ?? $claims['firebase']['sign_in_second_factor'] ?? null;
        if (is_string($verified)) {
            $request->attributes->set(self::VERIFIED_ATTRIBUTE, $verified);
        }
    }

    // ── Apoio ─────────────────────────────────────────────────────────────────────────────────────────────────────────

    /** @return array{credential: string, enrollment: string}|null a segunda etapa pedida pelo Firebase neste pedido */
    private static function pendingOf(Request $request): ?array
    {
        return self::pendingFrom($request->attributes->get(self::PENDING_ATTRIBUTE));
    }

    /** @return array{credential: string, enrollment: string}|null */
    private static function pendingFrom(mixed $value): ?array
    {
        return is_array($value) && is_string($value['credential'] ?? null) && is_string($value['enrollment'] ?? null)
            ? ['credential' => $value['credential'], 'enrollment' => $value['enrollment']]
            : null;
    }

    /** @return array{method: string, secret?: string, firebase?: array{session: string, id_token: string}}|null */
    private function pendingSetup(Request $request): ?array
    {
        $setup = $request->session()->get(self::SETUP_SESSION);
        if (! is_array($setup) || time() - (int) ($setup['at'] ?? 0) > self::TTL_MINUTES * 60) {
            return null;
        }
        if (($setup['method'] ?? self::TOTP) === self::WHATSAPP) {
            return ['method' => self::WHATSAPP];
        }

        if ((string) ($setup['secret'] ?? '') === '') {
            return null;
        }
        $firebase = $setup['firebase'] ?? null;

        return ['method' => self::TOTP, 'secret' => (string) $setup['secret']]
            + (is_array($firebase) && is_string($firebase['session'] ?? null) && is_string($firebase['id_token'] ?? null) ? ['firebase' => ['session' => $firebase['session'], 'id_token' => $firebase['id_token']]] : []);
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
