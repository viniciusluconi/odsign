<?php

namespace Tests\Feature;

use App\Http\Controllers\Superadmin\TeamController;
use App\Models\Account;
use App\Models\ActivityLog;
use App\Models\Feature;
use App\Models\FeatureOverride;
use App\Models\User;
use App\Services\FeatureManager;
use Tests\TestCase;

/** Funcionalidades: quem muda o quê (módulos do Superadmin só com Equipe; as do app só com Planos) e o registro no log. */
class SuperadminPermissionsTest extends TestCase
{
    /** Membro da equipe só com os módulos dados (os outros desligados por ajuste próprio, como a tela Equipe grava). */
    protected function member(array $modules): User
    {
        $u = User::factory()->superadmin()->create();
        foreach (array_keys(TeamController::MODULES) as $key) {
            FeatureOverride::create(['feature_key' => $key, 'scope' => 'user', 'scope_id' => $u->id, 'enabled' => in_array($key, $modules, true)]);
        }
        app(FeatureManager::class)->flush();

        return $u;
    }

    public function test_restricted_member_cannot_grant_himself_the_team_module(): void
    {
        $me = $this->member(['superadmin.accounts', 'superadmin.users']);
        $this->actingAs($me);

        // Por usuário (o caminho da falha: a rota é de todo o Superadmin).
        $this->put(route('superadmin.features.update'), ['key' => 'superadmin.team', 'scope' => 'user', 'user_id' => $me->id, 'value' => 'on'])->assertForbidden();
        $this->put(route('superadmin.features.update'), ['key' => 'superadmin.system', 'scope' => 'user', 'user_id' => $me->id, 'value' => 'inherit'])->assertForbidden();
        // Padrão global e uma funcionalidade do app (sem o módulo Planos).
        $this->put(route('superadmin.features.update'), ['key' => 'superadmin.team', 'enabled' => true])->assertForbidden();
        $this->put(route('superadmin.features.update'), ['key' => 'templates', 'enabled' => false])->assertForbidden();
        // Pela página do usuário e pela da conta (a da operação, onde está a equipe).
        $this->put(route('superadmin.users.features', $me), ['features' => ['superadmin.team' => 'on']])->assertForbidden();
        $this->put(route('superadmin.accounts.update', $me->account_id), ['name' => $me->account->name, 'features' => ['superadmin.team' => true]])->assertSessionHas('success');

        app(FeatureManager::class)->flush();
        $this->assertFalse(feature('superadmin.team', $me->fresh()));
        $this->assertFalse(feature('superadmin.system', $me->fresh()));
        $this->assertTrue(Feature::where('key', 'templates')->value('default_enabled'));
        $this->assertFalse(FeatureOverride::where('scope', 'account')->where('feature_key', 'superadmin.team')->exists());
        $this->get(route('superadmin.team.index'))->assertForbidden();
    }

    public function test_team_module_changes_superadmin_modules_and_logs_by_user(): void
    {
        $me = $this->member(['superadmin.team']);
        $other = $this->member(['superadmin.accounts']);
        $this->actingAs($me);

        $this->put(route('superadmin.features.update'), ['key' => 'superadmin.billing', 'scope' => 'user', 'user_id' => $other->id, 'value' => 'on'])->assertSessionHas('success');
        app(FeatureManager::class)->flush();
        $this->assertTrue(feature('superadmin.billing', $other->fresh()));
        $log = ActivityLog::where('action', 'feature_override')->latest('id')->first();
        $this->assertSame('User', $log->target_type);
        $this->assertEquals($other->id, $log->target_id);
        $this->assertSame(['superadmin.billing' => 'ligada'], $log->changes);
        // "Herdar" apaga o ajuste e também fica no log.
        $this->put(route('superadmin.features.update'), ['key' => 'superadmin.billing', 'scope' => 'user', 'user_id' => $other->id, 'value' => 'inherit'])->assertSessionHas('success');
        $this->assertSame(['superadmin.billing' => 'herda'], ActivityLog::where('action', 'feature_override')->latest('id')->first()->changes);
        $this->assertFalse(FeatureOverride::where(['scope' => 'user', 'scope_id' => $other->id, 'feature_key' => 'superadmin.billing'])->exists());

        // Ninguém tira o próprio acesso à Equipe, nem pelo ajuste nem desligando o padrão sem ajuste próprio.
        $this->put(route('superadmin.features.update'), ['key' => 'superadmin.team', 'scope' => 'user', 'user_id' => $me->id, 'value' => 'off'])->assertSessionHas('error');
        $this->assertTrue(feature('superadmin.team', $me->fresh()));
        // Sem o módulo Planos, as do app continuam recusadas.
        $this->put(route('superadmin.features.update'), ['key' => 'templates', 'scope' => 'user', 'user_id' => $other->id, 'value' => 'off'])->assertForbidden();
    }

