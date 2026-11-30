<?php

namespace App\Http\Controllers\Mobile;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\ApiToken;
use App\Models\User;
use App\Models\UserDevice;
use App\Services\Auth\AppLogins;
use App\Services\Auth\LoginHandoffs;
use App\Support\MobileApp;
use App\Support\Tenant;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;

/**
 * Sessão do app do celular: a troca do código do login (com o verificador PKCE) pelo token do aparelho e a saída, que
 * apaga o token e o aparelho (App\Services\Auth\AppLogins).
 */
class SessionController extends Controller
{
    public function store(Request $request, AppLogins $logins): JsonResponse
    {
        $data = $request->validate([
            'code' => ['required', 'string', 'max:64'],
            'code_verifier' => ['required', 'string', 'max:128'],
            'device' => ['nullable', 'array'],
            'device.platform' => ['nullable', Rule::in(UserDevice::PLATFORMS)],
            'device.name' => ['nullable', 'string', 'max:100'],
            'device.model' => ['nullable', 'string', 'max:50'],
            'device.os_version' => ['nullable', 'string', 'max:20'],
            'device.app_version' => ['nullable', 'string', 'max:20'],
        ]);
        $login = $logins->exchange($data['code'], $data['code_verifier']);
        if (! $login) {
            return response()->json(['message' => 'O login expirou ou já foi usado. Entre de novo.', 'code' => 'expired'], 422);
        }
        $user = User::with('account')->find($login->user_id);
        $refusal = $user ? AppLogins::refusal($user) : 'conta';
        if (! $user || $refusal) {
            return response()->json(['message' => MobileApp::refusalMessage($refusal ?? 'conta'), 'code' => $refusal ?? 'conta'], 403);
        }
        Auth::setUser($user);
        Tenant::set($user->account_id);
        $device = $data['device'] ?? [];
        $platform = $device['platform'] ?? 'ios';
        $name = trim((string) ($device['name'] ?? '')) ?: ($login->device_name ?: ($platform === 'android' ? 'Android' : 'iPhone'));
        [$token, $plain] = ApiToken::issue($user, mb_substr("App do celular ({$name})", 0, 120), 'device');
        UserDevice::create([
            'user_id' => $user->id,
            'api_token_id' => $token->id,
            'platform' => $platform,
            'name' => mb_substr($name, 0, 100),
            'model' => $device['model'] ?? null,
            'os_version' => $device['os_version'] ?? null,
            'app_version' => $device['app_version'] ?? null,
            'last_seen_at' => now(),
        ]);
        $token->forceFill(['last_used_at' => now()])->saveQuietly();
        $user->forceFill(['last_login_at' => now()])->saveQuietly();
        $method = $login->method && $login->method !== 'password' ? (LoginHandoffs::METHODS[$login->method] ?? null) : null;
        ActivityLog::record('login', $user, [], $user->activityLabel().' (app do celular'.($method ? ", {$method}" : '').')');

        return response()->json(['token' => $plain, 'data' => AccountController::payload($user)], 201);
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
