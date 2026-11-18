<?php

namespace Tests\Feature;

use App\Http\Controllers\Site\SiteChatController;
use App\Mail\EnvelopeNotification;
use App\Models\Account;
use App\Models\ActivityLog;
use App\Models\AssistantUsage;
use App\Models\Plan;
use App\Models\SupportContact;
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
use App\Services\Support\SiteSupport;
use App\Services\Verification\EmailCodes;
use App\Services\WhatsApp\SupportAssistant;
use App\Services\WhatsApp\SupportTools;
use App\Services\WhatsApp\WhatsAppChat;
use App\Services\WhatsApp\WhatsAppService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * Chat do site e da central de ajuda (fase 2 de docs/estrategia-suporte-ia.md): desligado não abre, o começo da conversa
 * (a pergunta, o nome e o WhatsApp do roteiro do chat) barra robôs (campo escondido e tempo mínimo) e limita por IP e por
 * celular, a conversa só abre com o cookie dela (HttpOnly, só em /atendimento, no domínio principal: o site e a central
 * dividem a conversa; Sair apaga o cookie) e o token (guardado como hash), o celular de um cadastro liga a conversa a ele
 * só como pista, vai para a mesma IA com o prompt, as ferramentas e o contexto do site (o nome informado, sem
 * conferência, e a página, sem o WhatsApp), os dados da conta só depois do código no e-mail da conta, o teto de gasto
 * do dia para a IA e manda a confirmação, a resposta da equipe chega no chat (fora dele, pelo WhatsApp: SiteChatLeadsTest),
 * o contato é um por celular (o confirmado não tem o nome trocado) e o Chat do Superadmin lista e acha o canal. O modelo
 * é simulado.
 */
class SupportSiteChatTest extends TestCase
{
    protected string $site = 'http://odsign.com.br';

