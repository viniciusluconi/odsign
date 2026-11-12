<?php

namespace Tests\Feature;

use App\Jobs\AnswerWhatsAppReply;
use App\Mail\EnvelopeNotification;
use App\Models\Account;
use App\Models\ActivityLog;
use App\Models\Envelope;
use App\Models\Integration;
use App\Models\Plan;
use App\Models\User;
use App\Models\WhatsappAction;
use App\Models\WhatsappConversation;
use App\Models\WhatsappMessage;
use App\Models\WhatsappReply;
use App\Models\WhatsappTemplate;
use App\Services\Ai\AnthropicService;
use App\Services\Docs\DocsRepository;
use App\Services\Docs\ProductReference;
use App\Services\IntegrationConfigurator;
use App\Services\Site\PlanCatalog;
use App\Services\Verification\EmailCodes;
use App\Services\WhatsApp\SupportAssistant;
use App\Services\WhatsApp\SupportTools;
use App\Services\WhatsApp\TemplateBuilder;
use App\Services\WhatsApp\TemplateSchema;
use App\Services\WhatsApp\WhatsAppActions;
use App\Services\WhatsApp\WhatsAppChat;
use App\Services\WhatsApp\WhatsAppInbound;
use App\Services\WhatsApp\WhatsAppService;
use Closure;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use RuntimeException;
use Tests\TestCase;

/**
 * Chat do WhatsApp (Superadmin › WhatsApp › Chat) e o assistente de IA: uma conversa por número com o que foi enviado
 * e recebido, texto dos modelos com código e link mascarados, assumir e devolver, resposta da equipe só na janela de
 * 24 h, IA com a central de ajuda e as ferramentas de conta (senha, identidade pelo código no e-mail, dados da conta),
 * passagem para a equipe e a equipe que assume enquanto a IA escreve. Nunca chama a Meta nem a Anthropic de verdade.
 */
