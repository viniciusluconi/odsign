<?php

namespace Tests\Feature;

use App\Mail\EnvelopeNotification;
use App\Models\Account;
use App\Models\Integration;
use App\Models\Plan;
use App\Models\SupportConversation;
use App\Models\User;
use App\Models\UserNotification;
use App\Models\WhatsappAction;
use App\Models\WhatsappMessage;
use App\Models\WhatsappReply;
use App\Models\WhatsappTemplate;
use App\Services\Ai\AnthropicService;
use App\Services\Consent\MarketingConsent;
use App\Services\Docs\DocsRepository;
use App\Services\IntegrationConfigurator;
use App\Services\WhatsApp\MetaClient;
use App\Services\WhatsApp\SupportAssistant;
use App\Services\WhatsApp\TemplateBuilder;
use App\Services\WhatsApp\TemplateSchema;
use App\Services\WhatsApp\WhatsAppActions;
use App\Services\WhatsApp\WhatsAppChat;
use App\Services\WhatsApp\WhatsAppService;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use RuntimeException;
use Tests\TestCase;

/**
 * Mensagens do WhatsApp sem o número: quem ativou nome de usuário pode chegar só com o BSUID (from_user_id e
 * contacts.user_id, exemplos oficiais da Meta). A mensagem entra na conversa do BSUID, o número entra nela quando vier
 * junto, as respostas (automática, da IA e da equipe, inclusive arquivo e modelo) vão para o BSUID em "recipient" e os
 * modelos de autenticação só para número; a situação das enviadas casa pelo wamid e ensina o BSUID à conversa. E o
 * pedido para falar com alguém avisa a equipe também com a IA atendendo. Nunca chama a Meta nem a Anthropic de verdade.
 */
class WhatsAppBsuidTest extends TestCase
{
    protected const SECRET = 'segredo-do-app';

    /** BSUID do exemplo oficial da Meta (país, ponto e o identificador). */
    protected const BSUID = 'US.13491208655302741918';

    protected const NO_NUMBER = 'Sem número (nome de usuário do WhatsApp)';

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

    /** Meta simulada: enviada ao BSUID, contacts traz o user_id (sem wa_id); ao número, o wa_id. Aceita arquivo e "lida". */
    protected function fakeMeta(): void
    {
        $n = 0;
        Http::fake(['graph.facebook.com/*' => function (HttpRequest $r) use (&$n) {
            if (str_ends_with((string) parse_url($r->url(), PHP_URL_PATH), '/media')) {
                return Http::response(['id' => 'media-up-1']);
            }
            $data = $r->data();
            if (($data['status'] ?? null) === 'read') {
                return Http::response(['success' => true]);
            }
            $n++;
            $contact = isset($data['recipient']) ? ['input' => $data['recipient'], 'user_id' => $data['recipient']] : ['input' => (string) ($data['to'] ?? ''), 'wa_id' => ltrim((string) ($data['to'] ?? ''), '+')];

            return Http::response(['messaging_product' => 'whatsapp', 'contacts' => [$contact], 'messages' => [['id' => "wamid.OUT{$n}"]]]);
        }]);
    }

    /** Corpos enviados à Cloud API (envios, leitura e digitando), em ordem. */
    protected function metaCalls(): array
    {
        return collect(Http::recorded())->map(fn ($pair) => $pair[0])->filter(fn (HttpRequest $r) => str_contains($r->url(), 'graph.facebook.com') && $r->isJson())->map(fn (HttpRequest $r) => $r->data())->values()->all();
    }

    /** @return list<array<string, mixed>> envios de um tipo (text, image, template) */
    protected function sent(string $type): array
    {
        return array_values(array_filter($this->metaCalls(), fn ($c) => ($c['type'] ?? null) === $type));
    }

