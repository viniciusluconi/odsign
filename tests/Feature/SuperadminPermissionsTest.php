<?php

namespace Tests\Feature;

use App\Http\Controllers\Superadmin\TeamController;
use App\Models\Account;
use App\Models\ActivityLog;
use App\Models\Feature;
use App\Models\FeatureOverride;
use App\Models\User;
use App\Services\FeatureManager;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * O que cada membro da equipe pode: funcionalidades (módulos do Superadmin só com Equipe; as do app só com Planos), acessar
 * como, quem é da equipe e o menu, com o registro no log.
 */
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

    public function test_impersonation_and_the_people_search_need_the_accounts_or_the_users_module(): void
    {
        $client = User::factory()->create(['role' => 'admin', 'name' => 'Cliente da Silva']);
        $people = route('superadmin.search.people', ['q' => 'Cliente']);

        foreach ([[], ['superadmin.integrations', 'superadmin.system'], ['superadmin.team']] as $modules) {
            $me = $this->member($modules);
            $this->actingAs($me)->getJson($people)->assertForbidden();
            $this->post(route('superadmin.impersonate', $client))->assertForbidden();
            $this->assertAuthenticatedAs($me);
        }
        // O uso do servidor é do módulo Sistema.
        $this->actingAs($this->member([]))->getJson(route('superadmin.resources'))->assertForbidden();

        // O botão está em Contas (Acessar como admin) e em Usuários: um dos dois basta.
        foreach (['superadmin.accounts', 'superadmin.users'] as $module) {
            $this->actingAs($this->member([$module]))->getJson($people)->assertOk()->assertJsonPath('0.id', $client->id);
            $this->post(route('superadmin.impersonate', $client))->assertRedirect(route('home'));
            $this->assertAuthenticatedAs($client);
            $this->post(route('impersonate.stop'));
        }
    }

    public function test_superadmins_are_managed_only_in_team(): void
    {
        $owner = User::factory()->superadmin()->create(['name' => 'Dona', 'email' => 'dona@odsign.test']);
        $before = $owner->fresh()->getAttributes();
        $this->actingAs($this->member(['superadmin.users']));
        $data = ['name' => 'Outra', 'email' => 'outra@odsign.test', 'account_id' => $owner->account_id, 'role' => 'admin', 'status' => 'blocked', 'password' => 'senha-nova'];

        $this->get(route('superadmin.users.show', $owner))->assertForbidden();
        $this->put(route('superadmin.users.update', $owner), $data)->assertForbidden();
        $this->post(route('superadmin.users.reset-link', $owner))->assertForbidden();
        $this->post(route('superadmin.users.sessions', $owner))->assertForbidden();
        $this->put(route('superadmin.users.features', $owner), ['features' => ['templates' => 'off']])->assertForbidden();
        $this->delete(route('superadmin.users.destroy', $owner))->assertForbidden();
        $this->assertSame($before, $owner->fresh()->getAttributes());

        // Com o módulo Equipe, a pessoa abre na Equipe; e ninguém entra na equipe pela edição do usuário, só em Equipe.
        $this->actingAs($this->member(['superadmin.users', 'superadmin.team']));
        $this->get(route('superadmin.users.show', $owner))->assertRedirect(route('superadmin.team.index', ['user' => $owner->id]));
        $client = User::factory()->create();
        $this->put(route('superadmin.users.update', $client), ['name' => 'Cliente', 'email' => $client->email, 'account_id' => $client->account_id, 'role' => 'sender', 'status' => 'active', 'is_superadmin' => true])->assertSessionHas('success');
        $this->assertFalse($client->fresh()->is_superadmin);
    }

    /** Na conta em que alguém da equipe está, o administrador da conta cuida dos demais usuários, e não dele. */
    public function test_someone_of_the_team_is_not_managed_by_the_administrator_of_the_account(): void
    {
        $owner = User::factory()->superadmin()->create();
        $admin = User::factory()->create(['account_id' => $owner->account_id, 'role' => 'admin']);
        $colleague = User::factory()->create(['account_id' => $owner->account_id, 'role' => 'sender']);
        $before = $owner->fresh()->getAttributes();
        $data = fn (User $user) => ['name' => 'Outro nome', 'email' => $user->email, 'role' => 'viewer', 'status' => 'active'];

        $this->actingAs($admin);
        $this->put(route('settings.users.update', $owner), $data($owner))->assertForbidden();
        $this->post(route('settings.users.password-link', $owner))->assertForbidden();
        $this->delete(route('settings.users.destroy', $owner))->assertForbidden();
        $this->assertSame($before, $owner->fresh()->getAttributes());
        $this->put(route('settings.users.update', $colleague), $data($colleague))->assertSessionHas('success', 'Usuário atualizado.');

        // Quem também é da equipe continua podendo.
        $this->actingAs(User::factory()->superadmin()->create(['account_id' => $owner->account_id]));
        $this->put(route('settings.users.update', $owner), ['role' => 'admin'] + $data($owner))->assertSessionHas('success', 'Usuário atualizado.');
    }

    public function test_joining_the_team_starts_from_the_chosen_access(): void
    {
        $this->actingAs(User::factory()->superadmin()->create());
        $client = User::factory()->create(['name' => 'Fernanda Alves']);

        // Promover à equipe abre Adicionar à equipe com a pessoa, sem mudar nada ainda.
        $this->get(route('superadmin.team.index', ['add' => $client->id]))->assertInertia(fn ($p) => $p->where('candidate.id', $client->id)->where('candidate.name', 'Fernanda Alves'));
        $this->assertFalse($client->fresh()->is_superadmin);

        // Sem a escolha do acesso, a pessoa entra sem nenhum módulo; com ela, só com os escolhidos.
        $modules = fn (User $u) => collect(array_keys(TeamController::MODULES))->filter(fn ($k) => feature($k, $u->fresh()))->values()->all();
        $this->post(route('superadmin.team.store'), ['user_id' => $client->id])->assertSessionHas('success');
        $this->assertSame([], $modules($client));
        $other = User::factory()->create();
        $this->post(route('superadmin.team.store'), ['user_id' => $other->id, 'modules' => ['superadmin.users']])->assertSessionHas('success');
        $this->assertSame(['superadmin.users'], $modules($other));

        // Quem já é da equipe (ou está bloqueado) não aparece para entrar.
        $this->get(route('superadmin.team.index', ['add' => $client->id]))->assertInertia(fn ($p) => $p->where('candidate', null));
    }

    public function test_the_menu_follows_the_modules_on_every_page(): void
    {
        $client = User::factory()->create(['role' => 'admin']);
        // Todos os módulos menos Cobranças: nas páginas que a pessoa abre, o menu nunca mostra Cobranças.
        $this->actingAs($this->member(array_diff(array_keys(TeamController::MODULES), ['superadmin.billing'])));
        $pages = collect(Route::getRoutes())->filter(fn ($r) => str_starts_with((string) $r->getName(), 'superadmin.') && in_array('GET', $r->methods(), true) && ! $r->parameterNames())->map(fn ($r) => route($r->getName()))
            ->push(route('superadmin.accounts.show', $client->account_id), route('superadmin.users.show', $client))->unique();
        $seen = [];
        foreach ($pages as $url) {
            $response = $this->get($url);
            if ($response->getStatusCode() === 200 && $response->headers->get('Content-Type') === 'text/html; charset=utf-8' && ($page = $response->original->getData()['page'] ?? null)) {
                $seen[] = $page['component'];
                $this->assertFalse($page['props']['features']['superadmin.billing'] ?? null, "{$page['component']} troca a prop features, de onde sai o menu");
            }
        }
        foreach (['Accounts/Show', 'Users/Show', 'Plans/Index', 'Features'] as $component) {
            $this->assertContains("Superadmin/{$component}", $seen);
        }
    }

    public function test_someone_who_cannot_sign_in_is_not_impersonated(): void
    {
        $me = $this->member(['superadmin.accounts', 'superadmin.users']);
        $client = User::factory()->create(['role' => 'admin']);
        $client->account->update(['status' => 'suspended', 'suspended_at' => now()]);
        $blocked = User::factory()->create(['status' => 'blocked']);

        $this->actingAs($me);
        $this->get(route('superadmin.accounts.show', $client->account))->assertInertia(fn ($p) => $p->where('account.admin.refusal', 'Conta suspensa: reative a conta para acessar como quem usa.')->where('users.0.impersonate_refusal', 'Conta suspensa: reative a conta para acessar como quem usa.'));
        $this->get(route('superadmin.users.show', $client))->assertInertia(fn ($p) => $p->where('user.impersonate_refusal', 'Conta suspensa: reative a conta para acessar como quem usa.'));
        foreach ([$client, $blocked] as $person) {
            $this->from(route('superadmin.users.index'))->post(route('superadmin.impersonate', $person))->assertRedirect(route('superadmin.users.index'))->assertSessionHas('error');
            $this->get(route('superadmin.dashboard'))->assertOk();
            $this->assertAuthenticatedAs($me);
        }
        $this->assertSame(0, ActivityLog::where('action', 'impersonate_start')->count());

        // Aguardando um plano pago, o administrador entra (só em Plano e cobrança), e a equipe também; os outros, não.
        $client->account->suspendAwaitingPlan('free');
        $sender = User::factory()->role('sender')->create(['account_id' => $client->account_id]);
        $this->post(route('superadmin.impersonate', $sender))->assertSessionHas('error', 'A conta está suspensa até contratar um plano: só o administrador dela entra.');
        $this->post(route('superadmin.impersonate', $client))->assertRedirect(route('home'));
        $this->get(route('settings.plan'))->assertOk();
        $this->assertAuthenticatedAs($client);
    }
}
