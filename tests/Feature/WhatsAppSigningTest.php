<?php

namespace Tests\Feature;

use App\Jobs\SendWhatsAppSigningDocument;
use App\Models\Account;
use App\Models\AuditEvent;
use App\Models\Contact;
use App\Models\Envelope;
use App\Models\Feature;
use App\Models\Integration;
use App\Models\Plan;
use App\Models\Recipient;
use App\Models\User;
use App\Models\UserNotification;
use App\Models\WhatsappAction;
use App\Models\WhatsappMessage;
use App\Models\WhatsappSigning;
use App\Models\WhatsappTemplate;
use App\Services\EnvelopeService;
use App\Services\Erasure;
use App\Services\FeatureManager;
use App\Services\IntegrationConfigurator;
use App\Services\SigningService;
use App\Services\Storage\DocumentStorage;
use App\Services\Storage\DocumentStorageException;
use App\Services\WhatsApp\MetaApiException;
use App\Services\WhatsApp\TemplateBuilder;
use App\Services\WhatsApp\TemplateSchema;
use App\Services\WhatsApp\WhatsAppActions;
use App\Services\WhatsApp\WhatsAppService;
use App\Services\WhatsApp\WhatsAppSigning as SigningFlow;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\Concerns\RunsTheQueue;
use Tests\TestCase;

/**
 * Assinatura feita toda pelo WhatsApp (11/12/2026): o PDF na conversa com os botões Assinar e Recusar, o Flow de
 * confirmação com o CPF, a recusa por botões de motivo e o documento assinado de volta na conversa. Do que chega ao
 * número, só os cliques e a resposta do Flow das nossas mensagens são tratados. Nunca chama a Meta de verdade.
 */
class WhatsAppSigningTest extends TestCase
{
    use RunsTheQueue;

    protected const SECRET = 'segredo-do-app';

    protected const FLOW_ID = '123456789012345';