    /** Valor do campo "messages" do webhook, assinado como a Meta assina. */
    protected function webhook(array $value): void
    {
        $body = json_encode(['object' => 'whatsapp_business_account', 'entry' => [['id' => '102290129340398', 'changes' => [['field' => 'messages', 'value' => [
            'messaging_product' => 'whatsapp', 'metadata' => ['display_phone_number' => '15550783881', 'phone_number_id' => '222'],
        ] + $value]]]]]);
        $this->call('POST', route('webhooks.whatsapp'), [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_X_HUB_SIGNATURE_256' => 'sha256='.hash_hmac('sha256', $body, self::SECRET)], $body)->assertOk();
    }

    /**
     * Mensagem recebida como no exemplo oficial "Text message from a user with a username": sem from nem wa_id, só o
     * BSUID. Com $number, a Meta manda o número junto.
     */
    protected function message(string $id, array $content, ?string $number = null, ?string $bsuid = self::BSUID, ?string $name = 'Sheena Nelson'): void
    {
        $contact = array_filter(['profile' => $name ? ['name' => $name, 'username' => 'realsheenanelson'] : null, 'wa_id' => $number, 'user_id' => $bsuid]);
        $message = array_filter(['from' => $number, 'from_user_id' => $bsuid, 'id' => $id, 'timestamp' => '1749416383']) + $content;
        $this->webhook(['contacts' => [$contact], 'messages' => [$message]]);
    }

    protected function text(string $body): array
    {
        return ['type' => 'text', 'text' => ['body' => $body]];
    }

    protected function customer(): User
    {
        $plan = Plan::factory()->create(['name' => 'Firma', 'price' => 29.9, 'max_envelopes_month' => 40, 'max_users' => 3, 'max_whatsapp_month' => 20]);
        $account = Account::factory()->create(['plan_id' => $plan->id, 'name' => 'Imobiliária Exemplo']);

        return User::factory()->create(['account_id' => $account->id, 'name' => 'Maria Souza', 'email' => 'maria@exemplo.com', 'phone' => '5511987654321', 'phone_verified_at' => now()]);
    }

    /** Assistente ligado com o modelo roteirizado (cada turno é o texto final ou uma exceção). */
    protected function assistant(array $turns): void
    {
        $fake = new class(new AnthropicService('sk-ant-x'), app(WhatsAppService::class), app(WhatsAppChat::class), app(DocsRepository::class), $turns) extends SupportAssistant
        {
            public function __construct(AnthropicService $ai, WhatsAppService $w, WhatsAppChat $c, DocsRepository $d, public array $turns)
            {
                parent::__construct($ai, $w, $c, $d);
            }

            protected function callModel(string $system, array $messages): array
            {
                $turn = array_shift($this->turns);
                if ($turn instanceof \Throwable) {
                    throw $turn;
                }

                return ['content' => [['type' => 'text', 'text' => (string) $turn]], 'stop' => 'end_turn', 'tools' => [], 'text' => (string) $turn];
            }
        };
        $this->app->instance(SupportAssistant::class, $fake);
        SupportAssistant::save(['enabled' => true]);
    }

    // ---------------------------------------------------------------- recebida sem número

    public function test_message_without_a_number_opens_the_conversation_of_the_bsuid_and_the_answer_goes_to_it(): void
    {
        $this->whatsappReady();
        $this->fakeMeta();
        $this->message('wamid.U1', $this->text('Oi, não consigo assinar o contrato'));

        $reply = WhatsappReply::sole();
        $this->assertSame([null, self::BSUID, 'text'], [$reply->from, $reply->bsuid, $reply->intent]);
        $c = SupportConversation::sole();
        $this->assertSame([self::BSUID, null, null, 'Sheena Nelson', $c->id], [$c->bsuid, $c->wa_id, $c->phone, $c->name, $reply->conversation_id]);
        $this->assertSame([self::NO_NUMBER, self::BSUID], [$c->numberLabel(), $c->address()]);
        $this->assertTrue($c->windowOpen());

        // Com a IA desligada, a confirmação automática vai para o BSUID em "recipient", sem "to" (e sem "+").
        [$auto] = $this->sent('text');
        $this->assertSame(['individual', self::BSUID], [$auto['recipient_type'], $auto['recipient']]);
        $this->assertArrayNotHasKey('to', $auto);
        $this->assertStringContainsString('Recebemos a sua mensagem', $auto['text']['body']);
        $out = WhatsappMessage::sole();
        $this->assertSame(['relationship_reply', self::BSUID, $c->id, 'accepted', self::BSUID], [$out->action, $out->to, $out->conversation_id, $out->status, $out->wa_id]);
        $this->assertSame('out', $c->fresh()->last_direction);

        // Sem o nome do perfil, o título é o aviso e o modelo não chama a pessoa de "Sem".
        $this->message('wamid.U2', $this->text('Oi'), null, 'BR.20394857602938475612', null);
        $anon = SupportConversation::where('bsuid', 'BR.20394857602938475612')->sole();
        $this->assertSame(self::NO_NUMBER, $anon->title());

        // Chat: a conversa aparece na lista com o aviso no lugar do número; a agenda (Nova conversa) só tem quem tem número.
        $sa = User::factory()->superadmin()->create(['name' => 'Ana Suporte']);
        $this->actingAs($sa);
        $row = collect($this->getJson(route('superadmin.whatsapp.chat.index'))->assertOk()->json('conversations'))->firstWhere('id', $c->id);
        $this->assertSame(['Sheena Nelson', self::NO_NUMBER, true], [$row['title'], $row['phone'], $row['window_open']]);
        $this->assertSame([], $this->getJson(route('superadmin.whatsapp.chat.index', ['q' => '1349 1208']))->assertOk()->json('conversations'), 'a busca por número não quebra com quem não tem número');
        $this->assertSame([$c->id], array_column($this->getJson(route('superadmin.whatsapp.chat.index', ['q' => 'Sheena']))->json('conversations'), 'id'));
        $this->getJson(route('superadmin.whatsapp.chat.show', $c))->assertOk()->assertJsonPath('conversation.phone', self::NO_NUMBER)->assertJsonPath('items.0.text', 'Oi, não consigo assinar o contrato');
        $this->assertSame([], $this->getJson(route('superadmin.whatsapp.chat.contacts'))->assertOk()->json('contacts'));
        $fields = collect($this->getJson(route('superadmin.whatsapp.chat.templates', $anon))->assertOk()->json('templates'))->firstWhere('name', 'odsign_convite')['fields'];
        $this->assertNotContains('Sem', array_column($fields, 'value'));
        $this->assertContains('Ana Suporte', array_column($fields, 'value'));
    }

    public function test_the_number_that_comes_with_the_bsuid_joins_the_conversation(): void
    {
        $this->whatsappReady();
        $this->fakeMeta();
        $user = $this->customer();
        $this->message('wamid.U1', $this->text('Oi'));
        $c = SupportConversation::sole();
        $this->assertNull($c->user_id, 'sem o número, não há como achar o cadastro');

        // A Meta passa a mandar o número junto (celular brasileiro antigo, sem o 9): ele entra na mesma conversa.
        $this->message('wamid.U2', $this->text('Meu contrato não chegou'), '551187654321');
        $c->refresh();
        $this->assertSame(1, SupportConversation::count());
        $this->assertSame(['551187654321', '5511987654321', self::BSUID, $user->id], [$c->wa_id, $c->phone, $c->bsuid, $c->user_id]);
        $u2 = WhatsappReply::where('wamid', 'wamid.U2')->sole();
        $this->assertSame(['551187654321', self::BSUID, $c->id], [$u2->from, $u2->bsuid, $u2->conversation_id]);

        // De novo só com o BSUID: a mesma conversa, com o cadastro do celular, e a resposta volta a ir para o número.
        $this->message('wamid.U3', ['type' => 'button', 'button' => ['payload' => 'Quero ajuda', 'text' => 'Quero ajuda']]);
        $u3 = WhatsappReply::where('wamid', 'wamid.U3')->sole();
        $this->assertSame([null, $c->id, $user->id, 'help'], [$u3->from, $u3->conversation_id, $u3->user_id, $u3->intent]);
        $last = collect($this->sent('text'))->last();
        $this->assertSame('+551187654321', $last['to']);
        $this->assertArrayNotHasKey('recipient', $last);
        $this->assertStringContainsString('Recebemos o seu pedido de ajuda', $last['text']['body']);

        // A conversa só do número (um convite) guarda o BSUID quando os dois chegam juntos.
        WhatsappMessage::create(['action' => 'signing_invite', 'to' => '5521998887766', 'status' => 'delivered', 'body' => 'Convite']);
        $numbered = SupportConversation::where('wa_id', WhatsAppChat::key('5521998887766'))->sole();
        $this->message('wamid.V1', $this->text('Recebi o convite'), '552198887766', 'BR.20394857602938475612');
        $this->assertSame('BR.20394857602938475612', $numbered->fresh()->bsuid);
        $this->assertSame($numbered->id, WhatsappReply::where('wamid', 'wamid.V1')->value('conversation_id'));

        // O número já tem uma conversa e o BSUID tem outra (sem número): ficam separadas, com registro no log.
        Log::spy();
        WhatsappMessage::create(['action' => 'signing_invite', 'to' => '5531997776655', 'status' => 'delivered', 'body' => 'Convite']);
        $this->message('wamid.W1', $this->text('Oi'), null, 'BR.99887766554433221100');
        $byBsuid = SupportConversation::where('bsuid', 'BR.99887766554433221100')->sole();
        $this->message('wamid.W2', $this->text('Oi de novo'), '553197776655', 'BR.99887766554433221100');
        $byNumber = SupportConversation::where('wa_id', '553197776655')->sole();
        $this->assertNotSame($byNumber->id, $byBsuid->id);
        $this->assertSame($byNumber->id, WhatsappReply::where('wamid', 'wamid.W2')->value('conversation_id'), 'com o número, vale a conversa do número');
        $this->assertSame([null, null], [$byNumber->fresh()->bsuid, $byBsuid->fresh()->wa_id]);
        Log::shouldHaveReceived('warning')->with('WhatsApp: o BSUID já está em outra conversa; as duas ficam separadas', ['conversation_id' => $byNumber->id]);
    }

    public function test_sair_without_the_number_revokes_the_consent_of_who_got_the_message(): void
    {
        $this->whatsappReady();
        $this->fakeMeta();
        $user = $this->customer();
        app(MarketingConsent::class)->grant($user, ['whatsapp'], 'profile');
        WhatsappMessage::create(['action' => 'help_offer', 'to' => $user->phone, 'user_id' => $user->id, 'account_id' => $user->account_id, 'wamid' => 'wamid.J1', 'status' => 'delivered', 'body' => 'Dica']);

        $this->message('wamid.S1', $this->text('Sair') + ['context' => ['from' => '15550783881', 'id' => 'wamid.J1']]);

        $this->assertSame('optout', WhatsappReply::sole()->intent);
        $this->assertNull($user->fresh()->marketing_whatsapp_at, 'sem número, sai quem recebeu a mensagem respondida');
        $this->assertTrue(app(MarketingConsent::class)->stopped(null, self::BSUID), 'a conversa do BSUID também guarda o pedido');
        $confirm = collect($this->sent('text'))->last();
        $this->assertSame(self::BSUID, $confirm['recipient']);
        $this->assertStringContainsString('não vai mais receber dicas e ofertas', $confirm['text']['body']);
    }

    // ---------------------------------------------------------------- envio para o BSUID

    public function test_team_replies_go_to_the_bsuid_and_authentication_templates_only_to_numbers(): void
    {
        $this->whatsappReady();
        $this->fakeMeta();
        $sa = User::factory()->superadmin()->create(['name' => 'Ana Suporte']);
        $this->message('wamid.U1', $this->text('Oi'));
        $c = SupportConversation::sole();
        $this->actingAs($sa);

        $this->postJson(route('superadmin.whatsapp.chat.send', $c), ['text' => 'Olá! Aqui é a Ana.'])->assertOk()->assertJsonPath('conversation.mode', 'human');
        $text = collect($this->sent('text'))->last();
        $this->assertSame([self::BSUID, 'Olá! Aqui é a Ana.'], [$text['recipient'], $text['text']['body']]);
        $this->assertArrayNotHasKey('to', $text);
        $reply = WhatsappMessage::where('action', 'chat_reply')->sole();
        $this->assertSame([self::BSUID, $c->id, $sa->id, 'accepted'], [$reply->to, $reply->conversation_id, $reply->sender_id, $reply->status]);

        $this->post(route('superadmin.whatsapp.chat.media', $c), ['file' => UploadedFile::fake()->image('print.png', 20, 20), 'caption' => 'Veja este passo'], ['Accept' => 'application/json'])->assertOk();
        [$image] = $this->sent('image');
        $this->assertSame([self::BSUID, ['id' => 'media-up-1', 'caption' => 'Veja este passo']], [$image['recipient'], $image['image']]);
        $this->assertArrayNotHasKey('to', $image);

        $invite = collect($this->getJson(route('superadmin.whatsapp.chat.templates', $c))->json('templates'))->firstWhere('name', 'odsign_convite');
        $this->assertContains('Sheena', array_column($invite['fields'], 'value'), 'o nome do perfil preenche o modelo');
        $values = collect($invite['fields'])->map(fn ($f) => ['key' => $f['key'], 'value' => $f['value'] ?: ($f['component'] === 'button' ? 'k3J9xQ2mWv' : 'Contrato de locação')])->all();
        $this->postJson(route('superadmin.whatsapp.chat.template', $c), ['template_id' => $invite['id'], 'values' => $values])->assertOk();
        [$template] = $this->sent('template');
        $this->assertSame([self::BSUID, 'odsign_convite'], [$template['recipient'], $template['template']['name']]);
        $this->assertArrayNotHasKey('to', $template);
        $this->assertSame([self::BSUID, $c->id], [WhatsappMessage::where('action', 'chat_template')->sole()->to, WhatsappMessage::where('action', 'chat_template')->sole()->conversation_id]);

        // Código (modelo de autenticação) só vai para número: nem chega à Meta e fica como falha (131062).
        $calls = count($this->metaCalls());
        try {
            app(WhatsAppService::class)->sendNow('phone_verification', self::BSUID, ['codigo' => '482913', 'nome' => 'Sheena']);
            $this->fail('O código não pode ir para o BSUID');
        } catch (RuntimeException) {
        }
        $this->assertCount($calls, $this->metaCalls());
        $code = WhatsappMessage::where('action', 'phone_verification')->sole();
        $this->assertSame(['failed', '131062', self::BSUID], [$code->status, $code->error_code, $code->to]);
        $this->assertStringContainsString('só vai para número de celular', (string) $code->error);
    }

    public function test_client_sends_to_the_bsuid_in_recipient_and_to_numbers_with_the_plus_sign(): void
    {
        Http::fake(['graph.facebook.com/*' => Http::response(['messages' => [['id' => 'wamid.X']]])]);
        $client = new MetaClient('EAAG-TOKEN', '111', '222', 'v27.0');
        $client->sendText(self::BSUID, 'Oi');
        $client->sendText('5511987654321', 'Oi');
        $client->sendTemplate('US.ENT.11815799212886844830', 'odsign_convite', 'pt_BR', [], 'odsign:1');
        $client->sendMedia('BR.1A2B3C4D5E6F7G8H', 'document', 'media-1', 'Contrato', 'contrato.pdf');
        [$bsuid, $number, $parent, $document] = collect(Http::recorded())->map(fn ($pair) => $pair[0]->data())->all();

        $this->assertSame(['messaging_product' => 'whatsapp', 'recipient_type' => 'individual', 'recipient' => self::BSUID, 'type' => 'text', 'text' => ['preview_url' => false, 'body' => 'Oi']], $bsuid, 'o BSUID inteiro, sem "to" e sem "+"');
        $this->assertSame('+551187654321', $number['to'], 'número com "+" e o celular brasileiro sem o 9');
        $this->assertArrayNotHasKey('recipient', $number);
        $this->assertSame(['US.ENT.11815799212886844830', 'odsign:1'], [$parent['recipient'], $parent['biz_opaque_callback_data']]);
        $this->assertSame(['BR.1A2B3C4D5E6F7G8H', ['id' => 'media-1', 'caption' => 'Contrato', 'filename' => 'contrato.pdf']], [$document['recipient'], $document['document']]);

        foreach ([self::BSUID, 'US.ENT.11815799212886844830', 'BR.1A2B3C4D5E6F7G8H'] as $id) {
            $this->assertTrue(MetaClient::isBsuid($id), $id);
        }
        foreach (['5511987654321', '+55 11 98765-4321', '', 'US13491208655302741918', 'US.', 'USA.123', 'US.123-456', null] as $value) {
            $this->assertFalse(MetaClient::isBsuid($value), (string) $value);
        }
        $this->assertSame('', WhatsAppChat::key(self::BSUID), 'BSUID nunca vira número');
        $this->assertNull(WhatsAppChat::bsuid('US.'.str_repeat('7', 129)), 'mais de 128 letras ou números: fora do formato');
        $this->assertSame('US.ENT.'.str_repeat('7', 128), WhatsAppChat::bsuid('US.ENT.'.str_repeat('7', 128)), 'o maior do padrão cabe nas colunas');
        $this->assertSame(self::BSUID, WhatsAppChat::bsuid(self::BSUID));
    }

    // ---------------------------------------------------------------- situação das enviadas

    public function test_status_with_the_bsuid_matches_by_wamid_and_teaches_the_conversation(): void
    {
        $this->whatsappReady();
        $this->fakeMeta();
        // Convite enviado ao número: a situação traz o número e o BSUID de quem o tem (a Meta manda sempre o BSUID).
        $invite = WhatsappMessage::create(['action' => 'signing_invite', 'to' => '5511987654321', 'wamid' => 'wamid.INV', 'status' => 'accepted', 'wa_id' => '551187654321', 'body' => 'Convite']);
        $c = SupportConversation::findOrFail($invite->conversation_id);
        $this->webhook(['statuses' => [['id' => 'wamid.INV', 'status' => 'delivered', 'timestamp' => '1750030073', 'recipient_id' => '551187654321', 'recipient_user_id' => self::BSUID]]]);
        $this->assertSame(['delivered', self::BSUID], [$invite->fresh()->status, $invite->fresh()->wa_id]);
        $this->assertSame(self::BSUID, $c->fresh()->bsuid);

        // Mais de 30 dias depois a pessoa escreve só com o BSUID: cai na conversa do número e a resposta vai para o número.
        $this->message('wamid.U1', $this->text('Não consigo abrir o convite'));
        $this->assertSame(1, SupportConversation::count());
        $this->assertSame($c->id, WhatsappReply::sole()->conversation_id);
        [$auto] = $this->sent('text');
        $this->assertSame('+551187654321', $auto['to']);
        $this->assertArrayNotHasKey('recipient', $auto);

        // Enviada ao BSUID (exemplo oficial de "delivered", sem o número): casa pelo wamid; o número entra na conversa
        // quando a Meta pode mostrar (recipient_id).
        $this->message('wamid.V1', $this->text('Oi'), null, 'BR.20394857602938475612');
        $other = SupportConversation::where('bsuid', 'BR.20394857602938475612')->sole();
        $out = WhatsappMessage::where('conversation_id', $other->id)->sole();
        $this->webhook([
            'contacts' => [['profile' => ['name' => 'Pablo M.', 'username' => 'pablomorales'], 'user_id' => 'BR.20394857602938475612']],
            'statuses' => [['id' => $out->wamid, 'status' => 'delivered', 'timestamp' => '1750030073', 'recipient_user_id' => 'BR.20394857602938475612']],
        ]);
        $this->assertSame(['delivered', 'BR.20394857602938475612'], [$out->fresh()->status, $out->fresh()->wa_id]);
        $this->assertNull($other->fresh()->wa_id);
        $this->webhook(['statuses' => [['id' => $out->wamid, 'status' => 'read', 'timestamp' => '1750030090', 'recipient_id' => '552198887766', 'recipient_user_id' => 'BR.20394857602938475612']]]);
        $other->refresh();
        $this->assertSame(['read', '552198887766', '5521998887766'], [$out->fresh()->status, $other->wa_id, $other->phone]);

        // Falha de mensagem enviada ao número: a Meta omite o BSUID e a conversa fica como estava.
        $failed = WhatsappMessage::create(['action' => 'signing_reminder', 'to' => '5511987654321', 'wamid' => 'wamid.REM', 'status' => 'accepted', 'body' => 'Lembrete']);
        $this->webhook(['statuses' => [['id' => 'wamid.REM', 'status' => 'failed', 'timestamp' => '1750030100', 'recipient_id' => '551187654321', 'errors' => [['code' => 131026, 'title' => 'Message undeliverable']]]]]);
        $this->assertSame(['failed', null], [$failed->fresh()->status, $failed->fresh()->wa_id]);
        $this->assertSame(self::BSUID, $c->fresh()->bsuid);
    }

    // ---------------------------------------------------------------- reentrega e mensagem sem identificação

    public function test_redelivery_is_idempotent_and_a_message_without_number_or_bsuid_is_logged(): void
    {
        $this->whatsappReady();
        $this->fakeMeta();
        $this->message('wamid.U1', $this->text('Oi'));
        $this->message('wamid.U1', $this->text('Oi')); // a Meta reenvia o que não recebeu 200

        $this->assertSame([1, 1, 1], [WhatsappReply::count(), SupportConversation::count(), SupportConversation::sole()->unread]);
        $this->assertCount(1, $this->sent('text'), 'uma confirmação só');

        Log::spy();
        $this->webhook(['messages' => [['id' => 'wamid.X', 'timestamp' => '1749416383', 'type' => 'text', 'text' => ['body' => 'Oi']]]]);
        $this->assertFalse(WhatsappReply::where('wamid', 'wamid.X')->exists());
        Log::shouldHaveReceived('warning')->withArgs(fn ($message, $context = []) => $message === 'Mensagem recebida no WhatsApp sem número e sem BSUID: não entrou no Chat' && ($context['wamid'] ?? null) === 'wamid.X');

        // O maior BSUID do padrão, o BSUID pai (país, "ENT." e 128 letras ou números: 135 caracteres), cabe nas colunas:
        // só com ele, a mensagem entra inteira na conversa e na recebida, e a resposta vai para ele em "recipient".
        $parent = 'BR.ENT.'.str_repeat('a1B2', 32);
        $this->assertSame(135, strlen($parent));
        $this->assertTrue(MetaClient::isBsuid($parent));
        $this->assertFalse(MetaClient::isBsuid($parent.'9'), '135 é o maior do padrão');
        $this->assertGreaterThanOrEqual(strlen($parent), WhatsAppChat::BSUID_MAX);
        $this->message('wamid.L1', $this->text('Oi'), null, $parent);
        $long = WhatsappReply::where('wamid', 'wamid.L1')->sole();
        $this->assertSame([null, $parent], [$long->from, $long->bsuid]);
        $this->assertSame($parent, SupportConversation::findOrFail($long->conversation_id)->bsuid);
        $answer = collect($this->sent('text'))->last();
        $this->assertSame($parent, $answer['recipient']);
        $this->assertArrayNotHasKey('to', $answer);
        $this->assertSame($parent, WhatsappMessage::where('conversation_id', $long->conversation_id)->sole()->to);

        // 129 letras ou números: fora do formato, não é BSUID. Com o número, a mensagem entra pela conversa do número.
        $this->message('wamid.L2', $this->text('Oi'), '551187654321', 'BR.'.str_repeat('7', 129));
        $bad = WhatsappReply::where('wamid', 'wamid.L2')->sole();
        $this->assertSame(['551187654321', null], [$bad->from, $bad->bsuid]);
        $this->assertNull(SupportConversation::findOrFail($bad->conversation_id)->bsuid);
    }

    // ---------------------------------------------------------------- pedido para falar com alguém

    public function test_asking_for_a_person_with_the_assistant_on_alerts_the_team_while_the_ai_answers(): void
    {
        $this->whatsappReady();
        $this->fakeMeta();
        $sa = User::factory()->superadmin()->create(['email' => 'suporte@odsign.com.br']);
        $this->assistant(['Oi! Aqui é o assistente virtual do ODSign. A equipe atende pelo formulário em https://odsign.com.br/contato; enquanto isso, posso ajudar por aqui?', 'Combinado!']);

        $this->message('wamid.H1', ['type' => 'interactive', 'interactive' => ['type' => 'button_reply', 'button_reply' => ['id' => 'falar', 'title' => 'Falar com alguém']]]);

        $reply = WhatsappReply::sole();
        $this->assertSame(['help', true], [$reply->intent, $reply->answered]);
        $this->assertSame(self::BSUID, WhatsappMessage::where('action', 'chat_ai')->sole()->to, 'a IA responde para o BSUID');
        $this->assertSame('ai', SupportConversation::sole()->mode, 'a conversa continua com a IA');
        Mail::assertQueued(EnvelopeNotification::class, fn (EnvelopeNotification $m) => $m->hasTo('suporte@odsign.com.br') && $m->mailSubject === 'WhatsApp: Pediu ajuda'
            && str_contains((string) $m->lead, 'A IA continua atendendo') && $m->actionText === 'Responder no Chat'
            && collect($m->details)->firstWhere('label', 'Celular')['value'] === self::NO_NUMBER);
        $this->assertTrue(UserNotification::where('user_id', $sa->id)->where('type', 'platform.whatsapp_support')->exists(), 'aviso no sino da equipe');

        // Texto livre com a IA atendendo: ela resolve sem avisar a equipe.
        $this->message('wamid.H2', $this->text('Tá bom, obrigada'));
        $this->assertSame(2, WhatsappMessage::where('action', 'chat_ai')->count());
        Mail::assertQueued(EnvelopeNotification::class, 1);
    }

    public function test_ai_failure_on_a_help_request_alerts_the_team_once(): void
    {
        $this->whatsappReady();
        $this->fakeMeta();
        User::factory()->superadmin()->create(['email' => 'suporte@odsign.com.br']);
        $this->assistant([new RuntimeException('API indisponível')]);

        $this->message('wamid.H1', ['type' => 'button', 'button' => ['payload' => 'Quero ajuda', 'text' => 'Quero ajuda']]);

        Mail::assertQueued(EnvelopeNotification::class, 1);
        Mail::assertQueued(EnvelopeNotification::class, fn (EnvelopeNotification $m) => str_contains((string) $m->lead, 'Mensagem recebida no WhatsApp'));
        $auto = collect($this->sent('text'))->last();
        $this->assertSame(self::BSUID, $auto['recipient']);
        $this->assertStringContainsString('Recebemos o seu pedido de ajuda', $auto['text']['body']);
    }
}