    public function test_global_team_switch_keeps_own_access(): void
    {
        $sa = User::factory()->superadmin()->create(); // sem ajuste próprio: vale o padrão global
        $this->actingAs($sa);
        $this->put(route('superadmin.features.update'), ['key' => 'superadmin.team', 'enabled' => false])->assertSessionHas('error');
        $this->assertTrue(Feature::where('key', 'superadmin.team')->value('default_enabled'));
        // As do app, com o módulo Planos (o padrão: todos ligados).
        $this->put(route('superadmin.features.update'), ['key' => 'templates', 'enabled' => false])->assertSessionHas('success');
        $this->assertFalse(Feature::where('key', 'templates')->value('default_enabled'));
        $this->assertTrue(ActivityLog::where('action', 'feature_toggled')->where('description', 'templates')->exists());
    }

    public function test_account_and_user_overrides_are_logged_once_on_the_target(): void
    {
        $sa = User::factory()->superadmin()->create();
        $this->actingAs($sa);
        $acc = Account::factory()->create();
        $client = User::factory()->create(['account_id' => $acc->id]);

        $this->put(route('superadmin.accounts.update', $acc), ['name' => $acc->name, 'features' => ['templates' => false, 'reports' => null]])->assertSessionHas('success');
        $log = ActivityLog::where('action', 'feature_override')->where('target_type', 'Account')->sole();
        $this->assertSame(['templates' => 'desligada'], $log->changes);
        $this->assertSame($acc->id, $log->account_id);
        // Sem o registro genérico do ajuste (FeatureOverride criado), que repetiria a mesma coisa.
        $this->assertFalse(ActivityLog::where('target_type', 'FeatureOverride')->where('description', 'like', '%account#%')->exists());

        $this->put(route('superadmin.users.features', $client), ['features' => ['templates' => 'on', 'reports' => 'inherit']])->assertSessionHas('success');
        $this->assertSame(['templates' => 'ligada'], ActivityLog::where('action', 'feature_override')->where('target_type', 'User')->sole()->changes);
        app(FeatureManager::class)->flush();
        $this->assertTrue(feature('templates', $client->fresh()));
        $this->assertSame('user', app(FeatureManager::class)->explain('templates', $client->fresh())['level']);
    }

    public function test_overrides_listing_links_each_scope(): void
    {
        $sa = User::factory()->superadmin()->create();
        $this->actingAs($sa);
        $acc = Account::factory()->create(['name' => 'Conta Ajustada']);
        FeatureOverride::where('feature_key', 'templates')->delete(); // os ajustes de plano do catálogo semeado
        FeatureOverride::create(['feature_key' => 'templates', 'scope' => 'account', 'scope_id' => $acc->id, 'enabled' => false]);

        $this->getJson(route('superadmin.features.overrides', 'templates'))->assertOk()
            ->assertJsonPath('items.0.scope', 'account')
            ->assertJsonPath('items.0.name', 'Conta Ajustada')
            ->assertJsonPath('items.0.enabled', false)
            ->assertJsonPath('items.0.url', route('superadmin.accounts.show', ['account' => $acc->id, 'tab' => 'features']));
        $this->getJson(route('superadmin.features.overrides', 'nao.existe'))->assertNotFound();
    }
}
