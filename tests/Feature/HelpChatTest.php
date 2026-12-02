<?php

namespace Tests\Feature;

use App\Models\Envelope;
use App\Models\HelpConversation;
use App\Models\Integration;
use App\Models\User;
use App\Models\UserNotification;
use App\Services\HelpChat\HelpAgentGateway;
use App\Services\HelpChat\HelpTools;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** Chat de ajuda do app web: conversa com o assistente (agente falso), ferramentas, equipe e Superadmin. */
class HelpChatTest extends TestCase
{
    protected FakeHelpAgent $agent;

    protected function setUp(): void
    {
        parent::setUp();
        Http::fake(['*/artigos.json' => Http::response(['categories' => [['slug' => 'envelopes', 'title' => 'Envelopes', 'description' => 'Envio', 'url' => 'https://ajuda.test/envelopes', 'articles' => [['slug' => 'reenviar', 'title' => 'Reenviar um envelope', 'description' => 'Como reenviar', 'url' => 'https://ajuda.test/envelopes/reenviar', 'category' => 'envelopes']]]], 'articles' => [['slug' => 'reenviar', 'title' => 'Reenviar um envelope', 'description' => 'Como reenviar', 'url' => 'https://ajuda.test/envelopes/reenviar', 'category' => 'envelopes', 'category_title' => 'Envelopes', 'keywords' => 'reenviar convite', 'headings' => '', 'text' => 'Abra o envelope e clique em Reenviar.', 'markdown' => 'Abra o envelope e clique em **Reenviar**.']]])]);
        $this->agent = new FakeHelpAgent;
        $this->app->instance(HelpAgentGateway::class, $this->agent);
    }

    protected function sentEnvelope(User $sender): Envelope
    {
        $env = Envelope::forceCreate(['account_id' => $sender->account_id, 'sender_id' => $sender->id, 'subject' => 'Contrato de locação', 'status' => 'sent', 'sent_at' => now(), 'current_routing_order' => 1]);
        $env->recipients()->create(['type' => 'signer', 'name' => 'Bruno Signatário', 'email' => 'bruno@teste.test', 'routing_order' => 1, 'status' => 'sent', 'sent_at' => now()->subDay()]);

        return $env;
    }

    public function test_messenger_is_shared_only_in_the_app_and_not_when_impersonating(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user)->get(route('home'))->assertInertia(fn ($p) => $p->where('help_chat.unread', 0));

