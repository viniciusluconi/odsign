<?php

namespace Tests\Feature;

use App\Models\ActivityLog;
use App\Models\ApiToken;
use App\Models\User;
use Tests\TestCase;

/** Configurações › API, aba Tokens: criar (exibido uma vez), listar só os próprios, revogar na hora e quem pode. */
class ApiTokenSettingsTest extends TestCase
{
    public function test_admin_creates_a_token_that_is_shown_only_once(): void
    {
        $admin = User::factory()->create();
        $this->actingAs($admin);

        $this->post(route('settings.tokens.store'), ['name' => 'ERP'])->assertRedirect(route('settings.api'))
            ->assertSessionHas('success', 'Token criado. Copie agora: ele não será exibido de novo.');
        $plain = (string) session('newToken');
        $this->assertMatchesRegularExpression('/^ods_[A-Za-z0-9]{48}$/', $plain);
        $token = ApiToken::where('user_id', $admin->id)->sole();
        $this->assertSame('ERP', $token->name);
        $this->assertSame(hash('sha256', $plain), $token->token_hash, 'só o hash fica no banco');

        $this->get(route('settings.api'))->assertOk()->assertInertia(fn ($p) => $p->component('Settings/Api')->where('tab', 'tokens')
            ->where('newToken', $plain)->where('tokens.0.name', 'ERP')->where('tokens.0.last_used_at', null)
            ->missing('tokens.0.token_hash')->where('apiUrl', rtrim((string) config('app.url'), '/').'/api/v1'));
        $this->get(route('settings.api'))->assertInertia(fn ($p) => $p->where('newToken', null)->has('tokens', 1));

        $log = ActivityLog::where('target_type', 'ApiToken')->sole();
        $this->assertSame(['created', 'ERP', $admin->account_id, $admin->id], [$log->action, $log->description, $log->account_id, $log->user_id]);
    }

    public function test_token_name_is_required_and_short(): void
    {
        $this->actingAs(User::factory()->create());
        $this->post(route('settings.tokens.store'), ['name' => ''])->assertSessionHasErrors('name');
        $this->post(route('settings.tokens.store'), ['name' => str_repeat('a', 61)])->assertSessionHasErrors('name');
        $this->assertSame(0, ApiToken::count());
    }

    public function test_each_admin_sees_and_revokes_only_their_own_tokens(): void
    {
        $a = User::factory()->create();
        $b = User::factory()->create(['account_id' => $a->account_id]);
        [$mine, $plain] = ApiToken::issue($a, 'ERP');
        [$theirs] = ApiToken::issue($b, 'Portal');
        $this->withHeader('Authorization', "Bearer {$plain}")->getJson('/api/v1/envelopes')->assertOk();

        $this->actingAs($a)->get(route('settings.api'))->assertInertia(fn ($p) => $p->has('tokens', 1)->where('tokens.0.id', $mine->id));
        $this->delete(route('settings.tokens.destroy', $theirs))->assertNotFound();
        $this->assertModelExists($theirs);

        // Revogar vale na hora: a próxima chamada com o token já recebe 401.
        $this->delete(route('settings.tokens.destroy', $mine))->assertRedirect(route('settings.api'))
            ->assertSessionHas('success', 'Token "ERP" revogado. Ele não acessa mais a API.');
        $this->assertModelMissing($mine);
        $this->withHeader('Authorization', "Bearer {$plain}")->getJson('/api/v1/envelopes')->assertUnauthorized();
        $this->assertTrue(ActivityLog::where('target_type', 'ApiToken')->where('action', 'deleted')->where('description', 'ERP')->exists());
    }

    public function test_only_admins_with_an_account_have_the_api_page(): void
    {
        $sender = User::factory()->role('sender')->create();
        [$token] = ApiToken::issue(User::factory()->create(['account_id' => $sender->account_id]), 'ERP');
        $this->actingAs($sender)->get(route('settings.api'))->assertForbidden();
        $this->post(route('settings.tokens.store'), ['name' => 'Meu'])->assertForbidden();
        $this->delete(route('settings.tokens.destroy', $token))->assertForbidden();

        // Sem conta (Superadmin da plataforma) não há API: nem a página, nem criar, nem usar um token antigo.
        $sa = User::factory()->superadmin()->create(['account_id' => null]);
        $this->actingAs($sa)->get(route('settings.api'))->assertForbidden();
        $this->post(route('settings.tokens.store'), ['name' => 'Plataforma'])->assertForbidden();
        [, $plain] = ApiToken::issue($sa, 'Antigo');
        $this->withHeader('Authorization', "Bearer {$plain}")->getJson('/api/v1/envelopes')->assertUnauthorized();
        $this->assertSame(2, ApiToken::count());
    }

    public function test_tokens_left_the_account_page_and_help_links_follow_the_site(): void
    {
        $this->actingAs(User::factory()->create());
        $this->get(route('settings.account'))->assertInertia(fn ($p) => $p->component('Settings/Account')->missing('tokens')->missing('newToken'));

        config(['site.domain' => 'odsign.com.br', 'site.docs_domain' => 'ajuda.odsign.com.br']);
        $this->get(route('settings.api'))->assertInertia(fn ($p) => $p->where('docs.reference', 'https://odsign.com.br/ajuda/api')
            ->where('docs.events', 'https://odsign.com.br/ajuda/api#eventos')
            ->where('docs.token', 'https://ajuda.odsign.com.br/pt-BR/articles/token-de-api')->where('docs.signature', 'https://ajuda.odsign.com.br/pt-BR/articles/validar-webhooks'));
        // Com a central desligada somem só os guias dela; a referência da API fica no site.
        config(['site.docs_domain' => '']);
        $this->get(route('settings.api'))->assertInertia(fn ($p) => $p->where('docs.reference', 'https://odsign.com.br/ajuda/api')->where('docs.token', null)->where('docs.signature', null));
    }
}
