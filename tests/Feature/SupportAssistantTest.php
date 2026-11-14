<?php

namespace Tests\Feature;

use Anthropic\Client;
use Anthropic\Core\BaseClient;
use Anthropic\Core\Exceptions\APIConnectionException;
use App\Jobs\AnswerWhatsAppReply;
use App\Mail\EnvelopeNotification;
use App\Models\Account;
use App\Models\ActivityLog;
use App\Models\AssistantUsage;
use App\Models\Envelope;
use App\Models\Integration;
use App\Models\Plan;
use App\Models\SupportConversation;
use App\Models\User;
use App\Models\WhatsappMessage;
use App\Models\WhatsappReply;
use App\Services\Ai\AnthropicService;
use App\Services\Docs\DocsRepository;
use App\Services\Docs\ProductReference;
use App\Services\IntegrationConfigurator;
use App\Services\Journeys\JourneyService;
use App\Services\Site\PlanCatalog;
use App\Services\Verification\EmailCodes;
use App\Services\WhatsApp\AssistantUsageMeter;
use App\Services\WhatsApp\SupportAssistant;
use App\Services\WhatsApp\SupportTools;
use App\Services\WhatsApp\WhatsAppChat;
use App\Services\WhatsApp\WhatsAppInbound;
use App\Services\WhatsApp\WhatsAppService;
use Closure;
use GuzzleHttp\Client as GuzzleClient;
use GuzzleHttp\Psr7\Request as PsrRequest;
use GuzzleHttp\Psr7\Response as PsrResponse;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Sleep;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;
use ReflectionProperty;
use RuntimeException;
use Tests\TestCase;

/**
 * Núcleo do assistente de IA do WhatsApp (fase 0 de docs/estrategia-suporte-ia.md): caminho para a equipe no prompt e
 * no contexto, "digitando…" antes da resposta, ferramentas em modo strict (buscar e ler descritas conforme o modo da
 * referência), referência do produto inteira no prompt (ou só o mapa), tempo limite imposto em cada chamada ao modelo,
 * desfecho de cada resposta (enviada, coberta, falha, conversa travada), a fila que tenta de novo ou desiste com a
 * confirmação, o lembrete que desiste quando a pessoa escreve, uso e custo em assistant_usages (recusas também), Dados
 * do Cliente ocultos até 13/12/2026 (com a empresa e as respostas antigas da IA; os avisos de envelope sempre só com o
 * rótulo) e resposta pelo BSUID. O modelo é simulado (callModel) ou a API é simulada no transporte HTTP do SDK; a Meta,
 * pelo Http::fake. Nunca chama a Meta nem a Anthropic de verdade (o teste do limite usa um servidor local que não
 * responde).
 */