class WhatsAppChatTest extends TestCase
{
    protected const SECRET = 'segredo-do-app';

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        Mail::fake();
    }

    /** Integração ativa, código e convite aprovados e todas as ações ligadas. */
    protected function whatsappReady(): void
    {
        Integration::create(['type' => 'whatsapp', 'active' => true, 'credentials' => [
            'token' => 'EAAG-TOKEN', 'waba_id' => '111', 'phone_number_id' => '222', 'app_id' => '333', 'app_secret' => self::SECRET, 'verify_token' => 'verifica-123', 'api_version' => 'v27.0',
        ]]);
        app(IntegrationConfigurator::class)->apply();
        $code = WhatsappTemplate::create(['meta_id' => '9001', 'name' => 'odsign_codigo', 'language' => 'pt_BR', 'category' => 'AUTHENTICATION', 'status' => 'APPROVED', 'components' => [
            ['type' => 'BODY', 'text' => '*{{1}}* é seu código de verificação. Para sua segurança, não o compartilhe.'],
            ['type' => 'BUTTONS', 'buttons' => [['type' => 'URL', 'text' => 'Copiar código', 'url' => 'https://www.whatsapp.com/otp/code/?otp_type=COPY_CODE&code=otp{{1}}']]],
        ]]);
        $built = TemplateBuilder::build(['name' => 'odsign_convite', 'language' => 'pt_BR'] + WhatsAppActions::recommended()['odsign_convite']);
        $invite = WhatsappTemplate::create(['meta_id' => '9002', 'name' => 'odsign_convite', 'language' => 'pt_BR', 'category' => 'UTILITY', 'status' => 'APPROVED', 'components' => $built['payload']['components'], 'variables' => $built['variables']]);
        foreach (WhatsAppActions::ACTIONS as $key => $def) {
            $t = $def['category'] === 'AUTHENTICATION' ? $code : $invite;
            WhatsappAction::create(['action' => $key, 'whatsapp_template_id' => $t->id, 'active' => true, 'mapping' => TemplateSchema::autoMapping($t, $def['variables']), 'options' => $key === 'phone_verification' ? ['required' => false] : null]);
        }
    }

    protected function fakeMeta(): void
    {
        $n = 0;
        Http::fake(['graph.facebook.com/*' => function () use (&$n) {
            $n++;

            return Http::response(['messaging_product' => 'whatsapp', 'contacts' => [['input' => '+551187654321', 'wa_id' => '551187654321']], 'messages' => [['id' => "wamid.OUT{$n}"]]]);
        }]);
    }

    /** Textos livres enviados à Meta (respostas da IA, da equipe e automáticas). */
    protected function sentTexts(): array
    {
        return collect(Http::recorded())->map(fn ($pair) => $pair[0])->filter(fn (HttpRequest $r) => ($r->data()['type'] ?? null) === 'text')->map(fn (HttpRequest $r) => $r['text']['body'])->values()->all();
    }

    protected function customer(): User
    {
        $plan = Plan::factory()->create(['name' => 'Firma', 'price' => 29.9, 'max_envelopes_month' => 40, 'max_users' => 3, 'max_whatsapp_month' => 20]);
        $account = Account::factory()->create(['plan_id' => $plan->id, 'name' => 'Imobiliária Exemplo']);

        return User::factory()->create(['account_id' => $account->id, 'name' => 'Maria Souza', 'email' => 'maria@exemplo.com', 'phone' => '5511987654321', 'phone_verified_at' => now()]);
    }

    /** Mensagem recebida (a Meta manda o celular brasileiro antigo sem o 9). */
    protected function inbound(string $id, array $message, string $name = 'Maria S.'): void
    {
        $body = json_encode(['object' => 'whatsapp_business_account', 'entry' => [['changes' => [['field' => 'messages', 'value' => [
            'metadata' => ['phone_number_id' => '222'], 'contacts' => [['wa_id' => '551187654321', 'profile' => ['name' => $name]]], 'messages' => [$message + ['id' => $id, 'from' => '551187654321', 'timestamp' => '1800000000']],
        ]]]]]]);
        $this->call('POST', route('webhooks.whatsapp'), [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_X_HUB_SIGNATURE_256' => 'sha256='.hash_hmac('sha256', $body, self::SECRET)], $body)->assertOk();
    }

    protected function text(string $id, string $text): void
    {
        $this->inbound($id, ['type' => 'text', 'text' => ['body' => $text]]);
    }

    /**
     * Assistente ligado com o modelo roteirizado: cada turno é um texto final, uma lista de [ferramenta, entrada] ou uma
     * exceção. $during roda a cada chamada (simula a equipe assumindo enquanto a IA escreve).
     */
    protected function assistant(array $turns, ?Closure $during = null): SupportAssistant
    {
        $fake = new class(new AnthropicService('sk-ant-x'), app(WhatsAppService::class), app(WhatsAppChat::class), app(DocsRepository::class), $turns, $during) extends SupportAssistant
        {
            public array $sent = [];

            public function __construct(AnthropicService $ai, WhatsAppService $w, WhatsAppChat $c, DocsRepository $d, public array $turns, public ?Closure $during)
            {
                parent::__construct($ai, $w, $c, $d);
            }

            protected function callModel(string $system, array $messages): array
            {
                $this->sent[] = $messages;
                if ($this->during) {
                    ($this->during)();
                }
                $turn = array_shift($this->turns);
                if ($turn instanceof \Throwable) {
                    throw $turn;
                }
                if (! is_array($turn)) {
                    return ['content' => [['type' => 'text', 'text' => (string) $turn]], 'stop' => 'end_turn', 'tools' => [], 'text' => (string) $turn];
                }
                $tools = [];
                foreach ($turn as $i => [$name, $input]) {
                    $tools[] = ['id' => 'tu_'.count($this->sent).'_'.$i, 'name' => $name, 'input' => $input];
                }

                return ['content' => array_map(fn ($t) => ['type' => 'tool_use'] + $t, $tools), 'stop' => 'tool_use', 'tools' => $tools, 'text' => ''];
            }
        };
        $this->app->instance(SupportAssistant::class, $fake);
        SupportAssistant::save(['enabled' => true]);

        return $fake;
    }

    protected function tools(WhatsappConversation $c): SupportTools
    {
        return new SupportTools($c, $c->replies()->latest('id')->first(), app(WhatsAppChat::class), app(DocsRepository::class), app(PlanCatalog::class), app(EmailCodes::class), app(ProductReference::class));
    }

    // ---------------------------------------------------------------- conversa e histórico

    public function test_sent_and_received_messages_share_the_conversation_with_masked_codes_and_links(): void
    {
        $this->whatsappReady();
        $this->fakeMeta();
        $user = $this->customer();
        $wa = app(WhatsAppService::class);
        $wa->sendNow('phone_verification', $user->phone, ['codigo' => '482913', 'nome' => 'Maria'], ['user_id' => $user->id, 'account_id' => $user->account_id]);
        $this->travel(1)->minutes();
        $wa->queue('signing_invite', '+55 (11) 98765-4321', ['nome' => 'Maria', 'remetente' => 'João Silva', 'empresa' => 'Imobiliária Exemplo', 'documento' => 'Contrato de locação', 'prazo' => '30/11/2026', 'link' => 'TokenSecreto9'], ['account_id' => $user->account_id]);
        $this->travel(1)->minutes();
        $this->inbound('wamid.IMG', ['type' => 'image', 'image' => ['caption' => 'Print do erro', 'mime_type' => 'image/jpeg', 'id' => 'media-1']]);

        $this->assertSame(1, WhatsappConversation::count(), 'enviadas (com o 9) e recebida (sem o 9) na mesma conversa');
        $c = WhatsappConversation::first();
        $this->assertSame('Maria S.', $c->name);
        $this->assertSame('5511987654321', $c->phone);
        $this->assertSame($user->id, $c->user_id);
        $this->assertSame(1, $c->unread);
        $this->assertTrue($c->windowOpen());
        $this->assertSame('out', $c->last_direction, 'com a IA desligada, sai a confirmação automática de sempre');
        $this->assertSame('Resposta automática', collect(app(WhatsAppChat::class)->items($c)['items'])->last()['label']);

        $bodies = WhatsappMessage::where('conversation_id', $c->id)->pluck('body')->implode(' | ');
        $this->assertStringContainsString('••••••', $bodies);
        $this->assertStringContainsString('Contrato de locação', $bodies);
        $this->assertStringNotContainsString('482913', $bodies, 'o código nunca fica no histórico');
        $this->assertStringNotContainsString('TokenSecreto9', $bodies, 'nem o link pessoal');

        $items = app(WhatsAppChat::class)->items($c)['items'];
        $this->assertSame(['out', 'out', 'in'], array_slice(array_column($items, 'kind'), 0, 3));
        $image = collect($items)->firstWhere('kind', 'in');
        $this->assertSame('Imagem', $image['type_label']);
        $this->assertSame('Print do erro', $image['text']);
        $this->assertSame('[Imagem] Print do erro', WhatsappReply::first()->display());
    }

    public function test_superadmin_lists_opens_answers_takes_over_and_hands_back(): void
    {
        $this->whatsappReady();
        $this->fakeMeta();
        $this->customer();
        $sa = User::factory()->superadmin()->create(['name' => 'Ana Suporte']);
        $this->text('wamid.IN1', 'Oi, preciso de ajuda');
        $c = WhatsappConversation::first();

        $this->actingAs($sa)->get(route('superadmin.whatsapp.index', ['tab' => 'chat', 'conversa' => $c->id]))
            ->assertInertia(fn ($p) => $p->where('tab', 'chat')->where('chat.conversations.0.title', 'Maria S.')->where('chat.open', $c->id)->where('chat.assistant.enabled', false));
        $this->getJson(route('superadmin.whatsapp.chat.index', ['q' => '98765']))->assertOk()->assertJsonPath('conversations.0.id', $c->id);
        $this->getJson(route('superadmin.whatsapp.chat.index', ['view' => 'waiting']))->assertOk()->assertJsonCount(0, 'conversations');
        $this->getJson(route('superadmin.whatsapp.chat.show', $c))->assertOk()->assertJsonPath('items.0.text', 'Oi, preciso de ajuda')->assertJsonPath('conversation.mode', 'ai');
        $this->assertSame(0, $c->fresh()->unread, 'abrir marca como lida');

        // Responder assume a conversa (as respostas automáticas param).
        $this->postJson(route('superadmin.whatsapp.chat.send', $c), ['text' => 'Olá, Maria! Aqui é a Ana.'])->assertOk()->assertJsonPath('conversation.mode', 'human')->assertJsonPath('conversation.assignee.id', $sa->id);
        $reply = WhatsappMessage::where('action', 'chat_reply')->first();
        $this->assertSame($sa->id, $reply->sender_id);
        $this->assertSame('Olá, Maria! Aqui é a Ana.', $reply->body);
        $this->assertContains('Olá, Maria! Aqui é a Ana.', $this->sentTexts());
        $this->assertTrue(ActivityLog::where('action', 'whatsapp_takeover')->where('user_id', $sa->id)->where('target_id', (string) $c->id)->exists());

        // Com a equipe atendendo, a pessoa não recebe resposta automática.
        $before = count($this->sentTexts());
        $this->text('wamid.IN2', 'Obrigada!');
        $this->assertCount($before, $this->sentTexts());

        $this->postJson(route('superadmin.whatsapp.chat.release', $c))->assertOk()->assertJsonPath('conversation.mode', 'ai')->assertJsonPath('conversation.assignee', null);
        $this->postJson(route('superadmin.whatsapp.chat.take', $c))->assertOk()->assertJsonPath('conversation.mode', 'human');
        $events = array_column(array_filter($this->getJson(route('superadmin.whatsapp.chat.show', $c))->json('items'), fn ($i) => $i['kind'] === 'event'), 'text');
        $this->assertContains('Ana Suporte devolveu a conversa para a IA', $events);

        // Janela de 24 h fechada: a Meta não aceita mensagem livre.
        $this->travel(25)->hours();
        $this->postJson(route('superadmin.whatsapp.chat.send', $c), ['text' => 'Ainda aí?'])->assertStatus(422)->assertJsonValidationErrors(['text' => 'janela de 24 h']);

        $this->actingAs(User::factory()->create())->getJson(route('superadmin.whatsapp.chat.index'))->assertForbidden();
    }

    // ---------------------------------------------------------------- assistente de IA

    public function test_assistant_answers_with_the_help_center_and_marks_the_reply(): void
    {
        $this->whatsappReady();
        $this->fakeMeta();
        $fake = $this->assistant([[['buscar', ['consulta' => 'senha']]], 'Olá! Sou o assistente virtual do *ODSign*. Para trocar a senha, veja [o artigo](https://docs.odsign.com.br/x).']);

        $this->text('wamid.IN1', 'Como troco minha senha?');

        $c = WhatsappConversation::first();
        $ai = WhatsappMessage::where('action', 'chat_ai')->first();
        $this->assertNotNull($ai);
        $this->assertSame('Olá! Sou o assistente virtual do *ODSign*. Para trocar a senha, veja o artigo: https://docs.odsign.com.br/x.', $ai->body, 'link em Markdown vira endereço');
        $this->assertContains($ai->body, $this->sentTexts());
        $this->assertSame(WhatsappReply::first()->id, $c->answered_reply_id);
        $this->assertTrue(WhatsappReply::first()->answered);

        $first = $fake->sent[0];
        $this->assertSame('system', end($first)['role'], 'o contexto da resposta vai como mensagem de sistema no fim');
        $this->assertStringContainsString('Primeira resposta deste atendimento', end($first)['content']);
        $this->assertSame(['role' => 'user', 'content' => 'Como troco minha senha?'], $first[count($first) - 2]);
        $results = end($fake->sent[1])['content'];
        $this->assertSame('tool_result', $results[0]['type']);
        $this->assertStringContainsString('senha', $results[0]['content']);
        Mail::assertNotQueued(EnvelopeNotification::class);
    }

    public function test_messages_in_a_row_get_a_single_answer(): void
    {
        $this->whatsappReady();
        $this->fakeMeta();
        $fake = $this->assistant(['Claro, posso ajudar com o contrato.']);
        Queue::fake();
        $this->text('wamid.IN1', 'Oi');
        $this->text('wamid.IN2', 'Tenho uma dúvida sobre o contrato');
        Queue::assertPushed(AnswerWhatsAppReply::class, fn ($job) => $job->delay !== null);

        foreach (WhatsappReply::orderBy('id')->get() as $reply) {
            (new AnswerWhatsAppReply($reply->id))->handle(app(WhatsAppInbound::class));
        }

        $this->assertCount(1, $fake->sent, 'a segunda mensagem já foi considerada na primeira resposta');
        $this->assertSame("Oi\n\nTenho uma dúvida sobre o contrato", $fake->sent[0][count($fake->sent[0]) - 2]['content']);
        $this->assertSame(1, WhatsappMessage::where('action', 'chat_ai')->count());
    }

    public function test_assistant_closes_with_a_rating_and_never_hands_off(): void
    {
        $this->whatsappReady();
        $this->fakeMeta();
        $fake = $this->assistant([
            'Oi! Aqui é o assistente virtual do ODSign. Reembolso é pelo contato em https://odsign.com.br/contato, informando o e-mail da conta.',
            [['encerrar_atendimento', []]],
            'Fechado! De 1 a 5, que nota você dá para este atendimento?',
            'Valeu pela nota! Até a próxima.',
        ]);
        $this->assertNotContains('transferir_para_equipe', array_column(SupportTools::definitions(), 'name'), 'a IA não passa a conversa para a equipe');

        $this->text('wamid.IN1', 'Quero meu dinheiro de volta');
        $c = WhatsappConversation::first();
        $this->assertSame('ai', $c->mode);
        $this->assertNotNull($c->opened_at);

        $this->text('wamid.IN2', 'Entendi, era só isso, pode encerrar');
        $this->assertNotNull($c->fresh()->rating_requested_at);
        $this->assertNull($c->fresh()->closed_at);

        $this->text('wamid.IN3', '⭐⭐⭐⭐⭐');
        $c->refresh();
        $this->assertSame(5, $c->rating);
        $this->assertNotNull($c->closed_at);
        $this->assertSame('rating', WhatsappReply::latest('id')->first()->intent);
        $this->assertStringContainsString('acabou de dar a nota 5', end($fake->sent[3])['content']);
        $this->assertContains('Valeu pela nota! Até a próxima.', $this->sentTexts());
        $closed = ActivityLog::where('action', 'whatsapp_closed')->where('target_id', (string) $c->id)->first();
        $this->assertSame(['motivo' => 'nota', 'resolvida_pela_ia' => true], $closed->changes);
        $stats = app(WhatsAppChat::class)->stats();
        $this->assertSame([1, 1, 1, 5.0, 1], [$stats['closed'], $stats['resolved_by_ai'], $stats['ratings'], $stats['rating_avg'], $stats['rating_good']]);

        // Nota dentro de uma frase: a IA registra pela ferramenta. Notas escritas de outros jeitos também valem.
        $this->assertSame([4, 3, 5, 2, null, null], array_map(fn ($t) => WhatsAppChat::parseRating($t), ['nota 4', '3/5', '5 estrelas', '★★', 'obrigado', '10']));
    }

    public function test_team_taking_over_while_the_ai_writes_wins(): void
    {
        $this->whatsappReady();
        $this->fakeMeta();
        $sa = User::factory()->superadmin()->create();
        $this->assistant(['Resposta da IA'], fn () => WhatsappConversation::query()->update(['mode' => 'human', 'assigned_to' => $sa->id]));

        $this->text('wamid.IN1', 'Bom dia');

        $this->assertSame(0, WhatsappMessage::where('action', 'chat_ai')->count(), 'quem assumiu tem a palavra');
        $this->assertSame([], $this->sentTexts());
        $this->assertTrue(WhatsappReply::first()->answered);
    }

    public function test_ai_failure_sends_the_automatic_confirmation_and_alerts_the_team(): void
    {
        $this->whatsappReady();
        $this->fakeMeta();
        User::factory()->superadmin()->create(['email' => 'suporte@odsign.com.br']);
        $this->assistant([new RuntimeException('API indisponível')]);

        $this->text('wamid.IN1', 'Preciso de ajuda');

        $this->assertStringContainsString('Recebemos a sua mensagem', $this->sentTexts()[0] ?? '');
        $this->assertSame('ai', WhatsappConversation::first()->mode, 'a conversa continua com a IA; a equipe só é avisada');
        Mail::assertQueued(EnvelopeNotification::class, fn ($m) => $m->hasTo('suporte@odsign.com.br'));
    }

    public function test_team_idle_for_a_day_returns_the_conversation_to_the_ai(): void
    {
        $this->whatsappReady();
        $this->fakeMeta();
        $sa = User::factory()->superadmin()->create();
        $this->assistant(['Oi! Sou o assistente virtual do *ODSign*.']);
        $c = app(WhatsAppChat::class)->conversation('5511987654321');
        $this->actingAs($sa);
        app(WhatsAppChat::class)->takeOver($c, $sa);
        auth()->logout();

        $this->travel(25)->hours();
        $this->text('wamid.IN1', 'Oi, alguém?');

        $c->refresh();
        $this->assertSame('ai', $c->mode);
        $this->assertTrue(ActivityLog::where('action', 'whatsapp_handback')->whereNull('user_id')->exists());
        $this->assertSame(1, WhatsappMessage::where('action', 'chat_ai')->count());
    }

    public function test_silent_person_gets_a_single_reminder_then_the_service_closes_and_reopens(): void
    {
        $this->whatsappReady();
        $this->fakeMeta();
        $fake = $this->assistant(['Oi! Para enviar, abra *Enviar para assinatura* e escolha o PDF.', 'Conseguiu enviar o PDF? Se ficou alguma dúvida, me chama; se estiver tudo certo, posso encerrar?', 'Oi de novo! O que precisa?']);
        $this->text('wamid.IN1', 'Como envio um documento?');
        $c = WhatsappConversation::first();
        $assistant = app(SupportAssistant::class);

        $this->travel(20)->minutes();
        $this->assertSame(['nudged' => 0, 'closed' => 0], $assistant->followUps(), 'antes de 30 min, nada');

        $this->travel(11)->minutes();
        $this->assertSame(['nudged' => 1, 'closed' => 0], $assistant->followUps());
        $this->assertNotNull($c->fresh()->nudged_at);
        $this->assertStringContainsString('A pessoa parou de responder', end($fake->sent[1])['content']);
        $this->assertContains('Conseguiu enviar o PDF? Se ficou alguma dúvida, me chama; se estiver tudo certo, posso encerrar?', $this->sentTexts());
        $this->travel(40)->minutes();
        $this->assertSame(['nudged' => 0, 'closed' => 0], $assistant->followUps(), 'um lembrete só');

        $this->travel(81)->minutes();
        $this->assertSame(['nudged' => 0, 'closed' => 1], $assistant->followUps(), '2 h sem resposta depois do lembrete: encerra sem mensagem');
        $this->assertNotNull($c->fresh()->closed_at);
        $this->assertCount(2, $this->sentTexts());
        $this->assertSame('sem resposta', ActivityLog::where('action', 'whatsapp_closed')->first()->changes['motivo']);

        // Escrever de novo abre outro atendimento, com direito a um novo lembrete.
        $this->text('wamid.IN2', 'Voltei');
        $c->refresh();
        $this->assertNull($c->closed_at);
        $this->assertNull($c->nudged_at);
        $this->assertTrue(ActivityLog::where('action', 'whatsapp_reopened')->exists());
        $this->assertContains('Oi de novo! O que precisa?', $this->sentTexts());
    }

    public function test_product_reference_is_generated_from_the_code_and_searchable(): void
    {
        $dir = storage_path('framework/testing/referencia-'.uniqid());
        $ai = new class('sk-ant-x') extends AnthropicService
        {
            public array $calls = [];

            public function complete(string $system, string $prompt, int $maxTokens = 16000): string
            {
                $this->calls[] = $prompt;

                return "Resumo: Lista de contatos, busca e compartilhamento com a conta.\n# Contatos\n\n- **Adicionar contato**: abre o formulário.\n- Erro **Já existe um contato com este e-mail**: use outro e-mail.";
            }
        };
        $reference = new ProductReference($dir);
        try {
            $this->assertContains('contatos', $reference->stale());
            $this->assertSame(['contatos'], $reference->build($ai, ['contatos']));
            $this->assertStringContainsString('ContactController.php', $ai->calls[0], 'o roteiro recebe o código da área');
            $this->assertNotContains('contatos', $reference->stale(), 'sem mudança no código, não refaz');
            $this->assertSame('Lista de contatos, busca e compartilhamento com a conta.', $reference->pages()->first()['summary']);
            $hit = $reference->search('contato existe email')[0];
            $this->assertSame('ref:contatos', $hit['slug']);
            $this->assertStringContainsString('Já existe um contato', $hit['trecho']);
            $this->assertStringContainsString('# Contatos', $reference->find('ref:contatos')['markdown']);

            // O assistente encontra e lê a referência junto com a central de ajuda.
            $this->app->instance(ProductReference::class, $reference);
            $this->whatsappReady();
            $this->fakeMeta();
            Queue::fake();
            $this->text('wamid.IN1', 'Erro ao cadastrar contato');
            $tools = $this->tools(WhatsappConversation::first());
            $found = json_decode($tools->run('buscar', ['consulta' => 'contato'])[0], true)['resultados'];
            $this->assertSame('referência do produto', $found[0]['fonte']);
            $this->assertStringContainsString('Adicionar contato', json_decode($tools->run('ler', ['slug' => 'ref:contatos'])[0], true)['texto']);
            $this->assertStringContainsString('ref:contatos', app(SupportAssistant::class)->systemPrompt());
        } finally {
            File::deleteDirectory($dir);
        }
    }

    // ---------------------------------------------------------------- ferramentas de conta

    public function test_identity_is_confirmed_by_the_code_sent_to_the_account_email_before_account_data(): void
    {
        $this->whatsappReady();
        $this->fakeMeta();
        $user = $this->customer();
        $superadmin = User::factory()->superadmin()->create(['email' => 'sa@odsign.com.br']);
        Queue::fake();
        $this->text('wamid.IN1', 'Qual é o meu plano?');
        $c = WhatsappConversation::first();
        $tools = $this->tools($c);

        [$out, $error] = $tools->run('ver_conta', []);
        $this->assertTrue($error);
        $this->assertStringContainsString('Identidade não confirmada', $out);

        $neutral = fn (string $email) => json_decode($tools->run('enviar_codigo_identidade', ['email' => $email])[0], true)['resultado'];
        $this->assertSame($neutral('ninguem@exemplo.com'), $neutral($user->email), 'mesma resposta exista a conta ou não');
        $this->assertSame($neutral('ninguem@exemplo.com'), $neutral($superadmin->email));
        Mail::assertSent(EnvelopeNotification::class, 1);
        $code = '';
        Mail::assertSent(EnvelopeNotification::class, function ($m) use ($user, &$code) {
            $code = (string) $m->code;

            return $m->hasTo($user->email) && str_contains(implode(' ', $m->lines), 'WhatsApp');
        });
        $this->assertMatchesRegularExpression('/^\d{6}$/', $code);

        [$out, $error] = $tools->run('confirmar_identidade', ['email' => $user->email, 'codigo' => $code === '000000' ? '111111' : '000000']);
        $this->assertTrue($error);
        $this->assertStringContainsString('incorreto', $out);
        [$out, $error] = $tools->run('confirmar_identidade', ['email' => 'MARIA@exemplo.com ', 'codigo' => $code]);
        $this->assertFalse($error);
        $this->assertStringContainsString('Identidade confirmada', $out);
        $this->assertStringContainsString('Imobiliária Exemplo', $out);
        $this->assertSame($user->id, $c->fresh()->verified_user_id);

        [$out, $error] = $tools->run('ver_conta', []);
        $this->assertFalse($error);
        $data = json_decode($out, true);
        $this->assertSame('Firma', $data['conta']['plano']);
        $this->assertSame('0 de 40', $data['conta']['uso_do_mes']['envelopes_enviados']);
        $this->assertTrue(ActivityLog::where('action', 'whatsapp_verified')->where('target_id', (string) $c->id)->exists());
        $this->assertTrue(ActivityLog::where('action', 'whatsapp_identity_code')->where('target_id', (string) $c->id)->exists());

        $this->travel(25)->hours();
        $this->assertTrue($tools->run('ver_envelopes', [])[1], 'a confirmação vale 24 h');
    }

    public function test_password_link_uses_forgot_password_with_the_same_answer_for_unknown_emails(): void
    {
        $this->whatsappReady();
        $this->fakeMeta();
        $user = $this->customer();
        Queue::fake();
        $this->text('wamid.IN1', 'Esqueci minha senha');
        $tools = $this->tools(WhatsappConversation::first());

        $known = $tools->run('enviar_link_senha', ['email' => $user->email]);
        $unknown = $tools->run('enviar_link_senha', ['email' => 'ninguem@exemplo.com']);
        $this->assertSame($known, $unknown);
        $this->assertFalse($known[1]);
        Mail::assertQueued(EnvelopeNotification::class, fn ($m) => $m->hasTo($user->email) && $m->actionText === 'Criar nova senha');
        Mail::assertQueued(EnvelopeNotification::class, 1);
        $this->assertTrue(ActivityLog::where('action', 'whatsapp_password_link')->where('changes->detalhe', 'm••••@exemplo.com')->exists());

        $tools->run('enviar_link_senha', ['email' => $user->email]);
        $this->assertTrue($tools->run('enviar_link_senha', ['email' => $user->email])[1], 'no máximo 3 pedidos por hora na conversa');
        $this->assertTrue($tools->run('enviar_link_senha', ['email' => 'isto não é e-mail'])[1]);
    }

    public function test_signer_sees_the_invites_sent_to_the_number_and_the_prompt_carries_the_help_center(): void
    {
        $this->whatsappReady();
        $this->fakeMeta();
        $user = $this->customer();
        $envelope = new Envelope(['subject' => 'Contrato de locação', 'status' => 'sent', 'sent_at' => now(), 'sender_id' => $user->id]);
        $envelope->account_id = $user->account_id;
        $envelope->save();
        $recipient = $envelope->recipients()->create(['name' => 'João Pereira', 'email' => null, 'phone' => '5511912345678', 'type' => 'signer', 'status' => 'sent', 'routing_order' => 1, 'channel' => 'whatsapp']);
        WhatsappMessage::create(['action' => 'signing_invite', 'to' => '5511912345678', 'account_id' => $user->account_id, 'recipient_id' => $recipient->id, 'envelope_id' => $envelope->id, 'status' => 'delivered', 'body' => 'Olá, João! ...']);
        $c = WhatsappConversation::where('wa_id', WhatsAppChat::key('5511912345678'))->firstOrFail();
        $this->assertSame('João Pereira', $c->name);
        $this->assertNull($c->account_id, 'a conta de quem enviou fica na mensagem, não na conversa do destinatário');
        WhatsappReply::create(['wamid' => 'wamid.J', 'from' => '551112345678', 'conversation_id' => $c->id, 'type' => 'text', 'text' => 'Não consigo assinar', 'intent' => 'text']);

        $data = json_decode($this->tools($c)->run('ver_convites', [])[0], true);
        $this->assertSame('Contrato de locação', $data['documentos'][0]['documento']);
        $this->assertSame('Maria Souza', $data['documentos'][0]['enviado_por']);
        $this->assertSame('Enviado', $data['documentos'][0]['situacao_desta_pessoa']);

        $prompt = app(SupportAssistant::class)->systemPrompt();
        $this->assertStringContainsString('codigo-nao-chegou:', $prompt);
        $this->assertStringContainsString('Aqui você só ajuda com o ODSign', $prompt);
        $this->assertStringContainsString('não passa a conversa para ninguém', $prompt);
        $this->assertStringNotContainsString('transferir_para_equipe', $prompt);
        $article = app(DocsRepository::class)->markdown('codigo-nao-chegou');
        $this->assertStringNotContainsString('captura:', $article['markdown']);
        $this->assertStringNotContainsString('](artigo:', $article['markdown']);
        $this->assertStringContainsString('http', $article['markdown']);
    }
}