    protected string $docs = 'http://docs.odsign.com.br';

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        Mail::fake();
        $this->travelTo(Carbon::parse('2026-11-20 10:00', 'America/Sao_Paulo'));
        $this->withCredentials(); // os pedidos JSON levam os cookies, como o fetch da página
    }

    protected function enable(float $budget = 5.0): void
    {
        SiteSupport::save(['enabled' => true, 'daily_budget_usd' => $budget]);
    }

    /** @param  array<string, mixed>  $data */
    protected function form(array $data = []): array
    {
        return $data + [
            'nome' => 'Ana Lima', 'celular' => '(11) 98765-4321',
            'mensagem' => 'Quanto custa para mandar 50 contratos por mês?', 'pagina' => '/planos?utm_source=google',
            'referencia' => 'https://www.google.com/search?q=assinatura+eletronica', 'utm' => ['source' => 'google', 'medium' => 'cpc', 'campaign' => 'lançamento'],
            '_hp' => '', '_t' => time() - 20,
        ];
    }

    protected function start(array $data = [], string $base = ''): TestResponse
    {
        return $this->postJson(($base ?: $this->site).'/atendimento/iniciar', $this->form($data));
    }

    protected function show(string $token, array $query = [], string $base = ''): TestResponse
    {
        return $this->withUnencryptedCookie(SiteSupport::COOKIE, $token)->getJson(($base ?: $this->site).'/atendimento/conversa'.($query ? '?'.http_build_query($query) : ''));
    }

    protected function send(string $token, array $data, string $base = ''): TestResponse
    {
        return $this->withUnencryptedCookie(SiteSupport::COOKIE, $token)->postJson(($base ?: $this->site).'/atendimento/conversa', $data);
    }

    /** O token da conversa, que só vem no cookie da resposta (nunca no corpo). */
    protected function token(TestResponse $res): string
    {
        $this->assertNull($res->json('token'), 'o token nunca vai no corpo da resposta');

        return (string) $res->getCookie(SiteSupport::COOKIE, false)?->getValue();
    }

    /** Rota do app (Superadmin): depois de um pedido ao site, route() montaria o endereço no domínio do site. */
    protected function app(string $name, mixed $parameters = []): string
    {
        return rtrim((string) config('app.url'), '/').route($name, $parameters, false);
    }

    /** Cliente da plataforma; o celular do cadastro é o mesmo do chat, salvo $phone. */
    protected function customer(?string $phone = '5511987654321', string $name = 'Ana Lima'): User
    {
        $plan = Plan::factory()->create(['name' => 'Firma', 'price' => 29.9, 'max_envelopes_month' => 40]);
        $account = Account::factory()->create(['plan_id' => $plan->id, 'name' => 'Lima Imóveis']);

        return User::factory()->create(['account_id' => $account->id, 'name' => $name, 'email' => 'ana@cliente.test', 'role' => 'admin', 'phone' => $phone, 'phone_verified_at' => $phone ? now() : null]);
    }

    /** Assistente com o modelo roteirizado (como em SupportAppChatTest). */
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

                return ['content' => $tools ? array_map(fn ($t) => ['type' => 'tool_use'] + $t, $tools) : [['type' => 'text', 'text' => $text]], 'stop' => $tools ? 'tool_use' : 'end_turn', 'tools' => $tools, 'text' => $text, 'usage' => ['input_tokens' => 1000, 'output_tokens' => 100]];
            }
        };
        $this->app->instance(SupportAssistant::class, $fake);

        return $fake;
    }

    protected function context(SupportAssistant $fake, int $i = 0): string
    {
        return (string) collect($fake->sent[$i])->where('role', 'system')->last()['content'];
    }

    protected function tools(SupportConversation $c): SupportTools
    {
        return new SupportTools($c, SupportMessage::where('conversation_id', $c->id)->latest('id')->first(), app(WhatsAppChat::class), app(DocsRepository::class), app(PlanCatalog::class), app(EmailCodes::class), app(ProductReference::class));
    }

    public function test_disabled_chat_is_closed_and_the_form_blocks_robots(): void
    {
        $this->start()->assertForbidden();
        $this->show(str_repeat('a', SiteSupport::TOKEN_LENGTH))->assertForbidden();
        $this->assertStringNotContainsString('data-site-chat', $this->get($this->site.'/')->getContent(), 'desligado, o botão não aparece');

        $this->enable();
        // Robôs: campo escondido preenchido, sem a hora do formulário ou rápido demais (resposta genérica).
        $this->start(['_hp' => 'spam'])->assertStatus(422)->assertJsonPath('message', 'Não foi possível enviar. Atualize a página e tente de novo.');
        $this->start(['_t' => null])->assertStatus(422)->assertJsonMissingPath('errors._t');
        $this->start(['_t' => time()])->assertStatus(422);
        $this->start(['_t' => (time() - 1) * 1000])->assertStatus(422, 'em milissegundos também');
        // Campos: nome, WhatsApp e a pergunta obrigatórios; celular válido; o e-mail não é mais pedido.
        $this->start(['nome' => '', 'celular' => '', 'mensagem' => ''])->assertStatus(422)->assertJsonValidationErrors(['nome', 'celular', 'mensagem'])
            ->assertJsonPath('errors.celular.0', 'Informe o seu WhatsApp com DDD.');
        $this->start(['nome' => '   '])->assertStatus(422)->assertJsonValidationErrors(['nome']);
        $this->start(['celular' => '123'])->assertStatus(422)->assertJsonValidationErrors(['celular']);
        $this->assertSame(0, SupportConversation::count());
        $this->assertSame(0, SupportContact::count());
    }

    public function test_start_creates_the_contact_and_a_conversation_opened_only_by_its_token(): void
    {
        $this->enable();
        $res = $this->start()->assertCreated();
        $this->assertSame('no-store, private', $res->headers->get('Cache-Control'));
        $token = $this->token($res);
        $this->assertSame(SiteSupport::TOKEN_LENGTH, strlen($token));
        // Cookie HttpOnly, só em /atendimento, no domínio principal (o site e a central dividem a conversa), por 30 dias.
        $cookie = $res->getCookie(SiteSupport::COOKIE, false);
        $this->assertSame(['/atendimento', 'odsign.com.br', true, 'lax'], [$cookie->getPath(), $cookie->getDomain(), $cookie->isHttpOnly(), $cookie->getSameSite()]);
        $this->assertEqualsWithDelta(now()->addDays(SiteSupport::COOKIE_DAYS)->getTimestamp(), $cookie->getExpiresTime(), 5);
        $this->assertSame(['me', 'auto'], array_column($res->json('thread.messages'), 'from'), 'sem a API key, a confirmação automática');
        // Celular brasileiro sem cadastro: o chat pergunta das ofertas, com o texto que vai para a prova do aceite.
        $this->assertTrue($res->json('thread.offer'));
        $this->assertStringStartsWith('Quer receber dicas, novidades e ofertas do '.config('app.name').' pelo WhatsApp?', $res->json('thread.offer_text'));

        $c = SupportConversation::sole();
        $contact = SupportContact::sole();
        // Só o hash do token fica no banco; sem cadastro com o celular, a conversa fica sem usuário.
        $this->assertSame(['site', hash('sha256', $token), $contact->id, 'Ana Lima', 'ai', null], [$c->channel, $c->token_hash, $c->contact_id, $c->name, $c->mode, $c->user_id]);
        $this->assertSame([null, 'Ana Lima', '5511987654321', null, null, null, null], [$contact->email, $contact->name, $contact->phone, $contact->company, $contact->user_id, $contact->verified_at, $contact->marketing_whatsapp_at]);
        // Origem sem a consulta da página nem a da referência; UTM só com texto simples.
        $this->assertSame([
            'page' => 'odsign.com.br/planos',
            'referrer' => 'www.google.com/search',
            'utm' => ['source' => 'google', 'medium' => 'cpc', 'campaign' => 'lançamento'],
        ], $c->origin);
        $in = SupportMessage::where('direction', 'in')->sole();
        $this->assertSame(['in', 'Quanto custa para mandar 50 contratos por mês?', 'odsign.com.br/planos', null], [$in->direction, $in->body, $in->page, $in->user_id]);

        // Sem a API key: a confirmação automática do site e o aviso à equipe.
        $this->assertSame('auto', SupportMessage::where('direction', 'out')->sole()->source);
        $this->assertStringContainsString('responde por aqui e pelo WhatsApp que você informou', SupportMessage::where('direction', 'out')->sole()->body);

        // O cookie abre só a própria conversa; sem cookie, 404; com um que não abre nada, 404 e o cookie é apagado.
        $this->getJson($this->site.'/atendimento/conversa')->assertNotFound()->assertCookieMissing(SiteSupport::COOKIE);
        $stale = $this->show(str_repeat('x', SiteSupport::TOKEN_LENGTH))->assertNotFound();
        $this->assertTrue($stale->getCookie(SiteSupport::COOKIE, false)->isCleared());
        $this->show('curto')->assertNotFound();
        $this->withToken($token)->getJson($this->site.'/atendimento/conversa')->assertNotFound(); // o cabeçalho Authorization não vale
        $show = $this->show($token)->assertOk();
        $this->assertSame('no-store, private', $show->headers->get('Cache-Control'));
        $this->assertSame(['me', 'auto'], array_column($show->json('messages'), 'from'));

        // Escrever pela central de ajuda (a mesma conversa nos dois domínios), com a página do artigo; a mensagem renova o cookie.
        $fromDocs = $this->send($token, ['text' => 'Achei aqui o artigo', 'pagina' => $this->docs.'/primeiros-passos/tela-inicial#topo'], $this->docs)->assertOk();
        $this->assertSame($token, $fromDocs->getCookie(SiteSupport::COOKIE, false)->getValue());
        $this->assertSame(['me', 'auto', 'me'], array_column($this->show($token, [], $this->docs)->json('messages'), 'from'));
        $this->assertSame('docs.odsign.com.br/primeiros-passos/tela-inicial', SupportMessage::where('direction', 'in')->latest('id')->first()->page);
        // Página de outro domínio ou com caracteres estranhos é ignorada.
        $this->send($token, ['text' => 'oi', 'pagina' => 'https://golpe.example/planos'])->assertOk();
        $this->send($token, ['text' => 'oi', 'pagina' => '/<script>'])->assertOk();
        $this->assertSame([null, null], SupportMessage::where('direction', 'in')->latest('id')->limit(2)->pluck('page')->all());
        $this->assertSame(0, WhatsappMessage::count(), 'nada sai pelo WhatsApp');

        // Pedidos que mudam alguma coisa: só em JSON e só do site ou da central (o Origin do navegador).
        $this->withUnencryptedCookie(SiteSupport::COOKIE, $token)->withHeader('Origin', 'https://golpe.example')->postJson($this->site.'/atendimento/conversa', ['text' => 'oi'])->assertForbidden();
        $this->withUnencryptedCookie(SiteSupport::COOKIE, $token)->withHeader('Origin', 'https://docs.odsign.com.br')->postJson($this->site.'/atendimento/conversa', ['text' => 'pela central'])->assertOk();
        $this->withUnencryptedCookie(SiteSupport::COOKIE, $token)->post($this->site.'/atendimento/conversa', ['text' => 'formulário'])->assertStatus(415);
        $this->withHeader('Origin', 'https://golpe.example')->postJson($this->site.'/atendimento/iniciar', $this->form(['celular' => '(11) 91234-5678']))->assertForbidden();

        // Sair da conversa: o cookie é apagado (a conversa continua no Chat da equipe).
        $this->flushHeaders();
        $leave = $this->withUnencryptedCookie(SiteSupport::COOKIE, $token)->postJson($this->docs.'/atendimento/sair')->assertNoContent();
        $cleared = $leave->getCookie(SiteSupport::COOKIE, false);
        $this->assertTrue($cleared->isCleared());
        $this->assertSame(['/atendimento', 'odsign.com.br'], [$cleared->getPath(), $cleared->getDomain()]);
        $this->assertSame(1, SupportConversation::count());
    }

    public function test_the_ai_answers_with_the_site_prompt_tools_and_context(): void
    {
        $this->enable();
        $fake = $this->assistant(['Oi, Ana! Aqui é o assistente virtual do ODSign. Para 50 contratos por mês, o *Firma* costuma servir.']);

        $token = $this->token($this->start()->assertCreated());
        $c = SupportConversation::sole();
        $out = SupportMessage::where('direction', 'out')->sole();
        $this->assertSame('ai', $out->source);
        $this->assertSame(SupportMessage::where('direction', 'in')->value('id'), (int) $c->answered_reply_id);

        // Prompt e ferramentas do site; o contexto traz o nome (sem conferência) e a página, fora do cache.
        $this->assertStringContainsString('Você é o assistente virtual do ODSign no chat do site e da central de ajuda.', $fake->systems[0]);
        $this->assertStringContainsString('um roteiro automático cumprimentou a pessoa, perguntou como podia ajudar e pediu o nome e o WhatsApp dela', $fake->systems[0]);
        // Quem responde está no título da janela: nem o roteiro nem a IA se apresentam; se perguntarem, a IA diz que é uma IA.
        $this->assertStringContainsString('O título da janela do chat mostra que quem responde é o assistente virtual do ODSign.', $fake->systems[0]);
        $this->assertStringContainsString('O chat já cumprimentou a pessoa: na primeira resposta, não cumprimente nem se apresente', $fake->systems[0]);
        $this->assertStringContainsString('Se a pessoa perguntar se está falando com uma pessoa, diga com naturalidade que você é o assistente virtual do ODSign, uma inteligência artificial', $fake->systems[0]);
        $this->assertStringNotContainsString('Ana Lima', $fake->systems[0], 'o que a pessoa informou nunca entra no prompt em cache');
        $this->assertSame(SupportTools::SITE_TOOLS, $fake->toolNames[0]);
        $this->assertNotContains('ver_convites', $fake->toolNames[0]);
        $context = $this->context($fake);
        $this->assertStringContainsString('Quem escreve (informado no chat, sem conferência): nome "Ana Lima".', $context);
        $this->assertStringContainsString('Identidade: não confirmada nesta conversa (o nome e o WhatsApp informados não confirmam).', $context);
        $this->assertStringContainsString('Página: odsign.com.br/planos (site).', $context);
        $this->assertStringContainsString('Primeira resposta deste atendimento: o chat já cumprimentou e apresentou você', $context);
        $this->assertStringNotContainsString('98765', $context, 'o WhatsApp fica fora da IA');

        // Uso no canal do site.
        $usage = AssistantUsage::sole();
        $this->assertSame(['site', 'reply', 'sent', $out->id], [$usage->channel, $usage->purpose, $usage->outcome, $usage->support_message_id]);

        // Falar com a equipe: aviso uma vez, com o texto do site, e a IA confirma.
        $sa = User::factory()->superadmin()->create();
        $fake = $this->assistant(['Avisei a equipe: a resposta vem aqui e no seu WhatsApp.']);
        $this->send($token, ['intent' => 'human', 'pagina' => '/contato'])->assertOk();
        $this->assertSame(1, ActivityLog::where('action', 'support_team_requested')->count());
        $this->assertStringContainsString('a resposta aparece aqui no chat e, se ela sair do site, pelo WhatsApp que ela informou', $this->context($fake));
        $this->assertStringContainsString('Página: odsign.com.br/contato (site).', $this->context($fake));
        $notice = UserNotification::where('user_id', $sa->id)->where('type', 'platform.support_app')->sole();
        $this->assertSame('Ana Lima pediu para falar com a equipe no chat do site', NotificationCatalog::present($notice)['title']);
        Mail::assertQueued(EnvelopeNotification::class, fn ($m) => $m->hasTo($sa->email) && $m->mailSubject === 'Site: Pedido para falar com a equipe de Ana Lima'
            && str_contains((string) $m->lead, 'pelo WhatsApp que ela informou') && collect($m->details)->contains(fn ($d) => $d['label'] === 'Contato' && $d['value'] === 'Ana Lima · WhatsApp +55 11 98765-4321')
            && $m->replyToEmail === null);
    }

    public function test_account_data_only_after_the_code_sent_to_the_account_email(): void
    {
        $this->enable();
        $user = $this->customer();
        $this->start(['celular' => '(21) 99876-5432'])->assertCreated();
        $c = SupportConversation::sole();
        $this->assertNull($c->user_id, 'outro celular: sem ligação com o cadastro');
        $tools = $this->tools($c);

        [$out, $error] = $tools->run('ver_conta', []);
        $this->assertTrue($error);
        $this->assertStringContainsString('Identidade não confirmada', $out);
        $this->assertTrue($tools->run('ver_convites', [])[1], 'o site não vê convites');
        $this->assertStringContainsString('Ferramenta desconhecida', $tools->run('ver_convites', [])[0]);

        // O código vai ao e-mail da conta (que a pessoa disse), com o texto do chat do site.
        $neutral = fn (string $email) => json_decode($tools->run('enviar_codigo_identidade', ['email' => $email])[0], true)['resultado'];
        $this->assertSame($neutral('ninguem@cliente.test'), $neutral($user->email), 'mesma resposta exista a conta ou não');
        $code = '';
        Mail::assertSent(EnvelopeNotification::class, function ($m) use ($user, &$code) {
            $code = (string) $m->code;

            return $m->hasTo($user->email) && $m->heading === 'Confirme que é você no chat do site' && str_contains(implode(' ', $m->lines), 'chat do site')
                && ! str_contains(implode(' ', $m->lines), 'WhatsApp');
        });
        [$out, $error] = $tools->run('confirmar_identidade', ['email' => $user->email, 'codigo' => $code]);
        $this->assertFalse($error);
        $this->assertStringContainsString('Identidade confirmada', $out);
        $c->refresh();
        $this->assertSame([$user->id, $user->id, $user->account_id], [(int) $c->verified_user_id, (int) $c->user_id, (int) $c->account_id]);
        $this->assertSame('Ana Lima', $c->title(), 'o Chat segue com o nome do formulário');
        // O contato tinha outro celular: continua sem usuário.
        $this->assertNull(SupportContact::sole()->user_id);
        $this->assertFalse($tools->run('ver_conta', [])[1]);
        $this->assertFalse($tools->run('ver_envelopes', [])[1]);

        // Com o celular do cadastro, a conversa já nasce ligada a ele (só pista) e, com o código, o contato passa a ser do
        // usuário (outro código depois de um minuto).
        $this->travel(2)->minutes();
        $this->start()->assertCreated();
        $second = SupportConversation::latest('id')->first();
        $this->assertSame([$user->id, $user->account_id, null], [(int) $second->user_id, (int) $second->account_id, $second->verified()]);
        $tools = $this->tools($second);
        $this->assertTrue($tools->run('ver_conta', [])[1], 'o celular do cadastro não confirma a identidade');
        $tools->run('enviar_codigo_identidade', ['email' => 'ana@cliente.test']);
        $last = collect(Mail::sent(EnvelopeNotification::class))->last();
        $this->assertFalse($tools->run('confirmar_identidade', ['email' => 'ana@cliente.test', 'codigo' => (string) $last->code])[1]);
        $contact = SupportContact::where('phone', '5511987654321')->sole();
        $this->assertSame($user->id, (int) $contact->user_id);
        $this->assertNotNull($contact->verified_at);
    }

    public function test_the_phone_of_an_account_links_the_conversation_only_as_a_hint(): void
    {
        $this->enable();
        $user = $this->customer('5511987654321', 'Carla Souza');
        $fake = $this->assistant(['Para 50 contratos por mês, o *Firma* costuma servir.']);
        $res = $this->start()->assertCreated();
        $c = SupportConversation::sole();
        // Ligada ao cadastro do mesmo celular (como no WhatsApp), sem confirmar nada; sem a pergunta das ofertas.
        $this->assertSame([$user->id, $user->account_id, null, null], [(int) $c->user_id, (int) $c->account_id, $c->verified_user_id, SupportContact::sole()->user_id]);
        $this->assertFalse($res->json('thread.offer'));
        // A IA não vê a ligação: o nome do cadastro e a conta ficam fora do contexto.
        $context = $this->context($fake);
        $this->assertStringNotContainsString('Carla', $context);
        $this->assertStringNotContainsString('Lima Imóveis', $context);
        $this->assertStringContainsString('não confirmada nesta conversa', $context);

        // No Chat, a equipe vê o cadastro e a conta, marcados como identidade não confirmada.
        $sa = User::factory()->superadmin()->create();
        $show = $this->actingAs($sa)->getJson($this->app('superadmin.whatsapp.chat.show', $c))->assertOk();
        $this->assertSame([$user->id, 'Lima Imóveis', null, 'Ana Lima'], [$show->json('conversation.user.id'), $show->json('conversation.account_info.name'), $show->json('conversation.verified_user'), $show->json('conversation.title')]);
    }

    public function test_daily_budget_stops_the_ai_until_midnight_with_the_acknowledgement(): void
    {
        $this->enable(1.0);
        $sa = User::factory()->superadmin()->create();
        $this->assistant(['Não deveria responder.']);
        // Já gastou US$ 1,20 hoje no site (o WhatsApp e o app não contam).
        AssistantUsage::create(['channel' => 'site', 'purpose' => 'reply', 'model' => 'claude-sonnet-5-5', 'calls' => 1, 'cost_usd' => 1.2, 'outcome' => 'sent']);
        AssistantUsage::create(['channel' => 'whatsapp', 'purpose' => 'reply', 'model' => 'claude-sonnet-5-5', 'calls' => 1, 'cost_usd' => 50, 'outcome' => 'sent']);
        $this->assertSame(1.2, SiteSupport::spentToday());
        $this->assertTrue(SiteSupport::overBudget());
        $this->assertTrue(app(SupportAssistant::class)->siteStatus()['over_budget']);

        $this->start()->assertCreated();
        $out = SupportMessage::where('direction', 'out')->sole();
        $this->assertSame('auto', $out->source);
        $this->assertSame(1, UserNotification::where('user_id', $sa->id)->where('type', 'platform.support_app')->count());
        $this->assertSame([], app(SupportAssistant::class)->sent ?? [], 'o modelo não foi chamado');

        // Depois da meia-noite (Brasília), a IA volta.
        $this->travelTo(Carbon::parse('2026-11-21 00:05', 'America/Sao_Paulo'));
        $this->assertSame(0.0, SiteSupport::spentToday());
        $this->assertFalse(SiteSupport::overBudget());
    }

    public function test_team_reply_reaches_the_chat_and_old_form_conversations_by_email(): void
    {
        $this->enable();
        $sa = User::factory()->superadmin()->create(['name' => 'Bruno Equipe']);
        $token = $this->token($this->start()->assertCreated());
        $c = SupportConversation::sole();

        // Chat do Superadmin: canal do site, sempre com resposta livre, sem modelos, com o nome, o WhatsApp e a origem.
        $show = $this->actingAs($sa)->getJson($this->app('superadmin.whatsapp.chat.show', $c))->assertOk();
        $this->assertSame(['site', true, 'Ana Lima', '+55 11 98765-4321'], [$show->json('conversation.channel'), $show->json('conversation.can_reply'), $show->json('conversation.title'), $show->json('conversation.phone')]);
        $this->assertSame(['Ana Lima', null, '+55 11 98765-4321', null, 'odsign.com.br/planos', 'www.google.com/search', null, null, 'none'], [
            $show->json('conversation.site.name'), $show->json('conversation.site.email'), $show->json('conversation.site.phone'), $show->json('conversation.site.company'),
            $show->json('conversation.site.page'), $show->json('conversation.site.referrer'), $show->json('conversation.site.contact_user'), $show->json('conversation.site.offers'),
            $show->json('conversation.site.reply_notice'),
        ]);
        $this->getJson($this->app('superadmin.whatsapp.chat.templates', $c))->assertOk()->assertJson(['templates' => []]);
        $this->assertSame('odsign.com.br/planos', collect($show->json('items'))->firstWhere('kind', 'in')['page']);

        // A pessoa está com o chat aberto: a resposta só aparece no chat.
        $this->postJson($this->app('superadmin.whatsapp.chat.send', $c), ['text' => 'Oi, Ana! Aqui é o Bruno, da equipe.'])->assertOk();
        $this->assertSame(['human', $sa->id], [$c->fresh()->mode, (int) $c->fresh()->assigned_to]);
        // Fora do chat, sem o modelo da resposta aprovado: nada sai (a equipe vê o aviso no Chat).
        $this->travel(2)->minutes();
        $this->postJson($this->app('superadmin.whatsapp.chat.send', $c), ['text' => 'Mandei os planos por aqui.'])->assertOk();
        $this->assertSame(0, WhatsappMessage::count());
        Mail::assertNotQueued(EnvelopeNotification::class, fn ($m) => ! $m->hasTo($sa->email));
        $this->assertSame(0, UserNotification::where('type', 'support.reply')->count(), 'o site não tem sino');

        // Conversa antiga, do formulário com e-mail (sem celular): a resposta segue por e-mail, com o link de volta para a
        // central de ajuda, onde a conversa começou.
        $old = SupportContact::create(['name' => 'Ana', 'email' => 'ana2@cliente.test']);
        $fromDocs = SupportConversation::create(['channel' => 'site', 'contact_id' => $old->id, 'name' => 'Ana', 'mode' => 'ai', 'origin' => ['page' => 'docs.odsign.com.br/primeiros-passos'], 'last_message_at' => now()]);
        $this->postJson($this->app('superadmin.whatsapp.chat.send', $fromDocs), ['text' => 'Oi! Respondendo pela central.'])->assertOk();
        $mail = collect(Mail::queued(EnvelopeNotification::class))->filter(fn ($m) => $m->hasTo('ana2@cliente.test'))->sole();
        $this->assertSame([route('docs.home', ['atendimento' => 1]), 'Continuar no site'], [$mail->actionUrl, $mail->actionText]);
        $this->assertSame('email', $this->getJson($this->app('superadmin.whatsapp.chat.show', $fromDocs))->json('conversation.site.reply_notice'));

        // O chat da pessoa traz as respostas da equipe.
        $thread = $this->show($token)->assertOk();
        $this->assertTrue($thread->json('team'));
        $this->assertSame(['me', 'auto', 'team', 'team'], array_column($thread->json('messages'), 'from'));
        $this->assertSame('Bruno', $thread->json('messages.2.author'));

        // Arquivos e modelos são do WhatsApp.
        $this->postJson($this->app('superadmin.whatsapp.chat.template', $c), ['template_id' => 999])->assertStatus(422);
        $this->assertSame(0, WhatsappMessage::count());
    }

    public function test_one_contact_per_phone_and_a_confirmed_one_keeps_its_name(): void
    {
        $this->enable();
        $this->start()->assertCreated();
        $this->start(['nome' => 'Ana L.', 'celular' => '+55 (11) 98765-4321'])->assertCreated();
        $contact = SupportContact::sole();
        $this->assertSame(['Ana L.', '5511987654321'], [$contact->name, $contact->phone], 'sem confirmar, o último nome vale');
        $this->assertSame(2, $contact->conversations()->count());

        // Confirmado: quem digitar o mesmo número depois não troca o nome do contato; a conversa fica com o nome digitado.
        $user = $this->customer(null);
        $contact->forceFill(['user_id' => $user->id, 'verified_at' => now()])->save();
        $this->start(['nome' => 'Outra Pessoa'])->assertCreated();
        $this->assertSame('Ana L.', $contact->fresh()->name);
        $c = SupportConversation::latest('id')->first();
        $this->assertSame('Outra Pessoa', $c->title());
        $this->assertNull($c->verified(), 'o celular digitado não confirma a conversa');

        $sa = User::factory()->superadmin()->create();
        $show = $this->actingAs($sa)->getJson($this->app('superadmin.whatsapp.chat.show', $c))->assertOk();
        $this->assertSame([$user->id, 3], [$show->json('conversation.site.contact_user.id'), $show->json('conversation.site.conversations')]);
        $this->assertNull($show->json('conversation.verified_user'));
    }

    public function test_superadmin_chat_lists_and_searches_the_site_channel_and_saves_its_settings(): void
    {
        $this->enable();
        $this->start()->assertCreated();
        SupportConversation::create(['wa_id' => '551187654321', 'phone' => '+5511987654321', 'name' => 'Carlos', 'last_message_at' => now()->subMinute(), 'last_direction' => 'in']);
        $sa = User::factory()->superadmin()->create();

        $site = $this->actingAs($sa)->getJson($this->app('superadmin.whatsapp.chat.index', ['canal' => 'site']))->assertOk()->json('conversations');
        $this->assertSame([['site', 'Ana Lima', '+55 11 98765-4321', true]], array_map(fn ($r) => [$r['channel'], $r['title'], $r['phone'], $r['can_reply']], $site));
        $found = $this->getJson($this->app('superadmin.whatsapp.chat.index', ['q' => 'Ana Lima']))->assertOk()->json('conversations');
        $this->assertSame(['site'], array_column($found, 'channel'), 'a busca acha o nome do contato');
        $byPhone = $this->getJson($this->app('superadmin.whatsapp.chat.index', ['q' => '98765-4321']))->assertOk()->json('conversations');
        $this->assertSame(['site', 'whatsapp'], array_column($byPhone, 'channel'), 'e o WhatsApp informado no chat');

        // Ajustes: interruptor e teto diário (entre US$ 0,50 e o máximo).
        $this->put($this->app('superadmin.whatsapp.assistant.update'), ['enabled' => false, 'site_enabled' => false, 'site_daily_budget' => 12.5])->assertRedirect();
        $this->assertSame(['enabled' => false, 'daily_budget_usd' => 12.5], SiteSupport::settings());
        $this->put($this->app('superadmin.whatsapp.assistant.update'), ['enabled' => false, 'site_daily_budget' => 0])->assertSessionHasErrors('site_daily_budget');
        $this->put($this->app('superadmin.whatsapp.assistant.update'), ['enabled' => false, 'site_daily_budget' => 9999])->assertSessionHasErrors('site_daily_budget');
        $this->assertSame(12.5, SiteSupport::settings()['daily_budget_usd']);

        $page = $this->get($this->app('superadmin.support.index'))->assertOk();
        $site = $page->viewData('page')['props']['chat']['assistant']['site'];
        $this->assertSame([false, 12.5, false, false], [$site['enabled'], $site['daily_budget_usd'], $site['ready'], $site['over_budget']]);
        $this->assertSame('US$ 0,00', $site['spent_today_label']);
    }

    public function test_start_limits_per_phone_per_ip_and_per_minute(): void
    {
        $this->enable();
        [$perPhone] = SiteChatController::START_LIMITS['phone'];
        for ($i = 1; $i <= $perPhone; $i++) {
            $this->start()->assertCreated();
        }
        // O mesmo número, escrito de outro jeito, conta junto.
        $this->start(['celular' => '+55 11 98765 4321'])->assertStatus(429)->assertJsonPath('message', 'Muitas conversas começadas com este WhatsApp na última hora. Tente de novo mais tarde.');
        $this->assertSame($perPhone, SupportConversation::count());

        // Conversas começadas pelo mesmo IP na hora (só as que passaram pela validação contam).
        $this->travel(61)->minutes();
        [$perIp] = SiteChatController::START_LIMITS['ip'];
        for ($i = 1; $i <= $perIp; $i++) {
            $this->travel(61)->seconds(); // o limite de pedidos por minuto fica à parte
            $this->start(['celular' => sprintf('(11) 9%04d-%04d', 1000 + $i, 2000 + $i)])->assertCreated();
        }
        $this->travel(61)->seconds();
        $this->start(['celular' => '(11) 98888-7777'])->assertStatus(429)->assertJsonPath('message', 'Muitas conversas começadas agora. Tente de novo mais tarde ou escreva pelo formulário de contato.');

        // Pedidos por minuto (também os recusados pela validação), com a mensagem em português.
        $this->travel(61)->minutes();
        for ($i = 1; $i <= 10; $i++) {
            $this->start(['_hp' => 'x'])->assertStatus(422);
        }
        $this->start()->assertStatus(429)->assertJsonPath('message', 'Muitas tentativas seguidas. Espere um pouco e tente de novo.');
    }
}
