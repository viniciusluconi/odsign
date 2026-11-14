<?php

namespace App\Services\Auth;

use App\Models\AppLogin;
use App\Models\User;
use App\Services\PhoneVerification;
use App\Support\AuthDomain;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * Login do app do celular (docs/modulos/app-ios.md), sobre o mesmo login do site (LoginHandoffs):
 *
 * 1. O app cria um verificador PKCE, abre o navegador do sistema (ASWebAuthenticationSession, sessão efêmera) em
 *    /app/entrar com o desafio S256 e espera a volta pelo esquema odsign://.
 * 2. /app/entrar grava o pedido (estado e desafio) e manda à tela de login de sempre, com o estado: no secure. ele fica
 *    na sessão do secure., como no site; sem AUTH_DOMAIN, na sessão do app.
 * 3. Conferida a pessoa (senha ou código por SMS; o Google e o cadastro não aparecem no login do app), o
 *    LoginHandoffs::complete passa a vez para cá: em vez da sessão do site, um código de uso único de CODE_SECONDS
 *    volta ao app em odsign://entrar?code=...
 * 4. O app troca o código e o verificador por um token do aparelho (POST /api/app/sessions). Sem o verificador, um
 *    código interceptado não vale nada.
 */
class AppLogins
{
    /** Esquema da volta ao app (callbackURLScheme do ASWebAuthenticationSession). */
    public const SCHEME = 'odsign';

    public const CALLBACK = 'odsign://entrar';

    /** Tempo para a pessoa entrar depois de abrir o login no app. */
    public const REQUEST_MINUTES = 15;

    /** Validade do código que o app troca pelo token (a troca é feita na hora). */
    public const CODE_SECONDS = 120;

    /** Sem AUTH_DOMAIN: o estado do login do app nesta sessão (o login fica no próprio app). */
    public const SESSION = 'login.app';

    /** Recusas que voltam ao app em ?erro= (o app mostra o texto dele, sem chamar para contratação). */
    public const REFUSALS = ['conta', 'bloqueado', 'suspensa', 'plano', 'celular'];

    public function __construct(protected LoginHandoffs $handoffs) {}

    public static function validChallenge(mixed $challenge): bool
    {
        return is_string($challenge) && (bool) preg_match('/^[A-Za-z0-9_-]{43}$/', $challenge);
    }

    public static function validVerifier(mixed $verifier): bool
    {
        return is_string($verifier) && (bool) preg_match('/^[A-Za-z0-9._~-]{43,128}$/', $verifier);
    }

    /** Desafio S256 do RFC 7636: BASE64URL(SHA-256(verificador)), sem "=". */
    public static function challengeFor(string $verifier): string
    {
        return rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '=');
    }

    /** Endereço da volta ao app, com o código ou a recusa. */
    public static function callback(array $query): string
    {
        return self::CALLBACK.'?'.http_build_query($query);
    }

    /** /app/entrar: grava o pedido do app e devolve a tela de login a abrir, com o estado. */
    public function start(Request $request, string $challenge, ?string $device): string
    {
        $state = Str::random(40);
        $device = is_string($device) ? trim(preg_replace('/[\x00-\x1F\x7F]+/u', ' ', $device) ?? '') : '';
        AppLogin::create([
            'state_hash' => hash('sha256', $state),
            'challenge' => $challenge,
            'device_name' => $device !== '' ? mb_substr($device, 0, 100) : null,
            'ip' => $request->ip(),
            'user_agent' => mb_substr((string) $request->userAgent(), 0, 255),
            'expires_at' => now()->addMinutes(self::REQUEST_MINUTES),
        ]);
        if (AuthDomain::enabled()) {
            return route('login', ['state' => $state]);
        }
        $request->session()->put(self::SESSION, $state);

        return route('login');
    }

    /** O login em andamento nesta sessão é do app? No secure., pelo estado guardado nele; sem ele, pela marca na sessão. */
    public function pending(Request $request): ?AppLogin
    {
        if (! $request->hasSession()) {
            return null;
        }
        $state = AuthDomain::current($request) ? $this->handoffs->state($request) : $request->session()->get(self::SESSION);
        if (! is_string($state) || ! LoginHandoffs::validState($state)) {
            return null;
        }

        return AppLogin::where('state_hash', hash('sha256', $state))->whereNull('code_hash')->where('expires_at', '>', now())->first();
    }

    /**
     * Por que a pessoa não usa o app (chave de REFUSALS) ou null. O app segue a regra da API: conta ativa e usuário ativo
     * (a conta suspensa aguardando plano não usa token; o Superadmin da plataforma não tem conta). Com a confirmação do
     * celular obrigatória (EnsurePhoneVerified), quem ainda não confirmou faz isso antes no navegador.
     */
    public static function refusal(User $user): ?string
    {
        return match (true) {
            ! $user->account_id || (bool) $user->is_superadmin => 'conta',
            $user->status === 'blocked' => 'bloqueado',
            ! $user->isActive() => $user->account?->awaitingPlan() ? 'plano' : 'suspensa',
            ! $user->phone_verified_at && app(PhoneVerification::class)->required() => 'celular',
            default => null,
        };
    }

    /** Pessoa conferida no login do app: grava o código de uso único e devolve ao app (ou a recusa). */
    public function complete(Request $request, AppLogin $login, User $user, string $method): Response
    {
        // O estado vale uma vez, como no site.
        $request->session()->forget([LoginHandoffs::STATE, self::SESSION]);
        if ($refusal = self::refusal($user)) {
            $login->forceFill(['expires_at' => now()])->save();

            return AuthDomain::away(self::callback(['erro' => $refusal]));
        }
        $code = Str::random(48);
        $login->forceFill([
            'user_id' => $user->id,
            'method' => $method,
            'code_hash' => hash('sha256', $code),
            'code_expires_at' => now()->addSeconds(self::CODE_SECONDS),
        ])->save();

        return AuthDomain::away(self::callback(['code' => $code]));
    }

    /**
     * Troca do código pelo token (POST /api/app/sessions): confere o verificador PKCE e consome o código uma única vez,
     * dentro do prazo. Verificador errado não gasta o código (quem o interceptou não atrapalha o app de verdade).
     */
    public function exchange(mixed $code, mixed $verifier): ?AppLogin
    {
        if (! is_string($code) || ! preg_match('/^[A-Za-z0-9]{48}$/', $code) || ! self::validVerifier($verifier)) {
            return null;
        }
        $login = AppLogin::where('code_hash', hash('sha256', $code))->first();
        if (! $login || ! $login->user_id || ! hash_equals($login->challenge, self::challengeFor($verifier))) {
            return null;
        }
        $used = AppLogin::whereKey($login->id)->whereNull('consumed_at')->where('code_expires_at', '>', now())->update(['consumed_at' => now()]);

        return $used ? $login->refresh() : null;
    }
}
