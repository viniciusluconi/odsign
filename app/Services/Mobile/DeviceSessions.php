<?php

namespace App\Services\Mobile;

use App\Http\Controllers\Mobile\AccountController;
use App\Models\ActivityLog;
use App\Models\ApiToken;
use App\Models\User;
use App\Models\UserDevice;
use App\Services\Auth\LoginHandoffs;
use App\Services\Firebase\FirebaseDeviceSessions;
use App\Support\Tenant;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;

/**
 * Entrada no app do celular: o token do aparelho, o registro do aparelho e o log. É o fim de todo login dos apps: o do
 * navegador com PKCE (SessionController) e os das telas do próprio app (AuthController e SignupController,
 * docs/modulos/app-login.md). Não abre sessão no site: o app usa só o token.
 */
class DeviceSessions
{
    /** @return array<string, mixed> regras de validação do `device` mandado pelo app */
    public static function rules(): array
    {
        return [
            'device' => ['nullable', 'array'],
            'device.platform' => ['nullable', Rule::in(UserDevice::PLATFORMS)],
            'device.name' => ['nullable', 'string', 'max:100'],
            'device.model' => ['nullable', 'string', 'max:50'],
            'device.os_version' => ['nullable', 'string', 'max:20'],
            'device.app_version' => ['nullable', 'string', 'max:20'],
        ];
    }

    /**
     * Abre a sessão do aparelho para quem já foi conferido (e passou por AppLogins::refusal).
     *
     * @param  array<string, mixed>  $device
     * @return array{token: string, data: array<string, mixed>, firebase?: array{id_token: string, refresh_token: string, expires_in: int}}
     */
    public function open(User $user, string $method, array $device, ?string $fallbackName = null): array
    {
        Auth::setUser($user);
        Tenant::set($user->account_id);
        $platform = $device['platform'] ?? 'ios';
        $name = trim((string) ($device['name'] ?? '')) ?: ($fallbackName ?: ($platform === 'android' ? 'Android' : 'iPhone'));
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
        $label = $method !== 'password' ? (LoginHandoffs::METHODS[$method] ?? null) : null;
        ActivityLog::record('login', $user, [], $user->activityLabel().' (app do celular'.($label ? ", {$label}" : '').')');
        // App que sabe usar a sessão do Firebase (Fase 3), com a funcionalidade ligada: o token fica ligado ao Firebase.
        $firebase = FirebaseDeviceSessions::capable(request()) ? app(FirebaseDeviceSessions::class)->bind($token, $user) : null;

        return ['token' => $plain, 'data' => AccountController::payload($user)] + ($firebase ? ['firebase' => $firebase] : []);
    }
}