    /** @var list<array<string, mixed>> mensagens enviadas à Meta (corpo de cada POST /messages) */
    protected array $sent = [];

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
    }

    /** Integração ativa, convite e os dois modelos da assinatura pelo WhatsApp aprovados, com o Flow e a funcionalidade ligada. */
    protected function ready(bool $feature = true, bool $flow = true): void
    {
        Integration::create(['type' => 'whatsapp', 'active' => true, 'credentials' => [
            'token' => 'EAAG-TOKEN', 'waba_id' => '111', 'phone_number_id' => '222', 'app_id' => '333', 'app_secret' => self::SECRET, 'verify_token' => 'v', 'api_version' => 'v27.0',
        ]]);
        app(IntegrationConfigurator::class)->apply();
        $recommended = WhatsAppActions::recommended();
        foreach (['signing_invite' => 'odsign_convite_v2', 'signing_reminder' => 'odsign_lembrete_v2', 'envelope_completed' => 'odsign_concluido_v3', 'signing_whatsapp' => 'odsign_assinar_v3', 'signing_whatsapp_signed' => 'odsign_assinado'] as $action => $name) {
            $built = TemplateBuilder::build(['name' => $name, 'language' => 'pt_BR'] + $recommended[$name], '4::exemplo');
            $t = WhatsappTemplate::create(['meta_id' => (string) crc32($name), 'name' => $name, 'language' => 'pt_BR', 'category' => 'UTILITY', 'status' => 'APPROVED', 'components' => $built['payload']['components'], 'variables' => $built['variables']]);
            $def = WhatsAppActions::get($action);
            WhatsappAction::create(['action' => $action, 'whatsapp_template_id' => $t->id, 'active' => true, 'mapping' => TemplateSchema::autoMapping($t, $def['variables']),
                'options' => $action === 'signing_whatsapp' && $flow ? ['flow_id' => self::FLOW_ID] : null]);
        }
        Feature::where('key', 'whatsapp_signing')->update(['default_enabled' => $feature]);
        app(FeatureManager::class)->flush();
        app(WhatsAppService::class)->forget();
    }

    /** Meta aceita mídia e mensagens; cada mensagem ganha um wamid diferente. */
    protected function fakeMeta(array $extra = []): void
    {
        $n = 0;
        $media = 0;
        Http::fake($extra + [
            'graph.facebook.com/v27.0/222/media*' => function () use (&$media) {
                $media++;

                return Http::response(['id' => "MIDIA{$media}"]);
            },
            'graph.facebook.com/v27.0/222/messages*' => function (HttpRequest $r) use (&$n) {
                $n++;
                $this->sent[] = $r->data();

                return Http::response(['messaging_product' => 'whatsapp', 'contacts' => [['input' => $r['to'], 'wa_id' => '5511987654321']], 'messages' => [['id' => "wamid.OUT{$n}"]]]);
            },
        ]);
    }

    protected function sender(): User
    {
        return User::factory()->create(['account_id' => Account::factory()->create(['plan_id' => Plan::factory()->create(['max_whatsapp_month' => 50])->id])->id]);
    }

    /** Envelope com um documento e uma pessoa que assina pelo WhatsApp (nada enviado ainda). */
    protected function draft(User $sender, array $recipient = []): Envelope
    {
        $response = $this->actingAs($sender)->post(route('envelopes.store'))->assertRedirect();
        $env = Envelope::findOrFail(basename(dirname(parse_url($response->headers->get('Location'), PHP_URL_PATH))));
        $this->postJson(route('documents.store', $env), ['files' => [$this->fixturePdf()]])->assertOk();
        $this->put(route('envelopes.update', $env), ['subject' => 'Contrato de locação', 'recipients' => [array_replace([
            'type' => 'signer', 'name' => 'Maria Teste', 'email' => null, 'phone' => '(11) 98765-4321', 'channel' => 'whatsapp', 'auth_methods' => ['whatsapp_sign'], 'routing_order' => 1,
        ], $recipient)]])->assertSessionHasNoErrors();

        return $env->fresh(['documents', 'recipients']);
    }

    protected function signedPost(array $payload)
    {
        $body = json_encode($payload);

        return $this->call('POST', route('webhooks.whatsapp'), [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_X_HUB_SIGNATURE_256' => 'sha256='.hash_hmac('sha256', $body, self::SECRET)], $body);
    }

    /** Webhook "messages" com uma mensagem que chega ao número. */
    protected function incoming(array $message, string $profile = 'Maria'): void
    {
        $this->signedPost(['object' => 'whatsapp_business_account', 'entry' => [['id' => '111', 'changes' => [['field' => 'messages', 'value' => [
            'messaging_product' => 'whatsapp',
            'contacts' => [['wa_id' => '5511987654321', 'profile' => ['name' => $profile]]],
            'messages' => [$message + ['from' => '5511987654321', 'timestamp' => (string) now()->timestamp]],
        ]]]]]])->assertOk();
    }

    protected function click(string $context, string $payload, string $id): void
    {
        $this->incoming(['id' => $id, 'type' => 'button', 'context' => ['from' => '15551234567', 'id' => $context], 'button' => ['text' => 'Assinar', 'payload' => $payload]]);
    }

    protected function flowAnswer(string $context, string $token, string $cpf, bool $accept, string $id): void
    {
        $this->incoming(['id' => $id, 'type' => 'interactive', 'context' => ['id' => $context], 'interactive' => ['type' => 'nfm_reply', 'nfm_reply' => [
            'name' => 'flow', 'body' => 'Sent', 'response_json' => json_encode(['flow_token' => $token, 'cpf' => $cpf, 'aceite' => $accept]),
        ]]]);
    }

    /** wamid da última mensagem enviada de uma ação. */
    protected function wamid(string $action): string
    {
        return (string) WhatsappMessage::where('action', $action)->latest('id')->value('wamid');
    }

    protected function lastSent(): array
    {
        return end($this->sent) ?: [];
    }

    /** A Meta responde 503 enquanto $down for verdadeiro (ou por esse número de vezes, para o modelo $only). */
    protected function metaThatFails(bool|int &$down, ?string $only = null): void
    {
        $this->fakeMeta(['graph.facebook.com/v27.0/222/messages*' => function (HttpRequest $r) use (&$down, $only) {
            if ($down && ($only === null || ($r['template']['name'] ?? '') === $only)) {
                $down = is_int($down) ? $down - 1 : $down;

                return Http::response(['error' => ['code' => 131016, 'message' => 'Service unavailable']], 503);
            }
            $this->sent[] = $r->data();

            return Http::response(['contacts' => [['wa_id' => '5511987654321']], 'messages' => [['id' => 'wamid.OUT'.(count($this->sent) + 1)]]]);
        }]);
    }

    // ---------------------------------------------------------------- modelos

    public function test_template_with_document_header_and_quick_replies_is_built_and_sent_with_the_pdf(): void
    {
        $built = TemplateBuilder::build(['name' => 'odsign_assinar_v3', 'language' => 'pt_BR'] + WhatsAppActions::recommended()['odsign_assinar_v3'], '4::h');
        // Nenhum recomendado de Utilidade diz "código" (a Meta lê como código de acesso) nem "certificado" (o nome é comprovante).
        foreach (WhatsAppActions::recommended() as $name => $r) {
            $this->assertSame([], TemplateBuilder::problems($r), $name);
            $this->assertStringNotContainsString('certificado', mb_strtolower((string) ($r['body'] ?? '')), $name);
        }
        // O pedido de assinatura não fala em código, CPF, confirmação nem lei: a Meta recusou o _v2 por isso (o aceite está no Flow).
        $this->assertDoesNotMatchRegularExpression('/c[óo]digo|cpf|confirm|verific|mp 2/iu', $built['payload']['components'][1]['text'].$built['payload']['components'][2]['text']);
        $this->assertSame(['type' => 'HEADER', 'format' => 'DOCUMENT', 'example' => ['header_handle' => ['4::h']]], $built['payload']['components'][0]);
        $this->assertSame('BUTTONS', $built['payload']['components'][3]['type']);
        // Resposta rápida e link juntos não abrem no WhatsApp Desktop.
        $this->assertArrayHasKey('button_text', TemplateBuilder::problems(['category' => 'UTILITY', 'body' => 'Olá, {{nome}}. Documento para assinar no ODSign.', 'quick_replies' => ['Sim'], 'button_text' => 'Abrir']));

        $t = new WhatsappTemplate(['name' => 'odsign_assinar_v3', 'language' => 'pt_BR', 'category' => 'UTILITY', 'status' => 'APPROVED', 'components' => $built['payload']['components'], 'variables' => $built['variables']]);
        $def = WhatsAppActions::get('signing_whatsapp');
        $mapping = TemplateSchema::autoMapping($t, $def['variables']);
        $this->assertSame([], TemplateSchema::issues($t, 'UTILITY', $def['variables'], $mapping, $def));
        // Um modelo de convite (texto e link) não serve para a assinatura pelo WhatsApp, e o contrário também não.
        $invite = new WhatsappTemplate(['category' => 'UTILITY', 'components' => TemplateBuilder::build(['name' => 'c', 'language' => 'pt_BR'] + WhatsAppActions::recommended()['odsign_convite_v2'])['payload']['components']]);
        $this->assertContains('O modelo precisa ter o documento (PDF) no cabeçalho.', TemplateSchema::issues($invite, 'UTILITY', $def['variables'], [], $def));
        $this->assertContains('O cabeçalho do modelo precisa ser de texto.', TemplateSchema::issues($t, 'UTILITY', WhatsAppActions::get('signing_invite')['variables'], $mapping, WhatsAppActions::get('signing_invite')));

        $components = TemplateSchema::components($t, $mapping, ['nome' => 'Maria', 'remetente' => 'João', 'documento' => 'Contrato', 'verificacao' => 'ABC', 'prazo' => '30/12/2026'],
            ['document' => ['id' => 'MIDIA1', 'filename' => 'contrato.pdf'], 'replies' => ['odsign_assinar', 'odsign_recusar']]);
        $this->assertSame(['type' => 'header', 'parameters' => [['type' => 'document', 'document' => ['id' => 'MIDIA1', 'filename' => 'contrato.pdf']]]], $components[0]);
        $this->assertSame(['type' => 'button', 'sub_type' => 'quick_reply', 'index' => '1', 'parameters' => [['type' => 'payload', 'payload' => 'odsign_recusar']]], $components[3]);
    }

    /** Modelo como a Meta devolve na sincronização: parâmetros numerados, sem a correspondência guardada pelo app. */
    protected function synced(string $name, string $body): WhatsappTemplate
    {
        return WhatsappTemplate::create(['meta_id' => (string) crc32($name.$body), 'name' => $name, 'language' => 'pt_BR', 'category' => 'UTILITY', 'status' => 'APPROVED', 'parameter_format' => 'POSITIONAL', 'components' => [
            ['type' => 'HEADER', 'format' => 'DOCUMENT', 'example' => ['header_handle' => ['https://scontent.whatsapp.net/exemplo.pdf?oh=1']]],
            ['type' => 'BODY', 'text' => $body],
            ['type' => 'FOOTER', 'text' => 'ODSign'],
        ] + (str_starts_with($name, 'odsign_assinar') || str_contains($name, 'assinatura') ? [3 => ['type' => 'BUTTONS', 'buttons' => [['type' => 'QUICK_REPLY', 'text' => 'Assinar'], ['type' => 'QUICK_REPLY', 'text' => 'Recusar']]]] : [])]);
    }

    public function test_synced_signing_template_without_saved_variables_is_mapped_right(): void
    {
        // Produção, 11/12/2026: o odsign_assinar veio da sincronização sem a correspondência, e o palpite deixava o
        // remetente e o código do documento em branco (associados à mão com o nome e o assunto).
        $def = WhatsAppActions::get('signing_whatsapp');
        // O aprovado com o texto de antes de 23/12/2026 vale até a Meta aprovar o novo.
        $text = 'Olá, {{1}}. {{2}} enviou o documento *{{3}}* para você assinar. Código de verificação: {{4}}. Ao tocar em Assinar e confirmar com o seu CPF, você assina este documento eletronicamente, nos termos da MP 2.200-2/2001. Prazo: {{5}}. A confirmação abre no celular.';
        $expected = ['body.1' => 'nome', 'body.2' => 'remetente', 'body.3' => 'documento', 'body.4' => 'verificacao', 'body.5' => 'prazo'];
        $this->assertSame($expected, TemplateSchema::autoMapping($this->synced('odsign_assinar', $text), $def['variables']));
        // Com outro nome (sem o recomendado de referência), o palpite pelo texto chega ao mesmo resultado.
        $this->assertSame($expected, TemplateSchema::autoMapping($this->synced('minha_assinatura', $text), $def['variables']));
        $new = TemplateBuilder::positional(WhatsAppActions::recommended()['odsign_assinar_v3']['body'])[0];
        $this->assertSame(['body.1' => 'nome', 'body.2' => 'documento', 'body.3' => 'remetente', 'body.4' => 'prazo'], TemplateSchema::autoMapping($this->synced('odsign_assinar_v3', $new), $def['variables']));
        // Nas ações de código, "código de verificação" continua sendo o código.
        $code = new WhatsappTemplate(['category' => 'UTILITY', 'components' => [['type' => 'BODY', 'text' => 'Olá, {{1}}. Seu código de verificação é {{2}}. Não compartilhe.']]]);
        $this->assertSame(['body.1' => 'nome', 'body.2' => 'codigo'], TemplateSchema::autoMapping($code, WhatsAppActions::get('signing_code')['variables']));
    }

    public function test_changed_template_text_maps_the_actions_again(): void
    {
        // Produção, 11/12/2026: o odsign_assinado foi refeito (a Meta recusou o texto com o código) e a ação seguiu com o
        // {{3}} do texto antigo (o código do documento) no lugar de quem enviou.
        $def = WhatsAppActions::get('signing_whatsapp_signed');
        $t = $this->synced('odsign_assinado', 'Olá, {{1}}. O documento *{{2}}* foi assinado por todos os participantes. Segue a via assinada. Código de verificação: {{3}}. Confira em verificar.odsign.com.br.');
        $action = WhatsappAction::create(['action' => 'signing_whatsapp_signed', 'whatsapp_template_id' => $t->id, 'active' => true, 'mapping' => TemplateSchema::autoMapping($t, $def['variables'])]);
        $this->assertSame('verificacao', $action->mapping['body.3']);

        $service = app(WhatsAppService::class);
        // A releitura com o mesmo texto (o link do PDF de exemplo muda a cada leitura) não mexe na associação.
        $same = $t->components;
        $same[0]['example']['header_handle'] = ['https://scontent.whatsapp.net/exemplo.pdf?oh=2'];
        $service->upsertTemplate(['id' => $t->meta_id, 'name' => $t->name, 'language' => 'pt_BR', 'status' => 'APPROVED', 'category' => 'UTILITY', 'components' => $same]);
        $this->assertSame('verificacao', $action->fresh()->mapping['body.3']);

        $new = $t->components;
        $new[1]['text'] = TemplateBuilder::positional(WhatsAppActions::recommended()['odsign_assinado']['body'])[0];
        $service->upsertTemplate(['id' => $t->meta_id, 'name' => $t->name, 'language' => 'pt_BR', 'status' => 'APPROVED', 'category' => 'UTILITY', 'components' => $new]);
        $this->assertSame(['body.1' => 'nome', 'body.2' => 'documento', 'body.3' => 'remetente'], $action->fresh()->mapping);
        $this->assertSame([], TemplateSchema::issues($t->fresh(), 'UTILITY', $def['variables'], $action->fresh()->mapping, $def));
    }

    public function test_pdf_goes_to_the_meta_as_multipart_not_json(): void
    {
        // Produção, 11/12/2026: o Content-Type do JSON ficava no envio do arquivo e a Meta respondia "The parameter
        // messaging_product is required"; o pedido com o PDF caía sempre para o convite com link.
        $this->ready();
        $this->fakeMeta();
        $this->post(route('envelopes.send', $this->draft($this->sender())))->assertSessionHasNoErrors();
        Http::assertSent(fn (HttpRequest $r) => str_contains($r->url(), '/222/media') && $r->isMultipart() && ! $r->isJson()
            && str_contains($r->body(), 'name="messaging_product"') && str_contains($r->body(), 'application/pdf'));
        $this->assertSame('odsign_assinar_v3', $this->lastSent()['template']['name']);
    }

    public function test_the_action_needs_the_flow_and_the_option_only_shows_when_everything_is_ready(): void
    {
        $this->ready(feature: false, flow: false);
        $wa = app(WhatsAppService::class);
        $this->assertContains('Informe o ID do Flow de confirmação (CPF e aceite), publicado na Meta.', $wa->status('signing_whatsapp')['issues']);
        $account = $this->sender()->account;
        $this->assertFalse(app(EnvelopeService::class)->authOptions($account)['whatsapp_sign']['available']);

        WhatsappAction::find('signing_whatsapp')->update(['options' => ['flow_id' => self::FLOW_ID]]);
        $wa->forget();
        $this->assertTrue($wa->ready('signing_whatsapp'));
        // Funcionalidade nova nasce desligada.
        $this->assertSame('não está liberada para a sua conta.', app(EnvelopeService::class)->authOptions($account)['whatsapp_sign']['reason']);
        Feature::where('key', 'whatsapp_signing')->update(['default_enabled' => true]);
        app(FeatureManager::class)->flush();
        $this->assertTrue(app(EnvelopeService::class)->authOptions($account)['whatsapp_sign']['available']);
    }

    public function test_superadmin_saves_the_flow_id_of_the_signing_action(): void
    {
        $this->ready(flow: false);
        $sa = User::factory()->superadmin()->create();
        $a = WhatsappAction::find('signing_whatsapp');
        $this->actingAs($sa)->put(route('superadmin.whatsapp.actions.update', 'signing_whatsapp'), ['template_id' => $a->whatsapp_template_id, 'active' => true, 'flow_id' => 'abc'])->assertSessionHasErrors('flow_id');
        $this->put(route('superadmin.whatsapp.actions.update', 'signing_whatsapp'), ['template_id' => $a->whatsapp_template_id, 'active' => true, 'flow_id' => self::FLOW_ID])->assertSessionHas('success', 'Ação salva e pronta para enviar.');
        $this->assertSame(self::FLOW_ID, $a->fresh()->option('flow_id'));
    }

    public function test_existing_draft_flow_is_published_and_reused(): void
    {
        $this->ready(flow: false);
        Http::fake([
            'graph.facebook.com/v27.0/111/flows*' => Http::response(['data' => [['id' => '555', 'name' => 'outro', 'status' => 'PUBLISHED'], ['id' => '888000', 'name' => 'odsign_confirmar', 'status' => 'DRAFT'],
                ['id' => '666000', 'name' => 'odsign_confirmar_documento', 'status' => 'PUBLISHED'], ['id' => '777000', 'name' => 'odsign_confirmar_documento_foto', 'status' => 'DRAFT']]]),
            'graph.facebook.com/v27.0/888000/publish*' => Http::response(['success' => true]),
            'graph.facebook.com/v27.0/777000/publish*' => Http::response(['success' => true]),
        ]);
        $this->assertSame('888000', app(WhatsAppService::class)->ensureSigningFlow());
        $this->assertSame(['888000', '777000'], [WhatsappAction::find('signing_whatsapp')->option('flow_id'), WhatsappAction::find('signing_whatsapp')->option('flow_document_id')]);
        Http::assertSentCount(3);
        // Com os IDs gravados, não chama a Meta de novo.
        app(WhatsAppService::class)->ensureSigningFlow();
        Http::assertSentCount(3);
    }

    /** A conta da Meta mudou: os Flows guardados são de outra conta, saem da ação e os recomendados voltam a criá-los. */
    public function test_sync_drops_the_flows_that_are_not_in_the_account(): void
    {
        $this->ready();
        $action = WhatsappAction::find('signing_whatsapp');
        $action->update(['options' => ['flow_id' => self::FLOW_ID, 'flow_document_id' => '777000']]);
        $templates = WhatsappTemplate::all()->map(fn ($t) => ['id' => $t->meta_id, 'name' => $t->name, 'language' => 'pt_BR', 'category' => 'UTILITY', 'status' => 'APPROVED', 'components' => $t->components])->all();
        $flows = fn ($r) => Http::response(['error' => ['message' => 'indisponível', 'code' => 1]], 500);
        Http::fake([
            'graph.facebook.com/v27.0/111/message_templates*' => Http::response(['data' => $templates]),
            'graph.facebook.com/v27.0/111/flows*' => function ($r) use (&$flows) {
                return $flows($r);
            },
        ]);
        $wa = app(WhatsAppService::class);

        // Sem a lista da Meta, os IDs ficam.
        $wa->syncTemplates();
        $this->assertSame([self::FLOW_ID, '777000'], [$action->fresh()->option('flow_id'), $action->fresh()->option('flow_document_id')]);

        // Só sai o que não está na conta.
        $flows = fn ($r) => Http::response(['data' => [['id' => self::FLOW_ID, 'name' => 'odsign_confirmar', 'status' => 'PUBLISHED']]]);
        $wa->syncTemplates();
        $this->assertSame(['flow_id' => self::FLOW_ID], $action->fresh()->options);
        $this->assertTrue($wa->ready('signing_whatsapp'));

        // Conta nova, sem Flows: a ação deixa de estar pronta até criá-los de novo.
        $flows = fn ($r) => Http::response($r->method() === 'GET' ? ['data' => []] : ['id' => '999000', 'success' => true, 'validation_errors' => []]);
        $wa->syncTemplates();
        $this->assertFalse($wa->ready('signing_whatsapp'));
        $this->assertSame('999000', $wa->ensureSigningFlow());
        $this->assertTrue($wa->ready('signing_whatsapp'));
    }

    public function test_flow_with_validation_errors_is_reported_and_not_saved(): void
    {
        $this->ready(flow: false);
        Http::fake(['graph.facebook.com/v27.0/111/flows*' => fn (HttpRequest $r) => $r->method() === 'GET' ? Http::response(['data' => []])
            : Http::response(['id' => '999', 'success' => true, 'validation_errors' => [['error' => 'INVALID_PROPERTY', 'message' => 'Propriedade inválida']]])]);
        try {
            app(WhatsAppService::class)->ensureSigningFlow();
            $this->fail('deveria recusar');
        } catch (MetaApiException $e) {
            $this->assertStringContainsString('Propriedade inválida', $e->getMessage());
        }
        $this->assertNull(WhatsappAction::find('signing_whatsapp')->option('flow_id'));
    }

    // ---------------------------------------------------------------- envio

    public function test_send_rules_of_the_whatsapp_signing(): void
    {
        $this->ready();
        $this->fakeMeta();
        $sender = $this->sender();
        $env = $this->draft($sender, ['channel' => 'email', 'email' => 'maria@teste.test', 'phone' => null]);
        $this->assertContains('A assinatura pelo WhatsApp de Maria Teste exige o WhatsApp como forma de envio.', app(EnvelopeService::class)->sendErrors($env));

        $env = $this->draft($sender);
        $this->assertSame([], app(EnvelopeService::class)->sendErrors($env));
        $this->assertTrue($env->recipients[0]->requiresTaxId(), 'o CPF é obrigatório neste modo');
        $this->assertSame(['whatsapp_sign'], Recipient::normalizeAuth(['link', 'whatsapp_sign', 'signature']));

        $this->postJson(route('documents.store', $env), ['files' => [$this->fixturePdf('anexo.pdf')]])->assertOk();
        $this->assertContains('A assinatura pelo WhatsApp aceita um documento só no envelope.', app(EnvelopeService::class)->sendErrors($env->fresh()));
    }

    public function test_full_signature_by_whatsapp_from_the_pdf_to_the_signed_document(): void
    {
        $this->ready();
        $this->fakeMeta();
        $sender = $this->sender();
        $env = $this->draft($sender);
        $this->post(route('envelopes.send', $env))->assertSessionHasNoErrors();

        // 1. O pedido: o PDF subiu para a Meta e foi no cabeçalho do modelo, com os dois botões e o código do PDF.
        $signing = WhatsappSigning::sole();
        // O PDF guardado no envelope (o upload pode normalizá-lo com o qpdf), que é o que vai na conversa.
        $sha = hash('sha256', app(DocumentStorage::class)->get($env->documents[0]->pdf_path));
        $this->assertSame($env->documents[0]->sha256, $sha);
        $this->assertSame([$sha, 'MIDIA1', 'sent'], [$signing->pdf_sha256, $signing->media_id, $signing->status]);
        $request = $this->lastSent();
        $this->assertSame(['odsign_assinar_v3', '+551187654321'], [$request['template']['name'], $request['to']]);
        $this->assertSame(['id' => 'MIDIA1', 'filename' => 'contrato.pdf'], $request['template']['components'][0]['parameters'][0]['document']);
        $this->assertSame(['odsign_assinar', 'odsign_recusar'], collect($request['template']['components'])->where('sub_type', 'quick_reply')->pluck('parameters.0.payload')->values()->all());
        $this->assertNotContains(strtoupper(substr($sha, 0, 12)), collect($request['template']['components'][1]['parameters'])->pluck('text')->all(), 'sem o código que não se confere em lugar nenhum');
        $this->assertFalse(WhatsappMessage::where('action', 'signing_invite')->exists(), 'sem o convite com link');
        $this->assertTrue(AuditEvent::where('envelope_id', $env->id)->where('action', 'whatsapp_signing_sent')->where('document_sha256', $sha)->exists());

        // "Lida" vai para a trilha, uma vez.
        $this->signedPost(['object' => 'whatsapp_business_account', 'entry' => [['changes' => [['field' => 'messages', 'value' => ['statuses' => [['id' => $this->wamid('signing_whatsapp'), 'status' => 'read', 'timestamp' => (string) now()->timestamp]]]]]]]]);
        $this->assertSame(1, AuditEvent::where('envelope_id', $env->id)->where('action', 'whatsapp_signing_read')->count());

        // 2. Assinar: abre o Flow com o ID configurado e um token da sessão.
        $this->click($this->wamid('signing_whatsapp'), 'odsign_assinar', 'wamid.IN1');
        $flow = $this->lastSent();
        $this->assertSame(['interactive', 'flow', self::FLOW_ID, 'CONFIRMAR', 'wamid.IN1'], [$flow['type'], $flow['interactive']['type'], $flow['interactive']['action']['parameters']['flow_id'],
            $flow['interactive']['action']['parameters']['flow_action_payload']['screen'], $flow['context']['message_id']]);
        $token = $flow['interactive']['action']['parameters']['flow_token'];
        $this->assertSame(['confirming', 'Maria', '5511987654321'], [$signing->fresh()->status, $signing->fresh()->click_profile, $signing->fresh()->click_from]);

        // 3. Resposta do Flow com outro token (de uma confirmação antiga): não assina, e a pessoa fica sabendo.
        $this->flowAnswer($this->wamid('signing_whatsapp_flow'), 'token-errado', '529.982.247-25', true, 'wamid.IN2');
        $this->assertSame('sent', $env->recipients[0]->fresh()->status);
        $this->assertStringStartsWith('Esta confirmação não vale mais.', $this->lastSent()['text']['body']);

        // 4. CPF e aceite: assina, conclui e manda o PDF assinado na conversa.
        $this->flowAnswer($this->wamid('signing_whatsapp_flow'), $token, '52998224725', true, 'wamid.IN3');
        $r = $env->recipients[0]->fresh();
        $this->assertSame(['completed', '52998224725', null], [$r->status, $r->tax_id, $r->signed_ip]);
        $this->assertStringContainsString('wamid.IN3', $r->signed_user_agent);
        $this->assertSame('completed', $env->fresh()->status);
        $this->assertSame('signed', $signing->fresh()->status);
        $this->assertTrue($r->signedByWhatsApp());
        $this->assertStringContainsString('toque em Assinar', $r->authEvidence());
        $this->assertStringContainsString('Documento enviado pelo WhatsApp', $r->methodLabel());
        // Com a conversa aberta pela confirmação, o documento assinado vai como mensagem comum (sem modelo: a Meta não cobra).
        $signed = collect($this->sent)->firstWhere('type', 'document');
        $this->assertNotNull($signed, 'o documento assinado volta na conversa');
        $this->assertSame('MIDIA2', $signed['document']['id']);
        $this->assertStringContainsString('assinado por todos', $signed['document']['caption']);
        $this->assertNull(collect($this->sent)->firstWhere('template.name', 'odsign_assinado'), 'sem o modelo pago');
        $this->assertFalse(WhatsappMessage::where('action', 'signing_whatsapp_document')->sole()->counts_quota);
        $this->assertFalse(WhatsappMessage::where('action', 'envelope_completed')->exists(), 'sem o aviso com link para quem assinou pelo WhatsApp');
        foreach (['whatsapp_signing_clicked', 'consented', 'tax_id_informed', 'signed', 'completed'] as $action) {
            $event = AuditEvent::where('envelope_id', $env->id)->where('action', $action)->sole();
            $this->assertSame([null, null], [$event->ip, $event->user_agent], "{$action}: quem chama é o servidor da Meta, não a pessoa");
        }

        // 5. A Meta reenvia o mesmo webhook, ou a pessoa toca de novo em Assinar: nada muda, só a resposta curta.
        $before = WhatsappMessage::count();
        $this->flowAnswer($this->wamid('signing_whatsapp_flow'), $token, '52998224725', true, 'wamid.IN3');
        $this->assertSame($before, WhatsappMessage::count());
        $this->click(WhatsappMessage::where('action', 'signing_whatsapp')->value('wamid'), 'odsign_assinar', 'wamid.IN4');
        $this->assertSame('Você já assinou este documento.', $this->lastSent()['text']['body']);
    }

    /** O remetente corrige a pessoa do envelope e envia de novo. */
    protected function correct(User $sender, Envelope $env, array $person): void
    {
        $this->actingAs($sender)->post(route('envelopes.correct', $env))->assertSessionHasNoErrors();
        $this->put(route('envelopes.update', $env), ['send' => true, 'subject' => $env->subject, 'recipients' => [array_replace([
            'id' => $env->recipients[0]->id, 'type' => 'signer', 'name' => 'Maria Teste', 'email' => null, 'phone' => '(11) 98765-4321', 'channel' => 'whatsapp', 'auth_methods' => ['whatsapp_sign'], 'routing_order' => 1,
        ], $person)]])->assertSessionHasNoErrors();
        auth()->logout();
    }

    protected function readReceipt(string $wamid): void
    {
        $this->signedPost(['object' => 'whatsapp_business_account', 'entry' => [['changes' => [['field' => 'messages', 'value' => ['statuses' => [['id' => $wamid, 'status' => 'read', 'timestamp' => (string) now()->timestamp]]]]]]]]);
    }

    public function test_after_the_phone_is_corrected_only_the_new_number_answers(): void
    {
        $this->ready();
        $this->fakeMeta();
        $env = $this->draft($sender = $this->sender());
        $this->post(route('envelopes.send', $env))->assertSessionHasNoErrors();
        $first = $this->wamid('signing_whatsapp');
        // No primeiro número, a confirmação e os motivos da recusa ficam abertos.
        $this->click($first, 'odsign_assinar', 'wamid.IN1');
        [$confirmation, $token] = [$this->wamid('signing_whatsapp_flow'), $this->lastSent()['interactive']['action']['parameters']['flow_token']];
        $this->click($first, 'odsign_recusar', 'wamid.IN2');
        [$reasons, $reason] = [$this->wamid('signing_whatsapp_reply'), $this->lastSent()['interactive']['action']['buttons'][0]['reply']['id']];

        $this->correct($sender, $env, ['phone' => '(21) 97777-6666']);
        $second = $this->wamid('signing_whatsapp');
        $this->assertSame('+552177776666', $this->lastSent()['to']);
        $trail = AuditEvent::where('envelope_id', $env->id)->count();

        $this->flowAnswer($confirmation, $token, '529.982.247-25', true, 'wamid.IN3');
        $this->incoming(['id' => 'wamid.IN4', 'type' => 'interactive', 'context' => ['id' => $reasons], 'interactive' => ['type' => 'button_reply', 'button_reply' => ['id' => $reason, 'title' => 'x']]]);
        $this->click($first, 'odsign_assinar', 'wamid.IN5');
        $this->readReceipt($first);
        $answers = array_slice($this->sent, -3);
        $this->assertSame(['+551187654321'], array_values(array_unique(array_column($answers, 'to'))), 'a resposta vai para quem tocou, nunca para o número novo');
        $this->assertSame(['Este pedido de assinatura não vale mais.'], array_values(array_unique(array_map(fn ($m) => $m['text']['body'], $answers))));
        $this->assertSame(['sent', 'sent'], [$env->fresh()->status, $env->recipients[0]->fresh()->status]);
        $this->assertSame($trail, AuditEvent::where('envelope_id', $env->id)->count(), 'nada do número antigo entra na trilha');
        $this->assertNull(WhatsappSigning::sole()->read_at);

        // O número novo lê, toca em Assinar, confirma e conclui.
        $this->readReceipt($second);
        $this->click($second, 'odsign_assinar', 'wamid.IN6');
        $this->flowAnswer($this->wamid('signing_whatsapp_flow'), $this->lastSent()['interactive']['action']['parameters']['flow_token'], '529.982.247-25', true, 'wamid.IN7');
        $this->assertSame('completed', $env->fresh()->status);
        $this->assertSame(1, AuditEvent::where('envelope_id', $env->id)->where('action', 'whatsapp_signing_read')->count());
        $this->assertSame('+552177776666', collect($this->sent)->firstWhere('type', 'document')['to']);
    }

    public function test_the_confirmation_shows_the_role_and_the_one_opened_before_the_correction_is_not_accepted(): void
    {
        $this->ready();
        $this->fakeMeta();
        $env = $this->draft($sender = $this->sender(), ['sign_as' => ['witness']]);
        $this->post(route('envelopes.send', $env))->assertSessionHasNoErrors();
        $request = $this->wamid('signing_whatsapp');
        $this->click($request, 'odsign_assinar', 'wamid.IN1');
        $this->assertStringStartsWith('Para assinar *Contrato de locação* como testemunha, confirme o seu CPF', $this->lastSent()['interactive']['body']['text']);
        [$confirmation, $token] = [$this->wamid('signing_whatsapp_flow'), $this->lastSent()['interactive']['action']['parameters']['flow_token']];

        $this->correct($sender, $env, ['sign_as' => ['surety']]);
        $this->flowAnswer($confirmation, $token, '529.982.247-25', true, 'wamid.IN2');
        $this->assertStringStartsWith('Esta confirmação não vale mais.', $this->lastSent()['text']['body']);
        $this->assertSame('sent', $env->fresh()->status);

        // O mesmo celular segue com o pedido que já tem na conversa e confirma no papel atual.
        $this->click($request, 'odsign_assinar', 'wamid.IN3');
        $this->assertStringStartsWith('Para assinar *Contrato de locação* como fiador, confirme o seu CPF', $this->lastSent()['interactive']['body']['text']);
        $this->flowAnswer($this->wamid('signing_whatsapp_flow'), $this->lastSent()['interactive']['action']['parameters']['flow_token'], '529.982.247-25', true, 'wamid.IN4');
        $this->assertSame('completed', $env->fresh()->status);
        $this->assertStringContainsString('como fiador', AuditEvent::where('envelope_id', $env->id)->where('action', 'signed')->value('description'));
    }

    public function test_a_correction_that_changes_nothing_for_the_person_keeps_the_open_confirmation(): void
    {
        $this->ready();
        $this->fakeMeta();
        $env = $this->draft($sender = $this->sender());
        $this->post(route('envelopes.send', $env))->assertSessionHasNoErrors();
        $this->click($this->wamid('signing_whatsapp'), 'odsign_assinar', 'wamid.IN1');
        [$confirmation, $token] = [$this->wamid('signing_whatsapp_flow'), $this->lastSent()['interactive']['action']['parameters']['flow_token']];
        $this->correct($sender, $env, []);
        $this->flowAnswer($confirmation, $token, '529.982.247-25', true, 'wamid.IN2');
        $this->assertSame('completed', $env->fresh()->status);
    }

    public function test_signed_document_goes_by_the_template_when_the_conversation_is_closed(): void
    {
        $this->ready();
        $this->fakeMeta();
        $env = $this->draft($this->sender(), ['name' => 'Ana Primeira', 'routing_order' => 1]);
        // Uma segunda pessoa (pelo link) que só assina dois dias depois: a conversa da primeira já fechou.
        $env->update(['signing_order_enabled' => true]);
        $second = $env->recipients()->create(['type' => 'signer', 'name' => 'Bruno Segundo', 'email' => 'bruno@example.com', 'routing_order' => 2, 'auth_methods' => ['link'], 'status' => 'created', 'account_id' => $env->account_id]);
        $this->post(route('envelopes.send', $env))->assertSessionHasNoErrors();
        $this->click($this->wamid('signing_whatsapp'), 'odsign_assinar', 'wamid.IN1');
        $token = $this->lastSent()['interactive']['action']['parameters']['flow_token'];
        $this->flowAnswer($this->wamid('signing_whatsapp_flow'), $token, '52998224725', true, 'wamid.IN2');
        $this->assertSame('signed', $env->recipients()->where('name', 'Ana Primeira')->value('status'));

        $this->travel(2)->days();
        $second = $second->fresh();
        app(SigningService::class)->finish($second->setRelation('envelope', $env->fresh()));
        $this->assertSame('completed', $env->fresh()->status);
        $signed = collect($this->sent)->firstWhere('template.name', 'odsign_assinado');
        $this->assertNotNull($signed, 'conversa fechada: vai o modelo');
        $this->assertNull(collect($this->sent)->firstWhere('type', 'document'));
    }

    /** Com a Meta oscilando, o documento assinado que saiu na terceira tentativa conta uma vez na cota. */
    public function test_signed_document_tried_again_counts_once(): void
    {
        $this->ready();
        $down = 2;
        $this->metaThatFails($down, 'odsign_assinado');
        $env = $this->draft($this->sender(), ['name' => 'Ana Primeira', 'routing_order' => 1]);
        $env->update(['signing_order_enabled' => true]);
        $second = $env->recipients()->create(['type' => 'signer', 'name' => 'Bruno Segundo', 'email' => 'bruno@example.com', 'routing_order' => 2, 'auth_methods' => ['link'], 'status' => 'created', 'account_id' => $env->account_id]);
        $this->post(route('envelopes.send', $env))->assertSessionHasNoErrors();
        $this->click($this->wamid('signing_whatsapp'), 'odsign_assinar', 'wamid.IN1');
        $this->flowAnswer($this->wamid('signing_whatsapp_flow'), $this->lastSent()['interactive']['action']['parameters']['flow_token'], '52998224725', true, 'wamid.IN2');
        $before = WhatsappMessage::countingQuota($env->account_id)->count();
        $this->travel(2)->days();
        $this->useQueue();
        app(SigningService::class)->finish($second->fresh()->setRelation('envelope', $env->fresh()));
        for ($i = 0; $i < 6; $i++) {
            $this->work();
            $this->travel(3)->minutes();
        }
        $this->assertSame([0, 1, 1], [$down, collect($this->sent)->where('template.name', 'odsign_assinado')->count(), WhatsappMessage::countingQuota($env->account_id)->count() - $before]);
    }

    /** Foto de documento como a câmera manda (cartão claro com texto sobre a mesa escura). */
    protected function cardJpeg(bool $dark = false): string
    {
        [$w, $h] = [1200, 760];
        $im = imagecreatetruecolor($w, $h);
        imagefill($im, 0, 0, imagecolorallocate($im, 40, 38, 36));
        if (! $dark) {
            imagefilledrectangle($im, 54, 34, $w - 54, $h - 34, imagecolorallocate($im, 214, 232, 214));
            $ink = imagecolorallocate($im, 25, 30, 40);
            imagefilledrectangle($im, 100, 140, 360, 560, imagecolorallocate($im, 110, 110, 115));
            mt_srand(3);
            for ($y = 110; $y < $h - 90; $y += 42) {
                for ($x = 400; $x < $w - 100; $x += mt_rand(22, 40)) {
                    imagefilledrectangle($im, $x, $y, $x + mt_rand(8, 18), $y + mt_rand(14, 22), $ink);
                }
            }
        } else {
            imagefill($im, 0, 0, imagecolorallocate($im, 8, 8, 8));
        }
        ob_start();
        imagejpeg($im, null, 90);

        return (string) ob_get_clean();
    }

    /** Meta: a mídia das fotos do Flow (GET /{id} dá o endereço; o endereço dá o arquivo). */
    protected function fakeMedia(array $photos): array
    {
        $routes = [];
        foreach ($photos as $id => $bytes) {
            $routes["graph.facebook.com/v27.0/{$id}*"] = Http::response(['url' => "https://lookaside.fbsbx.com/whatsapp_business/attachments/?mid={$id}", 'mime_type' => 'image/jpeg', 'file_size' => strlen($bytes), 'id' => (string) $id]);
            $routes["lookaside.fbsbx.com/whatsapp_business/attachments/?mid={$id}*"] = Http::response($bytes, 200, ['Content-Type' => 'image/jpeg']);
        }

        return $routes;
    }

    protected function photoAnswer(string $context, string $token, array $ids, string $id, string $tipo = 'cnh'): void
    {
        $this->incoming(['id' => $id, 'type' => 'interactive', 'context' => ['id' => $context], 'interactive' => ['type' => 'nfm_reply', 'nfm_reply' => [
            'name' => 'flow', 'body' => 'Sent', 'response_json' => json_encode(['flow_token' => $token, 'cpf' => '52998224725', 'tipo' => $tipo, 'aceite' => true,
                'fotos' => array_map(fn ($i) => ['file_name' => "{$i}.jpg", 'mime_type' => 'image/jpeg', 'sha256' => 'x', 'id' => (string) $i], $ids)]),
        ]]]);
    }

    public function test_signature_by_whatsapp_with_the_personal_document_photo_in_the_flow(): void
    {
        $this->ready();
        WhatsappAction::where('action', 'signing_whatsapp')->update(['options' => ['flow_id' => self::FLOW_ID, 'flow_document_id' => '998877665544']]);
        app(WhatsAppService::class)->forget();
        $card = $this->cardJpeg();
        $this->fakeMeta($this->fakeMedia(['100101' => $this->cardJpeg(true), '200101' => $card]));
        $sender = $this->sender();
        $env = $this->draft($sender, ['auth_methods' => ['whatsapp_sign', 'document']]);
        $r = $env->recipients[0];
        $this->assertSame(['document', 'whatsapp_sign'], $r->authMethods());
        $this->post(route('envelopes.send', $env))->assertSessionHasNoErrors();

        // Assinar abre o Flow com a foto (o outro ID, a tela DADOS).
        $this->click($this->wamid('signing_whatsapp'), 'odsign_assinar', 'wamid.IN1');
        $flow = $this->lastSent()['interactive']['action']['parameters'];
        $this->assertSame(['998877665544', 'DADOS'], [$flow['flow_id'], $flow['flow_action_payload']['screen']]);

        // A foto escura volta, com a explicação e sem assinar.
        $this->photoAnswer($this->wamid('signing_whatsapp_flow'), $flow['flow_token'], ['100101'], 'wamid.IN2');
        $this->assertSame('sent', $r->fresh()->status);
        $this->assertStringContainsString('A foto do documento ficou escura', $this->lastSent()['text']['body']);
        $this->assertStringContainsString('tire a foto outra vez', $this->lastSent()['text']['body']);

        // De novo, com uma foto boa (12/12/2026: uma só): assina, com a frente guardada, sem o verso e a origem WhatsApp.
        $this->click($this->wamid('signing_whatsapp'), 'odsign_assinar', 'wamid.IN3');
        $token = $this->lastSent()['interactive']['action']['parameters']['flow_token'];
        $this->photoAnswer($this->wamid('signing_whatsapp_flow'), $token, ['200101'], 'wamid.IN4');
        $r = $r->fresh();
        $this->assertSame('completed', $r->status);
        $docs = $r->identityDocuments()->get()->keyBy('side');
        $this->assertSame(['front'], $docs->keys()->all());
        $this->assertSame(['cnh', 'whatsapp', null], [$docs['front']->document_type, $docs['front']->analysis['capture']['source'], $docs['front']->ip]);
        $this->assertStringContainsString('lado com a foto fotografado pela câmera do celular, no WhatsApp', $r->authEvidence());
        $this->assertTrue(AuditEvent::where('envelope_id', $env->id)->where('action', 'identity_document_captured')->where('description', 'like', '%câmera do WhatsApp%')->exists());

        // Na trilha, a foto do WhatsApp sai um pouco maior, com a câmera do WhatsApp no cabeçalho.
        $html = view('pdf.certificate', ['envelope' => $env->fresh(), 'mode' => 'trail', 'completedAt' => $env->fresh()->completed_at])->render();
        $this->assertStringContainsString('<td class="img wa">', $html);
        $this->assertStringContainsString('fotografado pela câmera do WhatsApp em', $html);
    }

    public function test_photo_ids_are_read_from_the_formats_the_flow_may_send(): void
    {
        $this->assertSame(['11'], SigningFlow::photoIds([['file_name' => 'a.jpg', 'id' => '11']]));
        $this->assertSame(['12'], SigningFlow::photoIds([['media_id' => '12']]));
        $this->assertSame(['13'], SigningFlow::photoIds(['id' => '13', 'file_name' => 'a.jpg']));
        $this->assertSame(['14', '15'], SigningFlow::photoIds('[{"id":"14"},{"id":15}]'));
        $this->assertSame([], SigningFlow::photoIds('texto'));
        $this->assertSame([], SigningFlow::photoIds(null));
    }

    public function test_answer_of_the_old_two_photo_flow_is_still_accepted(): void
    {
        $this->ready();
        WhatsappAction::where('action', 'signing_whatsapp')->update(['options' => ['flow_id' => self::FLOW_ID, 'flow_document_id' => '998877665544']]);
        app(WhatsAppService::class)->forget();
        $card = $this->cardJpeg();
        $this->fakeMeta($this->fakeMedia(['300101' => $card, '300102' => $card]));
        $env = $this->draft($this->sender(), ['auth_methods' => ['whatsapp_sign', 'document']]);
        $r = $env->recipients[0];
        $this->post(route('envelopes.send', $env))->assertSessionHasNoErrors();
        $this->click($this->wamid('signing_whatsapp'), 'odsign_assinar', 'wamid.IN1');
        $token = $this->lastSent()['interactive']['action']['parameters']['flow_token'];

        // Quem abriu o Flow antigo (frente e verso) antes da troca: as duas fotos valem, como antes.
        $this->photoAnswer($this->wamid('signing_whatsapp_flow'), $token, ['300101', '300102'], 'wamid.IN2');
        $r = $r->fresh();
        $this->assertSame('completed', $r->status);
        $this->assertSame(['back', 'front'], $r->identityDocuments()->pluck('side')->sort()->values()->all());
        $this->assertStringContainsString('frente e verso fotografados pela câmera do celular, no WhatsApp', $r->authEvidence());
        // Frente e verso (o Flow antigo): o tamanho de sempre, que cabe as duas lado a lado.
        $html = view('pdf.certificate', ['envelope' => $env->fresh(), 'mode' => 'trail', 'completedAt' => $env->fresh()->completed_at])->render();
        $this->assertStringNotContainsString('class="img wa"', $html);
        $this->assertStringContainsString('fotografado pela câmera do WhatsApp em', $html);
    }

    public function test_the_page_still_needs_front_and_back_of_the_document(): void
    {
        $this->ready();
        WhatsappAction::where('action', 'signing_whatsapp')->update(['options' => ['flow_id' => self::FLOW_ID, 'flow_document_id' => '998877665544']]);
        app(WhatsAppService::class)->forget();
        $this->fakeMeta();
        $env = $this->draft($this->sender(), ['auth_methods' => ['whatsapp_sign', 'document']]);
        $r = $env->recipients[0];
        $this->post(route('envelopes.send', $env))->assertSessionHasNoErrors();
        $r = $r->fresh();
        $r->update(['tax_id' => '52998224725', 'consent_at' => now()]);
        $r->identityDocuments()->create(['envelope_id' => $env->id, 'side' => 'front', 'document_type' => 'cnh', 'path' => 'x', 'sha256' => str_repeat('a', 64), 'width' => 800, 'height' => 500, 'bytes' => 1000, 'analysis' => []]);

        // Pela página (o link de reserva), só a frente não basta.
        try {
            app(SigningService::class)->finish($r->fresh(), origin: ['channel' => 'web']);
            $this->fail('A página assinou só com a frente.');
        } catch (ValidationException $ex) {
            $this->assertStringContainsString('a frente e o verso', $ex->errors()['document'][0]);
        }
        $this->assertNotSame('completed', $r->fresh()->status);
    }

    public function test_document_photo_by_whatsapp_needs_the_flow_published(): void
    {
        $this->ready();
        $this->fakeMeta();
        $env = $this->draft($this->sender(), ['auth_methods' => ['whatsapp_sign', 'document']]);
        $status = $env->status;
        $this->post(route('envelopes.send', $env))->assertSessionHasErrors();
        $this->assertSame($status, $env->fresh()->status);
    }

    public function test_whatsapp_send_mode_follows_the_switch_and_takes_one_document(): void
    {
        // Funcionalidade desligada: o modo WhatsApp vem indisponível com o código que esconde o item do menu lateral, e o
        // envio por ele é barrado.
        $this->ready(feature: false);
        $sender = $this->sender();
        $modes = $this->actingAs($sender)->get(route('home'))->viewData('page')['props']['sendModes'];
        $this->assertSame(['link', 'whatsapp'], array_column($modes['modes'], 'key'));
        $this->assertSame([true, false], array_column($modes['modes'], 'available'));
        $this->assertSame([null, 'off'], array_column($modes['modes'], 'code'));
        $this->assertArrayNotHasKey('last', $modes);
        $count = Envelope::count();
        $this->post(route('envelopes.store'), ['mode' => 'whatsapp'])->assertSessionHas('error', 'A assinatura pelo WhatsApp está indisponível: não está liberada para a sua conta.');
        $this->assertSame($count, Envelope::count());

        // Ligada: o item Aceite via WhatsApp cria o envelope no modo WhatsApp; o Enviar documento, no envio padrão.
        Feature::where('key', 'whatsapp_signing')->update(['default_enabled' => true]);
        app(FeatureManager::class)->flush();
        $this->assertSame([true, true], array_column($this->get(route('home'))->viewData('page')['props']['sendModes']['modes'], 'available'));
        $this->post(route('envelopes.store'))->assertRedirect();
        $this->assertNull(Envelope::latest('created_at')->latest('id')->first()->sign_mode);
        $this->post(route('envelopes.store'), ['mode' => 'whatsapp'])->assertRedirect();
        $this->assertSame('whatsapp', Envelope::latest('created_at')->latest('id')->first()->sign_mode);
        $this->assertNull($sender->fresh()->send_choice, 'sem a janela, a escolha não é mais guardada');

        // Um documento só pelo WhatsApp.
        $count = Envelope::count();
        $this->post(route('envelopes.store'), ['mode' => 'whatsapp', 'files' => [$this->fixturePdf(), $this->fixturePdf()]])->assertSessionHas('error');
        $this->assertSame($count, Envelope::count());
    }

    public function test_whatsapp_accept_page_receives_the_document_and_opens_prepare(): void
    {
        // A página do item do menu lateral abre com o limite do WhatsApp; o documento enviado nela cria o envelope no modo
        // WhatsApp e vai para Preparar.
        $this->ready();
        $sender = $this->sender();
        $this->actingAs($sender)->get(route('whatsapp-accept'))
            ->assertOk()
            ->assertInertia(fn ($p) => $p->component('Envelopes/WhatsApp')->where('maxMb', 16)->where('sendModes.modes.1.available', true));
        $res = $this->post(route('envelopes.store'), ['mode' => 'whatsapp', 'files' => [$this->fixturePdf()]]);
        $env = Envelope::latest('created_at')->latest('id')->first();
        $res->assertRedirect(route('envelopes.prepare', $env));
        $this->assertSame('whatsapp', $env->sign_mode);
        $this->assertSame(1, $env->documents()->count());

        // Quem só visualiza não envia: a página não abre.
        $viewer = User::factory()->create(['account_id' => $sender->account_id, 'role' => 'viewer']);
        $this->actingAs($viewer)->get(route('whatsapp-accept'))->assertForbidden();
    }

    public function test_envelope_of_the_whatsapp_card_only_sends_with_the_whatsapp_signature(): void
    {
        $this->ready();
        $this->fakeMeta();
        $env = $this->draft($this->sender(), ['auth_methods' => ['link']]);
        $env->forceFill(['sign_mode' => 'whatsapp'])->save();
        $this->post(route('envelopes.send', $env))->assertSessionHasErrors();
        $this->assertSame([], WhatsappMessage::pluck('action')->all());

        $env->recipients[0]->update(['auth_methods' => ['whatsapp_sign']]);
        $this->post(route('envelopes.send', $env))->assertSessionHasNoErrors();
        $this->assertSame('odsign_assinar_v3', $this->lastSent()['template']['name']);
    }

    public function test_whatsapp_signature_accepts_the_personal_document_and_nothing_else(): void
    {
        $this->assertSame(['whatsapp_sign'], Recipient::normalizeAuth(['whatsapp_sign', 'signature', 'email']));
        $this->assertSame(['document', 'whatsapp_sign'], Recipient::normalizeAuth(['whatsapp_sign', 'document', 'selfie']));
    }

    public function test_free_text_and_other_messages_are_not_read_nor_stored(): void
    {
        $this->ready();
        $this->fakeMeta();
        $env = $this->draft($this->sender());
        $this->post(route('envelopes.send', $env))->assertSessionHasNoErrors();
        $before = [WhatsappMessage::count(), AuditEvent::count(), count($this->sent)];

        $this->incoming(['id' => 'wamid.TXT', 'type' => 'text', 'text' => ['body' => 'meu CPF é 529.982.247-25'], 'context' => ['id' => $this->wamid('signing_whatsapp')]]);
        $this->incoming(['id' => 'wamid.IMG', 'type' => 'image', 'image' => ['id' => 'x']]);
        // Clique numa mensagem que não é nossa de assinatura: também ignorado.
        $this->click('wamid.DESCONHECIDO', 'odsign_assinar', 'wamid.IN9');

        $this->assertSame($before, [WhatsappMessage::count(), AuditEvent::count(), count($this->sent)]);
        $this->assertSame('sent', $env->recipients[0]->fresh()->status);
    }

    public function test_decline_by_whatsapp_uses_reason_buttons(): void
    {
        $this->ready();
        $this->fakeMeta();
        $env = $this->draft($this->sender());
        $this->post(route('envelopes.send', $env))->assertSessionHasNoErrors();

        $this->click($this->wamid('signing_whatsapp'), 'odsign_recusar', 'wamid.IN1');
        $prompt = $this->lastSent();
        $this->assertSame(['button', ['odsign_motivo_dados', 'odsign_motivo_desconheco', 'odsign_motivo_outro']], [$prompt['interactive']['type'], collect($prompt['interactive']['action']['buttons'])->pluck('reply.id')->all()]);
        $this->assertSame('sent', $env->recipients[0]->fresh()->status, 'tocar em Recusar ainda não recusa');

        $this->incoming(['id' => 'wamid.IN2', 'type' => 'interactive', 'context' => ['id' => $this->wamid('signing_whatsapp_reply')], 'interactive' => ['type' => 'button_reply', 'button_reply' => ['id' => 'odsign_motivo_desconheco', 'title' => 'Não reconheço']]]);
        $r = $env->recipients[0]->fresh();
        $this->assertSame(['declined', 'Não reconheço (informado pelo WhatsApp)'], [$r->status, $r->decline_reason]);
        $this->assertSame('declined', $env->fresh()->status);
        $this->assertSame('Recusa registrada. Quem enviou o documento foi avisado.', $this->lastSent()['text']['body']);
    }

    /** O PostgreSQL confere de novo os vínculos da mensagem que mudou na mesma transação: a exclusão falhava (24/12/2026). */
    public function test_the_envelope_and_the_account_are_deleted_after_the_confirmation_was_opened(): void
    {
        $this->ready();
        $this->fakeMeta();
        $sender = $this->sender();
        $envelopes = collect([1, 2])->map(function (int $n) use ($sender) {
            $env = $this->draft($sender);
            $this->post(route('envelopes.send', $env))->assertSessionHasNoErrors();
            $this->click($this->wamid('signing_whatsapp'), 'odsign_assinar', "wamid.IN{$n}");

            return $env;
        });
        $this->assertSame(2, WhatsappSigning::where('status', 'confirming')->whereNotNull('flow_message_id')->count());
        $this->assertSame(4, WhatsappMessage::whereNotNull('whatsapp_signing_id')->count(), 'o pedido e a confirmação de cada um');

        app(EnvelopeService::class)->void($envelopes[0]->fresh(), 'Teste');
        $this->actingAs($sender)->delete(route('envelopes.destroy', $envelopes[0]))->assertSessionHas('success', 'Envelope excluído.');
        $this->assertFalse(Envelope::withoutGlobalScopes()->whereKey($envelopes[0]->id)->exists());
        $this->assertSame([$envelopes[1]->id], WhatsappSigning::pluck('envelope_id')->all(), 'a assinatura do outro envelope fica');

        app(Erasure::class)->account($sender->account);
        $this->assertSame([0, 0], [WhatsappSigning::count(), WhatsappMessage::where('to', '!=', '')->count()]);
    }

    public function test_invalid_or_different_cpf_does_not_sign(): void
    {
        $this->ready();
        $this->fakeMeta();
        $sender = $this->sender();
        $contact = Contact::create(['account_id' => $sender->account_id, 'user_id' => $sender->id, 'name' => 'Maria Teste', 'phone' => '5511987654321', 'tax_id' => '11144477735']);
        $env = $this->draft($sender, ['contact_id' => $contact->id]);
        $this->post(route('envelopes.send', $env))->assertSessionHasNoErrors();
        $this->click($this->wamid('signing_whatsapp'), 'odsign_assinar', 'wamid.IN1');
        $token = $this->lastSent()['interactive']['action']['parameters']['flow_token'];

        $this->flowAnswer($this->wamid('signing_whatsapp_flow'), $token, '12345678900', true, 'wamid.IN2');
        $this->assertStringContainsString('CPF inválido', $this->lastSent()['text']['body']);
        $this->flowAnswer($this->wamid('signing_whatsapp_flow'), $token, '52998224725', true, 'wamid.IN3');
        $this->assertStringContainsString('não confere', $this->lastSent()['text']['body']);
        $this->flowAnswer($this->wamid('signing_whatsapp_flow'), $token, '11144477735', false, 'wamid.IN4');
        $this->assertStringContainsString('Li o documento e concordo', $this->lastSent()['text']['body']);
        $this->assertSame('sent', $env->recipients[0]->fresh()->status);
        $this->assertNull(WhatsappSigning::sole()->confirmed_at);

        $this->flowAnswer($this->wamid('signing_whatsapp_flow'), $token, '111.444.777-35', true, 'wamid.IN5');
        $this->assertSame('completed', $env->recipients[0]->fresh()->status);
    }

    /** O contato guardou o CPF de uma assinatura anterior, digitado errado: não é o que o remetente informou. */
    public function test_cpf_saved_from_a_previous_signature_is_not_used_to_refuse(): void
    {
        $this->ready();
        $this->fakeMeta();
        $sender = $this->sender();
        $contact = Contact::create(['account_id' => $sender->account_id, 'user_id' => $sender->id, 'name' => 'Maria Teste', 'phone' => '5511987654321']);
        foreach (['111.444.777-35', '529.982.247-25'] as $i => $cpf) {
            $env = $this->draft($sender, ['contact_id' => $contact->id]);
            $this->post(route('envelopes.send', $env))->assertSessionHasNoErrors();
            $this->click($this->wamid('signing_whatsapp'), 'odsign_assinar', "wamid.C{$i}");
            $this->flowAnswer($this->wamid('signing_whatsapp_flow'), $this->lastSent()['interactive']['action']['parameters']['flow_token'], $cpf, true, "wamid.F{$i}");
            $this->assertSame('completed', $env->fresh()->status, $cpf);
            $this->assertSame('11144477735', $contact->fresh()->tax_id);
        }
    }

    /** Dois toques em Assinar deixam duas confirmações iguais na conversa: a pessoa responde qualquer uma. */
    public function test_any_of_the_confirmations_in_the_chat_is_valid(): void
    {
        $this->ready();
        $this->fakeMeta();
        $env = $this->draft($this->sender());
        $this->post(route('envelopes.send', $env))->assertSessionHasNoErrors();
        $confirmations = [];
        foreach (['wamid.A1', 'wamid.A2'] as $tap) {
            $this->click($this->wamid('signing_whatsapp'), 'odsign_assinar', $tap);
            $confirmations[] = [$this->wamid('signing_whatsapp_flow'), $this->lastSent()['interactive']['action']['parameters']['flow_token']];
        }
        // Confirmação que não é deste pedido: a pessoa é avisada, em vez de achar que assinou.
        $this->flowAnswer($confirmations[1][0], 'outro-token', '52998224725', true, 'wamid.R0');
        $this->assertStringContainsString('não vale mais', $this->lastSent()['text']['body']);
        $this->assertSame('sent', $env->fresh()->status);

        $this->flowAnswer($confirmations[0][0], $confirmations[0][1], '52998224725', true, 'wamid.R1');
        $this->assertSame('completed', $env->fresh()->status);
        $this->flowAnswer($confirmations[1][0], $confirmations[1][1], '52998224725', true, 'wamid.R2');
        $this->assertSame('Você já assinou este documento.', $this->lastSent()['text']['body']);
        $this->assertSame(1, AuditEvent::where('envelope_id', $env->id)->where('action', 'signed')->count());
    }

    /** O banco cai no meio da confirmação: a nova tentativa da fila conclui a assinatura; se nenhuma conseguir, a pessoa é avisada. */
    public function test_confirmation_interrupted_by_a_failure_is_finished_by_the_next_try(): void
    {
        $this->ready();
        $this->fakeMeta();
        foreach ([1 => 'completed', 99 => 'sent'] as $failures => $status) {
            config(['queue.default' => 'sync']);
            $env = $this->draft($this->sender());
            $this->post(route('envelopes.send', $env))->assertSessionHasNoErrors();
            $this->click($this->wamid('signing_whatsapp'), 'odsign_assinar', "wamid.A{$failures}");
            $token = $this->lastSent()['interactive']['action']['parameters']['flow_token'];
            Recipient::updating(function (Recipient $r) use (&$failures) {
                if ($r->isDirty('consent_at') && $failures-- > 0) {
                    throw new \RuntimeException('conexão encerrada');
                }
            });
            $this->useQueue();
            $this->flowAnswer($this->wamid('signing_whatsapp_flow'), $token, '52998224725', true, 'wamid.R'.$status);
            for ($i = 0; $i < 6; $i++) {
                $this->work();
                $this->travel(6)->minutes();
            }
            $this->assertSame($status, $env->fresh()->status);
            $failures = 0;
        }
        $this->assertStringContainsString('Não conseguimos registrar a sua resposta agora', $this->lastSent()['text']['body']);
    }

    public function test_meta_failure_falls_back_to_the_invite_with_the_link(): void
    {
        $this->ready();
        $this->fakeMeta(['graph.facebook.com/v27.0/222/media*' => Http::response(['error' => ['message' => 'Parâmetro inválido', 'code' => 100]], 400)]);
        $env = $this->draft($this->sender());
        $this->post(route('envelopes.send', $env))->assertSessionHasNoErrors();

        $this->assertSame('sent', $env->fresh()->status);
        $invite = $this->lastSent();
        $this->assertSame('odsign_convite_v2', $invite['template']['name']);
        $this->assertSame(Recipient::TOKEN_LENGTH, strlen($invite['template']['components'][1]['parameters'][0]['text']));
        $this->assertFalse(WhatsappMessage::where('action', 'signing_whatsapp')->exists());
    }

    /** O número não tem WhatsApp (a situação chega depois do aceite): o remetente é avisado, como no convite com o link. */
    /** A tentativa que não saiu não conta na cota nem segura o Reenviar: anulado o envelope, nada conta; desistida a correção, o pedido sai de novo. */
    public function test_a_request_tried_again_counts_once_and_survives_a_correction(): void
    {
        $this->ready();
        $down = true;
        $this->metaThatFails($down);
        $sender = $this->sender();
        [$voided, $corrected] = [$this->draft($sender), $this->draft($sender)];
        $this->useQueue();
        $quota = fn () => WhatsappMessage::countingQuota($sender->account_id)->count();
        foreach ([$voided, $corrected] as $env) {
            $this->post(route('envelopes.send', $env))->assertSessionHasNoErrors();
        }
        $this->work();
        $down = false;
        $this->post(route('envelopes.void', $voided), ['reason' => 'Enviado por engano'])->assertSessionHasNoErrors();
        $this->post(route('envelopes.correct', $corrected))->assertSessionHasNoErrors();
        $this->travel(10)->minutes();
        $this->work();
        $this->assertSame([0, 0], [count($this->sent), $quota()]);

        $this->post(route('envelopes.correct.cancel', $corrected))->assertSessionHasNoErrors();
        $this->work();
        $this->assertSame(['odsign_assinar_v3'], array_column(array_column($this->sent, 'template'), 'name'));
        $this->assertSame(1, $quota());
    }

    public function test_request_that_was_not_delivered_reaches_the_sender(): void
    {
        $this->ready();
        $this->fakeMeta();
        $env = $this->draft($this->sender());
        $this->post(route('envelopes.send', $env))->assertSessionHasNoErrors();
        $this->signedPost(['object' => 'whatsapp_business_account', 'entry' => [['changes' => [['field' => 'messages', 'value' => ['statuses' => [
            ['id' => $this->wamid('signing_whatsapp'), 'status' => 'failed', 'timestamp' => (string) now()->timestamp, 'errors' => [['code' => 131026, 'title' => 'Message undeliverable']]],
        ]]]]]]])->assertOk();
        $this->artisan('notifications:sweep')->run();
        $this->assertSame(1, UserNotification::where('user_id', $env->sender_id)->where('type', 'envelope.delivery_failed')->count());
    }

    /** O PDF não pôde ser lido em nenhuma tentativa: sai o convite com o link pessoal, e ninguém fica esperando. */
    public function test_request_whose_document_cannot_be_read_becomes_the_invite_with_the_link(): void
    {
        $this->ready();
        $this->fakeMeta();
        $this->useQueue();
        $env = $this->draft($this->sender());
        $this->post(route('envelopes.send', $env))->assertSessionHasNoErrors();
        $this->mock(DocumentStorage::class, fn ($m) => $m->shouldReceive('get')->andThrow(new DocumentStorageException('fora do ar')));
        for ($i = 0; $i < 5; $i++) {
            $this->work();
            $this->travel(11)->minutes();
        }
        $this->assertSame(['odsign_convite_v2'], array_map(fn ($m) => $m['template']['name'], $this->sent));
        $this->artisan('notifications:sweep')->run();
        $this->assertSame(0, UserNotification::where('user_id', $env->sender_id)->where('type', 'envelope.delivery_failed')->count());
    }

    /** A Meta recusa o PDF assinado, no arquivo ou na mensagem: quem assinou recebe o aviso com o link. */
    public function test_signed_document_the_meta_refuses_becomes_the_notice_with_the_link(): void
    {
        $this->ready();
        $refuse = null;
        $this->fakeMeta([
            'graph.facebook.com/v27.0/222/media*' => function () use (&$refuse) {
                return $refuse === 'media' ? Http::response(['error' => ['code' => 131053, 'message' => 'Media upload error']], 400) : Http::response(['id' => 'MIDIA9']);
            },
            'graph.facebook.com/v27.0/222/messages*' => function (HttpRequest $r) use (&$refuse) {
                $document = $r['type'] === 'document' || ($r['template']['name'] ?? '') === 'odsign_assinado';
                if ($refuse === 'message' && $document) {
                    return Http::response(['error' => ['code' => 131009, 'message' => 'Parameter value is not valid']], 400);
                }
                $this->sent[] = $r->data();

                return Http::response(['contacts' => [['wa_id' => '5511987654321']], 'messages' => [['id' => 'wamid.'.Str::random(8)]]]);
            },
        ]);
        foreach (['media', 'message'] as $case) {
            [$refuse, $this->sent] = [null, []];
            $env = $this->draft($this->sender());
            $this->post(route('envelopes.send', $env))->assertSessionHasNoErrors();
            $this->click($this->wamid('signing_whatsapp'), 'odsign_assinar', "wamid.{$case}1");
            $token = $this->lastSent()['interactive']['action']['parameters']['flow_token'];
            $refuse = $case;
            $this->flowAnswer($this->wamid('signing_whatsapp_flow'), $token, '529.982.247-25', true, "wamid.{$case}2");
            $this->assertSame('completed', $env->fresh()->status);
            $this->assertSame(['odsign_assinar_v3', 'odsign_concluido_v3'], collect($this->sent)->pluck('template.name')->filter()->values()->all(), $case);
            $this->assertTrue(AuditEvent::where('envelope_id', $env->id)->where('action', 'copy_sent')->exists());
        }
    }

    /**
     * A Meta recebeu o pedido e não respondeu a tempo, ou a resposta veio sem o ID da mensagem (vazia, a página de um
     * intermediário): nada é mandado de novo, e a situação que chega confirma o envio.
     */
    public function test_unanswered_send_is_not_repeated_and_the_status_of_meta_confirms_it(): void
    {
        $this->ready();
        $tries = [];
        $answer = null;
        $this->fakeMeta(['graph.facebook.com/v27.0/222/messages*' => function (HttpRequest $r) use (&$tries, &$answer) {
            $tries[] = $r['biz_opaque_callback_data'];

            return $answer === null ? throw new ConnectionException('cURL error 28: Operation timed out after 20001 milliseconds') : Http::response($answer);
        }]);
        $status = fn (string $mark, string $wamid) => $this->signedPost(['object' => 'whatsapp_business_account', 'entry' => [['changes' => [['field' => 'messages', 'value' => ['statuses' => [
            ['id' => $wamid, 'status' => 'delivered', 'timestamp' => (string) now()->timestamp, 'biz_opaque_callback_data' => $mark],
        ]]]]]]])->assertOk();
        $trail = fn (Envelope $e) => AuditEvent::where('envelope_id', $e->id)->whereNotNull('recipient_id')->orderBy('id')->pluck('action')->all();

        // O pedido com o PDF (o convite com o link seria o segundo) e o convite comum.
        foreach ([null, '', '<html>Em manutenção</html>', '{"messages":[{"message_status":"accepted"}]}'] as $i => $answer) {
            foreach (['signing_whatsapp' => [['whatsapp_sign'], 'whatsapp_signing_sent'], 'signing_invite' => [['link'], 'whatsapp_sent']] as $action => [$auth, $event]) {
                $env = $this->draft($this->sender(), ['auth_methods' => $auth]);
                $tries = [];
                $this->post(route('envelopes.send', $env))->assertSessionHasNoErrors();
                $m = WhatsappMessage::where('envelope_id', $env->id)->sole();
                $this->assertSame([$action, 'uncertain', ["odsign:{$m->id}"], []], [$m->action, $m->status, $tries, $trail($env)], (string) $answer);

                $status($tries[0], "wamid.{$action}{$i}");
                $this->assertSame(['delivered', "wamid.{$action}{$i}"], [$m->refresh()->status, $m->wamid]);
                $this->assertSame(['sent', $event], $trail($env));
                $status($tries[0], "wamid.{$action}{$i}");
                $this->assertCount(2, $trail($env));
            }
        }
    }

    /** Lembrar quem assina pelo WhatsApp: a resposta segue o caminho do aviso, também o do convite com o link, de reserva. */
    public function test_reminder_says_what_happens_with_the_request(): void
    {
        $this->ready();
        $this->fakeMeta();
        $sender = $this->sender();
        $env = $this->draft($sender);
        $this->post(route('envelopes.send', $env))->assertSessionHasNoErrors();
        $remind = function () use ($env) {
            app(WhatsAppService::class)->forget();
            $this->travel(10)->minutes();

            return $this->post(route('envelopes.recipients.remind', [$env, $env->recipients[0]]));
        };
        $remind()->assertSessionHas('success', 'Lembrete enviado a Maria Teste.');
        $this->assertSame('odsign_assinar_v3', $this->lastSent()['template']['name']);
        WhatsappTemplate::where('name', 'odsign_assinar_v3')->update(['status' => 'PAUSED']);
        $remind()->assertSessionHas('success', 'Lembrete enviado a Maria Teste.');
        $this->assertSame('odsign_lembrete_v2', $this->lastSent()['template']['name']);

        WhatsappTemplate::query()->update(['status' => 'PAUSED']);
        $remind()->assertSessionHas('error', 'O lembrete não saiu para Maria Teste. Por WhatsApp: não conseguimos enviar agora. Reenvie mais tarde, corrija a forma de envio ou copie o link de assinatura no envelope.');
        WhatsappTemplate::query()->update(['status' => 'APPROVED']);
        $sender->account->plan->update(['max_whatsapp_month' => 3]);
        $remind()->assertSessionHas('error', 'O lembrete não saiu para Maria Teste. Por WhatsApp: a cota do mês acabou. Corrija a forma de envio para e-mail ou fale com o administrador da conta.');
        $this->assertCount(3, $this->sent);
    }

    /** O pedido que a versão anterior deixou na fila leva o nome do aviso, e o envio já está na trilha: só falta o registro do WhatsApp. */
    public function test_request_queued_by_the_previous_version_is_recorded_once(): void
    {
        $this->ready();
        $this->fakeMeta();
        $env = $this->draft($this->sender());
        $this->post(route('envelopes.send', $env))->assertSessionHasNoErrors();
        $trail = fn () => AuditEvent::where('recipient_id', $env->recipients[0]->id)->orderBy('id')->pluck('action')->all();
        $this->assertSame(['sent', 'whatsapp_signing_sent'], $trail());

        SendWhatsAppSigningDocument::dispatchSync('request', $env->recipients[0]->id, $env->recipients[0]->fresh()->issueToken(), 'Convite');
        $this->assertSame(['sent', 'whatsapp_signing_sent', 'whatsapp_signing_sent'], $trail());
    }

    public function test_the_link_page_still_works_as_the_personal_link(): void
    {
        $this->ready();
        $this->fakeMeta();
        $env = $this->draft($this->sender());
        $this->post(route('envelopes.send', $env))->assertSessionHasNoErrors();
        $r = $env->recipients[0]->fresh();
        $token = $r->issueToken(keepCurrent: true);

        $this->get(route('signing.show', $token))->assertOk()->assertInertia(fn ($p) => $p->where('auth.method', 'link'));
    }

    /** Textos novos (23/12/2026): vão à análise com um nome novo, e o modelo aprovado continua enviando até a equipe trocar. */
    public function test_the_new_texts_go_to_review_without_stopping_the_approved_ones(): void
    {
        $this->ready();
        foreach (['odsign_assinar_v3' => 'odsign_assinar', 'odsign_concluido_v3' => 'odsign_concluido'] as $new => $old) {
            WhatsappTemplate::where('name', $new)->update(['name' => $old, 'meta_id' => (string) crc32($old)]);
        }
        Http::fake(['graph.facebook.com/v27.0/111/message_templates*' => fn ($r) => Http::response(['id' => (string) crc32($r['name']), 'status' => 'PENDING', 'category' => $r['category']]),
            'graph.facebook.com/v27.0/333/uploads*' => Http::response(['id' => 'upload:EXEMPLO']),
            'graph.facebook.com/v27.0/upload:EXEMPLO*' => Http::response(['h' => '4::exemplo']),
            'graph.facebook.com/v27.0/111/flows*' => fn (HttpRequest $r) => $r->method() === 'GET' ? Http::response(['data' => []]) : Http::response(['id' => '777000111222', 'success' => true, 'validation_errors' => []]),
            'graph.facebook.com/*' => Http::response(['error' => ['message' => 'indisponível', 'code' => 1]], 500)]);
        $this->actingAs(User::factory()->superadmin()->create())->post(route('superadmin.whatsapp.templates.recommended'));

        $this->assertSame(['odsign_assinar_v3', 'odsign_concluido_v3'], WhatsappTemplate::where('status', 'PENDING')->where('name', '!=', 'odsign_codigo')->orderBy('name')->pluck('name')->all());
        $wa = app(WhatsAppService::class);
        $used = fn (string $action) => WhatsappAction::with('template')->find($action)->template->name;
        $this->assertSame([true, true, 'odsign_assinar', 'odsign_concluido'], [$wa->ready('signing_whatsapp'), $wa->ready('envelope_completed'), $used('signing_whatsapp'), $used('envelope_completed')]);
        // Aprovados, continuam os de antes até a troca em Mensagens.
        WhatsappTemplate::where('status', 'PENDING')->update(['status' => 'APPROVED']);
        $wa->autoLink();
        $this->assertSame('odsign_assinar', $used('signing_whatsapp'));
        $new = WhatsappTemplate::firstWhere('name', 'odsign_assinar_v3');
        $def = WhatsAppActions::get('signing_whatsapp');
        $this->assertSame([], TemplateSchema::issues($new, 'UTILITY', $def['variables'], TemplateSchema::autoMapping($new, $def['variables']), $def));
    }
}
