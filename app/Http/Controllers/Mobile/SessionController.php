<?php

namespace App\Http\Controllers\Mobile;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\ApiToken;
use App\Models\User;
use App\Services\Auth\AppLogins;
use App\Services\Mobile\DeviceSessions;
use App\Support\MobileApp;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Sessão do app do celular: a troca do código do login (com o verificador PKCE) pelo token do aparelho e a saída, que
 * apaga o token e o aparelho (App\Services\Auth\AppLogins).
 */
class SessionController extends Controller
{
    public function store(Request $request, AppLogins $logins, DeviceSessions $sessions): JsonResponse
    {
        $data = $request->validate([
            'code' => ['required', 'string', 'max:64'],
            'code_verifier' => ['required', 'string', 'max:128'],
        ] + DeviceSessions::rules());
        $login = $logins->exchange($data['code'], $data['code_verifier']);
        if (! $login) {
            return response()->json(['message' => 'O login expirou ou já foi usado. Entre de novo.', 'code' => 'expired'], 422);
        }
        $user = User::with('account')->find($login->user_id);
        $refusal = $user ? AppLogins::refusal($user) : 'conta';
        if (! $user || $refusal) {
            return response()->json(['message' => MobileApp::refusalMessage($refusal ?? 'conta'), 'code' => $refusal ?? 'conta'], 403);
        }

        return response()->json($sessions->open($user, $login->method ?: 'password', $data['device'] ?? [], $login->device_name), 201);
    }

    /** Sair do app: o token do aparelho deixa de valer na hora (o aparelho e o push vão junto). */
    public function destroy(Request $request): Response
    {
        $token = $request->attributes->get('api_token');
        if ($token instanceof ApiToken && $token->isDevice()) {
            ActivityLog::record('logout', $request->user(), [], $request->user()->activityLabel().' (app do celular)');
            $token->delete();
        }

        return response()->noContent();
    }
}
