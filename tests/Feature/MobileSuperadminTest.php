<?php

namespace Tests\Feature;

use App\Jobs\SendPushNotification;
use App\Models\Account;
use App\Models\ApiToken;
use App\Models\FeatureOverride;
use App\Models\SupportConversation;
use App\Models\User;
use App\Models\UserDevice;
use App\Models\UserNotification;
use App\Services\FeatureManager;
use App\Services\Notifications\NotificationCenter;
use Illuminate\Support\Facades\Queue;
use Tests\Concerns\TestPlans;
use Tests\TestCase;

/**
 * Início dos apps (últimos envelopes e uso do mês, sem plano) e o painel Super Administrador do app do iPhone
 * (02/12/2026, docs/modulos/app-ios.md), só para o Superadmin com todos os módulos.
 */
class MobileSuperadminTest extends TestCase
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

    public function test_the_panel_is_only_for_the_full_superadmin(): void
    {
        $client = User::factory()->create();
        $this->as($this->device($client))->getJson('/api/app/me')->assertJsonPath('data.user.superadmin', false);
        $this->as($this->device($client))->getJson('/api/app/superadmin/summary')->assertForbidden();

        $partial = User::factory()->superadmin()->create();
        FeatureOverride::create(['scope' => 'user', 'scope_id' => $partial->id, 'feature_key' => 'superadmin.billing', 'enabled' => false]);
        app(FeatureManager::class)->flush();
        $token = $this->device($partial);
        $this->as($token)->getJson('/api/app/me')->assertJsonPath('data.user.superadmin', false);
        $this->as($token)->getJson('/api/app/superadmin/accounts')->assertForbidden();
    }

    public function test_full_superadmin_sees_the_panel_and_acts_on_accounts_users_and_support(): void
    {
        $sa = User::factory()->superadmin()->create(['name' => 'Ana Suporte']);
        $token = $this->device($sa);
        $this->as($token)->getJson('/api/app/me')->assertJsonPath('data.user.superadmin', true);

        $summary = $this->as($token)->getJson('/api/app/superadmin/summary')->assertOk()->json('data');
        $this->assertNotContains('mrr', array_column($summary['kpis'], 'key'));
        $this->assertStringNotContainsString('R$', json_encode($summary, JSON_UNESCAPED_UNICODE));
        $this->as($token)->getJson('/api/app/superadmin/health')->assertOk()->assertJsonStructure(['data' => ['failed_jobs']]);

        // Uma conta de outro cliente: o token do Superadmin fica preso à conta dele, e o painel vê todas.
        $other = Account::factory()->create(['name' => 'Imobiliária Exemplo']);
        $client = User::factory()->create(['account_id' => $other->id, 'name' => 'Maria Souza', 'email' => 'maria@exemplo.test']);
        $clientToken = $this->device($client);
        $this->as($token)->getJson('/api/app/superadmin/accounts?q=Exemplo')->assertOk()->assertJsonPath('data.0.id', $other->id);
        $this->as($token)->getJson("/api/app/superadmin/accounts/{$other->id}")->assertOk()->assertJsonPath('data.users.0.email', 'maria@exemplo.test');
        $this->as($token)->postJson("/api/app/superadmin/accounts/{$other->id}/status", ['status' => 'suspended'])->assertOk()->assertJsonPath('data.status', 'suspended');
        $this->as($token)->postJson("/api/app/superadmin/accounts/{$other->id}/status", ['status' => 'active'])->assertOk()->assertJsonPath('data.status', 'active');
        $this->as($token)->postJson("/api/app/superadmin/accounts/{$sa->account_id}/status", ['status' => 'suspended'])->assertStatus(422);

        // Usuários: só clientes; bloquear encerra os acessos pelos apps.
        $this->as($token)->getJson('/api/app/superadmin/users?q=maria')->assertOk()->assertJsonPath('data.0.id', $client->id);
        $this->as($token)->getJson("/api/app/superadmin/users/{$sa->id}")->assertNotFound();
        $this->as($token)->postJson("/api/app/superadmin/users/{$client->id}/status", ['status' => 'blocked'])->assertOk()->assertJsonPath('data.status', 'blocked')->assertJsonPath('data.devices', 0);
        $this->assertSame(0, ApiToken::where('user_id', $client->id)->count());
        $this->as($clientToken)->getJson('/api/app/me')->assertUnauthorized();
        $this->as($token)->postJson("/api/app/superadmin/users/{$client->id}/status", ['status' => 'active'])->assertOk()->assertJsonPath('data.status', 'active');

        // Atendimento: a lista e a conversa (abrir marca como lida).
        $conv = SupportConversation::create(['wa_id' => '5511912345678', 'phone' => '5511912345678', 'name' => 'Maria Souza', 'mode' => 'human', 'unread' => 1, 'last_message_at' => now()]);
        $this->as($token)->getJson('/api/app/superadmin/support/conversations')->assertOk()->assertJsonPath('conversations.0.id', $conv->id);
        $this->as($token)->getJson("/api/app/superadmin/support/conversations/{$conv->id}")->assertOk()->assertJsonPath('conversation.id', $conv->id);
        $this->assertSame(0, $conv->refresh()->unread);
    }

    /** Mensagem nova no Atendimento: push só no iPhone do Superadmin completo, com a conversa para abrir ao tocar. */
    public function test_support_messages_push_only_to_the_full_superadmin_iphone(): void
    {
        Queue::fake();
        $sa = User::factory()->superadmin()->create();
        $this->device($sa);
        UserDevice::where('user_id', $sa->id)->update(['platform' => 'ios', 'push_enabled' => true, 'push_token' => str_repeat('ab', 32)]);
        $android = User::factory()->superadmin()->create();
        $this->device($android);
        UserDevice::where('user_id', $android->id)->update(['platform' => 'android', 'push_enabled' => true, 'push_token' => str_repeat('c', 40)]);
        $partial = User::factory()->superadmin()->create();
        $this->device($partial);
        UserDevice::where('user_id', $partial->id)->update(['platform' => 'ios', 'push_enabled' => true, 'push_token' => str_repeat('cd', 32)]);
        FeatureOverride::create(['scope' => 'user', 'scope_id' => $partial->id, 'feature_key' => 'superadmin.billing', 'enabled' => false]);
        app(FeatureManager::class)->flush();

        $conv = SupportConversation::create(['wa_id' => '5511912345678', 'phone' => '5511912345678', 'name' => 'Maria Souza', 'mode' => 'human', 'last_message_at' => now()]);
        app(NotificationCenter::class)->send(User::where('is_superadmin', true)->get(), 'platform.whatsapp_support', ['actor' => 'Maria Souza', 'text' => 'Preciso de ajuda'], 'conversation', $conv->id, 'whatsapp:'.$conv->id);

        $pushed = collect(Queue::pushed(SendPushNotification::class))->map(fn ($job) => UserNotification::find($job->notificationId)?->user_id)->all();
        $this->assertSame([$sa->id], array_values($pushed));
    }
}
