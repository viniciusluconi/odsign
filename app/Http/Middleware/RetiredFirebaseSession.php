<?php

namespace App\Http\Middleware;

use App\Models\User;
use App\Services\Auth\IdTokens;
use App\Services\Auth\LoginHandoffs;
use App\Services\Auth\ProviderUnavailable;
use App\Services\Auth\UserSessions;
use App\Services\Push\FcmClient;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Symfony\Component\HttpFoundation\Response;

/**
 * Transição da sessão do Firebase para a do ODSign (25/12/2026, docs/integracoes/firebase-auth.md): até ali, o "Manter
 * conectado" era um cookie do Firebase de até 14 dias. Quem ainda o traz passa à sessão do ODSign na visita seguinte, sem
 * entrar de novo: o cookie longo vira o "Manter conectado", o de um dia vale só para esta sessão, e os dois somem do
 * navegador. A conferência usa só as chaves públicas do Google. Nenhum cookie novo é criado: os últimos vencem em
 * 08/01/2027 e, depois disso, este arquivo sai.
 */
class RetiredFirebaseSession
{
    public const COOKIE = 'ods_firebase_session';

    /** Na sessão do ODSign: a marca de quem entrou pelo cookie do Firebase. */
    public const SESSION_KEY = 'firebase_session_uid';

    /** O cookie sem o "Manter conectado" durava um dia. */
    protected const SHORT = 86400;

    public function __construct(protected IdTokens $tokens, protected FcmClient $fcm) {}

    public function handle(Request $request, Closure $next): Response
    {
        // No "acessar como", o cookie é o de quem acessa: fica para a volta.
        if (! $request->hasSession() || $request->session()->has('impersonator_id')) {
            return $next($request);
        }
        $cookie = $request->cookie(self::COOKIE);
        if (! is_string($cookie) || $cookie === '') {
            $request->session()->forget(self::SESSION_KEY);

            return $next($request);
        }
        $guard = Auth::guard('web');
        try {
            [$owner, $remember] = $this->read($cookie);
        } catch (ProviderUnavailable) {
            // Sem as chaves do Google não dá para conferir agora: fica para a próxima página.
            return $next($request);
        }
        if ($owner && ! $guard->check()) {
            app(LoginHandoffs::class)->resume($request, $owner);
        }
        if ($owner && $remember && $owner->is($guard->user())) {
            UserSessions::remember($owner);
        }
        self::forget($request);

        return $next($request);
    }

    /** Tira do navegador o que restou da sessão do Firebase. */
    public static function forget(Request $request): void
    {
        if ($request->cookie(self::COOKIE) !== null) {
            Cookie::queue(Cookie::forget(self::COOKIE));
        }
        $request->session()->forget(self::SESSION_KEY);
    }

    /**
     * O dono do cookie, se ele ainda vale (assinatura, prazo, corte das sessões e a pessoa podendo entrar), e se é o longo.
     *
     * @return array{User|null, bool}
     *
     * @throws ProviderUnavailable
     */
    protected function read(string $cookie): array
    {
        try {
            $claims = $this->tokens->firebaseSession($cookie, (string) ($this->fcm->credentials()['project_id'] ?? ''));
        } catch (ProviderUnavailable $e) {
            throw $e;
        } catch (RuntimeException) {
            return [null, false];
        }
        $user = preg_match('/^ods-(\d+)$/', (string) $claims['sub'], $m) ? User::find((int) $m[1]) : null;
        $cut = $user?->tokens_valid_after?->getTimestamp();
        if (! $user || ! $user->isActive() || ($cut !== null && (int) ($claims['auth_time'] ?? 0) < $cut)) {
            return [null, false];
        }
        Log::info('Sessão do Firebase passou para a do ODSign', ['user' => $user->id]);

        return [$user, (int) ($claims['exp'] ?? 0) - (int) ($claims['iat'] ?? 0) > self::SHORT];
    }
}
