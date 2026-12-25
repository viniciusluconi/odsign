<?php

namespace App\Http\Controllers\Mobile;

use App\Http\Controllers\Controller;
use App\Models\ApiToken;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Rotas da antiga sessão do Firebase nos apps (docs/integracoes/firebase-auth.md), mantidas para as versões publicadas: o
 * app que ainda a guarda a esquece e segue só com o token do aparelho, sem entrar de novo. Saem com a próxima versão mínima
 * dos apps (EnsureAppVersion).
 */
class FirebaseSessionController extends Controller
{
    /** POST /api/app/auth/firebase/session: ligar a sessão do Firebase não existe mais. */
    public function session(): JsonResponse
    {
        return response()->json(['message' => 'Não foi possível renovar a sessão agora. O app segue conectado.', 'code' => 'unavailable'], 409);
    }

    /** POST /api/app/auth/firebase/refresh: `legacy` diz ao app para esquecer a sessão do Firebase. */
    public function refresh(Request $request): JsonResponse
    {
        $plain = $request->bearerToken();

        return $plain && ApiToken::where('token_hash', hash('sha256', $plain))->where('kind', 'device')->whereHas('user')->exists()
            ? response()->json(['status' => 'legacy'])
            : response()->json(['message' => 'Não autenticado.'], 401);
    }
}
