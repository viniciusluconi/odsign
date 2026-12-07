<?php

namespace App\Http\Controllers\Mobile;

use App\Http\Controllers\Controller;
use App\Models\Signup;
use App\Models\User;
use App\Models\UserIdentity;
use App\Services\Auth\AppleLogin;
use App\Services\Auth\GoogleLogin;
use App\Services\Auth\GoogleProfile;
use App\Services\Marketing\SiteMetrics;
use App\Services\Mobile\DeviceSessions;
use App\Services\SignupService;
use App\Services\Verification\EmailCodes;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use RuntimeException;

/**
 * Cadastro nas telas do app do celular (docs/modulos/app-login.md): as mesmas etapas e regras do cadastro do site
 * (App\Http\Controllers\SignupController): e-mail, dados e o código por e-mail, sem celular (07/12/2026). Pelo Google ou
 * pela Apple, a conta nasce ao enviar os dados, sem código. A conta nasce no plano do cadastro (SignupService::complete).
 * O app não mostra o plano, o preço nem os dias grátis (regras das lojas).
 *
 * Os apps publicados antes dessa decisão ainda mandam o celular (ignorado) e não mandam o `device` com os dados: neles,
 * o cadastro pelo Google ou pela Apple segue pela etapa do código, agora por e-mail, porque não conhecem outra resposta.
 *
 * Sem sessão do navegador: o andamento vai num `signup` opaco (o id do cadastro e, quando veio do Google ou da Apple, quem
 * eles confirmaram), cifrado com a APP_KEY e válido enquanto o cadastro valer (Signup::TTL_HOURS).
 */
class SignupController extends Controller
{
    public function __construct(protected SignupService $signups, protected EmailCodes $codes, protected DeviceSessions $sessions) {}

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
        if (User::query()->where('email', $email)->exists() || User::query()->whereRaw('lower(email) = ?', [$email])->exists()) {
            return $this->fail('exists', 'email', 'Este e-mail já tem conta no ODSign. Entre com ele.');
        }
        $signup = Signup::create(['email' => $email, 'ip' => $request->ip(), 'user_agent' => mb_substr((string) $request->userAgent(), 0, 255), 'marketing_opt_in' => (bool) ($data['marketing'] ?? false)]);
        // Cadastro iniciado, para o funil do relatório Origem (somado por dia, sem a pessoa).
        app(SiteMetrics::class)->signupStarted(null);

        return response()->json(['signup' => $this->token($signup, $identity ? $data['identity'] : null), 'email' => $email, 'identity' => $identity !== null]);
    }

    /** 2/3: dados da pessoa; envia o código ao e-mail ou, pelo Google ou pela Apple, cria a conta e entra. */
    public function details(Request $request): JsonResponse
    {
        [$signup, $identity] = $this->current($request);
        $data = $request->validate([
            'first_name' => ['required', 'string', 'max:60'],
            'last_name' => ['required', 'string', 'max:80'],
            'company' => ['nullable', 'string', 'max:150'],
            'password' => $identity ? ['nullable', 'string', 'max:200', Password::defaults()] : ['required', 'string', 'max:200', Password::defaults()],
        ] + DeviceSessions::rules(), [], ['first_name' => 'nome', 'last_name' => 'sobrenome', 'company' => 'empresa', 'password' => 'senha']);
        if (! $this->signups->available()) {
            return $this->fail('unavailable', null, 'O cadastro está indisponível no momento. Tente mais tarde.');
        }
        $signup->fill([
            'first_name' => trim($data['first_name']),
            'last_name' => trim($data['last_name']),
            'company' => isset($data['company']) ? trim($data['company']) : null,
            // Pelo Google ou pela Apple, sem senha escolhida: fica aleatória (dá para criar uma em Esqueci minha senha).
            'password' => ($data['password'] ?? null) ?: Str::random(40),
        ]);
        if ($identity && ! empty($data['device'])) {
            return $this->finish($signup, $identity, $data['device'], null);
        }
        $signup->save();

        return $this->sendCode($request, $signup, null);
    }

    /** Reenvia o código por e-mail. */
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
            $this->codes->verify('signup', $signup, $data['code']);
        } catch (RuntimeException $e) {
            throw ValidationException::withMessages(['code' => $e->getMessage()]);
        }

        return $this->finish($signup, $identity, $data['device'] ?? [], 'code');
    }

    /**
     * Cria a conta com o e-mail confirmado (ligada ao Google ou à Apple, quando veio deles) e abre a sessão do aparelho.
     *
     * @param  array{provider: string, profile: GoogleProfile, secret: string|null, at: int}|null  $identity
     * @param  array<string, mixed>  $device
     */
    protected function finish(Signup $signup, ?array $identity, array $device, ?string $errorField): JsonResponse
    {
        try {
            $user = $this->signups->complete($signup);
        } catch (RuntimeException $e) {
            return $this->fail(null, $errorField, $e->getMessage());
        }
        if ($identity) {
            $login = $identity['provider'] === UserIdentity::APPLE ? app(AppleLogin::class) : app(GoogleLogin::class);
            // Este Google ou esta Apple já ligado a outro usuário (índice único): a conta fica sem o vínculo, sem erro.
            if ($login->link($user, $identity['profile']) && $identity['secret']) {
                AuthController::storeAppleSecret($user, $identity['secret']);
            }
        }
        $user->refresh()->load('account');

        return response()->json(['status' => 'signed_in'] + $this->sessions->open($user, 'signup', $device));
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

    protected function sendCode(Request $request, Signup $signup, ?string $field): JsonResponse
    {
        try {
            $this->signups->sendCode($signup, $request->ip());
        } catch (RuntimeException $e) {
            return $this->fail(null, $field, $e->getMessage());
        }

        // `masked` é o destino que o app destaca na frase: o e-mail inteiro, que a própria pessoa digitou.
        return response()->json([
            'message' => "Código enviado para {$signup->email}.",
            'masked' => $signup->email,
            'ttl' => EmailCodes::TTL_MINUTES,
            'resend_in' => $this->codes->cooldown('signup', $signup),
        ]);
    }

    /** Sem $field, o erro é da tela, não de um campo: os apps mostram a `message` no aviso geral (só com `errors` vazio). */
    protected function fail(?string $code, ?string $field, string $message): JsonResponse
    {
        return response()->json(array_filter(['message' => $message, 'code' => $code]) + ['errors' => (object) ($field ? [$field => [$message]] : [])], 422);
    }
}
