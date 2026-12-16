<?php

namespace App\Http\Controllers\Mobile;

use App\Http\Controllers\Controller;
use App\Models\ApiToken;
use App\Services\Firebase\FirebaseAuth;
use App\Services\Firebase\FirebaseDeviceSessions;
use App\Services\Firebase\FirebaseUnavailable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Sessão do Firebase nos apps, Fase 3 (FirebaseDeviceSessions, docs/integracoes/firebase-auth.md):
 *
 * - POST /api/app/auth/firebase/session: o aparelho já conectado (token do aparelho sozinho) liga a sessão do Firebase,
 *   sem digitar a senha de novo, quando o GET /me diz `firebase_session: available`.
 * - POST /api/app/auth/firebase/refresh: renova o ID token com o refresh token, com o token do aparelho no Bearer. Com a
 *   funcionalidade desligada, desfaz o vínculo e responde `status: legacy` (o app esquece a sessão do Firebase).
 */
class FirebaseSessionController extends Controller
{
    public function session(Request $request, FirebaseDeviceSessions $sessions): JsonResponse
    {
        $token = $request->attributes->get('api_token');
        $user = $request->user();
        if (! $token instanceof ApiToken || $token->firebase_uid) {
            return response()->json(['message' => 'A sessão deste aparelho já está renovada.', 'code' => 'active'], 409);
        }
        $session = $sessions->bind($token, $user);
        if (! $session) {
            return response()->json(['message' => 'Não foi possível renovar a sessão agora. O app segue conectado.', 'code' => 'unavailable'], 409);
        }

        return response()->json(['status' => 'active', 'firebase' => $session]);
    }

    public function refresh(Request $request, FirebaseAuth $firebase): JsonResponse
    {
        $data = $request->validate(['refresh_token' => ['required', 'string', 'max:4096']]);
        $plain = $request->bearerToken();
        $token = $plain ? ApiToken::with('user')->where('token_hash', hash('sha256', $plain))->where('kind', 'device')->first() : null;
        if (! $token || ! $token->user) {
            return response()->json(['message' => 'Não autenticado.'], 401);
        }
        if (! $token->firebase_uid) {
            return response()->json(['status' => 'legacy']);
        }
        if (! feature('auth.firebase.apps', $token->user)) {
            $token->forceFill(['firebase_uid' => null])->saveQuietly();

            return response()->json(['status' => 'legacy']);
        }
        try {
            $session = $firebase->refreshDeviceSession($data['refresh_token']);
        } catch (FirebaseUnavailable) {
            return response()->json(['message' => 'Não foi possível falar com o servidor. Tente de novo.'], 503);
        }
        if (! $session || $session['uid'] !== $token->firebase_uid || ! $token->user->canSignIn()) {
            return response()->json(['message' => 'Sua sessão terminou. Entre de novo.', 'code' => 'firebase_session'], 401);
        }
        unset($session['uid']);

        return response()->json(['status' => 'refreshed', 'firebase' => $session]);
    }
}
