<?php

namespace App\Http\Controllers\Mobile;

use App\Http\Controllers\Controller;
use App\Models\Signup;
use App\Models\SmsCode;
use App\Models\User;
use App\Models\UserIdentity;
use App\Services\Auth\AppleLogin;
use App\Services\Auth\GoogleLogin;
use App\Services\Auth\GoogleProfile;
use App\Services\Marketing\SiteMetrics;
use App\Services\Mobile\DeviceSessions;
use App\Services\SignupService;
use App\Services\Sms\SmsCodes;
use App\Support\Phone;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use RuntimeException;

/**
 * Cadastro nas telas do app do celular (docs/modulos/app-login.md): as mesmas três etapas e regras do cadastro do site
 * (App\Http\Controllers\SignupController): e-mail, dados com o celular e o código por SMS. A conta só nasce com o código
 * certo, no plano do cadastro (SignupService::complete). O app não mostra o plano, o preço nem os dias grátis (regras
 * das lojas).
 *
 * Sem sessão do navegador: o andamento vai num `signup` opaco (o id do cadastro e, quando veio do Google ou da Apple, quem
 * eles confirmaram), cifrado com a APP_KEY e válido enquanto o cadastro valer (Signup::TTL_HOURS).
 */
class SignupController extends Controller
{
    public function __construct(protected SignupService $signups, protected SmsCodes $codes, protected DeviceSessions $sessions) {}

    /** 1/3: e-mail (ou o e-mail confirmado pelo Google ou pela Apple) e o aceite de novidades. */
    public function start(Request $request): JsonResponse
    {
        $data = $request->validate([
            'email' => ['nullable', 'required_without:identity', 'email', 'max:190'],
            'marketing' => ['nullable', 'boolean'],
            'identity' => ['nullable', 'string', 'max:8192'],
        ], [], ['email' => 'e-mail']);
        if (! $this->signups->available()) {
            return $this->fail('unavailable', 'email', 'O cadastro está indisponível no momento. Tente mais tarde.');
        }
        $identity = null;
        if (! empty($data['identity'])) {
            $identity = AuthController::decodeIdentity($data['identity']);
            if (! $identity) {
                return $this->fail('expired', 'email', 'A confirmação expirou. Comece o cadastro de novo.');
            }
        }
        $email = $identity ? $identity['profile']->email : mb_strtolower(trim((string) $data['email']));
        if (User::withTrashed()->where('email', $email)->exists() || User::withTrashed()->whereRaw('lower(email) = ?', [$email])->exists()) {
            return $this->fail('exists', 'email', 'Este e-mail já tem conta no ODSign. Entre com ele.');
        }
        $signup = Signup::create(['email' => $email, 'ip' => $request->ip(), 'user_agent' => mb_substr((string) $request->userAgent(), 0, 255), 'marketing_opt_in' => (bool) ($data['marketing'] ?? false)]);
        // Cadastro iniciado, para o funil do relatório Origem (somado por dia, sem a pessoa).
        app(SiteMetrics::class)->signupStarted(null);

        return response()->json(['signup' => $this->token($signup, $identity ? $data['identity'] : null), 'email' => $email, 'identity' => $identity !== null]);
    }

    /** 2/3: dados da pessoa; envia o código por SMS para o celular informado. */
    public function details(Request $request): JsonResponse
    {
        [$signup, $identity] = $this->current($request);
        $data = $request->validate([
            'first_name' => ['required', 'string', 'max:60'],
            'last_name' => ['required', 'string', 'max:80'],
            'company' => ['nullable', 'string', 'max:150'],
            'phone' => ['required', 'string', 'max:30', Phone::rule()],
            'password' => $identity ? ['nullable', 'string', 'max:200', Password::defaults()] : ['required', 'string', 'max:200', Password::defaults()],
        ], [], ['first_name' => 'nome', 'last_name' => 'sobrenome', 'company' => 'empresa', 'phone' => 'celular', 'password' => 'senha']);
        // Pelo Google ou pela Apple, sem senha escolhida: a senha fica aleatória (dá para criar uma em Esqueci minha senha).
        $password = ($data['password'] ?? null) ?: ($identity && ! $signup->password ? Str::random(40) : null);
        $phone = (string) Phone::normalize($data['phone']);
        if (! SignupService::brazilianMobile($phone)) {
            throw ValidationException::withMessages(['phone' => 'Informe um celular brasileiro com DDD (11 dígitos), que recebe SMS.']);
        }
        if (User::where('phone', $phone)->whereNotNull('phone_verified_at')->exists()) {
            throw ValidationException::withMessages(['phone' => 'Este celular já está confirmado em outra conta. Entre com ela ou use outro número.']);
        }
        if (! $this->signups->available()) {
            return $this->fail('unavailable', 'phone', 'O cadastro está indisponível no momento. Tente mais tarde.');
        }
        $signup->fill(collect($data)->only(['first_name', 'last_name', 'company'])->map(fn ($v) => $v === null ? null : trim($v))->all() + ['phone' => $phone] + ($password !== null ? ['password' => $password] : []));
        if ($signup->isDirty('phone')) {
            // Outro número: o código enviado ao anterior deixa de valer.
            SmsCode::where(['purpose' => 'signup', 'subject_type' => 'signup', 'subject_id' => $signup->id])->whereNull('consumed_at')->update(['consumed_at' => now()]);
        }
        $signup->save();

        return $this->sendCode($request, $signup, 'phone');
    }