class SupportAssistantTest extends TestCase
{
    protected const SECRET = 'segredo-do-app';

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        Mail::fake();
        // Antes do fim do aviso de 30 dias do Acordo de tratamento de dados (os testes que precisam mudam a data).
        $this->travelTo(Carbon::parse('2026-11-13 10:00', 'America/Sao_Paulo'));
    }

    protected function whatsappReady(): void
    {
        Integration::create(['type' => 'whatsapp', 'active' => true, 'credentials' => [
            'token' => 'EAAG-TOKEN', 'waba_id' => '111', 'phone_number_id' => '222', 'app_id' => '333', 'app_secret' => self::SECRET, 'verify_token' => 'verifica-123', 'api_version' => 'v27.0',
        ]]);
        app(IntegrationConfigurator::class)->apply();
        $n = 0;
        Http::fake(['graph.facebook.com/*' => function (HttpRequest $r) use (&$n) {
            $n++;

            return Http::response(($r->data()['status'] ?? null) === 'read' ? ['success' => true] : ['messaging_product' => 'whatsapp', 'contacts' => [['wa_id' => '551187654321']], 'messages' => [['id' => "wamid.OUT{$n}"]]]);
        }]);
    }

    /** Pedidos à Cloud API com o corpo em JSON (envios, leitura e digitando), na ordem. */
    protected function metaCalls(): array
    {
        return collect(Http::recorded())->map(fn ($pair) => $pair[0])->filter(fn (HttpRequest $r) => str_contains($r->url(), 'graph.facebook.com') && $r->isJson())->map(fn (HttpRequest $r) => $r->data())->values()->all();
    }

    /** @return list<string> textos livres enviados à Meta */
    protected function sentTexts(): array
    {
        return array_values(array_map(fn ($c) => $c['text']['body'], array_filter($this->metaCalls(), fn ($c) => ($c['type'] ?? null) === 'text')));
    }

    protected function customer(): User
    {
        $plan = Plan::factory()->create(['name' => 'Firma', 'price' => 29.9, 'max_envelopes_month' => 40, 'max_users' => 3, 'max_whatsapp_month' => 20]);
        $account = Account::factory()->create(['plan_id' => $plan->id, 'name' => 'Imobiliária Exemplo']);

        return User::factory()->create(['account_id' => $account->id, 'name' => 'Maria Souza', 'email' => 'maria@exemplo.com', 'phone' => '5511987654321', 'phone_verified_at' => now()]);
    }

    /** Mensagem de texto recebida pelo webhook (a Meta manda o celular brasileiro antigo sem o 9). */
    protected function text(string $id, string $text, string $from = '551187654321', string $profile = 'Maria S.'): void
    {
        $body = json_encode(['object' => 'whatsapp_business_account', 'entry' => [['changes' => [['field' => 'messages', 'value' => [
            'metadata' => ['phone_number_id' => '222'], 'contacts' => [['wa_id' => $from, 'profile' => ['name' => $profile]]],
            'messages' => [['type' => 'text', 'text' => ['body' => $text], 'id' => $id, 'from' => $from, 'timestamp' => '1800000000']],
        ]]]]]]);
        $this->call('POST', route('webhooks.whatsapp'), [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_X_HUB_SIGNATURE_256' => 'sha256='.hash_hmac('sha256', $body, self::SECRET)], $body)->assertOk();
    }

    /**
     * Assistente ligado com o modelo roteirizado. Cada turno: um texto final, uma lista de [ferramenta, entrada], uma
     * exceção ou ['text' => ..., 'tools' => [...], 'usage' => [...]] (usage como a API devolve). $during roda a cada
     * chamada (a equipe assumindo, o relógio andando).
     */
    protected function assistant(array $turns, ?Closure $during = null, ?WhatsAppService $whatsapp = null): SupportAssistant
    {
        $fake = new class(new AnthropicService('sk-ant-x'), $whatsapp ?? app(WhatsAppService::class), app(WhatsAppChat::class), app(DocsRepository::class), $turns, $during) extends SupportAssistant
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
                    $turn = ['text' => (string) $turn];
                } elseif (! array_key_exists('text', $turn) && ! array_key_exists('tools', $turn)) {
                    $turn = ['tools' => $turn];
                }
                $tools = [];
                foreach ($turn['tools'] ?? [] as $i => [$name, $input]) {
                    $tools[] = ['id' => 'tu_'.count($this->sent).'_'.$i, 'name' => $name, 'input' => $input];
                }
                $text = (string) ($turn['text'] ?? '');

                return ['content' => $tools ? array_map(fn ($t) => ['type' => 'tool_use'] + $t, $tools) : [['type' => 'text', 'text' => $text]], 'stop' => $tools ? 'tool_use' : 'end_turn', 'tools' => $tools, 'text' => $text]
                    + (array_key_exists('usage', $turn) ? ['usage' => $turn['usage']] : []);
            }
        };
        $this->app->instance(SupportAssistant::class, $fake);
        SupportAssistant::save(['enabled' => true]);

        return $fake;
    }

    /** Usage como a API devolve, mais o modelo que respondeu (cache de 5 min). */
    protected function usage(int $input, int $write, int $read, int $output, string $model = 'claude-opus-5-5', array $extra = []): array
    {
        return ['input_tokens' => $input, 'cache_creation_input_tokens' => $write, 'cache_read_input_tokens' => $read, 'cache_creation' => ['ephemeral_5m_input_tokens' => $write, 'ephemeral_1h_input_tokens' => 0], 'output_tokens' => $output, 'model' => $model] + $extra;
    }

    protected function tools(SupportConversation $c): SupportTools
    {
        return new SupportTools($c, $c->replies()->latest('id')->first(), app(WhatsAppChat::class), app(DocsRepository::class), app(PlanCatalog::class), app(EmailCodes::class), app(ProductReference::class));
    }

    /**
     * Assistente ligado com a API simulada no transporte HTTP do SDK: cada resposta é o JSON de uma mensagem
     * (apiMessage). Guarda os pedidos e o que cada client() pediu (limite, modo imposto e novas tentativas). $during roda
     * a cada pedido (o relógio andando).
     *
     * @return array{0: object, 1: object} o transporte e a AnthropicService simulada
     */
    protected function api(array $responses, ?Closure $during = null): array
    {
        $transport = new class($responses, $during) implements ClientInterface
        {
            /** @var list<array{headers: string, body: string}> */
            public array $requests = [];

            public function __construct(public array $responses, public ?Closure $during) {}

            public function sendRequest(RequestInterface $request): ResponseInterface
            {
                $this->requests[] = ['headers' => $request->getHeaderLine('anthropic-beta'), 'body' => (string) $request->getBody()];
                if ($this->during) {
                    ($this->during)();
                }

                return new PsrResponse(200, ['Content-Type' => 'application/json'], (string) json_encode(array_shift($this->responses)));
            }
        };
        $ai = new class('sk-ant-x') extends AnthropicService
        {
            public ?ClientInterface $transport = null;

            /** @var list<array{timeout: int, enforce: bool, maxRetries: int|null}> */
            public array $clients = [];

            public function client(int $timeout = 180, bool $enforce = false, ?int $maxRetries = null): Client
            {
                $this->clients[] = ['timeout' => $timeout, 'enforce' => $enforce, 'maxRetries' => $maxRetries];

                return new Client(apiKey: 'sk-ant-x', requestOptions: ['transporter' => $this->transport, 'maxRetries' => 0]);
            }
        };
        $ai->transport = $transport;
        $this->app->instance(SupportAssistant::class, new SupportAssistant($ai, app(WhatsAppService::class), app(WhatsAppChat::class), app(DocsRepository::class)));
        SupportAssistant::save(['enabled' => true]);

        return [$transport, $ai];
    }

    /** Resposta da API de mensagens com o conteúdo, o motivo da parada, o uso e, na recusa, stop_details. */
    protected function apiMessage(array $content, string $stop = 'end_turn', array $usage = [], ?array $stopDetails = null): array
    {
        return [
            'id' => 'msg_'.uniqid(), 'type' => 'message', 'role' => 'assistant', 'model' => 'claude-opus-5-5', 'content' => $content,
            'stop_reason' => $stop, 'stop_sequence' => null, 'stop_details' => $stopDetails,
            'usage' => $usage + ['input_tokens' => 10, 'output_tokens' => 5, 'cache_creation_input_tokens' => 0, 'cache_read_input_tokens' => 0],
        ];
    }

    /** Avisos à equipe enfileirados até agora para suporte@odsign.com.br (cada Superadmin recebe o seu). */
    protected function alerts(): int
    {
        return Mail::queued(EnvelopeNotification::class, fn (EnvelopeNotification $m) => $m->hasTo('suporte@odsign.com.br'))->count();
    }

    // ---------------------------------------------------------------- caminho para a equipe e "digitando…"

    public function test_the_way_to_the_team_is_in_the_prompt_and_the_help_button_adds_a_context_line(): void
    {
        $this->whatsappReady();
        JourneyService::save(['support_hours' => 'dias úteis, das 8h às 17h']);
        $fake = $this->assistant([
            'Oi! Aqui é o assistente virtual do ODSign. A equipe atende pelo formulário em https://odsign.com.br/contato e responde por e-mail. Enquanto isso, posso ajudar por aqui?',
            'Combinado!',
        ]);

        $prompt = app(SupportAssistant::class)->systemPrompt();
        $this->assertStringContainsString('## Falar com uma pessoa', $prompt);
        $this->assertStringContainsString('ou tocar em *Falar com alguém* ou *Quero ajuda*, não insista em resolver: diga com clareza que a equipe atende pelo formulário em https://odsign.com.br/contato e responde por e-mail em dias úteis, das 8h às 17h, e ofereça seguir ajudando por aqui enquanto isso.', $prompt, 'o prazo é o mesmo da resposta automática');
        $this->assertStringContainsString('Com frustração forte ou com a conversa andando em círculo, ofereça esse caminho uma vez', $prompt);
        $this->assertStringContainsString('Nunca diga que vai transferir a conversa nem prometa que alguém vai chamar por aqui', $prompt);
        $this->assertStringContainsString('não passa a conversa para ninguém', $prompt, '"Resolver sempre" continua, sem contradizer o caminho');
        $this->assertStringNotContainsString('nem que alguém da equipe vai entrar em contato', $prompt);

        // O botão das jornadas (intenção help) vai para a IA com a linha de contexto; o texto livre seguinte, sem ela.
        $this->text('wamid.H1', 'Falar com alguém');
        $this->assertSame('help', WhatsappReply::first()->intent);
        $this->assertStringContainsString('A pessoa pediu para falar com alguém da equipe: siga "Falar com uma pessoa"', end($fake->sent[0])['content']);
        $this->assertStringContainsString('formulário em https://odsign.com.br/contato', $this->sentTexts()[0]);

        $this->text('wamid.H2', 'Tá bom, obrigada');
        $this->assertStringNotContainsString('pediu para falar com alguém', end($fake->sent[1])['content']);
    }

    public function test_the_help_line_comes_when_the_button_arrives_together_with_other_messages(): void
    {
        $this->whatsappReady();
        User::factory()->superadmin()->create(['email' => 'suporte@odsign.com.br']);
        $fake = $this->assistant(['Oi! Aqui é o assistente virtual do ODSign. A equipe atende pelo formulário em https://odsign.com.br/contato.']);
        Queue::fake();
        $this->text('wamid.B1', 'Oi');
        $this->text('wamid.B2', 'Quero ajuda');

        foreach (WhatsappReply::orderBy('id')->get() as $reply) {
            (new AnswerWhatsAppReply($reply->id))->handle(app(WhatsAppInbound::class));
        }

        $this->assertCount(1, $fake->sent, 'uma resposta para as duas mensagens');
        $this->assertSame('text', WhatsappReply::first()->intent, 'a resposta saiu pela primeira mensagem');
        $this->assertStringContainsString('A pessoa pediu para falar com alguém da equipe', end($fake->sent[0])['content']);
        $this->assertSame([true, true], WhatsappReply::orderBy('id')->pluck('answered')->all());

        // O "Quero ajuda" foi coberto pela resposta que saiu: um aviso só, dizendo que a IA continua atendendo.
        $this->assertSame(1, $this->alerts());
        Mail::assertQueued(EnvelopeNotification::class, fn (EnvelopeNotification $m) => $m->hasTo('suporte@odsign.com.br') && str_contains((string) $m->lead, 'A IA continua atendendo'));
        $this->assertCount(1, $this->sentTexts(), 'sem confirmação automática');
    }

    public function test_the_person_sees_typing_before_the_answer_and_again_between_long_rounds(): void
    {
        $this->whatsappReady();
        $reads = [];
        $this->assistant([[['buscar', ['consulta' => 'senha']]], 'É em *Esqueci minha senha*, na tela de entrada.'], function () use (&$reads) {
            $reads[] = count(array_filter($this->metaCalls(), fn ($c) => ($c['status'] ?? null) === 'read'));
            $this->travel(21)->seconds(); // cada rodada leva mais que TYPING_SECONDS
        });

        $this->text('wamid.T1', 'Esqueci a senha');

        $calls = $this->metaCalls();
        $read = array_key_first(array_filter($calls, fn ($c) => ($c['status'] ?? null) === 'read'));
        $answer = array_key_first(array_filter($calls, fn ($c) => ($c['type'] ?? null) === 'text'));
        $this->assertSame(['messaging_product' => 'whatsapp', 'status' => 'read', 'message_id' => 'wamid.T1', 'typing_indicator' => ['type' => 'text']], $calls[$read], 'lida e "digitando…"');
        $this->assertLessThan($answer, $read, 'antes da resposta');
        $this->assertSame([1, 2], $reads, 'antes da primeira chamada ao modelo e de novo depois de 20 s');
        $this->assertSame(['É em *Esqueci minha senha*, na tela de entrada.'], $this->sentTexts());
    }

    // ---------------------------------------------------------------- ferramentas strict e referência

    public function test_all_tools_go_strict_with_schemas_the_strict_mode_accepts(): void
    {
        $params = app(SupportAssistant::class)->toolParams();

        $this->assertSame(array_column(SupportTools::definitions(), 'name'), array_column($params, 'name'), 'mesmos nomes, na mesma ordem (cache do prompt)');
        $this->assertLessThanOrEqual(20, count($params), 'limite de ferramentas strict por requisição');
        $optional = 0;
        foreach ($params as $tool) {
            $this->assertTrue($tool['strict'], $tool['name']);
            $this->assertNotSame('', $tool['description']);
            $optional += $this->strictSchema($tool['inputSchema'], $tool['name']);
        }
        $this->assertLessThanOrEqual(24, $optional, 'limite de parâmetros opcionais do strict');
    }

    /** Confere um schema para o modo strict e devolve quantos parâmetros opcionais ele tem. */
    protected function strictSchema(array $schema, string $where): int
    {
        foreach (['minimum', 'maximum', 'exclusiveMinimum', 'exclusiveMaximum', 'multipleOf', 'minLength', 'maxLength', 'maxItems', 'minProperties', 'maxProperties', 'oneOf', 'not', 'if', 'patternProperties'] as $keyword) {
            $this->assertArrayNotHasKey($keyword, $schema, "{$where}: {$keyword} não é aceito no strict");
        }
        $optional = 0;
        if (($schema['type'] ?? null) === 'object') {
            $this->assertFalse($schema['additionalProperties'] ?? null, "{$where}: todo objeto com additionalProperties false");
            $props = (array) ($schema['properties'] ?? []);
            $required = $schema['required'] ?? [];
            $this->assertSame([], array_diff($required, array_keys($props)), "{$where}: required só com propriedades que existem");
            foreach ($props as $name => $prop) {
                $optional += in_array($name, $required, true) ? 0 : 1;
                $optional += $this->strictSchema((array) $prop, "{$where}.{$name}");
            }
        }
        if (isset($schema['items'])) {
            $optional += $this->strictSchema((array) $schema['items'], "{$where}[]");
        }

        return $optional;
    }

    public function test_the_whole_reference_goes_in_the_prompt_unless_turned_off(): void
    {
        $dir = storage_path('framework/testing/referencia-'.uniqid());
        File::ensureDirectoryExists($dir);
        File::put("{$dir}/contatos.md", "# Contatos\n\n- **Adicionar contato**: abre o formulário.\n- Erro **Já existe um contato com este e-mail**: use outro e-mail.");
        File::put("{$dir}/manifest.json", json_encode(['contatos' => ['summary' => 'Lista de contatos e busca.']]));
        $this->app->instance(ProductReference::class, new ProductReference($dir));
        try {
            $this->whatsappReady();
            $sa = User::factory()->superadmin()->create();
            $assistant = app(SupportAssistant::class);
            $this->assertTrue(SupportAssistant::settings()['reference_inline'], 'ligada por padrão');
            $real = (new ProductReference)->pages()->sum(fn ($p) => mb_strlen(File::get($p['path'])));
            $this->assertLessThanOrEqual(SupportAssistant::REFERENCE_INLINE_CHARS, $real, 'a referência gerada passou do limite: meça de novo com count_tokens e ajuste REFERENCE_INLINE_CHARS');

            $prompt = $assistant->systemPrompt();
            $this->assertStringContainsString("<!-- ref:contatos -->\n# Contatos", $prompt);
            $this->assertStringContainsString('Já existe um contato com este e-mail', $prompt);
            $this->assertStringContainsString('está inteira no fim destas instruções', $prompt);
            $this->assertStringNotContainsString('consulte com buscar e ler', $prompt, 'sem rodadas de busca na referência');

            // Desligado pelo painel: só o mapa, com buscar e ler (o campo fora do pedido mantém o ajuste).
            $this->actingAs($sa)->put(route('superadmin.whatsapp.assistant.update'), ['enabled' => true, 'instructions' => '', 'reference_inline' => false])->assertRedirect();
            $this->assertFalse(SupportAssistant::settings()['reference_inline']);
            $this->put(route('superadmin.whatsapp.assistant.update'), ['enabled' => true, 'instructions' => 'Promoção de dezembro'])->assertRedirect();
            $this->assertSame([true, 'Promoção de dezembro', false], array_values(SupportAssistant::settings()));
            $map = $assistant->systemPrompt();
            $this->assertStringContainsString('- ref:contatos: Contatos — Lista de contatos e busca.', $map);
            $this->assertStringNotContainsString('Já existe um contato com este e-mail', $map);
            $this->assertStringContainsString('consulte com buscar e ler', $map);

            // Na tela: o ajuste e o custo do cache no modelo configurado (o prompt base mais a referência, US$ 5 por milhão gravados).
            $cache = $assistant->promptCache();
            $this->assertSame(['tokens' => 12_526 + (int) round(mb_strlen(File::get("{$dir}/contatos.md")) / 2.31), 'write' => 'US$ 0,06', 'read' => 'menos de US$ 0,01', 'model' => 'Claude Opus 5.5'], $cache);
            $this->get(route('superadmin.support.index'))->assertInertia(fn ($p) => $p->where('chat.assistant.reference_inline', false)->where('chat.assistant.prompt_cache.write', 'US$ 0,06')
                ->where('chat.assistant.customer_data_from', '13/12/2026')->where('chat.assistant.usage.total', 0));
        } finally {
            File::deleteDirectory($dir);
        }
    }

    // ---------------------------------------------------------------- uso e custo

    public function test_each_answer_records_the_tokens_the_cost_and_the_outcome(): void
    {
        $this->whatsappReady();
        $sa = User::factory()->superadmin()->create();
        $fake = $this->assistant([
            // Primeira resposta depois de 5 min parado: grava o prompt no cache; a segunda rodada lê do cache.
            ['tools' => [['buscar', ['consulta' => 'senha']]], 'usage' => $this->usage(50, 71_000, 0, 120)],
            ['text' => 'É em *Esqueci minha senha*.', 'usage' => $this->usage(300, 0, 71_000, 200)],
            // Fallback do servidor: o Opus 5.5 recusou antes de qualquer saída (cyber, não cobrada) e o Opus 4.8 respondeu.
            ['text' => 'Pode sim.', 'usage' => $this->usage(510, 71_500, 71_000, 100, 'claude-opus-4-8', [
                'iterations' => [
                    ['type' => 'message', 'model' => 'claude-opus-5-5', 'input_tokens' => 10, 'output_tokens' => 0, 'cache_creation_input_tokens' => 0, 'cache_read_input_tokens' => 71_000],
                    ['type' => 'fallback_message', 'model' => 'claude-opus-4-8', 'input_tokens' => 500, 'output_tokens' => 100, 'cache_creation_input_tokens' => 71_500, 'cache_read_input_tokens' => 0, 'cache_creation' => ['ephemeral_5m_input_tokens' => 71_500, 'ephemeral_1h_input_tokens' => 0]],
                ],
                'refusals' => ['cyber'],
            ])],
        ]);

        $this->text('wamid.U1', 'Esqueci a senha');
        $c = SupportConversation::first();
        $row = AssistantUsage::sole();
        $ai = WhatsappMessage::where('action', 'chat_ai')->sole();
        $this->assertSame(['reply', 'whatsapp', 'claude-opus-5-5', 2, 350, 71_000, 71_000, 320, 'sent', $ai->id, $c->id], [$row->purpose, $row->channel, $row->model, $row->calls, $row->input_tokens, $row->cache_write_tokens, $row->cache_read_tokens, $row->output_tokens, $row->outcome, $row->whatsapp_message_id, $row->conversation_id]);
        // (50 × 4 + 71.000 × 5 + 120 × 20) + (300 × 4 + 71.000 × 0,2 + 200 × 20), em US$ por milhão
        $this->assertEqualsWithDelta(0.3576 + 0.0194, $row->cost_usd, 0.000001);

        $this->text('wamid.U2', 'Posso usar o mesmo e-mail?');
        $fallback = AssistantUsage::latest('id')->first();
        $this->assertSame(['claude-opus-4-8', 1, 510, 71_500, 71_000, 100], [$fallback->model, $fallback->calls, $fallback->input_tokens, $fallback->cache_write_tokens, $fallback->cache_read_tokens, $fallback->output_tokens], 'o modelo que respondeu e os tokens das duas tentativas');
        // Só a tentativa que serviu, no preço do Opus 4.8: 500 × 5 + 71.500 × 6,25 + 100 × 25
        $this->assertEqualsWithDelta(0.451875, $fallback->cost_usd, 0.000001);

        // Números do Chat: custo estimado, respostas enviadas e médias, em dólar no formato brasileiro.
        $this->actingAs($sa)->get(route('superadmin.support.index'))->assertInertia(fn ($p) => $p->where('chat.assistant.usage.total', 2)->where('chat.assistant.usage.responses', 2)
            ->where('chat.assistant.usage.cost_label', 'US$ 0,83')->where('chat.assistant.usage.per_response', 'US$ 0,41')->where('chat.assistant.usage.per_closed', null));
        $this->assertCount(3, $fake->sent, 'três chamadas ao modelo em duas respostas');
    }

    public function test_discarded_empty_and_failed_answers_are_recorded_too(): void
    {
        $this->whatsappReady();
        $sa = User::factory()->superadmin()->create();
        User::factory()->superadmin()->create(['email' => 'suporte@odsign.com.br']);

        // A equipe assume enquanto a IA escreve: a resposta é descartada, mas o uso fica.
        $this->assistant([['text' => 'Resposta da IA', 'usage' => $this->usage(100, 0, 71_000, 50)]], fn () => SupportConversation::query()->update(['mode' => 'human', 'assigned_to' => $sa->id]));
        $this->text('wamid.D1', 'Bom dia');
        $row = AssistantUsage::sole();
        $this->assertSame(['discarded', null, 1], [$row->outcome, $row->whatsapp_message_id, $row->calls]);
        $this->assertEqualsWithDelta((100 * 4 + 71_000 * 0.2 + 50 * 20) / 1e6, $row->cost_usd, 0.000001);
        $this->assertSame([], $this->sentTexts());
        AssistantUsage::query()->delete();
        SupportConversation::query()->update(['mode' => 'ai', 'assigned_to' => null]);

        // Sem texto (o modelo não escreveu): sai a confirmação automática e a linha fica "empty".
        $this->assistant([['text' => '', 'usage' => $this->usage(10, 0, 0, 5)]]);
        $this->text('wamid.D2', 'Oi?');
        $this->assertSame(['empty', 1], [AssistantUsage::sole()->outcome, AssistantUsage::sole()->calls]);
        AssistantUsage::query()->delete();

        // Erro depois de chamar o modelo: a rodada que respondeu conta, a que falhou também (sem tokens).
        $texts = count($this->sentTexts());
        $alerts = $this->alerts();
        $this->assistant([['tools' => [['ver_planos', []]], 'usage' => $this->usage(20, 0, 0, 10)], new RuntimeException('API indisponível')]);
        $this->text('wamid.D3', 'Quanto custa?');
        $failed = AssistantUsage::sole();
        $this->assertSame(['failed', 2, 20, 10, null], [$failed->outcome, $failed->calls, $failed->input_tokens, $failed->output_tokens, $failed->whatsapp_message_id]);
        $this->assertCount($texts + 1, $this->sentTexts(), 'a falha da IA segue com uma confirmação automática nova');
        $this->assertStringContainsString('Recebemos a sua mensagem', collect($this->sentTexts())->last());
        $this->assertSame($alerts + 1, $this->alerts(), 'e com o aviso à equipe');
        $this->assertTrue(WhatsappReply::where('wamid', 'wamid.D3')->sole()->answered);

        // Modelo sem uso informado (como o simulado do WhatsAppChatTest): a resposta sai e a linha conta a chamada.
        AssistantUsage::query()->delete();
        $this->assistant(['Oi de novo!']);
        $this->text('wamid.D4', 'Voltei');
        $this->assertSame(['sent', 1, 0, 0.0], [AssistantUsage::sole()->outcome, AssistantUsage::sole()->calls, AssistantUsage::sole()->input_tokens, AssistantUsage::sole()->cost_usd]);
    }

    public function test_the_reminder_is_measured_as_a_nudge(): void
    {
        $this->whatsappReady();
        $this->assistant([
            ['text' => 'Para enviar, abra *Enviar para assinatura*.', 'usage' => $this->usage(100, 0, 71_000, 40)],
            ['text' => 'Conseguiu enviar? Se estiver tudo certo, posso encerrar?', 'usage' => $this->usage(120, 0, 71_000, 30)],
        ]);
        $this->text('wamid.N1', 'Como envio um documento?');

        $this->travel(31)->minutes();
        $this->assertSame(['nudged' => 1, 'closed' => 0], app(SupportAssistant::class)->followUps());

        $nudge = AssistantUsage::where('purpose', 'nudge')->sole();
        $sent = WhatsappMessage::where('action', 'chat_ai')->latest('id')->first();
        $this->assertSame(['sent', $sent->id, 1], [$nudge->outcome, $nudge->whatsapp_message_id, $nudge->calls]);
        $this->assertSame('Conseguiu enviar? Se estiver tudo certo, posso encerrar?', $sent->body);
        $this->assertEqualsWithDelta((120 * 4 + 71_000 * 0.2 + 30 * 20) / 1e6, $nudge->cost_usd, 0.000001);
    }

    public function test_cost_uses_each_model_price_the_cache_ttls_and_free_refusals(): void
    {
        $cost = fn (array $usage, string $default = 'claude-opus-5-5') => round(AssistantUsageMeter::cost($usage, $default), 6);
        $million = ['input_tokens' => 1_000_000];

        // Opus 5.5 (US$ por milhão): entrada 4, escrita no cache de 5 min 5 e de 1 h 8, leitura 0,2, saída 20.
        $this->assertSame(0.3606, $cost(['model' => 'claude-opus-5-5', 'input_tokens' => 50, 'cache_creation_input_tokens' => 71_000, 'cache_creation' => ['ephemeral_5m_input_tokens' => 70_000, 'ephemeral_1h_input_tokens' => 1_000], 'cache_read_input_tokens' => 0, 'output_tokens' => 120]));
        $this->assertSame(4.0, $cost(['model' => 'claude-opus-5-5-20261201'] + $million), 'versão com data');
        $this->assertSame(5.0, $cost(['model' => 'claude-opus-5-20260101'] + $million), 'o Opus 5 com data não é o 5.5');
        $this->assertSame(2.0, $cost(['model' => 'claude-modelo-novo'] + $million, 'claude-sonnet-5-5'), 'fora da tabela: o preço do modelo configurado');
        $this->assertSame(4.0, $cost($million), 'sem modelo informado: o configurado');

        // Haiku 5.5: acima de 100 mil tokens de prompt, a requisição inteira paga a tabela maior.
        $this->assertSame(0.0015, $cost(['model' => 'claude-haiku-5-5', 'input_tokens' => 1_000, 'cache_read_input_tokens' => 90_000, 'output_tokens' => 1_000]));
        $this->assertSame(0.008, $cost(['model' => 'claude-haiku-5-5', 'input_tokens' => 1_000, 'cache_read_input_tokens' => 100_000, 'output_tokens' => 1_000]));

        // Fallback do servidor: cada tentativa no preço do próprio modelo; a recusa antes de qualquer saída só é cobrada
        // em bio, frontier_llm e reasoning_extraction; a que já tinha saída paga o que gerou; a compactação fica fora.
        $fallback = fn (string $category, int $output = 0) => ['model' => 'claude-opus-4-8', 'refusals' => [$category], 'iterations' => [
            ['type' => 'message', 'model' => 'claude-opus-5-5', 'input_tokens' => 1_000, 'output_tokens' => $output, 'cache_creation_input_tokens' => 0, 'cache_read_input_tokens' => 0],
            ['type' => 'compaction', 'input_tokens' => 9_000_000, 'output_tokens' => 9_000_000, 'cache_creation_input_tokens' => 0, 'cache_read_input_tokens' => 0],
            ['type' => 'fallback_message', 'model' => 'claude-opus-4-8', 'input_tokens' => 1_000, 'output_tokens' => 100, 'cache_creation_input_tokens' => 0, 'cache_read_input_tokens' => 0],
        ]];
        $this->assertSame(0.0075, $cost($fallback('cyber')));
        $this->assertSame(0.0075, $cost($fallback('general_harms')));
        $this->assertSame(0.0115, $cost($fallback('bio')));
        $this->assertSame(0.0125, $cost($fallback('cyber', 50)), 'recusa no meio: cobra a entrada e a saída já geradas');
        $this->assertSame(0.0, $cost(['model' => 'claude-opus-5-5', 'input_tokens' => 1_000, 'output_tokens' => 0, 'stop_reason' => 'refusal', 'stop_category' => null]));
        $this->assertSame(0.004, $cost(['model' => 'claude-opus-5-5', 'input_tokens' => 1_000, 'output_tokens' => 0, 'stop_reason' => 'refusal', 'stop_category' => 'reasoning_extraction']));

        $this->assertSame(['US$ 1,23', 'US$ 1.234,50', 'menos de US$ 0,01', 'US$ 0,00'], array_map(fn ($v) => AssistantUsageMeter::usd($v), [1.234, 1234.5, 0.004, 0.0]));

        // Resumo dos últimos 30 dias: todas as linhas no custo, as enviadas nas médias; outro canal e as antigas fora.
        $row = fn (float $usd, string $outcome, array $extra = []) => AssistantUsage::create(['purpose' => 'reply', 'model' => 'claude-opus-5-5', 'calls' => 1, 'cost_usd' => $usd, 'outcome' => $outcome] + $extra);
        $row(0.30, 'sent');
        $row(0.12, 'sent');
        $row(0.06, 'discarded');
        $row(5.00, 'sent', ['channel' => 'site']);
        $row(1.00, 'sent')->forceFill(['created_at' => now()->subDays(31)])->save();
        $this->assertSame(['total' => 3, 'responses' => 2, 'cost' => 0.48, 'cost_label' => 'US$ 0,48', 'per_response' => 'US$ 0,24', 'per_closed' => 'US$ 0,16'], AssistantUsageMeter::summary(30, 3));
    }

    public function test_the_real_request_sends_strict_tools_and_reads_the_usage_the_api_returns(): void
    {
        $this->whatsappReady();
        // Fallback do servidor: o Opus 5.5 recusou antes de qualquer saída (cyber) e o Opus 4.8 respondeu.
        [$transport, $ai] = $this->api([[
            'id' => 'msg_1', 'type' => 'message', 'role' => 'assistant', 'model' => 'claude-opus-4-8',
            'content' => [
                ['type' => 'fallback', 'from' => ['model' => 'claude-opus-5-5'], 'to' => ['model' => 'claude-opus-4-8'], 'trigger' => ['type' => 'refusal', 'category' => 'cyber']],
                ['type' => 'text', 'text' => 'Oi! Aqui é o assistente virtual do *ODSign*.'],
            ],
            'stop_reason' => 'end_turn', 'stop_sequence' => null, 'stop_details' => null,
            'usage' => [
                'input_tokens' => 400, 'output_tokens' => 80, 'cache_creation_input_tokens' => 71_000, 'cache_read_input_tokens' => 0,
                'cache_creation' => ['ephemeral_5m_input_tokens' => 71_000, 'ephemeral_1h_input_tokens' => 0], 'service_tier' => 'standard',
                'iterations' => [
                    ['type' => 'message', 'model' => 'claude-opus-5-5', 'input_tokens' => 400, 'output_tokens' => 0, 'cache_creation_input_tokens' => 0, 'cache_read_input_tokens' => 71_000, 'cache_creation' => ['ephemeral_5m_input_tokens' => 0, 'ephemeral_1h_input_tokens' => 0]],
                    ['type' => 'fallback_message', 'model' => 'claude-opus-4-8', 'input_tokens' => 400, 'output_tokens' => 80, 'cache_creation_input_tokens' => 71_000, 'cache_read_input_tokens' => 0, 'cache_creation' => ['ephemeral_5m_input_tokens' => 71_000, 'ephemeral_1h_input_tokens' => 0]],
                ],
            ],
        ]]);

        $this->text('wamid.R1', 'Oi');

        $this->assertCount(1, $transport->requests);
        $this->assertSame([['timeout' => 30, 'enforce' => true, 'maxRetries' => 1]], $ai->clients, 'limite imposto no transporte e uma nova tentativa');
        $body = json_decode($transport->requests[0]['body'], true);
        $this->assertSame(['claude-opus-5-5', 'default', ['effort' => 'medium'], 'ephemeral'], [$body['model'], $body['fallbacks'], $body['output_config'], $body['system'][0]['cache_control']['type']]);
        $this->assertStringContainsString('server-side-fallback-2026-07-01', $transport->requests[0]['headers']);
        $this->assertSame(array_column(SupportTools::definitions(), 'name'), array_column($body['tools'], 'name'));
        $this->assertSame(array_column(SupportTools::definitions(true), 'description'), array_column($body['tools'], 'description'), 'referência inteira no prompt: buscar e ler descritas para isso');
        foreach ($body['tools'] as $tool) {
            $this->assertTrue($tool['strict'], $tool['name']);
            $this->assertFalse($tool['input_schema']['additionalProperties'], $tool['name']);
        }
        $raw = json_decode($transport->requests[0]['body']);
        $this->assertInstanceOf(\stdClass::class, $raw->tools[2]->input_schema->properties, 'ver_planos, sem parâmetros: properties {} no JSON');

        $this->assertSame(['Oi! Aqui é o assistente virtual do *ODSign*.'], $this->sentTexts());
        $row = AssistantUsage::sole();
        $this->assertSame(['claude-opus-4-8', 1, 800, 71_000, 71_000, 80, 'sent'], [$row->model, $row->calls, $row->input_tokens, $row->cache_write_tokens, $row->cache_read_tokens, $row->output_tokens, $row->outcome]);
        // A tentativa recusada (cyber, sem saída) não é cobrada; a que serviu paga o preço do Opus 4.8.
        $this->assertEqualsWithDelta((400 * 5 + 71_000 * 6.25 + 80 * 25) / 1e6, $row->cost_usd, 0.000001);
    }

    // ---------------------------------------------------------------- Dados do Cliente e BSUID

    public function test_customer_data_is_hidden_from_the_api_until_the_subprocessor_notice_ends(): void
    {
        $this->whatsappReady();
        $maria = $this->customer();
        $envelope = new Envelope(['subject' => 'Contrato de locação', 'status' => 'sent', 'sent_at' => now(), 'sender_id' => $maria->id]);
        $envelope->account_id = $maria->account_id;
        $envelope->save();
        $joao = $envelope->recipients()->create(['name' => 'João Pereira', 'phone' => '5511912345678', 'type' => 'signer', 'status' => 'sent', 'routing_order' => 1, 'channel' => 'whatsapp']);
        $envelope->recipients()->create(['name' => 'Ana Lima', 'email' => 'ana@exemplo.com', 'type' => 'signer', 'status' => 'signed', 'routing_order' => 2, 'channel' => 'email']);
        WhatsappMessage::create(['action' => 'signing_invite', 'to' => '5511912345678', 'account_id' => $maria->account_id, 'user_id' => $maria->id, 'recipient_id' => $joao->id, 'envelope_id' => $envelope->id, 'status' => 'delivered', 'body' => 'Olá, João Pereira! Maria Souza enviou Contrato de locação para você assinar.']);
        $fake = $this->assistant(['Oi! Aqui é o assistente virtual do ODSign. O nome do documento aparece no próprio convite.', 'Oi de novo!']);

        $this->text('wamid.C1', 'Qual é o documento que recebi?', '551112345678', 'Jo');
        $c = SupportConversation::where('wa_id', WhatsAppChat::key('5511912345678'))->sole();
        $c->update(['verified_user_id' => $maria->id, 'verified_at' => now()]); // só para ler ver_envelopes nesta conversa

        $sent = json_encode($fake->sent, JSON_UNESCAPED_UNICODE);
        $this->assertStringContainsString('[Mensagem automática: Convite com link pessoal]', $sent, 'o convite entra só com o rótulo');
        $this->assertStringContainsString('Proteção dos dados dos clientes (até 13/12/2026)', end($fake->sent[0])['content']);
        $invites = json_decode($this->tools($c)->run('ver_convites', [])[0], true);
        $envelopes = json_decode($this->tools($c)->run('ver_envelopes', [])[0], true);
        // A empresa também: quem se cadastra sem empresa ganha uma conta com o próprio nome. Situação e datas continuam.
        $this->assertSame([SupportTools::HIDDEN_IN_INVITE, SupportTools::HIDDEN_IN_INVITE, SupportTools::HIDDEN_IN_INVITE, 'Enviado'], [$invites['documentos'][0]['documento'], $invites['documentos'][0]['enviado_por'], $invites['documentos'][0]['empresa'], $invites['documentos'][0]['situacao_desta_pessoa']]);
        $this->assertSame(SupportTools::HIDDEN_IN_APP, $envelopes['envelopes'][0]['assunto']);
        $this->assertSame(['Destinatário 1: Enviado', 'Destinatário 2: Assinado'], $envelopes['envelopes'][0]['destinatarios']);
        $this->assertStringContainsString('ocultos', $envelopes['observacao']);
        $this->assertStringContainsString('e de empresas ficam ocultos', $invites['observacao']);
        foreach (['Contrato de locação', 'João Pereira', 'Ana Lima', 'Maria Souza', 'Imobiliária Exemplo'] as $secret) {
            $this->assertStringNotContainsString($secret, $sent.json_encode([$invites, $envelopes], JSON_UNESCAPED_UNICODE), $secret);
        }
        $this->assertSame('Maria Souza', json_decode($this->tools($c)->run('ver_conta', [])[0], true)['usuario']['nome'], 'os dados da própria conta continuam');

        // Ainda 12/12 em Brasília (já 13/12 em UTC): continua oculto.
        $this->travelTo(Carbon::parse('2026-12-12 23:59', 'America/Sao_Paulo'));
        $this->assertTrue(SupportTools::customerDataHidden());

        // A partir de 13/12/2026 tudo volta nas ferramentas, sem mudar o código. O convite segue só com o rótulo no
        // histórico (minimização: os detalhes vêm de ver_convites quando a pessoa pergunta).
        $this->travelTo(Carbon::parse('2026-12-13 00:01', 'America/Sao_Paulo'));
        $this->text('wamid.C2', 'Oi', '551112345678', 'Jo');
        $c->update(['verified_at' => now()]);
        $later = json_encode($fake->sent[1], JSON_UNESCAPED_UNICODE);
        $this->assertStringContainsString('[Mensagem automática: Convite com link pessoal]', $later);
        $this->assertStringNotContainsString('Contrato de locação', $later);
        $this->assertStringNotContainsString('Proteção dos dados dos clientes', end($fake->sent[1])['content']);
        $invites = json_decode($this->tools($c)->run('ver_convites', [])[0], true);
        $envelopes = json_decode($this->tools($c)->run('ver_envelopes', [])[0], true);
        $this->assertSame(['Contrato de locação', 'Maria Souza', 'Imobiliária Exemplo'], [$invites['documentos'][0]['documento'], $invites['documentos'][0]['enviado_por'], $invites['documentos'][0]['empresa']]);
        $this->assertSame(['Contrato de locação', ['João Pereira: Enviado', 'Ana Lima: Assinado']], [$envelopes['envelopes'][0]['assunto'], $envelopes['envelopes'][0]['destinatarios']]);
        $this->assertArrayNotHasKey('observacao', $envelopes);
    }

    public function test_the_answer_goes_to_the_bsuid_when_the_conversation_has_no_number(): void
    {
        $this->whatsappReady();
        $whatsapp = new class extends WhatsAppService
        {
            public array $texts = [];

            public function sendText(string $to, string $body, ?string $phoneNumberId = null, array $context = [], string $action = 'relationship_reply'): ?WhatsappMessage
            {
                $this->texts[] = ['to' => $to, 'body' => $body, 'action' => $action];

                return null; // a Meta não aceitou: a resposta conta como falha na medição
            }
        };
        $fake = $this->assistant(['Oi! Aqui é o assistente virtual do ODSign.'], null, $whatsapp);
        $c = SupportConversation::create(['bsuid' => 'BR.1A2B3C4D5E6F7G8H', 'mode' => 'ai', 'name' => 'Cliente', 'last_inbound_at' => now(), 'last_message_at' => now(), 'last_direction' => 'in', 'opened_at' => now()]);
        $reply = WhatsappReply::create(['wamid' => 'wamid.B1', 'bsuid' => 'BR.1A2B3C4D5E6F7G8H', 'conversation_id' => $c->id, 'phone_number_id' => '222', 'type' => 'text', 'text' => 'Oi', 'intent' => 'text']);

        $this->assertSame('BR.1A2B3C4D5E6F7G8H', $c->address());
        $this->assertSame(SupportAssistant::FAILED, $fake->answer($reply), 'a Meta não aceitou: a IA não conseguiu responder');

        $this->assertSame([['to' => 'BR.1A2B3C4D5E6F7G8H', 'body' => 'Oi! Aqui é o assistente virtual do ODSign.', 'action' => 'chat_ai']], $whatsapp->texts);
        $this->assertStringContainsString('celular: Sem número (nome de usuário do WhatsApp).', end($fake->sent[0])['content']);
        $this->assertSame(['failed', null], [AssistantUsage::sole()->outcome, AssistantUsage::sole()->whatsapp_message_id]);
        $this->assertNull($c->fresh()->answered_reply_id, 'nada coberto: a mensagem segue sem resposta');
    }

    // ---------------------------------------------------------------- tempo limite imposto

    public function test_the_enforced_mode_puts_the_limit_in_the_transport_and_skips_the_retry_wait(): void
    {
        $options = fn (Client $c) => (new ReflectionProperty(BaseClient::class, 'options'))->getValue($c);
        $ai = new AnthropicService('sk-ant-x');

        $enforced = $options($ai->client(timeout: 12, enforce: true, maxRetries: 1));
        $this->assertInstanceOf(GuzzleClient::class, $enforced->transporter);
        $this->assertSame([12, 10], [$enforced->transporter->getConfig('timeout'), $enforced->transporter->getConfig('connect_timeout')], 'o total e o da conexão');
        $this->assertSame([12.0, 1], [$enforced->timeout, $enforced->maxRetries]);
        $this->assertSame(5, $options($ai->client(timeout: 5, enforce: true))->transporter->getConfig('connect_timeout'), 'a conexão nunca passa do limite');

        // A resposta de erro sai sem a espera que a API pediu: a nova tentativa usa o recuo curto do SDK.
        [$middleware] = $enforced->middleware;
        $request = new PsrRequest('POST', 'https://api.anthropic.com/v1/messages');
        $limited = $middleware($request, fn () => new PsrResponse(429, ['retry-after' => '30', 'retry-after-ms' => '30000', 'request-id' => 'req_1']));
        $this->assertSame([429, false, false, 'req_1'], [$limited->getStatusCode(), $limited->hasHeader('retry-after'), $limited->hasHeader('retry-after-ms'), $limited->getHeaderLine('request-id')]);
        $this->assertTrue($middleware($request, fn () => new PsrResponse(200, ['retry-after' => '1']))->hasHeader('retry-after'), 'só nas respostas de erro');

        // Sem o modo imposto, como sempre: o transporte que o SDK acha (sem limite próprio) e 2 novas tentativas.
        $default = $options($ai->client());
        $this->assertNull($default->transporter instanceof GuzzleClient ? $default->transporter->getConfig('timeout') : null);
        $this->assertSame([180.0, 2], [$default->timeout, $default->maxRetries]);
        $this->assertFalse(isset($default->middleware));

        // De verdade: um servidor que aceita a conexão e nunca responde é cortado no limite (sem ele, a espera não acaba).
        $server = stream_socket_server('tcp://127.0.0.1:0', $errno, $error);
        $this->assertNotFalse($server, (string) $error);
        $_ENV['ANTHROPIC_BASE_URL'] = 'http://'.stream_socket_get_name($server, false);
        $started = microtime(true);
        try {
            $ai->client(timeout: 1, enforce: true, maxRetries: 0)->models->retrieve('claude-opus-5-5');
            $this->fail('O servidor nunca responde: a chamada precisa parar no limite.');
        } catch (APIConnectionException $e) {
            $elapsed = microtime(true) - $started;
            $this->assertStringContainsString('timed out', (string) $e->getPrevious()?->getMessage(), 'cortada pelo limite, não por outra falha');
            $this->assertGreaterThanOrEqual(0.9, $elapsed);
            $this->assertLessThan(5, $elapsed);
        } finally {
            unset($_ENV['ANTHROPIC_BASE_URL']);
            fclose($server);
        }
    }

    public function test_each_model_call_gets_the_enforced_limit_inside_the_deadline_and_one_retry(): void
    {
        $this->whatsappReady();
        $calls = 0;
        [, $ai] = $this->api([
            $this->apiMessage([['type' => 'tool_use', 'id' => 'toolu_1', 'name' => 'ver_planos', 'input' => (object) []]], 'tool_use'),
            $this->apiMessage([['type' => 'tool_use', 'id' => 'toolu_2', 'name' => 'buscar', 'input' => ['consulta' => 'plano anual']]], 'tool_use'),
            $this->apiMessage([['type' => 'text', 'text' => 'Os planos estão em https://odsign.com.br/precos.']]),
            $this->apiMessage([['type' => 'text', 'text' => 'Ficou alguma dúvida sobre os planos?']]),
        ], function () use (&$calls) {
            // As rodadas demoram: sobram 20 s do prazo de 60 s depois da primeira e 2 s depois da segunda.
            $this->travel([1 => 40, 2 => 18][++$calls] ?? 0)->seconds();
        });

        $this->text('wamid.A1', 'Quanto custa?');

        // Cada tentativa fica com o que falta para o prazo, entre 5 e 30 s, sempre imposto e com uma nova tentativa.
        $this->assertSame([
            ['timeout' => 30, 'enforce' => true, 'maxRetries' => 1],
            ['timeout' => 20, 'enforce' => true, 'maxRetries' => 1],
            ['timeout' => 5, 'enforce' => true, 'maxRetries' => 1],
        ], $ai->clients);
        $this->assertSame(['Os planos estão em https://odsign.com.br/precos.'], $this->sentTexts());

        // O lembrete, no agendador, também: com o prazo dele.
        $this->travel(31)->minutes();
        $this->assertSame(['nudged' => 1, 'closed' => 0], app(SupportAssistant::class)->followUps());
        $this->assertSame(['timeout' => 30, 'enforce' => true, 'maxRetries' => 1], end($ai->clients));
        $this->assertSame('Ficou alguma dúvida sobre os planos?', collect($this->sentTexts())->last());
    }

    // ---------------------------------------------------------------- desfecho, trava e fila

    public function test_when_meta_does_not_take_the_ai_answer_the_message_gets_the_confirmation_and_the_alert(): void
    {
        $this->whatsappReady();
        User::factory()->superadmin()->create(['email' => 'suporte@odsign.com.br']);
        // A Meta recusa a resposta da IA (sendText devolve null); a confirmação automática sai normalmente.
        $whatsapp = new class extends WhatsAppService
        {
            public function sendText(string $to, string $body, ?string $phoneNumberId = null, array $context = [], string $action = 'relationship_reply'): ?WhatsappMessage
            {
                return $action === 'chat_ai' ? null : parent::sendText($to, $body, $phoneNumberId, $context, $action);
            }
        };
        $this->app->instance(WhatsAppService::class, $whatsapp);
        $this->assistant([['text' => 'Oi! Aqui é o assistente virtual do ODSign.', 'usage' => $this->usage(10, 0, 0, 5)]], null, $whatsapp);

        $this->text('wamid.F1', 'Oi');

        $this->assertTrue(WhatsappReply::sole()->answered);
        $this->assertNull(SupportConversation::sole()->answered_reply_id, 'a resposta da IA não saiu: nada coberto');
        $this->assertSame(['failed', null], [AssistantUsage::sole()->outcome, AssistantUsage::sole()->whatsapp_message_id]);
        $this->assertCount(1, $this->sentTexts());
        $this->assertStringContainsString('Recebemos a sua mensagem', $this->sentTexts()[0]);
        $this->assertSame(1, $this->alerts());
        Mail::assertQueued(EnvelopeNotification::class, fn (EnvelopeNotification $m) => $m->hasTo('suporte@odsign.com.br') && str_contains((string) $m->lead, 'Mensagem recebida no WhatsApp'));
    }

    public function test_a_help_request_without_an_ai_answer_gets_the_plain_alert_or_nothing_with_the_team(): void
    {
        $this->whatsappReady();
        $sa = User::factory()->superadmin()->create(['email' => 'suporte@odsign.com.br']);
        $fake = $this->assistant(['Resposta da IA'], fn () => SupportConversation::query()->update(['mode' => 'human', 'assigned_to' => $sa->id]));
        app(WhatsAppChat::class)->conversation('5511987654321');
        foreach (range(1, SupportAssistant::MAX_PER_HOUR) as $i) {
            WhatsappMessage::create(['action' => 'chat_ai', 'to' => '5511987654321', 'status' => 'delivered', 'body' => "Resposta {$i}"]);
        }

        // Limite por hora (robô em loop): a IA não responde; o aviso à equipe é o comum, sem confirmação automática.
        $this->text('wamid.H1', 'Quero ajuda');
        $this->assertSame([], $fake->sent);
        $this->assertSame([], $this->sentTexts());
        $this->assertTrue(WhatsappReply::sole()->answered);
        $this->assertSame(1, $this->alerts());
        Mail::assertQueued(EnvelopeNotification::class, fn (EnvelopeNotification $m) => str_contains((string) $m->lead, 'Mensagem recebida no WhatsApp') && ! str_contains((string) $m->lead, 'A IA continua atendendo'));

        // A equipe assumiu enquanto a IA escrevia: quem assumiu tem a palavra e já está na conversa (nada sai).
        $this->travel(61)->minutes();
        $this->text('wamid.H2', 'Quero ajuda');
        $this->assertCount(1, $fake->sent);
        $this->assertSame([], $this->sentTexts());
        $this->assertTrue(WhatsappReply::where('wamid', 'wamid.H2')->sole()->answered);
        $this->assertSame(1, $this->alerts());
    }

    public function test_a_refusal_gets_the_confirmation_and_is_billed_only_in_the_billed_categories(): void
    {
        $this->whatsappReady();
        User::factory()->superadmin()->create(['email' => 'suporte@odsign.com.br']);
        $refusal = fn (string $category) => $this->apiMessage([], 'refusal', ['input_tokens' => 1_000, 'output_tokens' => 0], ['type' => 'refusal', 'category' => $category, 'explanation' => null]);
        [$transport] = $this->api([$refusal('bio'), $refusal('cyber')]);

        // bio: recusa antes de qualquer saída, mas cobrada (a entrada paga); sai a confirmação e a equipe é avisada.
        $this->text('wamid.X1', 'Uma pergunta fora do comum');
        $bio = AssistantUsage::sole();
        $this->assertSame(['empty', 1, 1_000, 0, null], [$bio->outcome, $bio->calls, $bio->input_tokens, $bio->output_tokens, $bio->whatsapp_message_id]);
        $this->assertEqualsWithDelta(1_000 * 4 / 1e6, $bio->cost_usd, 0.000001);
        $this->assertStringContainsString('Recebemos a sua mensagem', $this->sentTexts()[0]);
        $this->assertSame(1, $this->alerts());
        $this->assertNull(SupportConversation::sole()->answered_reply_id);

        // cyber: a mesma recusa não é cobrada.
        $this->text('wamid.X2', 'Outra pergunta');
        $cyber = AssistantUsage::latest('id')->first();
        $this->assertSame(['empty', 1_000, 0.0], [$cyber->outcome, $cyber->input_tokens, $cyber->cost_usd]);
        $this->assertCount(2, $this->sentTexts(), 'uma confirmação por recusa');
        $this->assertSame(2, $this->alerts());
        $this->assertCount(2, $transport->requests, 'sem nova rodada depois da recusa');
    }

    public function test_a_locked_conversation_sends_the_job_back_to_the_queue_without_marking_the_message(): void
    {
        $this->whatsappReady();
        $fake = $this->assistant(['Oi! Aqui é o assistente virtual do ODSign.']);
        Queue::fake();
        $this->text('wamid.L1', 'Oi');
        $reply = WhatsappReply::sole();
        // O lembrete (ou outra resposta) segura a trava da conversa; a espera de 2 s passa no relógio simulado.
        Sleep::fake(syncWithCarbon: true);
        $lock = Cache::lock('whatsapp-assistant:'.$reply->conversation_id, 120);
        $this->assertTrue($lock->get());

        $job = (new AnswerWhatsAppReply($reply->id))->withFakeQueueInteractions();
        $job->handle(app(WhatsAppInbound::class));

        $job->assertReleased(AnswerWhatsAppReply::BUSY_DELAY);
        $this->assertFalse($reply->fresh()->answered, 'a mensagem não fica marcada como respondida');
        $this->assertSame([], $fake->sent, 'a IA nem foi chamada');
        $this->assertSame([], $this->sentTexts());

        // Com a trava livre, a nova tentativa responde.
        $lock->release();
        $retry = (new AnswerWhatsAppReply($reply->id))->withFakeQueueInteractions();
        $retry->job->attempts = 2;
        $retry->handle(app(WhatsAppInbound::class));
        $retry->assertNotReleased();
        $this->assertTrue($reply->fresh()->answered);
        $this->assertSame(['Oi! Aqui é o assistente virtual do ODSign.'], $this->sentTexts());

        // As voltas pela trava (até 9) não gastam a nova tentativa dos erros de verdade (2 erros e desiste).
        $this->assertSame([AnswerWhatsAppReply::BUSY_RETRIES + 2, 2, true], [$job->tries, $job->maxExceptions, $job->failOnTimeout]);
    }

    public function test_when_the_queue_gives_up_the_message_gets_the_confirmation_and_the_alert_once(): void
    {
        $this->whatsappReady();
        User::factory()->superadmin()->create(['email' => 'suporte@odsign.com.br']);
        $fake = $this->assistant(['Resposta da IA']);
        Queue::fake();
        $this->text('wamid.G1', 'Oi');
        $reply = WhatsappReply::sole();
        Sleep::fake(syncWithCarbon: true);
        $lock = Cache::lock('whatsapp-assistant:'.$reply->conversation_id, 120);
        $this->assertTrue($lock->get());

        // Travada também na última volta: segue sem a IA, com a confirmação e o aviso.
        $job = (new AnswerWhatsAppReply($reply->id))->withFakeQueueInteractions();
        $job->job->attempts = AnswerWhatsAppReply::BUSY_RETRIES + 1;
        $job->handle(app(WhatsAppInbound::class));
        $job->assertNotReleased();
        $this->assertTrue($reply->fresh()->answered);
        $this->assertCount(1, $this->sentTexts());
        $this->assertStringContainsString('Recebemos a sua mensagem', $this->sentTexts()[0]);
        $this->assertSame(1, $this->alerts());

        // A fila desiste depois (failed): a mensagem já tem resposta, nada sai de novo.
        $job->failed(new RuntimeException('Tentativas esgotadas'));
        $this->assertCount(1, $this->sentTexts());
        $this->assertSame(1, $this->alerts());

        // Outra mensagem, e a fila desiste por erro: a confirmação e o aviso saem uma vez só.
        $lock->release();
        $this->text('wamid.G2', 'Alguém aí?');
        $second = WhatsappReply::where('wamid', 'wamid.G2')->sole();
        $failed = new AnswerWhatsAppReply($second->id);
        $failed->failed(new RuntimeException('Banco indisponível'));
        $failed->failed(new RuntimeException('De novo'));
        $this->assertTrue($second->fresh()->answered);
        $this->assertCount(2, $this->sentTexts());
        $this->assertStringContainsString('Recebemos a sua mensagem', $this->sentTexts()[1]);
        $this->assertSame(2, $this->alerts());

        // Coberta pela resposta da IA que saiu (só faltou a marca de respondida): nada sai.
        $this->text('wamid.G3', 'Obrigada');
        $third = WhatsappReply::where('wamid', 'wamid.G3')->sole();
        SupportConversation::whereKey($third->conversation_id)->update(['answered_reply_id' => $third->id]);
        (new AnswerWhatsAppReply($third->id))->failed(new RuntimeException('Tempo esgotado'));
        $this->assertTrue($third->fresh()->answered);
        $this->assertCount(2, $this->sentTexts());
        $this->assertSame(2, $this->alerts());
        $this->assertSame([], $fake->sent);
    }

    public function test_the_reminder_gives_up_when_the_person_writes_while_it_is_written(): void
    {
        $this->whatsappReady();
        $calls = 0;
        $new = null;
        $fake = $this->assistant([
            'Para enviar, abra *Enviar para assinatura* e escolha o PDF.',
            ['text' => 'Conseguiu enviar? Se estiver tudo certo, posso encerrar?', 'usage' => $this->usage(100, 0, 0, 20)],
            'Claro! O PDF pode ter até 25 MB.',
        ], function () use (&$calls, &$new) {
            // Enquanto o lembrete é escrito, a pessoa escreve (a resposta dela espera a trava, na fila).
            if (++$calls === 2) {
                $new = WhatsappReply::create(['wamid' => 'wamid.N2', 'from' => '551187654321', 'phone_number_id' => '222', 'type' => 'text', 'text' => 'Ainda não, tem limite de tamanho?', 'intent' => 'text']);
                app(WhatsAppChat::class)->received($new);
            }
        });
        $this->text('wamid.N1', 'Como envio um documento?');
        $c = SupportConversation::sole();

        $this->travel(31)->minutes();
        $this->assertSame(['nudged' => 0, 'closed' => 0], app(SupportAssistant::class)->followUps());

        $this->assertNull($c->fresh()->nudged_at, 'sem lembrete: ele pode vir depois, se a pessoa parar de novo');
        $this->assertSame(['Para enviar, abra *Enviar para assinatura* e escolha o PDF.'], $this->sentTexts());
        $this->assertSame('discarded', AssistantUsage::where('purpose', 'nudge')->sole()->outcome);
        $this->assertFalse(ActivityLog::where('action', 'whatsapp_nudge')->exists());

        // A mensagem nova recebe a resposta dela.
        (new AnswerWhatsAppReply($new->id))->handle(app(WhatsAppInbound::class));
        $this->assertSame('Claro! O PDF pode ter até 25 MB.', collect($this->sentTexts())->last());
        $this->assertSame($new->id, $c->fresh()->answered_reply_id);
        $this->assertCount(3, $fake->sent);
    }

    // ---------------------------------------------------------------- buscar e ler conforme a referência

    public function test_search_and_read_describe_what_they_are_for_in_each_reference_mode(): void
    {
        $inline = SupportTools::definitions(true);
        $map = SupportTools::definitions();
        $this->assertSame(array_column($map, 'name'), array_column($inline, 'name'), 'mesmos nomes, na mesma ordem (cache do prompt)');
        $this->assertEquals(array_column($map, 'schema'), array_column($inline, 'schema'));
        $this->assertSame(array_slice(array_column($map, 'description'), 2), array_slice(array_column($inline, 'description'), 2), 'só buscar e ler mudam');
        $this->assertSame(array_column($inline, 'description'), array_column(SupportTools::definitions(true), 'description'), 'estáveis em cada configuração');
        $this->assertStringContainsString('Use antes de explicar qualquer tela', $map[0]['description']);
        $this->assertStringNotContainsString('Use antes de explicar', $inline[0]['description'], 'com a referência no prompt, sem rodada de busca à toa');
        $this->assertStringContainsString('A referência inteira já está nas instruções', $inline[0]['description']);
        $this->assertStringContainsString('artigo da central de ajuda (com o link', $inline[0]['description']);
        $this->assertStringContainsString('já estão nas instruções', $inline[1]['description']);

        // O assistente usa o modo do prompt: inteira (padrão), só o mapa (ajuste desligado) ou sem a referência gerada.
        $descriptions = fn () => array_column(app(SupportAssistant::class)->toolParams(), 'description');
        $this->assertSame(array_column($inline, 'description'), $descriptions());
        SupportAssistant::save(['reference_inline' => false]);
        $this->assertSame(array_column($map, 'description'), $descriptions());
        SupportAssistant::save(['reference_inline' => true]);
        $empty = storage_path('framework/testing/referencia-vazia-'.uniqid());
        File::ensureDirectoryExists($empty);
        $this->app->instance(ProductReference::class, new ProductReference($empty));
        try {
            $this->assertSame(array_column($map, 'description'), $descriptions());
        } finally {
            File::deleteDirectory($empty);
        }
    }

    // ---------------------------------------------------------------- histórico

    public function test_the_history_hides_older_ai_answers_until_the_notice_ends_and_keeps_account_notices(): void
    {
        $this->whatsappReady();
        $maria = $this->customer();
        // Antes da máscara (12/11, Brasília): uma resposta da IA que pode ter assunto e nomes.
        $this->travelTo(Carbon::parse('2026-11-12 23:30', 'America/Sao_Paulo'));
        WhatsappMessage::create(['action' => 'chat_ai', 'to' => '5511987654321', 'status' => 'delivered', 'body' => 'O Contrato de locação de João Pereira está aguardando a assinatura.']);
        // Depois (13/11): uma resposta da IA e um aviso da conta (sem destinatário), que entram com o texto.
        $this->travelTo(Carbon::parse('2026-11-13 00:30', 'America/Sao_Paulo'));
        WhatsappMessage::create(['action' => 'chat_ai', 'to' => '5511987654321', 'status' => 'delivered', 'body' => 'Posso ajudar em mais alguma coisa?']);
        WhatsappMessage::create(['action' => 'plan_active', 'to' => '5511987654321', 'user_id' => $maria->id, 'account_id' => $maria->account_id, 'status' => 'delivered', 'body' => 'Seu plano Firma está ativo.']);
        $this->travelTo(Carbon::parse('2026-11-13 10:00', 'America/Sao_Paulo'));
        $fake = $this->assistant(['Oi de novo!', 'Oi!']);

        $this->text('wamid.M1', 'Oi');

        $history = json_encode($fake->sent[0], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $this->assertStringContainsString('[Resposta anterior da IA, oculta até 13/12/2026]', $history);
        $this->assertStringNotContainsString('João Pereira', $history);
        $this->assertStringContainsString('Posso ajudar em mais alguma coisa?', $history, 'as respostas depois da máscara entram');
        $this->assertStringContainsString('[Mensagem automática: Plano ativado] Seu plano Firma está ativo.', $history, 'avisos da conta (sem destinatário) com o texto');
        $this->assertStringContainsString('as suas respostas de antes de 13/11/2026 aparecem ocultas no histórico', end($fake->sent[0])['content']);
        $this->assertStringContainsString('aparecem só com o nome do aviso: se a pessoa perguntar por um documento que recebeu, use ver_convites', app(SupportAssistant::class)->systemPrompt());

        // A partir de 13/12/2026 a resposta antiga volta.
        $this->travelTo(Carbon::parse('2026-12-13 09:00', 'America/Sao_Paulo'));
        $this->text('wamid.M2', 'Oi');
        $this->assertStringContainsString('O Contrato de locação de João Pereira está aguardando a assinatura.', json_encode($fake->sent[1], JSON_UNESCAPED_UNICODE));
    }

    // ---------------------------------------------------------------- confirmação de falha, avisos, busca e lembrete

    public function test_a_failed_ai_answer_gets_the_confirmation_even_in_a_busy_conversation(): void
    {
        $this->whatsappReady();
        User::factory()->superadmin()->create(['email' => 'suporte@odsign.com.br']);
        $this->assistant([new RuntimeException('A API caiu.'), new RuntimeException('A API caiu de novo.')]);
        $c = app(WhatsAppChat::class)->conversation('5511987654321');
        // Três mensagens da última hora já respondidas pela IA: não contam no limite das respostas automáticas.
        foreach (range(1, 3) as $i) {
            WhatsappReply::create(['wamid' => "wamid.OLD{$i}", 'from' => '551187654321', 'conversation_id' => $c->id, 'type' => 'text', 'text' => "Pergunta {$i}", 'intent' => 'text', 'answered' => true]);
        }

        $this->text('wamid.B1', 'E agora, como faço?');
        $this->assertCount(1, $this->sentTexts());
        $this->assertStringContainsString('Recebemos a sua mensagem', $this->sentTexts()[0]);
        $this->assertSame(1, $this->alerts());

        // O limite continua para as respostas automáticas que saíram (robô em loop): três na última hora, a quarta não sai.
        foreach (range(1, 2) as $i) {
            WhatsappMessage::create(['action' => 'relationship_reply', 'to' => '551187654321', 'conversation_id' => $c->id, 'status' => 'accepted', 'body' => "Confirmação {$i}"]);
        }
        $this->text('wamid.B2', 'Alô?');
        $this->assertCount(1, $this->sentTexts(), 'três confirmações na última hora: a quarta não sai');
        $this->assertTrue(WhatsappReply::where('wamid', 'wamid.B2')->sole()->answered);
        $this->assertSame(2, $this->alerts(), 'a equipe recebe o aviso da falha mesmo assim');
    }

    public function test_two_help_requests_covered_by_one_ai_answer_send_one_alert(): void
    {
        $this->whatsappReady();
        User::factory()->superadmin()->create(['email' => 'suporte@odsign.com.br']);
        $fake = $this->assistant(['Oi! Aqui é o assistente virtual do ODSign. A equipe atende pelo formulário em https://odsign.com.br/contato.']);
        $inbound = app(WhatsAppInbound::class);
        $chat = app(WhatsAppChat::class);
        // O botão e a mesma frase digitada logo depois: a resposta da IA considera as duas.
        $button = WhatsappReply::create(['wamid' => 'wamid.P1', 'from' => '551187654321', 'phone_number_id' => '222', 'type' => 'button', 'text' => 'Falar com alguém', 'intent' => 'help']);
        $chat->received($button);
        $typed = WhatsappReply::create(['wamid' => 'wamid.P2', 'from' => '551187654321', 'phone_number_id' => '222', 'type' => 'text', 'text' => 'Falar com alguém', 'intent' => 'help']);
        $chat->received($typed);

        (new AnswerWhatsAppReply($button->id))->handle($inbound);
        (new AnswerWhatsAppReply($typed->id))->handle($inbound);

        $this->assertCount(1, $fake->sent);
        $this->assertCount(1, $this->sentTexts());
        $this->assertTrue($typed->fresh()->answered);
        $this->assertSame(1, $this->alerts(), 'um aviso por resposta da IA');
        Mail::assertQueued(EnvelopeNotification::class, fn (EnvelopeNotification $m) => str_contains((string) $m->lead, 'A IA continua atendendo'));
    }

    public function test_the_subject_search_waits_for_the_notice_while_subjects_are_hidden(): void
    {
        $this->whatsappReady();
        $maria = $this->customer();
        foreach (['Contrato de locação', 'Proposta comercial'] as $subject) {
            $e = new Envelope(['subject' => $subject, 'status' => 'sent', 'sent_at' => now(), 'sender_id' => $maria->id]);
            $e->account_id = $maria->account_id;
            $e->save();
        }
        $c = app(WhatsAppChat::class)->conversation('5511987654321');
        $c->update(['verified_user_id' => $maria->id, 'verified_at' => now()]);
        WhatsappReply::create(['wamid' => 'wamid.S1', 'from' => '551187654321', 'conversation_id' => $c->id, 'type' => 'text', 'text' => 'Cadê o contrato?', 'intent' => 'text']);

        // Até 13/12/2026 o assunto não vai à API, nem pela busca (o resultado revelaria o que ele tem): voltam os
        // últimos envelopes, com o aviso.
        $hidden = json_decode($this->tools($c)->run('ver_envelopes', ['busca' => 'locação'])[0], true);
        $this->assertCount(2, $hidden['envelopes']);
        $this->assertStringContainsString('A busca pelo assunto também só volta', $hidden['observacao']);

        $this->travelTo(Carbon::parse('2026-12-13 00:01', 'America/Sao_Paulo'));
        $c->update(['verified_at' => now()]);
        $found = json_decode($this->tools($c)->run('ver_envelopes', ['busca' => 'locação'])[0], true);
        $this->assertSame(['Contrato de locação'], array_column($found['envelopes'], 'assunto'));
    }

    public function test_the_reminder_uses_the_prompt_with_only_the_reference_map(): void
    {
        $this->whatsappReady();
        $fake = new class(new AnthropicService('sk-ant-x'), app(WhatsAppService::class), app(WhatsAppChat::class), app(DocsRepository::class)) extends SupportAssistant
        {
            /** @var list<string> */
            public array $systems = [];

            protected function callModel(string $system, array $messages): array
            {
                $this->systems[] = $system;
                $text = count($this->systems) === 1 ? 'Para enviar, abra *Enviar para assinatura* e escolha o PDF.' : 'Conseguiu enviar? Se estiver tudo certo, posso encerrar?';

                return ['content' => [['type' => 'text', 'text' => $text]], 'stop' => 'end_turn', 'tools' => [], 'text' => $text];
            }
        };
        $this->app->instance(SupportAssistant::class, $fake);
        SupportAssistant::save(['enabled' => true]);

        $this->text('wamid.R1', 'Como envio um documento?');
        $this->travel(31)->minutes();
        $this->assertSame(1, app(SupportAssistant::class)->followUps()['nudged']);

        // Com o cache frio (30 min depois), gravar a referência inteira para uma mensagem curta não compensa.
        $this->assertCount(2, $fake->systems);
        $this->assertStringContainsString("## Referência do produto (gerada do código)\n", $fake->systems[0], 'a resposta leva a referência inteira');
        $this->assertStringContainsString('## Referência do produto (gerada do código; leia com ler e o slug)', $fake->systems[1], 'o lembrete leva só o mapa');
        $this->assertLessThan(mb_strlen($fake->systems[0]) / 2, mb_strlen($fake->systems[1]));
        $this->assertStringContainsString("## Referência do produto (gerada do código)\n", app(SupportAssistant::class)->systemPrompt(), 'o modo do lembrete não fica para a próxima resposta');
    }
}
