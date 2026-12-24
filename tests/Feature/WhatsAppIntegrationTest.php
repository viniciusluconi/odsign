<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Models\AuditEvent;
use App\Models\Envelope;
use App\Models\Integration;
use App\Models\Plan;
use App\Models\Recipient;
use App\Models\Setting;
use App\Models\User;
use App\Models\UserNotification;
use App\Models\WhatsappAction;
use App\Models\WhatsappCode;
use App\Models\WhatsappMessage;
use App\Models\WhatsappTemplate;
use App\Services\IntegrationConfigurator;
use App\Services\Notifications\NotificationCatalog;
use App\Services\Notifier;
use App\Services\SendingCapabilities;
use App\Services\WhatsApp\MetaApiException;
use App\Services\WhatsApp\MetaClient;
use App\Services\WhatsApp\TemplateBuilder;
use App\Services\WhatsApp\TemplateSchema;
use App\Services\WhatsApp\WhatsAppActions;
use App\Services\WhatsApp\WhatsAppCodes;
use App\Services\WhatsApp\WhatsAppService;
use App\Support\Phone;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * WhatsApp da plataforma (Cloud API da Meta): cliente, modelos, ações, webhook, cota por plano, confirmação do
 * celular, recuperação de senha e código do signatário. Nunca chama a Meta de verdade (Http::fake).
 */
class WhatsAppIntegrationTest extends TestCase
{
    protected const TOKEN = 'EAAG-TOKEN-SECRETO-123';