        $this->withSession(['impersonator_id' => User::factory()->create(['is_superadmin' => true])->id])
            ->getJson(route('help-chat.home'))->assertForbidden();
    }

    public function test_messenger_is_hidden_while_the_agent_is_off(): void
    {
        $user = User::factory()->create();
        $this->agent->ready = false;
        $this->actingAs($user)->get(route('home'))->assertInertia(fn ($p) => $p->where('help_chat', null));
        $this->getJson(route('help-chat.home'))->assertForbidden();
    }

    public function test_home_lists_help_center_and_reports_the_agent_state(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user)->getJson(route('help-chat.home'))->assertOk()
            ->assertJsonPath('enabled', true)
            ->assertJsonPath('featured.0.slug', 'reenviar')
            ->assertJsonPath('categories.0.count', 1);
        $this->getJson(route('help-chat.articles', ['q' => 'reenviar']))->assertJsonPath('articles.0.title', 'Reenviar um envelope');
        $this->getJson(route('help-chat.article', 'reenviar'))->assertJsonPath('markdown', 'Abra o envelope e clique em **Reenviar**.');
    }

    public function test_assistant_answers_with_context_and_runs_tools_as_the_user(): void
    {
        $user = User::factory()->create(['name' => 'Carla Remetente']);
        $env = $this->sentEnvelope($user);
        $this->agent->script = [['ver_envelope', ['envelope_id' => $env->id]], ['reenviar_convite', ['envelope_id' => $env->id, 'destinatario_id' => $env->recipients()->first()->id]]];
        $this->agent->reply = 'Pronto, reenviei o convite ao Bruno.';

        $r = $this->actingAs($user)->postJson(route('help-chat.start'), ['text' => 'O Bruno não recebeu', 'tela' => 'Envelopes/Show'])->assertOk();

        $this->assertSame('user.message', $this->agent->events[0]['type']);
        $this->assertStringContainsString('[Tela do app: Envelopes/Show]', $this->agent->events[0]['text']);
        $this->assertSame('system.message', $this->agent->events[1]['type'], 'A API exige o system.message por último.');
        $this->assertStringContainsString('Carla Remetente', $this->agent->events[1]['text']);
        $this->assertSame('Contrato de locação', $this->agent->results[0]['assunto']);
        $this->assertArrayHasKey('ok', $this->agent->results[1]);
        $c = HelpConversation::first();
        $this->assertSame('sesn_fake_'.$c->id, $c->agent_session_id);
        $ai = $c->messages()->where('source', 'ai')->first();
        $this->assertSame('Pronto, reenviei o convite ao Bruno.', $ai->body);
        $this->assertSame('reenviar_convite', $ai->actions[0]['tool']);
        $this->assertTrue($env->auditEvents()->where('action', 'reminder_sent')->exists());
        $this->assertSame(1, $c->unread_user);

        // A segunda mensagem vai na mesma sessão, sem o contexto de novo; abrir a conversa zera as não lidas.
        $this->agent->script = [];
        $this->postJson(route('help-chat.send', $c), ['text' => 'Obrigada!'])->assertOk();
        $this->assertCount(1, $this->agent->sessions);
        $this->assertCount(1, $this->agent->events);
        $this->getJson(route('help-chat.show', $c))->assertOk()->assertJsonPath('conversation.unread', 0);
    }

    public function test_tools_respect_visibility_and_permissions(): void
    {
        $owner = User::factory()->create();
        $env = $this->sentEnvelope($owner);
        $viewer = User::factory()->create(['account_id' => $owner->account_id, 'role' => 'viewer']);
        $stranger = User::factory()->create();
        $c = HelpConversation::create(['user_id' => $viewer->id, 'account_id' => $viewer->account_id]);

        $viewerTools = new HelpTools($c, $viewer);
        $this->assertSame('Contrato de locação', $viewerTools->run('ver_envelope', ['envelope_id' => $env->id])['assunto']);
        $this->assertStringContainsString('Só quem enviou', $viewerTools->run('reenviar_convite', ['envelope_id' => $env->id])['erro']);
        $this->assertSame([], $viewerTools->actions);

        $strangerTools = new HelpTools(HelpConversation::create(['user_id' => $stranger->id, 'account_id' => $stranger->account_id]), $stranger);
        $this->assertStringContainsString('não encontrado', $strangerTools->run('ver_envelope', ['envelope_id' => $env->id])['erro']);
        $this->assertSame('A pessoa ainda não tem envelopes.', $strangerTools->run('buscar_envelopes', [])['resultado']);
        $this->assertSame('Reenviar um envelope', $strangerTools->run('buscar_central', ['consulta' => 'reenviar'])['artigos'][0]['titulo']);
    }

    public function test_handoff_stops_the_assistant_and_warns_the_team(): void
    {
        $admin = User::factory()->create(['is_superadmin' => true]);
        $user = User::factory()->create();
        $this->agent->script = [['chamar_equipe', ['motivo' => 'Pediu reembolso']]];
        $this->agent->reply = 'Chamei a equipe.';
        $this->actingAs($user)->postJson(route('help-chat.start'), ['text' => 'Quero meu dinheiro de volta'])->assertOk();

        $c = HelpConversation::first();
        $this->assertSame('human', $c->mode);
        $this->assertTrue($c->messages()->where('source', 'ai')->where('body', 'Chamei a equipe.')->exists());
        $this->assertTrue(UserNotification::where('user_id', $admin->id)->where('type', 'platform.help_chat')->exists());

        $calls = $this->agent->turns;
        $this->postJson(route('help-chat.send', $c), ['text' => 'Alô?'])->assertOk();
        $this->assertSame($calls, $this->agent->turns);
        $this->assertSame(2, $c->refresh()->unread_team);
    }

    public function test_failed_turn_hands_off_with_a_notice(): void
    {
        $user = User::factory()->create();
        $this->agent->fail = true;
        $this->actingAs($user)->postJson(route('help-chat.start'), ['text' => 'Oi'])->assertOk();

        $c = HelpConversation::first();
        $this->assertSame('human', $c->mode);
        $this->assertTrue($c->messages()->where('source', 'system')->exists());
    }

    public function test_superadmin_inbox_reply_release_and_close(): void
    {
        $admin = User::factory()->create(['is_superadmin' => true]);
        $user = User::factory()->create();
        $this->agent->reply = 'Olá!';
        $this->actingAs($user)->postJson(route('help-chat.start'), ['text' => 'Oi'])->assertOk();
        $c = HelpConversation::first();

        $this->getJson(route('superadmin.help-inbox.index'))->assertForbidden();

        $this->actingAs($admin)->getJson(route('superadmin.help-inbox.index'))->assertOk()->assertJsonPath('conversations.0.id', $c->id);
        $this->getJson(route('superadmin.help-inbox.show', $c))->assertOk()->assertJsonPath('messages.1.body', 'Olá!');
        $this->postJson(route('superadmin.help-inbox.send', $c), ['text' => 'Aqui é a equipe'])->assertOk()->assertJsonPath('conversation.mode', 'human');
        $this->assertSame($admin->id, $c->refresh()->assigned_to);

        $this->postJson(route('superadmin.help-inbox.release', $c))->assertOk()->assertJsonPath('conversation.mode', 'ai');
        $this->postJson(route('superadmin.help-inbox.close', $c))->assertOk()->assertJsonPath('conversation.status', 'closed');

        // A pessoa escreve de novo: reabre com a IA.
        $this->actingAs($user)->postJson(route('help-chat.send', $c), ['text' => 'Mais uma coisa'])->assertOk()->assertJsonPath('conversation.status', 'open');
        $this->postJson(route('help-chat.rate', $c), ['nota' => 5])->assertOk()->assertJsonPath('conversation.rating', 5);
    }

    public function test_conversation_belongs_to_its_owner(): void
    {
        $user = User::factory()->create();
        $c = HelpConversation::create(['user_id' => $user->id, 'account_id' => $user->account_id]);
        $this->actingAs(User::factory()->create())->getJson(route('help-chat.show', $c))->assertNotFound();
    }

    public function test_anthropic_integration_keeps_the_key_masked(): void
    {
        $admin = User::factory()->create(['is_superadmin' => true]);
        $this->actingAs($admin)->put(route('superadmin.integrations.update', 'anthropic'), ['active' => true, 'credentials' => ['api_key' => 'sk-ant-api03-segredo-1234', 'agent_id' => 'agent_01ABC', 'environment_id' => 'env_01ABC']])->assertSessionHasNoErrors();
        $this->assertSame('sk-ant-api03-segredo-1234', Integration::where('type', 'anthropic')->first()->credential('api_key'));
        $this->get(route('superadmin.integrations.index'))->assertInertia(fn ($p) => $p->where('integrations.anthropic.credentials.api_key', '••••1234')->where('integrations.anthropic.credentials.agent_id', 'agent_01ABC'));
        $this->put(route('superadmin.integrations.update', 'anthropic'), ['credentials' => ['agent_id' => 'qualquer coisa']])->assertSessionHasErrors('credentials.agent_id');
    }
}

/** Agente falso: executa as ferramentas do roteiro e responde com o texto combinado. */
class FakeHelpAgent implements HelpAgentGateway
{
    public bool $ready = true;

    public bool $fail = false;

    /** @var list<array{0: string, 1: array<string, mixed>}> */
    public array $script = [];

    public string $reply = 'Resposta do assistente.';

    public array $events = [];

    public array $results = [];

    public array $sessions = [];

    public int $turns = 0;

    public function configured(bool $preview = false): bool
    {
        return $this->ready;
    }

    public function startSession(HelpConversation $conversation): string
    {
        return $this->sessions[] = 'sesn_fake_'.$conversation->id;
    }

    public function turn(string $sessionId, array $events, callable $tool): array
    {
        $this->turns++;
        $this->events = $events;
        if ($this->fail) {
            return ['texts' => [], 'ok' => false, 'error' => 'exception'];
        }
        $this->results = array_map(fn ($s) => $tool($s[0], $s[1]), $this->script);

        return ['texts' => [$this->reply], 'ok' => true, 'error' => null];
    }
}
