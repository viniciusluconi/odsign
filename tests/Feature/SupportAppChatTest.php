<?php

namespace Tests\Feature;

use App\Jobs\AnswerSupportMessage;
use App\Mail\EnvelopeNotification;
use App\Models\Account;
use App\Models\ActivityLog;
use App\Models\AssistantUsage;
use App\Models\Envelope;
use App\Models\Plan;
use App\Models\SupportConversation;
use App\Models\SupportMessage;
use App\Models\User;
use App\Models\UserNotification;
use App\Models\WhatsappMessage;
use App\Services\Ai\AnthropicService;
use App\Services\Docs\DocsRepository;
use App\Services\Docs\ProductReference;
use App\Services\Notifications\NotificationCatalog;
use App\Services\Site\PlanCatalog;
use App\Services\Support\AppSupport;
use App\Services\Verification\EmailCodes;
use App\Services\WhatsApp\SupportAssistant;
use App\Services\WhatsApp\SupportTools;
use App\Services\WhatsApp\WhatsAppChat;
use App\Services\WhatsApp\WhatsAppService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

/**
 * Chat do app (painel Ajuda, fase 1 de docs/estrategia-suporte-ia.md): a conversa é da própria pessoa (Superadmin e
 * "acessar como" recebem 403), vai para a mesma IA pela fila (prompt, ferramentas e contexto do app, com a tela), sem
 * a IA sai a confirmação e a equipe é avisada, Falar com a equipe avisa uma vez, a resposta da equipe pelo Chat chega no
 * painel, no sino e (fora do painel) por e-mail, o painel marca como visto, a nota só vale depois de pedida, o
 * atendimento parado encerra sem lembrete e o Chat do Superadmin lista por canal. O modelo é simulado (callModel); nada
 * sai pela Meta.
 */
class SupportAppChatTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        Mail::fake();
        $this->travelTo(Carbon::parse('2026-11-20 10:00', 'America/Sao_Paulo'));
    }

    protected function customer(string $role = 'admin'): User
    {
        $plan = Plan::factory()->create(['name' => 'Firma', 'price' => 29.9, 'max_envelopes_month' => 40]);
        $account = Account::factory()->create(['plan_id' => $plan->id, 'name' => 'Imobiliária Exemplo']);

        return User::factory()->create(['account_id' => $account->id, 'name' => 'Maria Souza', 'email' => 'maria@exemplo.com', 'role' => $role]);
    }

    /** Assistente com o modelo roteirizado (como em SupportAssistantTest): textos finais ou listas de [ferramenta, entrada]. */
    protected function assistant(array $turns): SupportAssistant
    {
        $fake = new class(new AnthropicService('sk-ant-x'), app(WhatsAppService::class), app(WhatsAppChat::class), app(DocsRepository::class), $turns) extends SupportAssistant
        {
            public array $sent = [];

            public array $systems = [];

            public array $toolNames = [];

            public function __construct(AnthropicService $ai, WhatsAppService $w, WhatsAppChat $c, DocsRepository $d, public array $turns)
            {
                parent::__construct($ai, $w, $c, $d);
            }

            protected function callModel(string $system, array $messages): array
            {
                $this->sent[] = $messages;
                $this->systems[] = $system;
                $this->toolNames[] = array_column($this->toolParams(), 'name');
                $turn = array_shift($this->turns);
                $tools = [];
                foreach (is_array($turn) ? $turn : [] as $i => [$name, $input]) {
                    $tools[] = ['id' => 'tu_'.count($this->sent).'_'.$i, 'name' => $name, 'input' => $input];
                }
                $text = is_array($turn) ? '' : (string) $turn;

                return ['content' => $tools ? array_map(fn ($t) => ['type' => 'tool_use'] + $t, $tools) : [['type' => 'text', 'text' => $text]], 'stop' => $tools ? 'tool_use' : 'end_turn', 'tools' => $tools, 'text' => $text];
            }
        };
        $this->app->instance(SupportAssistant::class, $fake);

        return $fake;
    }

    protected function enable(): void
    {
        AppSupport::save(['enabled' => true]);
    }

    /** O contexto da resposta (a mensagem de sistema do fim) da chamada $i ao modelo. */
    protected function context(SupportAssistant $fake, int $i = 0): string
    {
        return (string) collect($fake->sent[$i])->where('role', 'system')->last()['content'];
    }

    protected function tools(SupportConversation $c): SupportTools
    {
        return new SupportTools($c, SupportMessage::where('conversation_id', $c->id)->latest('id')->first(), app(WhatsAppChat::class), app(DocsRepository::class), app(PlanCatalog::class), app(EmailCodes::class), app(ProductReference::class));
    }

    public function test_the_chat_belongs_to_the_person_itself(): void
    {
        $maria = $this->customer();
        $sa = User::factory()->superadmin()->create();

        // Desligado: a Ajuda mostra só a central de ajuda.
        $this->actingAs($maria)->getJson(route('support.chat.show'))->assertForbidden();
        $this->get(route('home'))->assertInertia(fn (AssertableInertia $p) => $p->where('support.chat', false)->where('support.unread', 0));

        $this->enable();
        $this->getJson(route('support.chat.show'))->assertOk()->assertJson(['messages' => [], 'pending' => false]);
        $this->get(route('home'))->assertInertia(fn (AssertableInertia $p) => $p->where('support.chat', true));

        // Superadmin não é atendido pela IA; o "acessar como" é só leitura.
        $this->actingAs($sa)->getJson(route('support.chat.show'))->assertForbidden();
        $this->postJson(route('support.chat.send'), ['text' => 'oi'])->assertForbidden();
        $this->get(route('home'))->assertInertia(fn (AssertableInertia $p) => $p->where('support', null));
        $this->actingAs($maria)->withSession(['impersonator_id' => $sa->id])->postJson(route('support.chat.send'), ['text' => 'oi'])->assertForbidden();
        $this->get(route('home'))->assertInertia(fn (AssertableInertia $p) => $p->where('support', null));
        $this->assertSame(0, SupportMessage::count());

        // Usuário inativo também não.
        $maria->update(['status' => 'inactive']);
        $this->flushSession();
        $this->actingAs($maria->fresh())->postJson(route('support.chat.send'), ['text' => 'oi'])->assertRedirect(); // a sessão de quem foi desativado termina
        $this->assertSame(0, SupportMessage::count());
    }

    public function test_message_goes_to_the_ai_with_the_screen_and_the_answer_shows_in_the_panel(): void
    {
        $this->enable();
        $maria = $this->customer();
        $fake = $this->assistant(['Oi, Maria! Aqui é o assistente virtual do ODSign. Aí em *Envelopes*, toque em *Enviar para assinatura*.']);

        $res = $this->actingAs($maria)->postJson(route('support.chat.send'), ['text' => 'como mando um contrato?', 'tela' => 'Envelopes/Index'])->assertOk();

        $c = SupportConversation::sole();
        $this->assertSame(['app', $maria->id, $maria->account_id], [$c->channel, $c->user_id, $c->account_id]);
        $in = SupportMessage::where('direction', 'in')->sole();
        $out = SupportMessage::where('direction', 'out')->sole();
        $this->assertSame(['Envelopes/Index', 'text'], [$in->screen, $in->intent]);
        $this->assertSame('ai', $out->source);
        $this->assertSame($in->id, (int) $c->answered_reply_id);
        $this->assertSame(['me', 'ai'], array_column($res->json('messages'), 'from'));
        $this->assertSame('Assistente virtual', $res->json('messages.1.author'));
        $this->assertSame(0, (int) $c->user_unread, 'a resposta já voltou ao painel aberto (vista)');
        $this->assertNull($c->typing_until);

        // Prompt e ferramentas do app; contexto com quem está logado e a tela (fora do prompt em cache).
        $this->assertStringContainsString('Você é o assistente virtual do ODSign no app, no painel Ajuda.', $fake->systems[0]);
        $this->assertStringNotContainsString('no WhatsApp. O ODSign', $fake->systems[0]);
        // O título da janela diz quem responde: a IA cumprimenta sem se apresentar e, se perguntarem, diz que é uma IA.
        $this->assertStringContainsString('cumprimente de forma natural, sem se apresentar: o título da janela do chat já mostra que quem responde é o assistente virtual do ODSign', $fake->systems[0]);
        $this->assertStringContainsString('Se a pessoa perguntar se está falando com uma pessoa, diga com naturalidade que você é o assistente virtual do ODSign, uma inteligência artificial', $fake->systems[0]);
        $this->assertStringNotContainsString('Aqui é o assistente virtual', $fake->systems[0]);
        $this->assertSame(SupportTools::APP_TOOLS, $fake->toolNames[0]);
        $context = $this->context($fake);
        $this->assertStringContainsString('Quem escreve: Maria Souza (maria@exemplo.com), administrador da conta "Imobiliária Exemplo", plano Firma.', $context);
        $this->assertStringContainsString('Identidade: confirmada pela sessão do app.', $context);
        $this->assertStringContainsString('Tela: Lista de envelopes, pastas e ações em lote (Envelopes/Index).', $context);
        $this->assertStringContainsString('Primeira resposta deste atendimento: cumprimente de forma natural, sem se apresentar', $context);
        $this->assertStringNotContainsString('Maria Souza', $fake->systems[0], 'quem está logado nunca entra no prompt em cache');

        // Uso medido no canal do app, ligado à mensagem do painel.
        $usage = AssistantUsage::sole();
        $this->assertSame(['app', 'reply', 'sent', $out->id, null], [$usage->channel, $usage->purpose, $usage->outcome, $usage->support_message_id, $usage->whatsapp_message_id]);
        $this->assertSame(0, WhatsappMessage::count(), 'nada sai pelo WhatsApp');

        // O WhatsApp segue com as 11 ferramentas de sempre.
        $this->assertNotContains('chamar_equipe', array_column($fake->toolParams(), 'name'));
        $this->assertCount(11, $fake->toolParams());

        // Tela que não existe (ou um caminho) é ignorada.
        $this->assistant(['Certo!']);
        $this->postJson(route('support.chat.send'), ['text' => 'e agora?', 'tela' => '../../.env'])->assertOk();
        $this->assertNull(SupportMessage::where('direction', 'in')->latest('id')->first()->screen);
    }

    public function test_app_tools_read_the_owner_account_without_a_code_and_call_the_team_once(): void
    {
        $this->enable();
        $sender = $this->customer('sender');
        $colleague = User::factory()->create(['account_id' => $sender->account_id, 'role' => 'admin', 'name' => 'Pedro Lima']);
        // Envelope enviado pela colega para a remetente assinar: na lista dela (recebido), fora do WhatsApp (só os próprios).
        Envelope::withoutGlobalScopes()->forceCreate(['account_id' => $sender->account_id, 'sender_id' => $colleague->id, 'subject' => 'Contrato recebido', 'status' => 'sent', 'sent_at' => now()])
            ->recipients()->create(['name' => 'Maria Souza', 'email' => 'maria@exemplo.com', 'type' => 'signer', 'status' => 'sent', 'routing_order' => 1, 'channel' => 'email', 'auth_method' => 'link']);
        $sa = User::factory()->superadmin()->create();
        $c = app(AppSupport::class)->conversation($sender);
        $tools = $this->tools($c);

        [$account, $error] = $tools->run('ver_conta', []);
        $this->assertFalse($error);
        $this->assertSame('maria@exemplo.com', json_decode($account, true)['usuario']['email']);
        [$envelopes, $error] = $tools->run('ver_envelopes', []);
        $this->assertFalse($error);
        $this->assertCount(1, json_decode($envelopes, true)['envelopes'], 'o que ela vê na lista (Envelope::visibleFor)');

        [$out, $error] = $tools->run('enviar_codigo_identidade', ['email' => 'maria@exemplo.com']);
        $this->assertTrue($error, 'sem código no app: a sessão já identifica');
        $this->assertStringContainsString('Ferramenta desconhecida', $out);

        [$first] = $tools->run('chamar_equipe', ['motivo' => 'Quer falar sobre o plano']);
        [$second] = $tools->run('chamar_equipe', ['motivo' => 'De novo']);
        $this->assertSame('equipe avisada', json_decode($first, true)['resultado']);
        $this->assertSame('a equipe já tinha sido avisada há pouco', json_decode($second, true)['resultado']);
        $this->assertSame(1, ActivityLog::where('action', 'support_team_requested')->count());
        $this->assertSame(1, UserNotification::where('user_id', $sa->id)->where('type', 'platform.support_app')->count());
        Mail::assertQueued(EnvelopeNotification::class, fn ($m) => $m->hasTo($sa->email));

        // No WhatsApp, chamar_equipe não existe.
        $wa = SupportConversation::create(['wa_id' => '551187654321', 'phone' => '+5511987654321']);
        $this->assertTrue((new SupportTools($wa, null, app(WhatsAppChat::class), app(DocsRepository::class), app(PlanCatalog::class), app(EmailCodes::class), app(ProductReference::class)))->run('chamar_equipe', ['motivo' => 'x'])[1]);
    }

    public function test_without_the_ai_the_panel_acknowledges_and_the_team_is_told(): void
    {
        $this->enable();
        $maria = $this->customer();
        $sa = User::factory()->superadmin()->create();
        // Sem API key: o chat do app continua, só com a equipe.
        $this->assertFalse(app(SupportAssistant::class)->appStatus()['ready']);

        $this->actingAs($maria)->postJson(route('support.chat.send'), ['text' => 'preciso de ajuda com uma cobrança'])->assertOk();
        $this->postJson(route('support.chat.send'), ['text' => 'alguém aí?'])->assertOk();

        $auto = SupportMessage::where('direction', 'out')->get();
        $this->assertCount(1, $auto, 'uma confirmação a cada 12 h');
        $this->assertSame('auto', $auto[0]->source);
        $this->assertStringStartsWith('Recebemos a sua mensagem. A equipe do *ODSign* responde por aqui', $auto[0]->body);
        $notice = UserNotification::where('user_id', $sa->id)->where('type', 'platform.support_app')->sole();
        $this->assertSame(2, (int) ($notice->data['count'] ?? 0), 'o sino junta as mensagens da mesma conversa');
        Mail::assertQueued(EnvelopeNotification::class, 1); // o sino junta; o e-mail sai no máximo a cada 10 min por conversa
    }

    public function test_talk_to_the_team_button_tells_the_team_and_the_ai_confirms(): void
    {
        $this->enable();
        $maria = $this->customer();
        $sa = User::factory()->superadmin()->create();
        $fake = $this->assistant(['Avisei a equipe: a resposta aparece aqui no painel, com um aviso no sino. Enquanto isso, me conta o que houve?']);

        $this->actingAs($maria)->postJson(route('support.chat.send'), ['intent' => 'human'])->assertOk();

        $in = SupportMessage::where('direction', 'in')->sole();
        $this->assertSame(['Falar com a equipe', 'human'], [$in->body, $in->intent]);
        $this->assertSame(1, ActivityLog::where('action', 'support_team_requested')->count());
        $this->assertSame(1, UserNotification::where('user_id', $sa->id)->where('type', 'platform.support_app')->count());
        $this->assertStringContainsString('tocou em *Falar com a equipe* e a equipe já foi avisada', $this->context($fake));
        $this->assertSame('ai', SupportMessage::where('direction', 'out')->sole()->source);
        // No Chat do Superadmin, o pedido aparece na linha do tempo.
        $items = app(WhatsAppChat::class)->items(SupportConversation::sole())['items'];
        $this->assertSame('Falar com a equipe', collect($items)->firstWhere('kind', 'in')['intent']);
        $this->assertTrue(collect($items)->contains(fn ($i) => $i['kind'] === 'event' && str_starts_with($i['text'], 'A pessoa pediu para falar com a equipe')));
    }

    public function test_team_reply_reaches_the_panel_the_bell_and_the_email_when_away(): void
    {
        $this->enable();
        $maria = $this->customer();
        $sa = User::factory()->superadmin()->create(['name' => 'Ana Equipe']);
        $this->assistant(['Oi! Aqui é o assistente virtual do ODSign.']);
        $this->actingAs($maria)->postJson(route('support.chat.send'), ['text' => 'oi', 'tela' => 'Settings/Plan'])->assertOk();
        $c = SupportConversation::sole();

        // Chat do Superadmin: conversa do app com o canal, sempre com resposta livre e a tela.
        $show = $this->actingAs($sa)->getJson(route('superadmin.whatsapp.chat.show', $c))->assertOk();
        $this->assertSame(['app', true, true], [$show->json('conversation.channel'), $show->json('conversation.can_reply'), $show->json('conversation.window_open')]);
        $this->assertSame('Plano, contratação e cobranças (Settings/Plan)', $show->json('conversation.screen'));
        $this->assertSame('maria@exemplo.com', $show->json('conversation.phone'));
        $this->getJson(route('superadmin.whatsapp.chat.templates', $c))->assertOk()->assertJson(['templates' => []]);

        // A pessoa está com o painel aberto: só o sino.
        $this->postJson(route('superadmin.whatsapp.chat.send', $c), ['text' => 'Oi, Maria! Aqui é a Ana, da equipe.'])->assertOk();
        $c->refresh();
        $team = SupportMessage::where('source', 'team')->sole();
        $this->assertSame([$sa->id, 'human', $sa->id], [$team->user_id, $c->mode, (int) $c->assigned_to]);
        $this->assertSame(1, (int) $c->user_unread);
        $bell = UserNotification::where('user_id', $maria->id)->where('type', 'support.reply')->sole();
        $this->assertSame('Ana respondeu no painel Ajuda', NotificationCatalog::present($bell)['title']);
        Mail::assertNotQueued(EnvelopeNotification::class, fn ($m) => $m->hasTo('maria@exemplo.com'));

        // Fora do painel: também por e-mail (um a cada 30 min).
        $this->travel(2)->minutes();
        $this->postJson(route('superadmin.whatsapp.chat.send', $c), ['text' => 'Pode me dizer o que aparece na tela?'])->assertOk();
        $this->postJson(route('superadmin.whatsapp.chat.send', $c), ['text' => 'Fico no aguardo.'])->assertOk();
        $this->assertSame(1, collect(Mail::queued(EnvelopeNotification::class))->filter(fn ($m) => $m->hasTo('maria@exemplo.com'))->count());

        // Arquivo e modelo são do WhatsApp.
        $this->postJson(route('superadmin.whatsapp.chat.template', $c), ['template_id' => 999])->assertStatus(422);
        $this->assertSame(0, WhatsappMessage::count());

        // O painel da pessoa traz as respostas e marca como vistas.
        $panel = $this->actingAs($maria)->getJson(route('support.chat.show'))->assertOk();
        $this->assertSame('Ana', $panel->json('messages.2.author'));
        $this->assertTrue($panel->json('team'));
        $this->assertSame(0, (int) $c->fresh()->user_unread);
        $this->assertSame(0, SupportMessage::where('direction', 'out')->whereNull('read_at')->count());
        $last = SupportMessage::max('id');
        $this->assertSame([], $this->getJson(route('support.chat.show', ['depois' => $last]))->json('messages'));
    }

    public function test_rating_only_after_the_ai_asks_and_idle_app_service_closes_without_a_nudge(): void
    {
        $this->enable();
        $maria = $this->customer();
        $this->assistant([[['encerrar_atendimento', []]], 'Que bom que deu certo! Até a próxima.']);
        $this->actingAs($maria)->postJson(route('support.chat.rate'), ['nota' => 5])->assertNotFound();

        $res = $this->postJson(route('support.chat.send'), ['text' => 'deu certo, obrigada, pode encerrar'])->assertOk();
        $this->assertTrue($res->json('awaiting_rating'));
        $this->postJson(route('support.chat.rate'), ['nota' => 6])->assertStatus(422);
        $this->postJson(route('support.chat.rate'), ['nota' => 5])->assertOk()->assertJson(['closed' => true, 'rating' => 5]);
        $this->postJson(route('support.chat.rate'), ['nota' => 4])->assertStatus(422);
        $this->assertSame(1, ActivityLog::where('action', 'whatsapp_rating')->count());

        // Novo atendimento parado com a última palavra da IA: encerra depois de 2 h, sem lembrete.
        $this->assistant(['Claro! Em *Meu perfil*, toque em *Alterar senha*.']);
        $this->postJson(route('support.chat.send'), ['text' => 'como troco a senha?'])->assertOk();
        $c = SupportConversation::sole();
        $this->assertNull($c->closed_at);
        $this->travel(SupportAssistant::CLOSE_AFTER_MINUTES + 1)->minutes();
        $this->assertSame(['nudged' => 0, 'closed' => 1], app(SupportAssistant::class)->followUps());
        $this->assertNotNull($c->fresh()->closed_at);
        $this->assertNull($c->fresh()->nudged_at);
        $this->assertSame(0, WhatsappMessage::count());
    }

    public function test_team_requests_wait_for_the_team_and_notify_once(): void
    {
        $this->enable();
        $maria = $this->customer();
        $sa = User::factory()->superadmin()->create();

        // Sem a IA: Falar com a equipe avisa uma vez (um e-mail por pessoa da equipe, sem dizer que a IA atende) e
        // confirma no painel; o atendimento esperando a equipe não encerra sozinho.
        $this->actingAs($maria)->postJson(route('support.chat.send'), ['intent' => 'human'])->assertOk()->assertJson(['pending' => false]);
        $mails = collect(Mail::queued(EnvelopeNotification::class))->filter(fn ($m) => $m->hasTo($sa->email));
        $this->assertCount(1, $mails);
        $this->assertStringNotContainsString('A IA continua atendendo', (string) $mails->first()->lead);
        $this->assertSame('auto', SupportMessage::where('direction', 'out')->sole()->source);
        // Mensagens seguidas: o sino junta, o e-mail sai no máximo a cada 10 min.
        $this->postJson(route('support.chat.send'), ['text' => 'alguém?'])->assertOk();
        $this->assertCount(1, collect(Mail::queued(EnvelopeNotification::class))->filter(fn ($m) => $m->hasTo($sa->email)));
        $this->travel(SupportAssistant::CLOSE_AFTER_MINUTES + 1)->minutes();
        $this->assertSame(0, app(SupportAssistant::class)->followUps()['closed']);
        $this->assertNull(SupportConversation::sole()->closed_at);

        // Com a IA: o pedido também segura o encerramento automático.
        SupportConversation::query()->delete();
        $this->assistant(['Avisei a equipe: a resposta aparece aqui no painel.']);
        $this->travel(2)->hours();
        $this->postJson(route('support.chat.send'), ['intent' => 'human'])->assertOk();
        $this->travel(SupportAssistant::CLOSE_AFTER_MINUTES + 1)->minutes();
        $this->assertSame(0, app(SupportAssistant::class)->followUps()['closed']);
    }

    public function test_pending_typing_switch_and_idle_hand_back(): void
    {
        $this->enable();
        $maria = $this->customer();
        $sa = User::factory()->superadmin()->create();
        $fake = $this->assistant(['Oi! Aqui é o assistente virtual do ODSign.']);

        // Resposta na fila: o painel espera; o chat desligado enquanto ela esperava: segue sem a IA.
        Queue::fake();
        $this->actingAs($maria)->postJson(route('support.chat.send'), ['text' => 'oi'])->assertOk()->assertJson(['pending' => true]);
        Queue::assertPushed(AnswerSupportMessage::class);
        AppSupport::save(['enabled' => false]);
        (new AnswerSupportMessage(SupportMessage::where('direction', 'in')->sole()->id))->handle(app(SupportAssistant::class), app(AppSupport::class));
        $this->assertSame([], $fake->sent, 'nenhuma chamada ao modelo com o chat desligado');
        $this->assertSame('auto', SupportMessage::where('direction', 'out')->sole()->source);
        $c = SupportConversation::sole();
        $this->assertFalse(app(AppSupport::class)->thread($c, 0, false)['pending']);

        // "Digitando…" da equipe aparece como da equipe.
        AppSupport::save(['enabled' => true]);
        $this->actingAs($sa)->post(route('superadmin.whatsapp.chat.typing', $c))->assertNoContent();
        $this->assertSame('team', app(AppSupport::class)->thread($c->fresh(), 0, false)['typing_by']);

        // A volta automática para a IA (equipe 24 h sem responder) não tem autor, nem quando roda na sessão da pessoa.
        app(WhatsAppChat::class)->takeOver($c->fresh(), $sa);
        $this->travel(WhatsAppChat::HUMAN_IDLE_HOURS + 1)->hours();
        $this->actingAs($maria)->postJson(route('support.chat.send'), ['text' => 'ainda preciso de ajuda'])->assertOk();
        $back = ActivityLog::where('action', 'whatsapp_handback')->sole();
        $this->assertNull($back->user_id);
    }

    public function test_superadmin_chat_lists_by_channel(): void
    {
        $this->enable();
        $maria = $this->customer();
        $sa = User::factory()->superadmin()->create();
        $this->assistant(['Oi!']);
        $this->actingAs($maria)->postJson(route('support.chat.send'), ['text' => 'oi'])->assertOk();
        SupportConversation::create(['wa_id' => '551187654321', 'phone' => '+5511987654321', 'name' => 'Carlos', 'last_message_at' => now()->subMinute(), 'last_direction' => 'in']);

        $all = $this->actingAs($sa)->getJson(route('superadmin.whatsapp.chat.index'))->assertOk()->json('conversations');
        $this->assertEqualsCanonicalizing(['app', 'whatsapp'], array_column($all, 'channel'));
        $app = $this->getJson(route('superadmin.whatsapp.chat.index', ['canal' => 'app']))->assertOk()->json('conversations');
        $this->assertSame([['app', 'Maria Souza', true]], array_map(fn ($r) => [$r['channel'], $r['title'], $r['can_reply']], $app));
        $this->getJson(route('superadmin.whatsapp.chat.index', ['canal' => 'telegram']))->assertStatus(422);
    }

    public function test_help_center_search_shows_only_public_fields(): void
    {
        $maria = $this->customer();
        $res = $this->actingAs($maria)->getJson(route('support.articles', ['q' => 'envelope']))->assertOk();
        $this->assertTrue($res->json('available'));
        $this->assertNotEmpty($res->json('articles'));
        foreach ($res->json('articles') as $a) {
            $this->assertSame(['title', 'description', 'category', 'url'], array_keys($a));
        }
        $this->assertNotEmpty($this->getJson(route('support.articles'))->json('articles'), 'sem busca: os primeiros passos');
    }
}