    protected const SECRET = 'segredo-do-app';

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
    }

    /** Integração ativa, modelos aprovados e as ações ligadas (como depois da aprovação da Meta). */
    protected function whatsappReady(bool $required = true): void
    {
        Integration::create(['type' => 'whatsapp', 'active' => true, 'credentials' => [
            'token' => self::TOKEN, 'waba_id' => '111', 'phone_number_id' => '222', 'app_id' => '333', 'app_secret' => self::SECRET, 'verify_token' => 'verifica-123', 'api_version' => 'v27.0',
        ]]);
        app(IntegrationConfigurator::class)->apply();
        $code = WhatsappTemplate::create(['meta_id' => '9001', 'name' => 'odsign_codigo', 'language' => 'pt_BR', 'category' => 'AUTHENTICATION', 'status' => 'APPROVED', 'components' => [
            ['type' => 'BODY', 'text' => '*{{1}}* é seu código de verificação. Para sua segurança, não o compartilhe.'],
            ['type' => 'FOOTER', 'text' => 'Este código expira em 10 minutos.'],
            ['type' => 'BUTTONS', 'buttons' => [['type' => 'URL', 'text' => 'Copiar código', 'url' => 'https://www.whatsapp.com/otp/code/?otp_type=COPY_CODE&code=otp{{1}}']]],
        ]]);
        $built = TemplateBuilder::build(['name' => 'odsign_convite', 'language' => 'pt_BR'] + WhatsAppActions::recommended()['odsign_convite_v2']);
        $invite = WhatsappTemplate::create(['meta_id' => '9002', 'name' => 'odsign_convite', 'language' => 'pt_BR', 'category' => 'UTILITY', 'status' => 'APPROVED', 'components' => $built['payload']['components'], 'variables' => $built['variables']]);
        foreach (WhatsAppActions::ACTIONS as $key => $def) {
            $t = $def['category'] === 'AUTHENTICATION' ? $code : $invite;
            WhatsappAction::create(['action' => $key, 'whatsapp_template_id' => $t->id, 'active' => true, 'mapping' => TemplateSchema::autoMapping($t, $def['variables']), 'options' => $key === 'phone_verification' ? ['required' => $required] : null]);
        }
    }

    /** Meta aceita os envios; devolve um wamid diferente por mensagem. */
    protected function fakeMeta(array $extra = []): void
    {
        $n = 0;
        Http::fake($extra + [
            'graph.facebook.com/v27.0/222/messages*' => function () use (&$n) {
                $n++;

                return Http::response(['messaging_product' => 'whatsapp', 'contacts' => [['input' => '+5511987654321', 'wa_id' => '5511987654321']], 'messages' => [['id' => "wamid.TESTE{$n}", 'message_status' => 'accepted']]]);
            },
        ]);
    }

    /** Código enviado na última mensagem (corpo do modelo de autenticação). */
    protected function lastCode(): string
    {
        $sent = collect(Http::recorded())->map(fn ($pair) => $pair[0])->filter(fn (HttpRequest $r) => str_contains($r->url(), '/messages'))->last();

        return (string) ($sent?->data()['template']['components'][0]['parameters'][0]['text'] ?? '');
    }

    protected function signedPost(string $body)
    {
        return $this->call('POST', route('webhooks.whatsapp'), [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_X_HUB_SIGNATURE_256' => 'sha256='.hash_hmac('sha256', $body, self::SECRET)], $body);
    }

    // ---------------------------------------------------------------- celular e cliente

    public function test_changing_credentials_or_switch_restarts_the_queue_worker(): void
    {
        // O worker da fila lê as credenciais só ao subir: trocar o número no painel sem reiniciar seguia enviando pelo
        // ID antigo (erro 100 da Meta, 10/12/2026).
        $restarted = fn () => Cache::pull('illuminate:queue:restart') !== null;
        $sa = User::factory()->superadmin()->create();
        $this->actingAs($sa)->put(route('superadmin.integrations.update', 'whatsapp'), ['active' => false, 'credentials' => ['token' => 'EAAG-TOKEN', 'waba_id' => '111', 'phone_number_id' => '222']])->assertSessionHas('success');
        $this->assertTrue($restarted(), 'integração nova');

        $i = Integration::where('type', 'whatsapp')->first();
        $i->update(['last_tested_at' => now(), 'last_test_ok' => true, 'last_error' => null]);
        $this->assertFalse($restarted(), 'resultado do teste não reinicia');
        $this->put(route('superadmin.integrations.update', 'whatsapp'), ['active' => false, 'credentials' => ['phone_number_id' => '222']])->assertSessionHas('success');
        $this->assertFalse($restarted(), 'salvar sem mudar nada não reinicia');

        Setting::put('whatsapp.snapshot', json_encode(['numbers' => [['id' => '222'], ['id' => '333']]]));
        $this->post(route('superadmin.whatsapp.numbers.use', '333'));
        $this->assertSame('333', $i->fresh()->credential('phone_number_id'));
        $this->assertTrue($restarted(), 'número trocado em WhatsApp › Conexão');

        $this->put(route('superadmin.integrations.update', 'whatsapp'), ['active' => true, 'credentials' => []])->assertSessionHas('success');
        $this->assertTrue($restarted(), 'integração ligada');
    }

    public function test_phone_normalization_formatting_and_masking(): void
    {
        $this->assertSame('5511987654321', Phone::normalize('(11) 98765-4321'));
        $this->assertSame('5511987654321', Phone::normalize('+55 11 98765-4321'));
        $this->assertSame('5511987654321', Phone::normalize('011 98765-4321'));
        $this->assertSame('551132654321', Phone::normalize('11 3265-4321'));
        $this->assertSame('14155552671', Phone::normalize('+1 415 555 2671'));
        $this->assertNull(Phone::normalize('11 8765-432'));
        $this->assertNull(Phone::normalize('(11) 88765-4321')); // 9 dígitos sem o 9 na frente
        $this->assertSame('+55 11 98765-4321', Phone::format('5511987654321'));
        $this->assertSame('+55 11 •••••-4321', Phone::mask('5511987654321'));
        // Para a Cloud API o celular brasileiro vai sem o 9 inicial; fixo e outros países seguem iguais.
        $this->assertSame('551192345678', Phone::whatsapp('5511992345678'));
        $this->assertSame('551132654321', Phone::whatsapp('551132654321'));
        $this->assertSame('14155552671', Phone::whatsapp('14155552671'));
    }

    public function test_client_sends_template_with_plus_sign_and_never_leaks_the_token(): void
    {
        Http::fake([
            'graph.facebook.com/v27.0/222/messages*' => Http::response(['messages' => [['id' => 'wamid.X']], 'contacts' => [['wa_id' => '5511987654321']]]),
            'graph.facebook.com/v27.0/111/message_templates*' => Http::response(['error' => ['message' => 'Invalid OAuth access token '.self::TOKEN, 'code' => 190]], 401),
        ]);
        $client = new MetaClient(self::TOKEN, '111', '222', 'v27.0', '333', self::SECRET);
        $client->sendTemplate('5511987654321', 'odsign_codigo', 'pt_BR', [['type' => 'body', 'parameters' => [['type' => 'text', 'text' => '123456']]]], 'odsign:1');
        Http::assertSent(fn (HttpRequest $r) => str_contains($r->url(), '/222/messages') && $r['to'] === '+551187654321' && $r['template']['language']['code'] === 'pt_BR'
            && $r->hasHeader('Authorization', 'Bearer '.self::TOKEN) && str_contains($r->url(), 'appsecret_proof='.hash_hmac('sha256', self::TOKEN, self::SECRET)) && $r['biz_opaque_callback_data'] === 'odsign:1');

        try {
            $client->templates();
            $this->fail('Deveria falhar');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('Meta (190)', $e->getMessage());
            $this->assertStringNotContainsString(self::TOKEN, $e->getMessage());
        }
    }

    public function test_template_permission_error_explains_the_meta_eligibility(): void
    {
        $this->whatsappReady();
        Http::fake(['graph.facebook.com/v27.0/111/message_templates*' => Http::response(['error' => ['message' => 'Invalid parameter', 'type' => 'OAuthException', 'code' => 10, 'error_subcode' => 2388185, 'error_user_msg' => 'Esta conta do WhatsApp Business não tem permissão para criar um modelo de mensagem']], 400)]);
        $sa = User::factory()->superadmin()->create();
        $this->actingAs($sa)->post(route('superadmin.whatsapp.templates.store'), ['name' => 'codigo_novo', 'language' => 'pt_BR', 'category' => 'AUTHENTICATION', 'code_expiration_minutes' => 10, 'security_recommendation' => true])
            ->assertSessionHasErrors(['meta' => 'Meta (10): a conta ainda não pode criar este tipo de modelo: a Meta só libera modelos de Autenticação (códigos) para contas elegíveis, em geral com a verificação da empresa concluída no Gerenciador de Negócios (Central de segurança). Conclua a verificação e tente de novo. Esta conta do WhatsApp Business não tem permissão para criar um modelo de mensagem']);
        $this->assertStringContainsString('o token não tem permissão', MetaApiException::describe(10, 'Permission denied'));
    }

    public function test_delete_template_sends_name_and_id_as_query(): void
    {
        Http::fake(['graph.facebook.com/*' => Http::response(['success' => true])]);
        (new MetaClient(self::TOKEN, '111', '222'))->deleteTemplate('odsign_convite', '9002');
        Http::assertSent(fn (HttpRequest $r) => $r->method() === 'DELETE' && str_contains($r->url(), '/111/message_templates') && str_contains($r->url(), 'name=odsign_convite') && str_contains($r->url(), 'hsm_id=9002'));
    }

    // ---------------------------------------------------------------- modelos

    public function test_builder_converts_named_variables_to_positional_and_validates_meta_rules(): void
    {
        $built = TemplateBuilder::build(['name' => 'aviso', 'language' => 'pt_BR', 'category' => 'UTILITY', 'header' => '', 'body' => 'Olá, {{nome}}. O documento {{documento}} espera você, {{nome}}, para assinar.', 'footer' => 'Rodapé', 'button_text' => 'Abrir']);
        $body = $built['payload']['components'][0];
        $this->assertSame('Olá, {{1}}. O documento {{2}} espera você, {{3}}, para assinar.', $body['text']);
        $this->assertSame([['Maria', 'Contrato de locação', 'Maria']], $body['example']['body_text']);
        $this->assertSame(['body.1' => 'nome', 'body.2' => 'documento', 'body.3' => 'nome', 'button.0' => 'link'], $built['variables']);
        $button = $built['payload']['components'][2]['buttons'][0];
        $this->assertSame(WhatsAppActions::linkBase().'{{1}}', $button['url']);
        $this->assertSame([WhatsAppActions::VARIABLES['link']['example']], $button['example']);
        $this->assertArrayNotHasKey('parameter_format', $built['payload']);

        $auth = TemplateBuilder::build(['name' => 'cod', 'language' => 'pt_BR', 'category' => 'AUTHENTICATION', 'code_expiration_minutes' => 10, 'security_recommendation' => true, 'button_text' => '']);
        $this->assertSame(600, $auth['payload']['message_send_ttl_seconds']);
        $this->assertSame(['type' => 'OTP', 'otp_type' => 'COPY_CODE', 'text' => 'Copiar código'], $auth['payload']['components'][2]['buttons'][0]);

        $this->assertArrayHasKey('body', TemplateBuilder::problems(['category' => 'UTILITY', 'body' => '{{nome}}, seu documento chegou.']));
        $this->assertArrayHasKey('body', TemplateBuilder::problems(['category' => 'UTILITY', 'body' => 'Olá {{nome}}{{documento}} para assinar hoje.']));
        $this->assertArrayHasKey('body', TemplateBuilder::problems(['category' => 'UTILITY', 'body' => 'Olá {{cpf}}, documento pronto para assinar.']));
        $this->assertSame([], TemplateBuilder::problems(['category' => 'UTILITY', 'body' => WhatsAppActions::recommended()['odsign_lembrete_v2']['body']]));
    }

    /** "Código" num aviso é lido pela Meta como código de acesso, da categoria Autenticação: o editor avisa antes do envio. */
    public function test_utility_template_that_speaks_of_a_code_is_pointed_out(): void
    {
        $body = 'Olá, {{nome}}. O documento {{documento}} está pronto para assinar.';
        $problems = fn (array $data) => array_keys(TemplateBuilder::problems($data + ['category' => 'UTILITY', 'body' => $body]));
        $this->assertSame([], $problems([]));
        $this->assertSame(['body'], $problems(['body' => 'Olá, {{nome}}. Código de verificação: {{verificacao}}. Toque para assinar o documento.']));
        $this->assertSame(['header', 'footer', 'button_text'], $problems(['header' => 'CÓDIGO do documento', 'footer' => 'Não passe os seus códigos adiante.', 'button_text' => 'Ver codigo']));
        // O código de verdade em Utilidade segue aceito, com o aviso do editor, e a palavra não é procurada em Autenticação.
        $this->assertSame([], $problems(['body' => 'Olá, {{nome}}. O seu código é {{codigo}} e vale por 10 minutos.']));
        $this->assertSame([], $problems(['category' => 'AUTHENTICATION', 'body' => 'Seu código']));

        $this->whatsappReady();
        $this->actingAs(User::factory()->superadmin()->create())
            ->post(route('superadmin.whatsapp.templates.store'), ['name' => 'aviso', 'language' => 'pt_BR', 'category' => 'UTILITY', 'body' => 'Olá, {{nome}}. Código do documento: {{verificacao}}, para conferir no site.'])
            ->assertSessionHasErrors(['body' => 'A Meta lê "código" como código de acesso, da categoria Autenticação, e pode recusar ou reclassificar o modelo. Use outra palavra, como "identificação".']);
        Http::assertNothingSent();
    }

    public function test_superadmin_creates_recommended_templates_and_actions_are_linked(): void
    {
        $sa = User::factory()->superadmin()->create();
        Integration::create(['type' => 'whatsapp', 'active' => true, 'credentials' => ['token' => self::TOKEN, 'waba_id' => '111', 'phone_number_id' => '222', 'app_id' => '333', 'api_version' => 'v27.0']]);
        app(IntegrationConfigurator::class)->apply();
        $n = 100;
        Http::fake([
            'graph.facebook.com/v27.0/111/message_templates*' => function (HttpRequest $r) use (&$n) {
                $n++;

                return Http::response(['id' => (string) $n, 'status' => $r['category'] === 'AUTHENTICATION' ? 'APPROVED' : 'PENDING', 'category' => $r['category']]);
            },
            // Modelos com o PDF no cabeçalho: o exemplo sobe pela Resumable Upload API (sessão no app e o arquivo).
            'graph.facebook.com/v27.0/333/uploads*' => Http::response(['id' => 'upload:EXEMPLO']),
            'graph.facebook.com/v27.0/upload:EXEMPLO*' => Http::response(['h' => '4::aGFuZGxl']),
            // Flow da assinatura pelo WhatsApp: nenhum na conta, então é criado e publicado com o JSON do repositório.
            'graph.facebook.com/v27.0/111/flows*' => fn (HttpRequest $r) => $r->method() === 'GET' ? Http::response(['data' => []]) : Http::response(['id' => '777000111222', 'success' => true, 'validation_errors' => []]),
            'graph.facebook.com/v27.0/1*' => Http::response(['error' => ['message' => 'indisponível', 'code' => 1]], 500),
        ]);

        $this->actingAs($sa)->post(route('superadmin.whatsapp.templates.recommended'))->assertSessionHas('success');
        $this->assertSame(6, WhatsappTemplate::count(), 'código, convite, lembrete, concluído e os dois da assinatura pelo WhatsApp');
        Http::assertSent(fn (HttpRequest $r) => str_contains($r->url(), 'upload:EXEMPLO') && $r->header('Authorization')[0] === 'OAuth '.self::TOKEN && str_starts_with($r->body(), '%PDF-'));
        $sign = WhatsappTemplate::where('name', 'odsign_assinar_v3')->first();
        $this->assertSame(['type' => 'HEADER', 'format' => 'DOCUMENT', 'example' => ['header_handle' => ['4::aGFuZGxl']]], $sign->components[0]);
        $this->assertSame([['type' => 'QUICK_REPLY', 'text' => 'Assinar'], ['type' => 'QUICK_REPLY', 'text' => 'Recusar']], $sign->component('BUTTONS')['buttons']);
        Http::assertSent(fn (HttpRequest $r) => $r->method() === 'POST' && str_contains($r->url(), '/111/flows') && $r['name'] === 'odsign_confirmar' && $r['publish'] === true
            && json_decode($r['flow_json'], true)['screens'][0]['id'] === 'CONFIRMAR');
        $this->assertSame('777000111222', WhatsappAction::find('signing_whatsapp')->option('flow_id'));
        $this->assertSame(['body.1' => 'nome', 'body.2' => 'documento', 'body.3' => 'remetente', 'button.0' => 'link'], WhatsappTemplate::where('name', 'odsign_convite_v2')->first()->variables);
        $invite = WhatsappAction::find('signing_invite');
        $this->assertTrue($invite->active);
        $this->assertSame(['body.1' => 'nome', 'body.2' => 'documento', 'body.3' => 'remetente', 'button.0' => 'link'], $invite->mapping);
        // Código já aprovado: a ação de confirmação fica pronta; o convite espera a Meta aprovar.
        $wa = app(WhatsAppService::class);
        $this->assertTrue($wa->ready('phone_verification'));
        $this->assertFalse($wa->ready('signing_invite'));
        $this->assertStringContainsString('ainda não está aprovado', $wa->status('signing_invite')['issues'][0]);

        $this->get(route('superadmin.whatsapp.index'))->assertOk()->assertInertia(fn ($p) => $p->component('Superadmin/WhatsApp/Index')->has('templates', 6)->has('actions', count(WhatsAppActions::ACTIONS))->where('kpis.approved', 1));
    }

    public function test_template_form_rejects_meta_rule_violations_and_shows_meta_errors(): void
    {
        $sa = User::factory()->superadmin()->create();
        $this->whatsappReady();
        Http::fake(['graph.facebook.com/v27.0/111/message_templates*' => Http::response(['error' => ['message' => 'Invalid parameter', 'error_user_msg' => 'Já existe um modelo com esse nome', 'code' => 100, 'error_subcode' => 2388024]], 400)]);
        $this->actingAs($sa)->post(route('superadmin.whatsapp.templates.store'), ['name' => 'Nome Inválido', 'language' => 'pt_BR', 'category' => 'UTILITY', 'body' => 'Oi'])->assertSessionHasErrors('name');
        $this->post(route('superadmin.whatsapp.templates.store'), ['name' => 'aviso', 'language' => 'pt_BR', 'category' => 'UTILITY', 'body' => '{{nome}} tem um documento'])->assertSessionHasErrors('body');
        $this->post(route('superadmin.whatsapp.templates.store'), ['name' => 'aviso', 'language' => 'pt_BR', 'category' => 'UTILITY', 'body' => 'Olá, {{nome}}. Há um documento esperando por você.'])->assertSessionHasErrors('meta');
        $this->assertFalse(WhatsappTemplate::where('name', 'aviso')->exists());
    }

    public function test_action_cannot_be_turned_on_with_unmapped_parameters(): void
    {
        $sa = User::factory()->superadmin()->create();
        $this->whatsappReady();
        $t = WhatsappTemplate::create(['name' => 'externo', 'language' => 'pt_BR', 'category' => 'UTILITY', 'status' => 'APPROVED', 'components' => [['type' => 'BODY', 'text' => 'Olá {{1}}, documento {{2}} aguardando.']]]);
        $this->actingAs($sa)->put(route('superadmin.whatsapp.actions.update', 'signing_reminder'), ['template_id' => $t->id, 'active' => true, 'mapping' => ['body.1' => 'nome']])->assertSessionHasErrors('mapping');
        $this->put(route('superadmin.whatsapp.actions.update', 'signing_reminder'), ['template_id' => $t->id, 'active' => true, 'mapping' => ['body.1' => 'nome', 'body.2' => 'documento']])->assertSessionHasNoErrors();
        $this->assertTrue(app(WhatsAppService::class)->ready('signing_reminder'));
        $this->put(route('superadmin.whatsapp.actions.update', 'signing_code'), ['template_id' => $t->id, 'active' => true])->assertSessionHasErrors('mapping');
        $this->assertTrue(app(WhatsAppService::class)->ready('signing_code'), 'continua com o modelo de autenticação anterior');
    }

    public function test_superadmin_test_message_and_access_rules(): void
    {
        $this->whatsappReady();
        $this->fakeMeta();
        $user = User::factory()->create(['phone' => '5511900000001', 'phone_verified_at' => now()]);
        $this->actingAs($user)->get(route('superadmin.whatsapp.index'))->assertForbidden();

        $sa = User::factory()->superadmin()->create();
        $this->actingAs($sa)->post(route('superadmin.whatsapp.actions.test', 'signing_invite'), ['phone' => '(11) 98765-4321'])->assertSessionHas('success');
        $m = WhatsappMessage::latest('id')->first();
        $this->assertSame(['5511987654321', 'accepted', 'wamid.TESTE1', null], [$m->to, $m->status, $m->wamid, $m->account_id]);
        Http::assertSent(fn (HttpRequest $r) => str_contains($r->url(), '/messages') && $r['template']['name'] === 'odsign_convite' && $r['template']['components'][1]['sub_type'] === 'url');
    }

    // ---------------------------------------------------------------- webhook

    public function test_webhook_verification_and_signature(): void
    {
        $this->whatsappReady();
        $this->get('/webhooks/whatsapp?hub.mode=subscribe&hub.verify_token=verifica-123&hub.challenge=4242')->assertOk()->assertSee('4242');
        $this->get('/webhooks/whatsapp?hub.mode=subscribe&hub.verify_token=errado&hub.challenge=4242')->assertForbidden();
        $this->call('POST', route('webhooks.whatsapp'), [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_X_HUB_SIGNATURE_256' => 'sha256=abc'], '{"object":"whatsapp_business_account"}')->assertUnauthorized();
    }

    public function test_webhook_updates_message_status_in_order_and_template_events(): void
    {
        $this->whatsappReady();
        $m = WhatsappMessage::create(['action' => 'signing_invite', 'to' => '5511987654321', 'wamid' => 'wamid.ABC', 'status' => 'accepted']);
        $status = fn (string $s, int $ts, array $extra = []) => json_encode(['object' => 'whatsapp_business_account', 'entry' => [['id' => '111', 'changes' => [['field' => 'messages', 'value' => ['statuses' => [['id' => 'wamid.ABC', 'status' => $s, 'timestamp' => (string) $ts] + $extra]]]]]]]);

        $this->signedPost($status('read', 1_800_000_100, ['pricing' => ['pricing_model' => 'PMP', 'category' => 'utility', 'type' => 'regular']]))->assertOk();
        $this->signedPost($status('delivered', 1_800_000_050))->assertOk(); // chegou atrasado: não volta
        $m->refresh();
        $this->assertSame('read', $m->status);
        $this->assertNotNull($m->delivered_at);
        $this->assertSame(['utility', 'regular', true], [$m->pricing_category, $m->pricing_type, $m->billable]);

        $failed = WhatsappMessage::create(['action' => 'signing_reminder', 'to' => '5511987654321', 'wamid' => 'wamid.DEF', 'status' => 'accepted']);
        $body = json_encode(['object' => 'whatsapp_business_account', 'entry' => [['changes' => [['field' => 'messages', 'value' => ['statuses' => [['id' => 'wamid.DEF', 'status' => 'failed', 'timestamp' => '1800000000', 'errors' => [['code' => 131026, 'title' => 'Message undeliverable']]]]]]]]]]);
        $this->signedPost($body)->assertOk();
        $this->assertSame(['failed', '131026'], [$failed->fresh()->status, $failed->fresh()->error_code]);

        $t = WhatsappTemplate::where('name', 'odsign_convite')->first();
        $tpl = fn (array $value, string $field = 'message_template_status_update') => json_encode(['object' => 'whatsapp_business_account', 'entry' => [['changes' => [['field' => $field, 'value' => $value]]]]]);
        $this->signedPost($tpl(['event' => 'REJECTED', 'message_template_id' => 9002, 'message_template_name' => 'odsign_convite', 'message_template_language' => 'pt-BR', 'reason' => 'INVALID_FORMAT']))->assertOk();
        $this->assertSame(['REJECTED', 'INVALID_FORMAT'], [$t->fresh()->status, $t->fresh()->rejected_reason]);
        $this->assertFalse(app(WhatsAppService::class)->ready('signing_invite'));

        $this->signedPost($tpl(['message_template_id' => 9002, 'message_template_name' => 'odsign_convite', 'message_template_language' => 'pt-BR', 'new_category' => 'UTILITY', 'correct_category' => 'MARKETING', 'category_update_timestamp' => 1_800_000_000], 'template_category_update'))->assertOk();
        $this->assertSame('UTILITY', $t->fresh()->category);
        $this->assertStringContainsString('Marketing', (string) $t->fresh()->status_detail);
        $this->signedPost($tpl(['message_template_id' => 9002, 'message_template_name' => 'odsign_convite', 'message_template_language' => 'pt-BR', 'previous_category' => 'UTILITY', 'new_category' => 'MARKETING'], 'template_category_update'))->assertOk();
        $this->assertSame('MARKETING', $t->fresh()->category);
        $this->assertNotNull(Setting::get('whatsapp.webhook_last_at'));
    }

    /** O aviso prévio da Meta chega à equipe enquanto dá para mudar o modelo: uma vez por modelo e situação. */
    public function test_template_that_meta_will_refuse_or_reclassify_reaches_the_team_once(): void
    {
        $this->whatsappReady();
        $team = User::factory()->superadmin()->create();
        $other = User::factory()->create();
        $t = WhatsappTemplate::where('name', 'odsign_convite')->first();
        $post = fn (array $value, string $field = 'template_category_update') => $this->signedPost(json_encode(['object' => 'whatsapp_business_account', 'entry' => [['changes' => [['field' => $field,
            'value' => $value + ['message_template_id' => 9002, 'message_template_name' => 'odsign_convite', 'message_template_language' => 'pt-BR']]]]]]))->assertOk();
        $bell = fn () => UserNotification::where('user_id', $team->id)->where('type', 'platform.whatsapp_template')->orderBy('id')->get()
            ->map(fn (UserNotification $n) => NotificationCatalog::present($n))->map(fn (array $n) => $n['title'].' | '.$n['body'])->all();

        $at = Carbon::parse('2026-12-24 13:00:00', 'UTC')->timestamp;
        for ($i = 0; $i < 3; $i++) {
            $post(['new_category' => 'UTILITY', 'correct_category' => 'AUTHENTICATION', 'category_update_timestamp' => $at]);
        }
        $this->assertSame(['A Meta vai recusar ou reclassificar o modelo de WhatsApp “odsign_convite” | Para ela, o texto é da categoria Autenticação. Mude o texto antes de 24/12/2026 10:00, para as ações que usam o modelo não pararem.'], $bell());
        $this->assertSame('A Meta vai recusar este modelo ou reclassificá-lo para Autenticação em 24/12/2026 10:00.', $t->fresh()->status_detail);

        // Outra categoria, a mudança feita (pelo webhook ou na leitura de hora em hora) e a recusa: cada situação, um aviso.
        $post(['new_category' => 'UTILITY', 'correct_category' => 'MARKETING']);
        $post(['previous_category' => 'UTILITY', 'new_category' => 'MARKETING']);
        app(WhatsAppService::class)->upsertTemplate(['id' => '9002', 'name' => 'odsign_convite', 'language' => 'pt_BR', 'category' => 'MARKETING', 'status' => 'APPROVED']);
        $post(['event' => 'REJECTED', 'reason' => 'INCORRECT_CATEGORY'], 'message_template_status_update');
        $post(['event' => 'REJECTED', 'reason' => 'INCORRECT_CATEGORY'], 'message_template_status_update');
        $this->assertSame([
            'A Meta vai reclassificar o modelo de WhatsApp “odsign_convite” | Para ela, o texto é da categoria Marketing. Mude o texto antes, para as ações que usam o modelo não pararem.',
            'A Meta reclassificou o modelo de WhatsApp “odsign_convite” | Agora ele é da categoria Marketing. Confira as ações que usam o modelo.',
            'Modelo de WhatsApp “odsign_convite” rejeitado | Motivo: Categoria incorreta. As ações que usam este modelo deixam de enviar até ele ser aprovado de novo.',
        ], array_slice($bell(), 1));
        $this->assertSame(0, UserNotification::where('user_id', $other->id)->count());

        // Meses depois, com outra data, é outro aviso.
        $post(['new_category' => 'MARKETING', 'correct_category' => 'AUTHENTICATION', 'category_update_timestamp' => $at + 90 * 86400]);
        $this->assertCount(5, $bell());
    }

    // ---------------------------------------------------------------- confirmação do celular

    public function test_phone_confirmation_is_required_before_using_the_app(): void
    {
        $this->whatsappReady();
        $this->fakeMeta();
        $user = User::factory()->create(['phone' => '5511987654321']);
        $this->actingAs($user)->get(route('home'))->assertRedirect(route('phone.show'));
        $this->get(route('phone.show'))->assertOk()->assertInertia(fn ($p) => $p->component('Auth/VerifyPhone')->where('step', 'phone')->where('phone', '5511987654321'));

        $this->post(route('phone.send'), ['phone' => '(11) 98765-4321'])->assertSessionHasNoErrors();
        $code = $this->lastCode();
        $this->assertMatchesRegularExpression('/^\d{6}$/', $code);
        $this->assertSame(0, WhatsappMessage::countingQuota($user->account_id)->count(), 'código da conta não conta na cota');
        $this->post(route('phone.send'), ['phone' => '(11) 98765-4321'])->assertSessionHasErrors('phone'); // intervalo de reenvio

        $wrong = $code === '000000' ? '111111' : '000000';
        $this->post(route('phone.verify'), ['code' => $wrong])->assertSessionHasErrors('code');
        $this->assertSame(1, WhatsappCode::first()->attempts);
        $this->post(route('phone.verify'), ['code' => $code])->assertRedirect(route('home'));
        $this->assertNotNull($user->fresh()->phone_verified_at);
        $this->get(route('home'))->assertOk();

        // Trocar o número por um admin exige nova confirmação.
        $user->update(['phone' => '5521999998888']);
        $this->assertNull($user->fresh()->phone_verified_at);
    }

    public function test_gate_is_off_without_whatsapp_or_for_superadmins(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user)->get(route('home'))->assertOk();
        $this->whatsappReady(required: false);
        $this->get(route('home'))->assertOk();
        WhatsappAction::find('phone_verification')->update(['options' => ['required' => true]]);
        $this->get(route('home'))->assertRedirect(route('phone.show'));
        $sa = User::factory()->superadmin()->create();
        $this->actingAs($sa)->get(route('home'))->assertOk();
    }

    public function test_admin_invite_does_not_ask_for_the_phone_and_the_person_confirms_it_on_the_first_access(): void
    {
        $this->whatsappReady();
        $admin = User::factory()->create(['phone' => '5511900000001', 'phone_verified_at' => now()]);
        // Convite: só nome, e-mail e papel, também com a confirmação do celular obrigatória.
        $this->actingAs($admin)->post(route('settings.users.store'), ['name' => 'Nova', 'email' => 'nova@teste.test', 'role' => 'sender'])->assertSessionHasNoErrors();
        $created = User::where('email', 'nova@teste.test')->first();
        $this->assertNull($created->phone);
        $this->assertNull($created->phone_verified_at);
        // No primeiro acesso, a própria pessoa informa e confirma o número.
        $this->actingAs($created)->get(route('home'))->assertRedirect(route('phone.show'));
        $this->get(route('phone.show'))->assertInertia(fn ($p) => $p->where('step', 'phone')->where('phone', null));
    }

    // ---------------------------------------------------------------- recuperação de senha

    public function test_password_reset_by_whatsapp_code(): void
    {
        $this->whatsappReady();
        $this->fakeMeta();
        $user = User::factory()->create(['email' => 'ana@teste.test', 'phone' => '5511987654321', 'phone_verified_at' => now()]);
        $this->get(route('password.request'))->assertInertia(fn ($p) => $p->where('whatsapp', true));

        $this->post(route('password.whatsapp'), ['email' => 'ninguem@teste.test'])->assertRedirect(route('password.code'));
        $this->assertSame(0, WhatsappMessage::count(), 'e-mail desconhecido: mesma resposta, nada enviado');

        $this->post(route('password.whatsapp'), ['email' => 'ANA@teste.test'])->assertRedirect(route('password.code'));
        $this->get(route('password.code'))->assertOk()->assertInertia(fn ($p) => $p->component('Auth/PasswordCode')->where('email', 'ana@teste.test'));
        $this->post(route('password.code.verify'), ['code' => '12'])->assertSessionHasErrors('code');
        $res = $this->post(route('password.code.verify'), ['code' => $this->lastCode()]);
        $res->assertRedirect();
        $this->assertStringContainsString('/redefinir-senha/', $res->headers->get('Location'));
        $token = basename(parse_url($res->headers->get('Location'), PHP_URL_PATH));
        $this->post(route('password.update'), ['token' => $token, 'email' => 'ana@teste.test', 'password' => 'nova-senha', 'password_confirmation' => 'nova-senha'])->assertRedirect(route('login'));
        $this->assertTrue(Hash::check('nova-senha', $user->fresh()->password));
    }

    // ---------------------------------------------------------------- envelopes: convite, cota e código do signatário

    protected function sentEnvelope(User $sender, array $recipient): Envelope
    {
        $response = $this->actingAs($sender)->post(route('envelopes.store'))->assertRedirect();
        $env = Envelope::findOrFail(basename(dirname(parse_url($response->headers->get('Location'), PHP_URL_PATH))));
        $this->postJson(route('documents.store', $env), ['files' => [$this->fixturePdf()]])->assertOk();
        $this->put(route('envelopes.update', $env), ['subject' => 'Contrato de teste', 'recipients' => [array_replace(['type' => 'signer', 'name' => 'Maria Teste', 'email' => 'maria@teste.test', 'routing_order' => 1], $recipient)]])->assertSessionHasNoErrors();
        $env->refresh()->load(['documents', 'recipients']);
        $this->syncFields($env, [['document_id' => $env->documents[0]->id, 'recipient_id' => $env->recipients[0]->id, 'type' => 'signature', 'page' => 1, 'x' => 72, 'y' => 560, 'width' => 140, 'height' => 44]]);

        return $env->fresh();
    }

    public function test_invitation_goes_by_whatsapp_and_counts_on_the_plan_quota(): void
    {
        $this->whatsappReady(required: false);
        $this->fakeMeta();
        $plan = Plan::factory()->create(['max_whatsapp_month' => 1]);
        $sender = User::factory()->create(['account_id' => Account::factory()->create(['plan_id' => $plan->id])->id]);
        $env = $this->sentEnvelope($sender, ['email' => null, 'phone' => '(11) 98765-4321']);
        $this->assertSame('5511987654321', $env->recipients[0]->phone);
        $this->post(route('envelopes.send', $env))->assertSessionHasNoErrors();

        $m = WhatsappMessage::where('action', 'signing_invite')->first();
        $this->assertSame(['accepted', true, $sender->account_id, $env->id], [$m->status, $m->counts_quota, $m->account_id, $m->envelope_id]);
        Http::assertSent(fn (HttpRequest $r) => str_contains($r->url(), '/messages') && $r['template']['components'][0]['parameters'][0]['text'] === 'Maria Teste'
            && strlen($r['template']['components'][1]['parameters'][0]['text']) === Recipient::TOKEN_LENGTH);
        $this->assertTrue(AuditEvent::where('envelope_id', $env->id)->where('action', 'whatsapp_sent')->exists());
        $this->assertSame(['limit' => 1, 'used' => 1, 'remaining' => 0], app(WhatsAppService::class)->quota($sender->account->fresh()));

        // Cota esgotada: o reenvio vai só por e-mail e o WhatsApp fica registrado como "Não enviada".
        $this->travel(6)->minutes(); // um aviso por pessoa a cada 5 minutos
        $this->post(route('envelopes.resend', $env));
        $this->assertSame('skipped', WhatsappMessage::latest('id')->first()->status);
        $this->assertSame(1, WhatsappMessage::countingQuota($sender->account_id)->count());
    }

    public function test_whatsapp_as_the_only_delivery_channel_sends_without_email(): void
    {
        $this->whatsappReady(required: false);
        $this->fakeMeta();
        $sender = User::factory()->create(['account_id' => Account::factory()->create(['plan_id' => Plan::factory()->create(['max_whatsapp_month' => 10])->id])->id]);
        $env = $this->sentEnvelope($sender, ['email' => null, 'phone' => '(11) 99234-5678']);
        $this->assertSame([null, '5511992345678', 'whatsapp'], [$env->recipients[0]->email, $env->recipients[0]->phone, $env->recipients[0]->channel()]);
        $this->post(route('envelopes.send', $env))->assertSessionHasNoErrors();

        $this->assertSame('sent', $env->fresh()->status);
        $this->assertSame('5511992345678', WhatsappMessage::where('action', 'signing_invite')->first()->to);
        Http::assertSent(fn (HttpRequest $r) => str_contains($r->url(), '/messages') && $r['to'] === '+551192345678');
        $this->assertTrue(AuditEvent::where('envelope_id', $env->id)->where('action', 'sent')->where('description', 'like', '%+55 11 99234-5678%')->exists());
    }

    public function test_whatsapp_quota_must_cover_the_invitations(): void
    {
        $this->whatsappReady(required: false);
        $this->fakeMeta();
        $sender = User::factory()->create(['account_id' => Account::factory()->create(['plan_id' => Plan::factory()->create(['max_whatsapp_month' => 1])->id])->id]);
        $channel = fn () => collect(app(SendingCapabilities::class)->forUser($sender->fresh(), false)['channels'])->firstWhere('key', 'whatsapp');
        $this->assertTrue($channel()['available']);
        $env = $this->sentEnvelope($sender, ['email' => null, 'phone' => '(11) 98765-4321', 'channel' => 'whatsapp', 'auth_method' => 'link']);
        $person = fn (string $name, string $phone) => ['type' => 'signer', 'name' => $name, 'email' => null, 'phone' => $phone, 'channel' => 'whatsapp', 'auth_method' => 'link', 'routing_order' => 1];
        $this->put(route('envelopes.update', $env), ['send' => true, 'recipients' => [$person('Maria Teste', '(11) 98765-4321'), $person('João Teste', '(11) 98765-4322')]])->assertSessionHasErrors('envelope');
        $this->assertStringContainsString('O limite mensal de mensagens por WhatsApp do seu plano não comporta os convites', session('errors')->get('envelope')[0]);
        $this->assertSame('created', $env->fresh()->status);

        $this->put(route('envelopes.update', $env), ['send' => true, 'recipients' => [$person('Maria Teste', '(11) 98765-4321')]])->assertSessionHasNoErrors();
        $this->assertSame('sent', $env->fresh()->status);
        $this->assertSame(['available' => false, 'reason' => 'O limite mensal de envios pelo WhatsApp do plano foi atingido.'], collect($channel())->only(['available', 'reason'])->all());
    }

    public function test_plan_without_whatsapp_hides_the_option_and_blocks_the_code(): void
    {
        $this->whatsappReady(required: false);
        $plan = Plan::factory()->create(['max_whatsapp_month' => 0]);
        $sender = User::factory()->create(['account_id' => Account::factory()->create(['plan_id' => $plan->id])->id]);
        $this->assertFalse(app(WhatsAppService::class)->senderOptions($sender->account)['available']);
        $env = $this->sentEnvelope($sender, ['phone' => '(11) 98765-4321', 'whatsapp_auth' => true]);
        $this->post(route('envelopes.send', $env))->assertSessionHasErrors('envelope');
        $this->assertSame('created', $env->fresh()->status);
    }

    public function test_signer_must_confirm_whatsapp_code_before_opening_the_document(): void
    {
        $this->whatsappReady(required: false);
        $this->fakeMeta();
        $sender = User::factory()->create();
        $env = $this->sentEnvelope($sender, ['phone' => '(11) 98765-4321', 'whatsapp_auth' => true]);
        $this->post(route('envelopes.send', $env))->assertSessionHasNoErrors();
        auth()->logout();
        $r = $env->recipients()->first();
        $token = $r->issueToken();
        $doc = $env->documents()->first();

        $this->get(route('signing.show', $token))->assertInertia(fn ($p) => $p->where('needsWhatsApp', true)->where('documents', [])->where('whatsapp.masked', '+55 11 •••••-4321')->where('whatsapp.sent', false));
        $this->get(route('signing.document', [$token, $doc->id]))->assertForbidden();
        $this->assertSame('sent', $r->fresh()->status, 'não conta como aberto antes do código');

        $this->post(route('signing.whatsapp.send', $token))->assertSessionHasNoErrors();
        $code = $this->lastCode();
        $this->post(route('signing.whatsapp.verify', $token), ['code' => $code === '999999' ? '000000' : '999999'])->assertSessionHasErrors('code');
        $this->post(route('signing.whatsapp.verify', $token), ['code' => $code])->assertRedirect(route('signing.show', $token));
        $this->get(route('signing.show', $token))->assertInertia(fn ($p) => $p->where('needsWhatsApp', false)->has('documents', 1));
        $this->get(route('signing.document', [$token, $doc->id]))->assertOk();
        $this->assertTrue(AuditEvent::where('envelope_id', $env->id)->where('action', 'whatsapp_verified')->exists());
        $this->assertTrue(AuditEvent::where('envelope_id', $env->id)->where('action', 'whatsapp_code_failed')->exists());
        $this->assertSame(1, WhatsappMessage::where('action', 'signing_code')->where('counts_quota', true)->count());
    }

    public function test_plan_and_account_limits_accept_the_whatsapp_quota(): void
    {
        $sa = User::factory()->superadmin()->create();
        $this->actingAs($sa)->post(route('superadmin.plans.store'), ['name' => 'Pro', 'price' => 99, 'cycle' => 'monthly', 'max_whatsapp_month' => 500, 'active' => true])->assertSessionHasNoErrors();
        $plan = Plan::where('name', 'Pro')->first();
        $this->assertSame(500, $plan->max_whatsapp_month);
        $acc = Account::factory()->create(['plan_id' => $plan->id]);
        $this->put(route('superadmin.accounts.update', $acc), ['name' => $acc->name, 'plan_id' => $plan->id, 'custom_limits' => ['max_whatsapp_month' => 50]])->assertSessionHasNoErrors();
        $this->assertSame(50, $acc->fresh()->limit('max_whatsapp_month'));
        $this->get(route('superadmin.accounts.show', $acc))->assertInertia(fn ($p) => $p->where('usage.max_whatsapp_month', 50)->where('usage.whatsapp_month', 0));
    }

    public function test_integration_test_reads_account_numbers_and_templates(): void
    {
        $sa = User::factory()->superadmin()->create();
        Http::fake([
            'graph.facebook.com/v27.0/debug_token*' => Http::response(['data' => ['is_valid' => true, 'expires_at' => 0, 'type' => 'SYSTEM_USER', 'scopes' => ['whatsapp_business_management', 'whatsapp_business_messaging'], 'app_id' => '333']]),
            'graph.facebook.com/v27.0/111/phone_numbers*' => Http::response(['data' => [['id' => '222', 'display_phone_number' => '+55 11 4000-0000', 'verified_name' => 'ODSign', 'quality_rating' => 'GREEN', 'status' => 'CONNECTED', 'platform_type' => 'CLOUD_API']]]),
            'graph.facebook.com/v27.0/111/subscribed_apps*' => Http::response(['data' => [['whatsapp_business_api_data' => ['id' => '333']]]]),
            'graph.facebook.com/v27.0/111/message_templates*' => Http::response(['data' => [['id' => '77', 'name' => 'odsign_codigo', 'language' => 'pt_BR', 'status' => 'APPROVED', 'category' => 'AUTHENTICATION', 'components' => [['type' => 'BODY', 'text' => '*{{1}}* é seu código de verificação.']], 'quality_score' => ['score' => 'GREEN']]], 'paging' => ['cursors' => ['after' => 'x']]]),
            'graph.facebook.com/v27.0/111*' => Http::response(['id' => '111', 'name' => 'ODSign Plataforma', 'currency' => 'BRL']),
        ]);
        $this->actingAs($sa)->put(route('superadmin.integrations.update', 'whatsapp'), ['active' => true, 'credentials' => ['token' => ' EAAG-TOKEN ', 'waba_id' => '111', 'phone_number_id' => '222', 'app_id' => '333', 'app_secret' => self::SECRET]])->assertSessionHas('success');
        $i = Integration::where('type', 'whatsapp')->first();
        $this->assertSame('EAAG-TOKEN', $i->credential('token'));
        $this->assertSame(40, strlen((string) $i->credential('verify_token')), 'token de verificação gerado');

        $this->post(route('superadmin.integrations.test', 'whatsapp'))->assertSessionHas('success');
        $this->assertTrue($i->fresh()->last_test_ok);
        $snapshot = app(WhatsAppService::class)->snapshot();
        $this->assertSame(['ODSign Plataforma', true, 0], [$snapshot['waba']['name'], $snapshot['subscribed'], $snapshot['token']['expires_at']]);
        $this->assertSame('GREEN', WhatsappTemplate::where('name', 'odsign_codigo')->first()->quality);
        $this->get(route('superadmin.integrations.index'))->assertInertia(fn ($p) => $p->where('integrations.whatsapp.credentials.token', '••••OKEN'));
    }

    // ---------------------------------------------------------------- modelos já existentes na conta da Meta

    /** Modelos como os aprovados na conta real (botões em /s/{{1}} e /envelopes/{{1}}, parâmetros numerados). */
    protected function existingTemplates(): void
    {
        $app = rtrim((string) config('app.url'), '/');
        $make = fn (string $name, string $body, ?string $url = null, string $status = 'APPROVED') => WhatsappTemplate::updateOrCreate(['name' => $name, 'language' => 'pt_BR'], [
            'meta_id' => (string) random_int(1000, 999999), 'category' => 'UTILITY', 'status' => $status, 'parameter_format' => 'POSITIONAL', 'variables' => null,
            'components' => array_values(array_filter([['type' => 'BODY', 'text' => $body], ['type' => 'FOOTER', 'text' => 'Mensagem automática do ODSign'], $url ? ['type' => 'BUTTONS', 'buttons' => [['type' => 'URL', 'text' => 'Acessar documento', 'url' => $url]]] : null])),
        ]);
        $make('odsign_envelope_invite', 'Olá, {{1}}. O remetente {{2}} enviou o documento "{{3}}" para você no ODSign. Use o botão abaixo para acessá-lo.', $app.'/s/{{1}}');
        $make('odsign_envelope_resend', 'Olá, {{1}}. O remetente {{2}} reenviou o documento "{{3}}" para você no ODSign. O link substitui o anterior.', $app.'/s/{{1}}');
        $make('odsign_envelope_declined', 'Olá, {{1}}. O documento "{{2}}", enviado por {{3}}, foi recusado por um participante no ODSign.');
        $make('odsign_envelope_declined_sender', 'Olá, {{1}}. O envelope "{{2}}" foi recusado por um participante no ODSign. Consulte o motivo no painel.', $app.'/envelopes/{{1}}');
        $make('odsign_recipient_signed', 'Olá, {{1}}. O participante {{2}} concluiu a própria etapa no envelope "{{3}}" no ODSign.', $app.'/envelopes/{{1}}');
        $make('odsign_envelope_completed_sender', 'Olá, {{1}}. O envelope "{{2}}" foi concluído por todos os participantes no ODSign.', $app.'/envelopes/{{1}}');
        $make('odsign_envelope_delegated', 'Olá, {{1}}. A assinatura do envelope "{{2}}" foi transferida para {{3}} no ODSign.', $app.'/envelopes/{{1}}');
        $make('odsign_convite', 'Olá, {{1}}. Você recebeu o documento *{{2}}*, enviado por {{3}}, para assinatura eletrônica.', $app.'/assinar/{{1}}', 'PENDING');
    }

    public function test_short_signing_link_opens_the_signing_page(): void
    {
        $this->get('/s/'.str_repeat('a', 40))->assertRedirect(route('signing.show', str_repeat('a', 40)));
        $this->get('/s/k3J9xQ2mWvR')->assertRedirect(route('signing.show', 'k3J9xQ2mWvR'));
        $this->get('/s/curto')->assertNotFound();
    }

    public function test_existing_templates_are_guessed_and_linked_to_the_matching_actions(): void
    {
        $this->whatsappReady();
        WhatsappTemplate::whereIn('name', ['odsign_convite'])->delete();
        WhatsappAction::query()->update(['whatsapp_template_id' => null, 'active' => false, 'mapping' => null]);
        $this->existingTemplates();
        $code = WhatsappTemplate::where('name', 'odsign_codigo')->first();
        WhatsappAction::find('phone_verification')->update(['whatsapp_template_id' => $code->id, 'active' => true, 'mapping' => ['body.1' => 'codigo', 'button.0' => 'codigo']]);
        // Ação já configurada com um modelo ainda em análise: troca pelo aprovado correspondente.
        $pending = WhatsappTemplate::where('name', 'odsign_convite')->first();
        WhatsappAction::find('signing_invite')->update(['whatsapp_template_id' => $pending->id, 'active' => true, 'mapping' => TemplateSchema::autoMapping($pending, WhatsAppActions::get('signing_invite')['variables'])]);

        $sa = User::factory()->superadmin()->create();
        $this->actingAs($sa)->post(route('superadmin.whatsapp.actions.autolink'))->assertSessionHas('success');

        $invite = WhatsappAction::with('template')->find('signing_invite');
        $this->assertSame('odsign_envelope_invite', $invite->template->name);
        $this->assertSame(['body.1' => 'nome', 'body.2' => 'remetente', 'body.3' => 'documento', 'button.0' => 'link'], $invite->mapping);
        $this->assertSame('odsign_codigo', WhatsappAction::find('phone_verification')->template->name, 'pronta: não troca');
        $this->assertTrue(app(WhatsAppService::class)->ready('signing_invite'));
        // Modelos de avisos retirados (reenvio próprio, recusa, avisos ao remetente) e de delegação ficam sem ação.
        foreach (['odsign_envelope_resend', 'odsign_envelope_declined', 'odsign_envelope_declined_sender', 'odsign_recipient_signed', 'odsign_envelope_completed_sender', 'odsign_envelope_delegated'] as $name) {
            $this->assertNull(WhatsappTemplate::where('name', $name)->first()->actions()->first(), "{$name} não deveria ter ação");
        }
    }

    public function test_code_actions_accept_utility_templates_with_the_code_in_a_parameter(): void
    {
        $this->whatsappReady();
        $this->fakeMeta();
        $sa = User::factory()->superadmin()->create();
        $utility = WhatsappTemplate::create(['meta_id' => '5555', 'name' => 'codigo_utilidade', 'language' => 'pt_BR', 'category' => 'UTILITY', 'status' => 'APPROVED', 'parameter_format' => 'POSITIONAL', 'components' => [
            ['type' => 'BODY', 'text' => 'Olá, {{1}}. Seu código de verificação no ODSign é *{{2}}*. Ele vale por 10 minutos.'],
            ['type' => 'BUTTONS', 'buttons' => [['type' => 'COPY_CODE', 'text' => 'Copiar código', 'example' => '123456']]],
        ]]);
        $this->assertSame(['body.1' => 'nome', 'body.2' => 'codigo', 'button.0' => 'codigo'], TemplateSchema::autoMapping($utility, WhatsAppActions::get('phone_verification')['variables']));
        $this->actingAs($sa)->put(route('superadmin.whatsapp.actions.update', 'phone_verification'), ['template_id' => $utility->id, 'active' => true, 'required' => true])->assertSessionHasNoErrors();
        $this->assertTrue(app(WhatsAppService::class)->ready('phone_verification'));
        $this->get(route('superadmin.whatsapp.index'))->assertInertia(fn ($p) => $p->where('actions.0.key', 'phone_verification')->where('actions.0.warnings.0', fn ($w) => str_contains($w, 'Autenticação')));

        $user = User::factory()->create(['name' => 'Ana Souza', 'phone' => '5511987654321']);
        $this->actingAs($user)->post(route('phone.send'), ['phone' => '(11) 98765-4321'])->assertSessionHasNoErrors();
        $sent = collect(Http::recorded())->map(fn ($pair) => $pair[0])->last()->data();
        $this->assertSame('Ana Souza', $sent['template']['components'][0]['parameters'][0]['text']);
        $code = $sent['template']['components'][0]['parameters'][1]['text'];
        $this->assertSame(['type' => 'button', 'sub_type' => 'copy_code', 'index' => '0', 'parameters' => [['type' => 'coupon_code', 'coupon_code' => $code]]], $sent['template']['components'][1]);
        $this->post(route('phone.verify'), ['code' => $code])->assertRedirect(route('home'));
        $this->assertNotNull($user->fresh()->phone_verified_at);

        // Sem o código em nenhum parâmetro, o modelo não serve para códigos.
        $plain = WhatsappTemplate::where('name', 'odsign_convite')->first();
        $this->actingAs($sa)->put(route('superadmin.whatsapp.actions.update', 'password_reset'), ['template_id' => $plain->id, 'active' => true])->assertSessionHasErrors('mapping');
    }

    public function test_only_the_essential_goes_by_whatsapp(): void
    {
        $this->whatsappReady(required: false);
        $this->fakeMeta();
        $sender = User::factory()->create(['name' => 'Remetente Teste', 'phone' => '5521999998888', 'phone_verified_at' => now()]);

        // Forma de envio e-mail (celular informado só para o código): convite e lembretes não vão pelo WhatsApp.
        $byEmail = $this->sentEnvelope($sender, ['phone' => '(11) 98765-4321']);
        $this->post(route('envelopes.send', $byEmail))->assertSessionHasNoErrors();
        $this->assertSame(0, WhatsappMessage::count());

        // Só pelo celular: convite, reenvio (mesmo modelo do convite), aviso de expiração (como lembrete, com o novo
        // link) e documento concluído. Anulação e recusa não vão pelo WhatsApp, nem ao remetente.
        $env = $this->sentEnvelope($sender, ['email' => null, 'phone' => '(11) 98765-4321']);
        $this->post(route('envelopes.send', $env))->assertSessionHasNoErrors();
        $this->travel(6)->minutes(); // um aviso por pessoa a cada 5 minutos
        $this->post(route('envelopes.resend', $env))->assertSessionHasNoErrors();
        $this->assertTrue(AuditEvent::where('envelope_id', $env->id)->where('description', 'like', 'Convite reenviado enviado por WhatsApp%')->exists());
        $env->update(['expires_at' => now()->addDays(2)]);
        $r = $env->recipients()->first();
        $notifier = app(Notifier::class);
        $notifier->expiring($env->fresh(), $r, $r->issueToken());
        $notifier->voided($env->fresh(), $r);
        $notifier->completed($env->fresh(), $r, 'https://exemplo.test', $r->issueToken());
        $notifier->carbonCopy($byEmail->fresh(), $byEmail->recipients()->first(), 'https://exemplo.test', 'token');

        auth()->logout();
        $this->post(route('signing.decline', $r->issueToken()), ['reason' => 'Valor errado'])->assertRedirect();
        $this->assertSame(['signing_invite', 'signing_invite', 'signing_reminder', 'envelope_completed'], WhatsappMessage::orderBy('id')->pluck('action')->all());
        $this->assertFalse(WhatsappMessage::where('to', '5521999998888')->exists(), 'remetente não recebe avisos pelo WhatsApp');
    }

    // ---------------------------------------------------------------- revisão de integridade (10/11/2026)

    public function test_failed_resend_keeps_the_previous_code_valid(): void
    {
        $this->whatsappReady();
        $n = 0;
        Http::fake(['graph.facebook.com/v27.0/222/messages*' => function () use (&$n) {
            $n++;

            return $n === 1
                ? Http::response(['contacts' => [['wa_id' => '5511987654321']], 'messages' => [['id' => 'wamid.OK1']]])
                : Http::response(['error' => ['message' => 'Rate limit hit', 'code' => 131056]], 400);
        }]);
        $user = User::factory()->create(['phone' => '5511987654321']);
        $this->actingAs($user)->post(route('phone.send'), ['phone' => '(11) 98765-4321'])->assertSessionHasNoErrors();
        $first = $this->lastCode();

        // Reenvio depois do intervalo, mas a Meta recusa: o código já recebido continua valendo.
        $this->travel(WhatsAppCodes::RESEND_SECONDS + 1)->seconds();
        $this->post(route('phone.send'), ['phone' => '(11) 98765-4321'])->assertSessionHasErrors('phone');
        $this->assertSame(1, WhatsappCode::count());
        $this->post(route('phone.verify'), ['code' => $first])->assertRedirect(route('home'));
        $this->assertNotNull($user->fresh()->phone_verified_at);
    }

    public function test_successful_resend_invalidates_the_previous_code(): void
    {
        $this->whatsappReady();
        $this->fakeMeta();
        $user = User::factory()->create(['phone' => '5511987654321']);
        $this->actingAs($user)->post(route('phone.send'), ['phone' => '(11) 98765-4321'])->assertSessionHasNoErrors();
        $first = $this->lastCode();
        $this->travel(WhatsAppCodes::RESEND_SECONDS + 1)->seconds();
        $this->post(route('phone.send'), ['phone' => '(11) 98765-4321'])->assertSessionHasNoErrors();
        $second = $this->lastCode();
        $this->assertSame(1, WhatsappCode::whereNull('consumed_at')->count());
        $this->assertNotNull(WhatsappCode::orderBy('id')->first()->consumed_at);
        if ($first !== $second) {
            $this->post(route('phone.verify'), ['code' => $first])->assertSessionHasErrors('code');
        }
        $this->post(route('phone.verify'), ['code' => $second])->assertRedirect(route('home'));
        $this->assertDatabaseMissing('whatsapp_codes', ['code_hash' => $second]);
    }

    public function test_superadmin_test_shows_the_current_problem_not_an_old_error(): void
    {
        $this->whatsappReady();
        $this->fakeMeta();
        $sa = User::factory()->superadmin()->create();
        WhatsappMessage::create(['action' => 'signing_invite', 'to' => '5511987654321', 'status' => 'failed', 'user_id' => $sa->id, 'error' => 'Erro antigo de outro teste']);
        WhatsappTemplate::where('name', 'odsign_convite')->update(['status' => 'PENDING']);

        $this->actingAs($sa)->post(route('superadmin.whatsapp.actions.test', 'signing_invite'), ['phone' => '(11) 98765-4321'])
            ->assertSessionHasErrors(['phone' => 'O modelo "odsign_convite" ainda não está aprovado pela Meta (Em análise).']);
        Http::assertNothingSent();
    }

    public function test_webhook_refuses_everything_without_the_app_secret_and_reprocessing_is_idempotent(): void
    {
        config(['services.whatsapp' => []]);
        Integration::create(['type' => 'whatsapp', 'active' => true, 'credentials' => ['token' => self::TOKEN, 'waba_id' => '111', 'phone_number_id' => '222']]);
        app(IntegrationConfigurator::class)->apply();
        $m = WhatsappMessage::create(['action' => 'signing_invite', 'to' => '5511987654321', 'wamid' => 'wamid.IDEM', 'status' => 'accepted']);
        $body = json_encode(['object' => 'whatsapp_business_account', 'entry' => [['changes' => [['field' => 'messages', 'value' => ['statuses' => [['id' => 'wamid.IDEM', 'status' => 'delivered', 'timestamp' => '1800000000']]]]]]]]);

        // Sem segredo do app e sem token de verificação: nada é aceito, nem com assinatura "válida" para um segredo vazio.
        $this->call('POST', route('webhooks.whatsapp'), [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_X_HUB_SIGNATURE_256' => 'sha256='.hash_hmac('sha256', $body, '')], $body)->assertUnauthorized();
        $this->get('/webhooks/whatsapp?hub.mode=subscribe&hub.verify_token=&hub.challenge=1')->assertForbidden();
        $this->assertSame('accepted', $m->fresh()->status);
        $this->assertFalse(MetaClient::validSignature($body, 'sha256='.hash_hmac('sha256', $body, self::SECRET), null));

        // Com o segredo: a reentrega do mesmo evento não muda a data nem faz o status voltar.
        Integration::where('type', 'whatsapp')->first()->update(['credentials' => ['token' => self::TOKEN, 'waba_id' => '111', 'phone_number_id' => '222', 'app_secret' => self::SECRET]]);
        $this->signedPost($body)->assertOk();
        $delivered = $m->fresh()->delivered_at;
        $this->assertSame('delivered', $m->fresh()->status);
        $this->travel(5)->minutes();
        $this->signedPost($body)->assertOk();
        $this->assertTrue($delivered->equalTo($m->fresh()->delivered_at));
        $this->signedPost(str_replace('"delivered"', '"sent"', $body))->assertOk();
        $this->assertSame('delivered', $m->fresh()->status);
        // Corpo alterado depois de assinado: recusado.
        $this->call('POST', route('webhooks.whatsapp'), [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_X_HUB_SIGNATURE_256' => 'sha256='.hash_hmac('sha256', $body, self::SECRET)], str_replace('"delivered"', '"read"', $body))->assertUnauthorized();
        $this->assertSame('delivered', $m->fresh()->status);
    }

    // ---------------------------------------------------------------- revisão de integridade (10/11/2026 18:30)

    public function test_code_allows_at_most_five_attempts_and_is_single_use(): void
    {
        $this->whatsappReady();
        $this->fakeMeta();
        $user = User::factory()->create(['email' => 'bia@teste.test', 'phone' => '5511987654321', 'phone_verified_at' => now()]);
        $codes = app(WhatsAppCodes::class);

        // 5 tentativas erradas: nem o código certo vale depois (e o contador não passa do limite).
        $codes->send('password', $user, $user->phone);
        $right = $this->lastCode();
        $wrong = $right === '000000' ? '111111' : '000000';
        for ($i = 1; $i <= WhatsAppCodes::MAX_ATTEMPTS; $i++) {
            try {
                $codes->verify('password', $user, $wrong);
                $this->fail('Código errado aceito');
            } catch (\RuntimeException $e) {
                $this->assertStringContainsString($i < WhatsAppCodes::MAX_ATTEMPTS ? 'Código incorreto' : 'Tentativas esgotadas', $e->getMessage());
            }
        }
        try {
            $codes->verify('password', $user, $right);
            $this->fail('Código aceito depois das tentativas esgotadas');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('Tentativas esgotadas', $e->getMessage());
        }
        $this->assertSame(WhatsAppCodes::MAX_ATTEMPTS, WhatsappCode::first()->attempts);

        // Código certo: vale uma vez só.
        $this->travel(WhatsAppCodes::RESEND_SECONDS + 1)->seconds();
        $codes->send('password', $user, $user->phone);
        $right = $this->lastCode();
        $this->assertNotNull($codes->verify('password', $user, $right)->consumed_at);
        $this->expectExceptionMessage('Peça um código para continuar.');
        $codes->verify('password', $user, $right);
    }

    public function test_webhook_template_event_matches_pt_br_by_name_and_language_without_the_meta_id(): void
    {
        $this->whatsappReady();
        $pt = WhatsappTemplate::where('name', 'odsign_convite')->first();
        $en = WhatsappTemplate::create(['meta_id' => '9003', 'name' => 'odsign_convite', 'language' => 'en_US', 'category' => 'UTILITY', 'status' => 'APPROVED', 'components' => $pt->components]);
        // ID que o app não conhece: casa pelo nome e pelo idioma do webhook ("pt-BR" = "pt_BR"), sem tocar no en_US.
        $body = json_encode(['object' => 'whatsapp_business_account', 'entry' => [['changes' => [['field' => 'message_template_status_update', 'value' => [
            'event' => 'PAUSED', 'message_template_id' => 123456789, 'message_template_name' => 'odsign_convite', 'message_template_language' => 'pt-BR', 'reason' => 'NONE',
        ]]]]]]);
        $this->signedPost($body)->assertOk();
        $this->assertSame(['PAUSED', 'APPROVED'], [$pt->fresh()->status, $en->fresh()->status]);
        $this->assertFalse(app(WhatsAppService::class)->ready('signing_invite'));
        Http::assertNothingSent();
    }

    public function test_webhook_status_with_unexpected_error_format_does_not_drop_the_rest_of_the_batch(): void
    {
        $this->whatsappReady();
        $bad = WhatsappMessage::create(['action' => 'signing_invite', 'to' => '5511987654321', 'wamid' => 'wamid.RUIM', 'status' => 'accepted', 'counts_quota' => true]);
        $good = WhatsappMessage::create(['action' => 'signing_invite', 'to' => '5511987654322', 'wamid' => 'wamid.BOM', 'status' => 'accepted']);
        $body = json_encode(['object' => 'whatsapp_business_account', 'entry' => [['changes' => [['field' => 'messages', 'value' => ['statuses' => [
            ['id' => 'wamid.RUIM', 'status' => 'failed', 'timestamp' => '1800000000', 'errors' => [['code' => 131026, 'title' => ['inesperado'], 'error_data' => ['details' => ['lista']]]], 'pricing' => ['category' => ['x']]],
            'formato-invalido',
            ['id' => 'wamid.BOM', 'status' => 'delivered', 'timestamp' => '1800000001'],
        ]]]]]]]);
        $this->signedPost($body)->assertOk();
        $this->assertSame(['failed', '131026'], [$bad->fresh()->status, $bad->fresh()->error_code]);
        $this->assertStringContainsString('falha na entrega', (string) $bad->fresh()->error);
        $this->assertNull($bad->fresh()->pricing_category);
        $this->assertSame('delivered', $good->fresh()->status);
    }

    public function test_failed_messages_do_not_count_in_the_quota(): void
    {
        $this->whatsappReady();
        $account = Account::factory()->create();
        WhatsappMessage::create(['account_id' => $account->id, 'action' => 'signing_invite', 'to' => '5511987654321', 'wamid' => 'wamid.A', 'status' => 'delivered', 'counts_quota' => true]);
        WhatsappMessage::create(['account_id' => $account->id, 'action' => 'signing_invite', 'to' => '5511987654321', 'status' => 'failed', 'counts_quota' => true, 'error' => 'Meta (131026): número sem WhatsApp']);
        $this->assertSame(1, WhatsappMessage::countingQuota($account->id)->count());
    }

    public function test_choosing_a_number_with_the_integration_off_warns_that_the_env_still_sends(): void
    {
        $this->whatsappReady();
        Setting::put('whatsapp.snapshot', json_encode(['fetched_at' => now()->toIso8601String(), 'error' => null, 'waba' => null, 'numbers' => [['id' => '222'], ['id' => '444']], 'subscribed' => true]));
        $sa = User::factory()->superadmin()->create();
        $this->actingAs($sa)->post(route('superadmin.whatsapp.numbers.use', '444'))->assertSessionHas('success');
        $this->assertSame('444', config('services.whatsapp.phone_number_id'));
        $this->post(route('superadmin.whatsapp.numbers.use', '999'))->assertNotFound();

        Integration::where('type', 'whatsapp')->update(['active' => false]);
        config(['services.whatsapp' => ['token' => 'env-token', 'waba_id' => '111', 'phone_number_id' => '222']]);
        $this->post(route('superadmin.whatsapp.numbers.use', '444'))->assertSessionHas('error', fn ($m) => str_contains($m, 'credenciais do .env'));
        $this->assertSame('222', config('services.whatsapp.phone_number_id'));
        $this->assertSame('444', Integration::where('type', 'whatsapp')->first()->credential('phone_number_id'));
    }

    public function test_configuring_the_webhook_takes_the_number_back_from_another_system(): void
    {
        Integration::create(['type' => 'whatsapp', 'active' => true, 'credentials' => [
            'token' => self::TOKEN, 'waba_id' => '111', 'phone_number_id' => '222', 'app_id' => '333', 'app_secret' => self::SECRET, 'verify_token' => 'verifica-123', 'api_version' => 'v27.0',
        ]]);
        app(IntegrationConfigurator::class)->apply();
        $this->actingAs(User::factory()->superadmin()->create());
        $override = 'https://outro.exemplo.com.br/webhooks/whatsapp';
        Http::fake(function (HttpRequest $r) use (&$override) {
            $path = (string) parse_url($r->url(), PHP_URL_PATH);
            if ($path === '/v27.0/222') {
                if ($r->method() === 'POST') {
                    $override = $r->data()['webhook_configuration']['override_callback_uri'];

                    return Http::response(['success' => true]);
                }

                return Http::response(['id' => '222', 'webhook_configuration' => array_filter(['phone_number' => $override, 'application' => route('webhooks.whatsapp')])]);
            }

            return Http::response(['success' => true, 'data' => []]);
        });
        $this->post(route('superadmin.whatsapp.subscribe'))->assertSessionHas('success', fn ($m) => str_contains($m, 'outro.exemplo.com.br'));
        $this->assertSame('', $override);
        $posts = fn () => collect(Http::recorded())->filter(fn ($p) => $p[0]->method() === 'POST' && parse_url($p[0]->url(), PHP_URL_PATH) === '/v27.0/222')->count();
        $this->assertSame(1, $posts());
        // Sem desvio, o número não é alterado.
        $this->post(route('superadmin.whatsapp.subscribe'))->assertSessionHas('success');
        $this->assertSame(1, $posts());
    }
}
