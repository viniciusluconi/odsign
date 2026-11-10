<?php

namespace Tests\Feature;

use App\Models\ApiToken;
use App\Models\Envelope;
use App\Models\Feature;
use App\Models\FeatureOverride;
use App\Models\Integration;
use App\Models\User;
use App\Services\FeatureManager;
use Tests\TestCase;

class SecurityAndFeaturesTest extends TestCase
{
    public function test_accounts_are_isolated(): void
    {
        $a = User::factory()->create();
        $b = User::factory()->create();
        $this->actingAs($a)->post(route('envelopes.store'));
        $env = Envelope::withoutGlobalScopes()->where('account_id', $a->account_id)->first();

        $this->actingAs($b)->get(route('envelopes.show', $env))->assertNotFound();
        $this->actingAs($b)->put(route('envelopes.update', $env), ['subject' => 'invadido'])->assertNotFound();
        $this->actingAs($b)->get(route('envelopes.index', ['date' => 'all']))->assertInertia(fn ($p) => $p->has('envelopes.data', 0));
    }

    public function test_superadmin_area_requires_superadmin(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user)->get(route('superadmin.dashboard'))->assertForbidden();
        $this->actingAs($user)->get(route('superadmin.accounts.index'))->assertForbidden();

        $sa = User::factory()->superadmin()->create();
        $this->actingAs($sa)->get(route('superadmin.dashboard'))->assertOk();
    }

    public function test_feature_toggle_blocks_backend_with_priority_user_account_plan_global(): void
    {
        $user = User::factory()->create();
        $fm = app(FeatureManager::class);
        $this->actingAs($user)->get(route('templates.index'))->assertOk();

        // global desligado
        Feature::where('key', 'templates')->update(['default_enabled' => false]);
        $fm->flush();
        $this->get(route('templates.index'))->assertForbidden();

        // conta liga (vence o global)
        FeatureOverride::create(['feature_key' => 'templates', 'scope' => 'account', 'scope_id' => $user->account_id, 'enabled' => true]);
        $fm->flush();
        $this->get(route('templates.index'))->assertOk();

        // usuário desliga (vence a conta)
        FeatureOverride::create(['feature_key' => 'templates', 'scope' => 'user', 'scope_id' => $user->id, 'enabled' => false]);
        $fm->flush();
        $this->get(route('templates.index'))->assertForbidden();
        $this->assertFalse(feature('templates', $user->fresh()));

        // reflete no frontend (props compartilhadas)
        $this->get(route('home'))->assertInertia(fn ($p) => $p->where('features.templates', false));
    }

    public function test_suspended_account_is_logged_out_and_blocked_user_cannot_login(): void
    {
        $user = User::factory()->create(['password' => '123456']);
        $user->account->update(['status' => 'suspended']);
        $this->actingAs($user)->get(route('home'))->assertRedirect(route('login'));
        $this->assertGuest();

        $blocked = User::factory()->create(['password' => '123456', 'status' => 'blocked']);
        $this->post('/login', ['email' => $blocked->email, 'password' => '123456'])->assertSessionHasErrors('email');
    }

    public function test_integration_credentials_are_encrypted_and_masked(): void
    {
        $sa = User::factory()->superadmin()->create();
        $this->actingAs($sa)->put(route('superadmin.integrations.update', 's3'), ['active' => false, 'credentials' => ['key' => 'AKIA123', 'secret' => 'super-secreto-xyz', 'bucket' => 'b', 'region' => 'us-east-1']])->assertSessionHas('success');
        $raw = \DB::table('integrations')->where('type', 's3')->value('credentials');
        $this->assertStringNotContainsString('super-secreto-xyz', $raw);
        $this->assertSame('super-secreto-xyz', Integration::where('type', 's3')->first()->credential('secret'));

        $this->get(route('superadmin.integrations.index'))->assertInertia(fn ($p) => $p->where('integrations.s3.credentials.secret', '••••-xyz')->where('tab', 'overview'));
        $this->get(route('superadmin.integrations.index', ['tab' => 's3']))->assertInertia(fn ($p) => $p->where('tab', 's3'));
        // reenviar o valor mascarado mantém o segredo
        $this->put(route('superadmin.integrations.update', 's3'), ['active' => false, 'credentials' => ['secret' => '••••-xyz', 'bucket' => 'novo']]);
        $this->assertSame('super-secreto-xyz', Integration::where('type', 's3')->first()->credential('secret'));
    }

    public function test_api_token_creates_and_sends_envelope(): void
    {
        $user = User::factory()->create();
        [, $plain] = ApiToken::issue($user, 'teste');
        $this->postJson('/api/v1/envelopes', [])->assertUnauthorized();

        $res = $this->withHeader('Authorization', "Bearer {$plain}")->post('/api/v1/envelopes', [
            'subject' => 'Via API',
            'files' => [$this->fixturePdf()],
            'recipients' => [['name' => 'Cliente', 'email' => 'cliente@teste.test']],
            'fields' => [['recipient_index' => 0, 'type' => 'signature', 'page' => 1, 'x' => 72, 'y' => 600]],
            'send' => true,
        ], ['Accept' => 'application/json']);
        $res->assertCreated()->assertJsonPath('data.status', 'sent');

        $id = $res->json('data.id');
        $this->withHeader('Authorization', "Bearer {$plain}")->getJson("/api/v1/envelopes/{$id}/audit-events")->assertOk()->assertJsonFragment(['action' => 'sent']);
    }

    public function test_activity_log_is_recorded_automatically(): void
    {
        $sa = User::factory()->superadmin()->create();
        $this->actingAs($sa)->post(route('superadmin.plans.store'), ['name' => 'Novo', 'price' => 10, 'cycle' => 'monthly', 'active' => true]);
        $this->assertDatabaseHas('activity_log', ['action' => 'created', 'target_type' => 'Plan', 'user_id' => $sa->id]);
    }
}