    /** Reenvia o código por SMS. */
    public function resend(Request $request): JsonResponse
    {
        [$signup] = $this->current($request);
        if (! $signup->hasDetails()) {
            return $this->fail('expired', 'code', 'Preencha os seus dados antes de pedir o código.');
        }
        if (! $this->signups->available()) {
            return $this->fail('unavailable', 'code', 'O cadastro está indisponível no momento. Tente mais tarde.');
        }

        return $this->sendCode($request, $signup, 'code');
    }

    /** 3/3: confere o código; certo, cria a conta (ligada ao Google ou à Apple, quando veio deles) e entra no app. */
    public function verify(Request $request): JsonResponse
    {
        [$signup, $identity] = $this->current($request);
        $data = $request->validate(['code' => ['required', 'string', 'max:12']] + DeviceSessions::rules(), [], ['code' => 'código']);
        if (! $signup->hasDetails()) {
            return $this->fail('expired', 'code', 'Preencha os seus dados antes de confirmar o código.');
        }
        try {
            $row = $this->codes->verify('signup', $signup, $data['code']);
            // O celular confirmado é o que recebeu o código.
            $signup->forceFill(['phone' => $row->phone])->save();
            $user = $this->signups->complete($signup);
        } catch (RuntimeException $e) {
            throw ValidationException::withMessages(['code' => $e->getMessage()]);
        }
        if ($identity) {
            $login = $identity['provider'] === UserIdentity::APPLE ? app(AppleLogin::class) : app(GoogleLogin::class);
            // Este Google ou esta Apple já ligado a outro usuário (índice único): a conta fica sem o vínculo, sem erro.
            if ($login->link($user, $identity['profile']) && $identity['secret']) {
                AuthController::storeAppleSecret($user, $identity['secret']);
            }
        }
        $user->refresh()->load('account');

        return response()->json(['status' => 'signed_in'] + $this->sessions->open($user, 'signup', $data['device'] ?? []));
    }

    /**
     * Cadastro do `signup` mandado pelo app (ainda em andamento) e quem o Google ou a Apple confirmou.
     *
     * @return array{0: Signup, 1: array{provider: string, profile: GoogleProfile, secret: string|null, at: int}|null}
     */
    protected function current(Request $request): array
    {
        $value = $request->input('signup');
        $data = null;
        if (is_string($value) && $value !== '' && strlen($value) < 16384) {
            try {
                $data = json_decode(Crypt::decryptString($value), true);
            } catch (\Throwable) {
                $data = null;
            }
        }
        $signup = is_array($data) && isset($data['id']) ? Signup::find((int) $data['id']) : null;
        if (! $signup || $signup->completed_at || $signup->expired()) {
            throw new HttpResponseException($this->fail('expired', 'signup', 'O cadastro expirou. Comece de novo.'));
        }
        // O `identity` vale enquanto o cadastro valer (começou dentro do prazo, em start).
        $identity = isset($data['identity']) ? AuthController::decodeIdentity($data['identity'], Signup::TTL_HOURS * 60) : null;

        return [$signup, $identity && $identity['profile']->email === $signup->email ? $identity : null];
    }

    /** @param  string|null  $identity  o `identity` recebido em start, como veio (já conferido) */
    protected function token(Signup $signup, ?string $identity): string
    {
        return Crypt::encryptString(json_encode(['id' => $signup->id, 'identity' => $identity]));
    }

    protected function sendCode(Request $request, Signup $signup, string $field): JsonResponse
    {
        $phone = (string) $signup->phone;
        $lock = Cache::lock('signup-sms-phone:'.hash('sha256', $phone), 120);
        if (! $lock->get()) {
            throw ValidationException::withMessages([$field => 'Já há um envio em andamento para este celular. Aguarde um instante.']);
        }
        try {
            $this->signups->guardSms($phone, $request->ip());
            $this->codes->send('signup', $signup, $phone, ['signup_id' => $signup->id], ['nome' => $signup->first_name]);
        } catch (RuntimeException $e) {
            throw ValidationException::withMessages([$field => $e->getMessage()]);
        } finally {
            $lock->release();
        }
        $masked = Phone::mask($phone);

        return response()->json([
            'message' => "Código enviado por SMS para {$masked}.",
            'masked' => $masked,
            'ttl' => SmsCodes::TTL_MINUTES,
            'resend_in' => $this->codes->cooldown('signup', $signup),
        ]);
    }

    protected function fail(string $code, string $field, string $message): JsonResponse
    {
        return response()->json(['message' => $message, 'code' => $code, 'errors' => [$field => [$message]]], 422);
    }
}
