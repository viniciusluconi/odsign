<?php

namespace Tests\Feature;

use App\Models\ApiToken;
use App\Models\User;
use App\Models\UserDevice;
use Tests\Concerns\TestPlans;
use Tests\TestCase;

/**
 * Início dos apps: últimos envelopes e uso do mês, sem plano (02/12/2026, docs/modulos/app-ios.md).
 */
class MobileHomeTest extends TestCase
{
    use TestPlans;

    protected function device(User $user): string
    {
        [$token, $plain] = ApiToken::issue($user, 'App do celular (iPhone)', 'device');
        UserDevice::create(['user_id' => $user->id, 'api_token_id' => $token->id, 'name' => 'iPhone']);

        return $plain;
    }

    protected function as(string $token): static
    {
        return $this->withHeaders(['Authorization' => "Bearer {$token}", 'Accept' => 'application/json']);
    }

    public function test_home_usage_is_neutral_and_only_for_the_admin_with_a_limit(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $admin->account->update(['plan_id' => $this->testPlans()['Team']->id]);
        $json = $this->as($this->device($admin))->getJson('/api/app/home')->assertOk()->json('data');
        $this->assertSame(['used' => 0, 'limit' => 40], $json['usage']);
        $this->assertStringNotContainsStringIgnoringCase('plano', json_encode($json, JSON_UNESCAPED_UNICODE));

        $sender = User::factory()->role('sender')->create(['account_id' => $admin->account_id]);
        $this->as($this->device($sender))->getJson('/api/app/home')->assertOk()->assertJsonPath('data.usage', null);
    }

    /** Sem painel do Superadmin no app (07/12/2026): nem o campo no `me` nem as rotas. */
    public function test_the_app_has_no_superadmin_panel(): void
    {
        $token = $this->device(User::factory()->superadmin()->create());
        $this->as($token)->getJson('/api/app/me')->assertOk()->assertJsonMissingPath('data.user.superadmin');
        $this->as($token)->getJson('/api/app/superadmin/summary')->assertNotFound();
    }
}
