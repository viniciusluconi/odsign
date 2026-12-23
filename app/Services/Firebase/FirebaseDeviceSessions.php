<?php

namespace App\Services\Firebase;

use App\Models\ApiToken;
use App\Models\User;
use App\Services\Auth\IdTokens;
use App\Services\Auth\TwoFactor;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Throwable;

/**
 * Sessão do Firebase nos apps do celular, Fase 3 (16/12/2026, docs/integracoes/firebase-auth.md). O token do aparelho
 * (`ods_`) continua sendo a identidade do aparelho (registro, push, sair); para quem tem a funcionalidade
 * auth.firebase.apps e um app que sabe usar o Firebase (cabeçalho CAPABLE), ele fica ligado ao uid do Firebase
 * (api_tokens.firebase_uid) e só vale com um ID token válido desse uid no cabeçalho TOKEN, emitido depois do último corte
 * das sessões. O app renova o ID token pelo servidor (refresh), sem o SDK do Firebase.
 *
 * As versões publicadas não mandam o cabeçalho CAPABLE e seguem com o token sozinho. Desligar a funcionalidade desfaz
 * o vínculo no pedido seguinte: o token volta a valer sozinho e o app esquece a sessão do Firebase.
 */
class FirebaseDeviceSessions
{
    /** O app sabe usar a sessão do Firebase. */
    public const CAPABLE = 'X-ODSign-Session';

    /** ID token do Firebase do aparelho. */
    public const TOKEN = 'X-Firebase-Token';

    public function __construct(protected FirebaseAuth $firebase, protected IdTokens $tokens) {}

    public function wanted(User $user): bool
    {
        return (bool) $user->firebase_uid && feature('auth.firebase.apps', $user) && $this->firebase->configured() && $this->firebase->apiKey() !== null;
    }

    public static function capable(Request $request): bool
    {
        return str_contains(strtolower((string) $request->header(self::CAPABLE)), 'firebase');
    }

    /**
     * Liga o token do aparelho ao Firebase e devolve a sessão para o app. Falha: o token segue valendo sozinho.
     *
     * @return array{id_token: string, refresh_token: string, expires_in: int}|null
     */
    public function bind(ApiToken $token, User $user): ?array
    {
        if (! $this->wanted($user)) {
            return null;
        }
        try {
            $session = TwoFactor::firebaseTokens(request()) ?? $this->firebase->deviceSession((string) $user->firebase_uid, TwoFactor::claims(request()));
        } catch (Throwable $e) {
            Log::warning('Firebase: aparelho segue só com o token do ODSign', ['user' => $user->id, 'error' => $e->getMessage()]);

            return null;
        }
        $token->forceFill(['firebase_uid' => $user->firebase_uid])->saveQuietly();

        return $session;
    }

    /**
     * Sessão nova para o aparelho que continua depois de um corte (UserSessions): vai na resposta e o app a guarda no lugar
     * da anterior. Sem resposta do Firebase, o token volta a valer sozinho e o app liga a sessão de novo depois.
     *
     * @return array{id_token: string, refresh_token: string, expires_in: int}|null
     */
    public function renew(ApiToken $token, User $user): ?array
    {
        if (! $token->firebase_uid) {
            return null;
        }
        TwoFactor::carry(request(), FirebaseAuth::claimsOf((string) request()->header(self::TOKEN)));
        $session = $this->bind($token, $user);
        if (! $session) {
            $token->forceFill(['firebase_uid' => null])->saveQuietly();
        }

        return $session;
    }

    /**
     * Confere o pedido de um token ligado ao Firebase. Com a funcionalidade desligada, desfaz o vínculo e deixa passar.
     *
     * @return bool o pedido vale
     */
    public function check(Request $request, ApiToken $token, User $user): bool
    {
        if (! $token->firebase_uid) {
            return true;
        }
        if (! feature('auth.firebase.apps', $user)) {
            $token->forceFill(['firebase_uid' => null])->saveQuietly();

            return true;
        }
        $project = $this->firebase->projectId();
        $idToken = (string) $request->header(self::TOKEN);
        if (! $project || $idToken === '') {
            return false;
        }
        try {
            $claims = $this->tokens->firebase($idToken, $project);
        } catch (FirebaseUnavailable) {
            // Sem as chaves do Google para conferir: vale o token do aparelho, que é do ODSign.
            return true;
        } catch (RuntimeException) {
            return false;
        }
        $after = $user->tokens_valid_after?->getTimestamp();

        return $claims['sub'] === $token->firebase_uid && $claims['sub'] === $user->firebase_uid
            && ($after === null || (int) ($claims['auth_time'] ?? 0) >= $after);
    }

    /** Situação para o app (no GET /me): active (ligada), available (pode ligar) ou off. */
    public function state(?ApiToken $token, User $user): string
    {
        if ($token?->firebase_uid) {
            return 'active';
        }

        return $this->wanted($user) ? 'available' : 'off';
    }
}
