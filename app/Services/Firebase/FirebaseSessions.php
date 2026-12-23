<?php

namespace App\Services\Firebase;

use App\Jobs\RevokeFirebaseSessions;
use App\Models\User;
use App\Services\Auth\IdTokens;
use App\Services\Auth\TwoFactor;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Throwable;

/**
 * Sessão do site pelo Firebase Authentication, Fase 2 (16/12/2026, docs/integracoes/firebase-auth.md). Para quem tem a
 * funcionalidade auth.firebase.web, a entrada (LoginHandoffs::finish) cria no Firebase um cookie de sessão
 * (createSessionCookie, a partir de um custom token do usuário já conferido) e é ele que decide se a sessão vale: o
 * middleware FirebaseSession confere a assinatura, o dono, o corte das sessões (users.tokens_valid_after) e se a
 * pessoa ainda pode entrar, a cada pedido. A sessão do Laravel segue guardando o CSRF, as mensagens, o "acessar como"
 * e o andamento do OAuth, e é reaberta pelo cookie quando expira antes dele.
 *
 * Qualquer falha do Firebase na abertura deixa a sessão do Laravel como antes (nunca tranca a pessoa fora).
 */
class FirebaseSessions
{
    public const COOKIE = 'ods_firebase_session';

    /** Na sessão do Laravel: o uid do Firebase de quem abriu a sessão pelo cookie. */
    public const SESSION_KEY = 'firebase_session_uid';

    /** Sem o "Manter conectado": um dia no Firebase, e o cookie some ao fechar o navegador. */
    public const SHORT = 86400;

    /** Na sessão do Laravel: até quando não tentar de novo a migração que falhou (adopt). */
    public const ADOPT_RETRY_KEY = 'firebase_adopt_retry';

    /** Intervalo entre as tentativas da migração silenciosa depois de uma falha do Firebase. */
    public const ADOPT_RETRY = 600;

    public function __construct(protected FirebaseAuth $firebase, protected IdTokens $tokens) {}

    /** A sessão desta pessoa sai pelo Firebase. */
    public function wanted(User $user): bool
    {
        return (bool) $user->firebase_uid && feature('auth.firebase.web', $user) && $this->firebase->configured() && $this->firebase->apiKey() !== null;
    }

    /** Abre a sessão do Firebase (o cookie) para quem acabou de entrar. Falha: segue só a sessão do Laravel. */
    public function open(Request $request, User $user, bool $remember): bool
    {
        if (! $this->wanted($user)) {
            return false;
        }
        try {
            // Depois do app autenticador conferido pelo Firebase, a sessão nasce do token dele (com a segunda etapa); nas
            // outras entradas, do custom token, com a segunda etapa conferida pelo ODSign na declaração ods_2fa.
            $idToken = TwoFactor::firebaseTokens($request)['id_token']
                ?? $this->firebase->exchangeCustomToken($this->firebase->customToken((string) $user->firebase_uid, TwoFactor::claims($request)));
            $cookie = $this->firebase->sessionCookie($idToken, $remember ? FirebaseAuth::SESSION_MAX : self::SHORT);
        } catch (Throwable $e) {
            Log::warning('Firebase: sessão do site aberta só no ODSign', ['user' => $user->id, 'error' => $e->getMessage()]);
            $request->session()->forget(self::SESSION_KEY);

            return false;
        }
        Cookie::queue(self::COOKIE, $cookie, $remember ? intdiv(FirebaseAuth::SESSION_MAX, 60) : 0, '/', null, $request->isSecure() || app()->isProduction(), true, false, 'lax');
        $request->session()->put(self::SESSION_KEY, $user->firebase_uid);

        return true;
    }

