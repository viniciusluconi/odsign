<?php

namespace Tests\Feature;

use App\Models\ActivityLog;
use App\Models\ApiToken;
use App\Models\User;
use App\Models\UserDevice;
use App\Services\Mobile\AppVersions;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

/**
 * Versão mínima dos apps, Fase 4 da entrada pelo Firebase (docs/integracoes/firebase-auth.md): abaixo dela, toda rota do
 * app responde 403 com `code: inactive` (a tela cheia que as versões publicadas já mostram) e a mensagem para atualizar;
 * o Superadmin define por plataforma e não pode exigir uma versão que nenhum aparelho em uso tem.
 */
class AppVersionTest extends TestCase
{
    protected function authOptions(string $userAgent)
    {
        return $this->getJson('/api/app/auth/options?platform=ios', ['User-Agent' => $userAgent]);
    }

    protected function device(string $platform, string $version, bool $active = true): void
    {
        $user = User::factory()->create();
        [$token] = ApiToken::issue($user, 'App do celular', 'device');
        UserDevice::create(['user_id' => $user->id, 'api_token_id' => $token->id, 'platform' => $platform, 'name' => 'Aparelho', 'app_version' => $version, 'last_seen_at' => $active ? now() : now()->subDays(60)]);
    }

    public function test_without_a_minimum_every_version_enters(): void
    {
        $this->authOptions('ODSign-iOS/1.0.0 (1; iOS 17.0)')->assertOk();
    }

    public function test_old_version_is_asked_to_update_on_every_app_route(): void
    {
        app(AppVersions::class)->setMinimum('ios', '1.4.0');

        $this->authOptions('ODSign-iOS/1.3.1 (130; iOS 26.1)')->assertForbidden()
            ->assertJson(['code' => 'inactive', 'update' => true, 'minimum' => '1.4.0', 'message' => 'Esta versão do app ODSign não funciona mais. Atualize o app na App Store para continuar.']);
        $this->postJson('/api/app/auth/login', ['email' => 'a@b.test', 'password' => 'x'], ['User-Agent' => 'ODSign-iOS/1.3.1 (130; iOS 26.1)'])->assertForbidden()->assertJsonPath('code', 'inactive');
        $this->getJson('/api/app/me', ['User-Agent' => 'ODSign-iOS/1.0.0'])->assertForbidden();
    }

    public function test_current_versions_other_platforms_demo_and_unknown_clients_pass(): void
    {
        app(AppVersions::class)->setMinimum('ios', '1.4.0');

        $this->authOptions('ODSign-iOS/1.4.0 (140; iOS 26.1)')->assertOk();
        $this->authOptions('ODSign-iOS/1.10.0 (200; iOS 27.0)')->assertOk();
        $this->authOptions('ODSign-Android/1.2.1 (4; Android 15)')->assertOk();
        $this->authOptions('ODSign-iOS/demo')->assertOk();
        $this->authOptions('Mozilla/5.0')->assertOk();
    }

    public function test_android_message_points_to_google_play(): void
    {
        app(AppVersions::class)->setMinimum('android', '1.3.0');

        $this->authOptions('ODSign-Android/1.2.1 (4; Android 15)')->assertForbidden()->assertJsonPath('message', 'Esta versão do app ODSign não funciona mais. Atualize o app no Google Play para continuar.');
    }

    public function test_superadmin_sees_the_versions_in_use(): void
    {
        // Como os apps gravam: a versão com o build.
        $this->device('ios', '1.3.1 (130)');
        $this->device('ios', '1.3.1 (131)', active: false);
        $this->device('android', '1.2.1 (4)');
        $admin = User::factory()->create(['is_superadmin' => true]);

        $this->actingAs($admin)->get(route('superadmin.settings.apps'))->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->component('Superadmin/Settings/Apps')
            ->where('minimum.ios', null)
            ->where('usage.0', ['platform' => 'android', 'version' => '1.2.1', 'devices' => 1, 'active' => 1])
            ->where('usage.1', ['platform' => 'ios', 'version' => '1.3.1', 'devices' => 2, 'active' => 1]));
    }

    public function test_superadmin_cannot_require_a_version_nobody_has_yet(): void
    {
        $this->device('ios', '1.3.1 (130)');
        $admin = User::factory()->create(['is_superadmin' => true]);

        $this->actingAs($admin)->put(route('superadmin.settings.apps.update'), ['ios' => '1.4.0', 'android' => ''])->assertSessionHasErrors('ios');
        $this->assertNull(app(AppVersions::class)->minimum('ios'));

        $this->device('ios', '1.4.0 (140)');
        $this->actingAs($admin)->put(route('superadmin.settings.apps.update'), ['ios' => '1.4.0', 'android' => ''])->assertSessionHasNoErrors();
        $this->assertSame('1.4.0', app(AppVersions::class)->minimum('ios'));
        $this->assertSame(1, app(AppVersions::class)->wouldBlock('ios', '1.4.0'));
        $this->assertTrue(ActivityLog::where('action', 'app_min_version')->exists());

        $this->actingAs($admin)->put(route('superadmin.settings.apps.update'), ['ios' => '', 'android' => ''])->assertSessionHasNoErrors();
        $this->assertNull(app(AppVersions::class)->minimum('ios'));
    }

    public function test_version_must_be_a_number(): void
    {
        $admin = User::factory()->create(['is_superadmin' => true]);

        $this->actingAs($admin)->put(route('superadmin.settings.apps.update'), ['ios' => 'versão nova'])->assertSessionHasErrors(['ios' => 'Use o número da versão, como 1.4.0.']);
    }
}