    /**
     * Migração silenciosa (Fase 5, site): uma sessão aberta antes da Fase 2, ou por um caminho sem o Firebase, passa ao
     * cookie do Firebase na visita seguinte, sem pedir a senha de novo. Quem tinha o "Manter conectado" (o cookie de
     * lembrar do Laravel) recebe o cookie de 14 dias, que passa a fazer esse papel, e o de lembrar sai. Falha do
     * Firebase: a sessão segue como estava e a tentativa volta só depois de ADOPT_RETRY segundos.
     */
    public function adopt(Request $request, User $user, string $recaller): bool
    {
        $session = $request->session();
        if (! $this->wanted($user) || (int) $session->get(self::ADOPT_RETRY_KEY, 0) > time()) {
            return false;
        }
        $remember = $request->cookies->has($recaller);
        if (! $this->open($request, $user, $remember)) {
            $session->put(self::ADOPT_RETRY_KEY, time() + self::ADOPT_RETRY);

            return false;
        }
        $session->forget(self::ADOPT_RETRY_KEY);
        if ($remember) {
            Cookie::queue(Cookie::forget($recaller));
        }
        Log::info('Firebase: sessão do site migrada para o cookie do Firebase', ['user' => $user->id, 'remember' => $remember]);

        return true;
    }

    /**
     * Confere o cookie: assinatura do Firebase, do mesmo uid, depois do último corte das sessões e com a pessoa ainda
     * podendo entrar.
     *
     * @return User|null o dono do cookie, ou null se não vale mais
     *
     * @throws FirebaseUnavailable sem as chaves do Google não dá para dizer se vale (quem chama mantém a sessão)
     */
    public function owner(?string $cookie): ?User
    {
        $project = $this->firebase->projectId();
        if (! $cookie || ! $project) {
            return null;
        }
        try {
            $claims = $this->tokens->firebaseSession($cookie, $project);
        } catch (FirebaseUnavailable $e) {
            throw $e;
        } catch (RuntimeException) {
            return null;
        }
        $user = FirebaseAuth::userFor((string) $claims['sub']);
        if (! $user || ! $user->canSignIn()) {
            return null;
        }
        $after = $user->tokens_valid_after?->getTimestamp();
        if ($after !== null && (int) ($claims['auth_time'] ?? 0) < $after) {
            return null;
        }

        return $user;
    }

    /** Sai: o cookie some do navegador (as sessões dos outros aparelhos continuam). */
    public function close(Request $request): void
    {
        if ($request->cookie(self::COOKIE) !== null || $request->session()->has(self::SESSION_KEY)) {
            Cookie::queue(Cookie::forget(self::COOKIE));
        }
        $request->session()->forget(self::SESSION_KEY);
    }

    /** O cookie deste navegador é o longo, do "Manter conectado"? */
    public function remembered(Request $request): bool
    {
        $claims = FirebaseAuth::claimsOf((string) $request->cookie(self::COOKIE));

        return (int) ($claims['exp'] ?? 0) - (int) ($claims['iat'] ?? 0) > self::SHORT;
    }

    /**
     * Cookie novo para o navegador que continua depois de um corte (UserSessions). Sem resposta do Firebase, a sessão segue
     * só no ODSign.
     *
     * @return int|null quando a sessão nova nasceu, no relógio do Firebase
     */
    public function renew(Request $request, User $user, bool $remember): ?int
    {
        if (! $request->session()->has(self::SESSION_KEY)) {
            return null;
        }
        TwoFactor::carry($request, FirebaseAuth::claimsOf((string) $request->cookie(self::COOKIE)));
        if (! $this->open($request, $user, $remember)) {
            $this->close($request);

            return null;
        }

        return self::bornAt(Cookie::queued(self::COOKIE)?->getValue());
    }

    /** Quando a sessão de um cookie ou ID token nasceu (auth_time), no relógio do Firebase. */
    public static function bornAt(?string $jwt): ?int
    {
        return (int) (FirebaseAuth::claimsOf((string) $jwt)['auth_time'] ?? 0) ?: null;
    }

    /**
     * Derruba as sessões do Firebase da pessoa que nasceram antes de $at (sem ele, agora; por App\Services\Auth\UserSessions):
     * o corte vale na hora no ODSign e, pela fila, também no Firebase.
     */
    public function revoke(User $user, ?int $at = null): void
    {
        // Um segundo de folga: a sessão aberta logo em seguida nasce no relógio do Firebase, que pode estar um pouco atrás.
        $at ??= now()->getTimestamp() - 1;
        $user->forceFill(['tokens_valid_after' => now()->setTimestamp($at)])->saveQuietly();
        if ($user->firebase_uid) {
            RevokeFirebaseSessions::dispatch((string) $user->firebase_uid, $at)->afterCommit();
        }
    }
}
