<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Models\ActivityLog;
use App\Models\AuditEvent;
use App\Models\Envelope;
use App\Models\Integration;
use App\Models\Payment;
use App\Models\Plan;
use App\Models\Setting;
use App\Models\Signup;
use App\Models\SmsAction;
use App\Models\SmsCode;
use App\Models\SmsMessage;
use App\Models\Subscription;
use App\Models\User;
use App\Models\WhatsappMessage;
use App\Services\Billing\BillingReminders;
use App\Services\IntegrationConfigurator;
use App\Services\Notifier;
use App\Services\SignupService;
use App\Services\Sms\ComteleClient;
use App\Services\Sms\SmsActions;
use App\Services\Sms\SmsException;
use App\Services\Sms\SmsService;
use App\Services\Sms\SmsText;
use Database\Seeders\PlanCatalogSeeder;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * SMS da plataforma com a Comtele (a SMS Mais desligada, como numa instalação só com a reserva): cliente, texto e
 * partes, painel do Superadmin, webhook, cadastro público com código por SMS, forma de envio SMS com cota por
 * plano, código do signatário, confirmação do celular, recuperação de senha e lembretes de cobrança. A SMS Mais e
 * a reserva automática ficam em SmsProvidersTest. Nunca chama a Comtele de verdade (Http::fake).
 */
class SmsIntegrationTest extends TestCase
{
    protected const KEY = '11111111-2222-3333-4444-555555555555';

    protected const HOOK = 'TokenSecretoDoWebhookSms1234567890abcd';

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
    }

    /** Integração ativa (Painel Novo, rota 17) e as ações ligadas com o texto padrão. */
    protected function smsReady(array $only = []): void
    {
        Integration::create(['type' => 'sms', 'active' => true, 'credentials' => ['api_key' => self::KEY, 'api' => 'v4', 'route' => 17, 'webhook_token' => self::HOOK]]);
        app(IntegrationConfigurator::class)->apply();
        foreach (array_keys(SmsActions::ACTIONS) as $key) {
            if (! $only || in_array($key, $only, true)) {
                SmsAction::create(['action' => $key, 'active' => true]);
            }
        }
        app(SmsService::class)->forget();
    }

    /** Comtele aceita os envios; devolve um requestId diferente por SMS. */
    protected function fakeComtele(array $extra = []): void
    {
        $n = 0;
        Http::fake($extra + [
            'api.comtele.com.br/messages/sms/send' => function () use (&$n) {
                $n++;

                return Http::response(['hasError' => false, 'message' => null, 'totalRecords' => 1, 'errors' => null, 'object' => ['requestId' => "00000000-0000-0000-0000-00000000000{$n}", 'status' => 'queued']]);
            },
            'api.comtele.com.br/balance' => Http::response(['hasError' => false, 'message' => null, 'totalRecords' => 1, 'object' => ['balance' => 1234.5]]),
            'api.comtele.com.br/routes' => Http::response(['hasError' => false, 'message' => null, 'totalRecords' => 1, 'object' => [['id' => 17, 'displayName' => 'Rota Brasil', 'farePrice' => 0.07, 'productName' => 'SMS', 'productId' => 1, 'replyFarePrice' => 0]]]),
        ]);
    }

    /** @return list<HttpRequest> envios de SMS registrados */
    protected function sends(): array
    {
        return collect(Http::recorded())->map(fn ($pair) => $pair[0])->filter(fn (HttpRequest $r) => str_contains($r->url(), '/messages/sms/send'))->values()->all();
    }

    protected function lastText(): string
    {
        $last = collect($this->sends())->last();

        return (string) ($last?->data()['message'] ?? '');
    }

    protected function lastCode(): string
    {
        preg_match('/\b(\d{6})\b/', $this->lastText(), $m);

        return $m[1] ?? '';
    }

    protected function webhook(array $payload, string $token = self::HOOK)
    {
        return $this->postJson(route('webhooks.sms', $token), $payload);
    }

    // ---------------------------------------------------------------- cliente e texto

    public function test_client_sends_with_api_key_route_and_custom_and_never_leaks_the_key(): void
    {
        $this->fakeComtele();
        $client = new ComteleClient(self::KEY, 'v4', 17);
        $res = $client->send('5511987654321', 'Olá', 'signing_invite', 'odsign:9');
        $this->assertSame('00000000-0000-0000-0000-000000000001', $res['request_id']);
        Http::assertSent(fn (HttpRequest $r) => $r->url() === 'https://api.comtele.com.br/messages/sms/send' && $r->hasHeader('x-api-key', self::KEY)
            && $r['receivers'] === ['5511987654321'] && $r['route'] === 17 && $r['tag'] === 'signing_invite' && $r['custom'] === 'odsign:9' && $r['contactGroups'] === [] && $r['scheduleDate'] === null);
        $this->assertSame(1234.5, $client->balance());
        $this->assertSame([['id' => 17, 'name' => 'Rota Brasil', 'product' => 'SMS', 'price' => 0.07]], $client->routes());
    }

    public function test_client_errors_hide_the_key_and_mark_transient_failures(): void
    {
        Http::fake([
            'api.comtele.com.br/balance' => Http::response(['hasError' => true, 'message' => 'Chave '.self::KEY.' inválida', 'errors' => []], 401),
            'api.comtele.com.br/messages/sms/send' => Http::response('', 503),
        ]);
        try {
            (new ComteleClient(self::KEY, 'v4', 17))->balance();
            $this->fail('deveria falhar');
        } catch (SmsException $e) {
            $this->assertStringNotContainsString(self::KEY, $e->getMessage());
            $this->assertStringContainsString('IP', $e->getMessage());
            $this->assertFalse($e->transient());
        }
        try {
            (new ComteleClient(self::KEY, 'v4', 17))->send('5511987654321', 'x', 't', 'c');
            $this->fail('deveria falhar');
        } catch (SmsException $e) {
            $this->assertTrue($e->transient());
        }
    }

    public function test_legacy_panel_uses_auth_key_and_old_endpoints(): void
    {
        Http::fake([
            'sms.comtele.com.br/api/v2/send' => Http::response(['Success' => true, 'Object' => null, 'Message' => 'ok']),
            'sms.comtele.com.br/api/v2/credits' => Http::response(['Success' => true, 'Object' => 42, 'Message' => null]),
        ]);
        $client = new ComteleClient(self::KEY, 'legacy');
        $this->assertTrue($client->configured(), 'o Painel Antigo não precisa de rota');
        $client->send('5511987654321', 'Teste', 'tag', 'odsign:3');
        Http::assertSent(fn (HttpRequest $r) => $r->url() === 'https://sms.comtele.com.br/api/v2/send' && $r->hasHeader('auth-key', self::KEY) && $r['Receivers'] === '5511987654321' && $r['Content'] === 'Teste' && $r['Sender'] === 'odsign:3');
        $this->assertSame(42.0, $client->balance());
        $this->assertSame([], $client->routes());
    }

    public function test_text_rendering_accents_and_segments(): void
    {
        $this->assertSame('ODSign: Olá, Ana. Código 123', SmsText::render('{{app}}: Olá, {{ nome }} . Código {{codigo}}', ['app' => 'ODSign', 'nome' => 'Ana', 'codigo' => '123']));
        $this->assertSame(['app', 'nome'], SmsText::variables('{{app}} {{nome}} {{app}}'));
        $this->assertSame('Ola, Joao: acao confirmada - valido...', SmsText::ascii('Olá, João: ação confirmada — válido…'));
        $this->assertSame(['chars' => 160, 'segments' => 1, 'unicode' => false, 'per_segment' => 160], SmsText::measure(str_repeat('a', 160)));
        $this->assertSame(2, SmsText::measure(str_repeat('a', 161))['segments']);
        $this->assertSame(['chars' => 3, 'segments' => 1, 'unicode' => true, 'per_segment' => 70], SmsText::measure('ção'));
        $this->assertSame(5, SmsText::measure('{x}')['chars'], 'chaves contam em dobro no GSM-7');
    }

    public function test_status_lists_what_is_missing_and_compose_masks_secrets(): void
    {
        $sms = app(SmsService::class);
        $this->assertContains('Conecte um provedor de SMS (SMS Mais ou Comtele) em Superadmin › SMS › Conexão.', $sms->status('signing_invite')['issues']);
        Integration::create(['type' => 'sms', 'active' => true, 'credentials' => ['api_key' => self::KEY, 'api' => 'v4']]);
        $sms->forget(); // credenciais lidas uma vez por instância (por requisição ou job)
        $this->assertContains('Escolha a rota de envio da Comtele em Superadmin › SMS.', $sms->status('signing_invite')['issues']);
        Integration::where('type', 'sms')->first()->update(['credentials' => ['api_key' => self::KEY, 'api' => 'v4', 'route' => 17]]);
        $sms->forget();
        $this->assertSame(['Ação desligada.'], $sms->status('signing_invite')['issues']);
        SmsAction::create(['action' => 'signing_invite', 'active' => true, 'body' => 'Sem link']);
        $sms->forget();
        $this->assertSame(['O texto precisa ter {{link}}.'], $sms->status('signing_invite')['issues']);

        [$text, $stored] = $sms->compose('signup_verification', ['codigo' => '482910', 'nome' => 'Ana']);
        $this->assertStringContainsString('482910', $text);
        $this->assertStringNotContainsString('482910', $stored);
        $this->assertStringNotContainsString('ó', $text, 'acentos removidos por padrão');
        [, $stored] = $sms->compose('signing_reminder', ['link' => 'https://app.test/s/abcdefghijklmnopqrstuvwxyz0123456789ABCD']);
        $this->assertStringContainsString('/s/abc...', $stored);
        $this->assertStringNotContainsString('defghijk', $stored);
        [, $stored] = $sms->compose('signing_reminder', ['link' => 'https://ods.li/k3J9xQ2mWvR']);
        $this->assertStringContainsString('ods.li/k3J...', $stored, 'no domínio curto também só ficam 3 caracteres');
        $this->assertStringNotContainsString('9xQ2mWvR', $stored);
    }

    // ---------------------------------------------------------------- integração e painel

    public function test_saving_and_testing_the_integration_generates_the_webhook_token_and_picks_the_only_route(): void
    {
        $this->fakeComtele();
        $sa = User::factory()->superadmin()->create();
        $this->actingAs($sa)->put(route('superadmin.integrations.update', 'sms'), ['active' => true, 'credentials' => ['api_key' => " 1111 1111-2222-3333-4444-555555555555\n", 'api' => 'v4']])->assertSessionHas('success');
        $i = Integration::where('type', 'sms')->first();
        $this->assertSame(self::KEY, $i->credential('api_key'), 'espaços e quebras removidos da chave');
        $this->assertSame(40, strlen((string) $i->credential('webhook_token')));
        $this->post(route('superadmin.integrations.test', 'sms'))->assertSessionHas('success');
        $this->assertSame(17, (int) $i->fresh()->credential('route'));
        $this->assertTrue(app(SmsService::class)->configured());
        // As credenciais e o webhook ficam na aba Conexão de Superadmin › SMS (o antigo Integrações › Comtele leva para lá).
        $this->get(route('superadmin.integrations.index', ['tab' => 'sms']))->assertRedirect(route('superadmin.sms.index', ['tab' => 'conexao']));
        $this->get(route('superadmin.sms.index', ['tab' => 'conexao']))->assertInertia(fn ($p) => $p->where('providers', fn ($list) => ($comtele = collect($list)->firstWhere('key', 'comtele'))
            && $comtele['credentials']['api_key'] === '••••5555' && str_ends_with((string) $comtele['webhook']['url'], '/webhooks/sms/'.$i->credential('webhook_token'))));

        $this->put(route('superadmin.integrations.update', 'sms'), ['active' => true, 'credentials' => ['api_key' => '••••5555', 'api' => 'v4', 'route' => 99]]);
        $this->post(route('superadmin.integrations.test', 'sms'))->assertSessionHas('error');
        $this->assertStringContainsString('rota 99', (string) $i->fresh()->last_error);
    }

    public function test_superadmin_page_actions_texts_routes_and_test_send(): void
    {
        $this->smsReady(['signup_verification']);
        $this->fakeComtele();
        app(SmsService::class)->refreshSnapshot();
        $sa = User::factory()->superadmin()->create();
        $this->actingAs($sa)->get(route('superadmin.sms.index'))->assertOk()->assertInertia(fn ($p) => $p->component('Superadmin/Sms/Index')
            ->where('providers.1.key', 'comtele')->where('providers.1.configured', true)->where('providers.1.route', 17)->where('providers.1.snapshot.balance', 1234.5)
            ->has('actions', count(SmsActions::ACTIONS))->where('actions.0.key', 'signup_verification')->where('actions.0.ready', true));

        $this->put(route('superadmin.sms.actions.update', 'signing_invite'), ['active' => true, 'body' => '{{app}}: {{valor}} {{link}}'])->assertSessionHasErrors('body');
        $this->put(route('superadmin.sms.actions.update', 'signing_invite'), ['active' => true, 'body' => '{{app}}: assine'])->assertSessionHasErrors('body');
        $this->put(route('superadmin.sms.actions.update', 'signing_invite'), ['active' => true, 'body' => '{{app}}: assine {{documento}} em {{link}}'])->assertSessionHas('success');
        $this->assertSame('{{app}}: assine {{documento}} em {{link}}', SmsAction::find('signing_invite')->body);
        $this->put(route('superadmin.sms.actions.update', 'signing_invite'), ['active' => true, 'body' => SmsActions::ACTIONS['signing_invite']['default']]);
        $this->assertNull(SmsAction::find('signing_invite')->body, 'texto igual ao padrão é guardado vazio');
        $this->put(route('superadmin.sms.actions.update', 'phone_verification'), ['active' => true, 'required' => true])->assertSessionHas('success');
        $this->assertTrue((bool) SmsAction::find('phone_verification')->option('required'));

        $this->post(route('superadmin.sms.actions.enable'))->assertSessionHas('success');
        $this->assertSame(count(SmsActions::ACTIONS), SmsAction::where('active', true)->count());

        $this->post(route('superadmin.sms.routes.use', 99))->assertStatus(422);
        $this->post(route('superadmin.sms.routes.use', 17))->assertSessionHas('success');

        $this->post(route('superadmin.sms.actions.test', 'signup_verification'), ['phone' => '(11) 98765-4321'])->assertSessionHas('success');
        $this->assertMatchesRegularExpression('/\d{6}/', $this->lastText());
        $m = SmsMessage::latest('id')->first();
        $this->assertSame(['accepted', false, '5511987654321'], [$m->status, $m->counts_quota, $m->to]);
        $this->assertStringNotContainsString($this->lastCode(), (string) $m->body, 'o código não fica no histórico');

        $this->put(route('superadmin.sms.settings'), ['strip_accents' => false])->assertSessionHas('success');
        $this->assertFalse(app(SmsService::class)->stripAccents());

        $user = User::factory()->create(['phone' => '5511900001111', 'phone_verified_at' => now()]);
        $this->actingAs($user)->get(route('superadmin.sms.index'))->assertForbidden();
    }

    // ---------------------------------------------------------------- webhook

    public function test_webhook_requires_the_secret_token_and_status_only_moves_forward(): void
    {
        $this->smsReady();
        $m = SmsMessage::create(['action' => 'signing_invite', 'to' => '5511987654321', 'status' => 'accepted', 'request_id' => 'req-1', 'counts_quota' => true]);
        $this->webhook(['messageId' => 'msg-1', 'messageStatus' => 'Delivered', 'messageCustom' => 'odsign:'.$m->id, 'webhookType' => 'Status'], 'TokenErradoTokenErradoTokenErrado123')->assertNotFound();
        $this->assertSame('accepted', $m->fresh()->status);

        $this->webhook(['messageId' => 'msg-1', 'messageStatus' => 'Sent', 'messageCustom' => 'odsign:'.$m->id, 'messageType' => 'Sms', 'webhookType' => 'Status'])->assertNoContent();
        $this->webhook(['messageId' => 'msg-1', 'messageStatus' => 'Delivered', 'messageStatusDetails' => 'Entregue no aparelho', 'messageCustom' => 'odsign:'.$m->id, 'webhookType' => 'Status'])->assertNoContent();
        // Atrasado: "Sent" depois de "Delivered" não faz voltar; pelo messageId (sem custom) também acha.
        $this->webhook(['messageId' => 'msg-1', 'messageStatus' => 'Sent', 'webhookType' => 'Status'])->assertNoContent();
        $m->refresh();
        $this->assertSame(['delivered', 'msg-1', 'Delivered', 'Entregue no aparelho'], [$m->status, $m->provider_message_id, $m->provider_status, $m->status_detail]);
        $this->assertNotNull($m->delivered_at);
        $this->assertNotNull($m->sent_at);

        $this->webhook(['messageId' => 'msg-1', 'replySender' => '5511987654321', 'replyContent' => 'Recebido, obrigado', 'replyTimestamp' => '2026-11-10T14:35:22-03:00', 'webhookType' => 'Replies'])->assertNoContent();
        $this->assertSame('Recebido, obrigado', $m->fresh()->reply);

        $f = SmsMessage::create(['action' => 'signing_invite', 'to' => '5511900000000', 'status' => 'accepted', 'counts_quota' => true, 'account_id' => Account::factory()->create()->id]);
        // Lote (lista) com um evento desconhecido no meio: os demais seguem.
        $this->webhook([['messageStatus' => 'Delivered', 'messageCustom' => 'odsign:999999'], ['messageId' => 'x', 'messageStatus' => 'InvalidNumber', 'messageCustom' => 'odsign:'.$f->id, 'webhookType' => 'Status']])->assertNoContent();
        $this->assertSame('failed', $f->fresh()->status);
        $this->assertStringContainsString('inválido', (string) $f->fresh()->error);
        $this->assertSame(0, SmsMessage::countingQuota($f->account_id)->count(), 'falha não conta na cota');
        $this->assertNotNull(Setting::get('sms.webhook_last_at'));
    }

    public function test_webhook_late_cancel_does_not_undo_delivery_and_canceled_does_not_reopen(): void
    {
        $this->smsReady();
        $account = Account::factory()->create();
        $delivered = SmsMessage::create(['action' => 'signing_invite', 'to' => '5511987654321', 'status' => 'accepted', 'counts_quota' => true, 'account_id' => $account->id]);
        $this->webhook(['messageStatus' => 'Delivered', 'messageCustom' => 'odsign:'.$delivered->id, 'webhookType' => 'Status'])->assertNoContent();
        // "Canceled" atrasado (a requisição já tinha saído): continua entregue e na cota.
        $this->webhook(['messageStatus' => 'Canceled', 'messageCustom' => 'odsign:'.$delivered->id, 'webhookType' => 'Status'])->assertNoContent();
        $this->assertSame(['delivered', 'Delivered'], [$delivered->fresh()->status, $delivered->fresh()->provider_status]);

        $canceled = SmsMessage::create(['action' => 'signing_invite', 'to' => '5511987654322', 'status' => 'accepted', 'counts_quota' => true, 'account_id' => $account->id]);
        $this->webhook(['messageStatus' => 'Canceled', 'messageCustom' => 'odsign:'.$canceled->id, 'webhookType' => 'Status'])->assertNoContent();
        $this->assertSame('canceled', $canceled->fresh()->status);
        // "Na fila" atrasado não reabre a mensagem cancelada nem a faz contar na cota.
        $this->webhook(['messageStatus' => 'Queued', 'messageCustom' => 'odsign:'.$canceled->id, 'webhookType' => 'Status'])->assertNoContent();
        $this->assertSame(['canceled', 'Canceled'], [$canceled->fresh()->status, $canceled->fresh()->provider_status]);
        $this->assertSame(1, SmsMessage::countingQuota($account->id)->count(), 'só a entregue conta na cota');
        // A entrega de fato (cancelamento que não pegou) vale.
        $this->webhook(['messageStatus' => 'Delivered', 'messageCustom' => 'odsign:'.$canceled->id, 'webhookType' => 'Status'])->assertNoContent();
        $this->assertSame('delivered', $canceled->fresh()->status);
        $this->assertNotNull($canceled->fresh()->delivered_at);
    }

    public function test_webhook_token_can_be_rotated_and_is_validated(): void
    {
        $this->smsReady();
        $sa = User::factory()->superadmin()->create();
        $save = fn (?string $token) => $this->actingAs($sa)->put(route('superadmin.integrations.update', 'sms'), ['active' => true, 'credentials' => ['api_key' => '••••5555', 'api' => 'v4', 'route' => 17, 'webhook_token' => $token]]);
        $token = fn () => Integration::where('type', 'sms')->first()->credential('webhook_token');

        // Fora do formato da rota (a URL deixaria de funcionar) ou fraco: recusado, o atual continua.
        $save('curto')->assertSessionHasErrors('credentials.webhook_token');
        $save('token com espaço e acentuação ção 1234567890')->assertSessionHasErrors('credentials.webhook_token');
        $this->assertSame(self::HOOK, $token());
        // Mascarado (como a tela devolve): mantém.
        $save('••••abcd')->assertSessionHas('success');
        $this->assertSame(self::HOOK, $token());

        // Vazio: novo token gerado ao salvar; a URL antiga (vazada) passa a ser recusada.
        $save('')->assertSessionHas('success');
        $new = (string) $token();
        $this->assertNotSame(self::HOOK, $new);
        $this->assertSame(40, strlen($new));
        $this->webhook(['messageStatus' => 'Delivered'])->assertNotFound();
        $this->webhook(['messageStatus' => 'Delivered'], $new)->assertNoContent();
        $this->get(route('superadmin.integrations.index'))->assertInertia(fn ($p) => $p->where('integrations.sms.credentials.webhook_token', '••••'.substr($new, -4)));
    }

    public function test_webhook_is_refused_without_a_configured_token(): void
    {
        $this->postJson('/webhooks/sms/'.self::HOOK, ['messageStatus' => 'Delivered'])->assertNotFound();
    }

    // ---------------------------------------------------------------- cadastro público

    protected function signupReady(): Plan
    {
        $this->smsReady();
        $this->fakeComtele();
        $plan = Plan::factory()->create(['name' => 'Starter', 'price' => 0, 'max_users' => 1, 'max_envelopes_month' => 5]);
        Setting::put('signup.enabled', '1');
        // Plano escolhido em Configurações gerais (sem escolha, valeria o gratuito mais antigo: Starter do catálogo).
        Setting::put('signup.plan_id', (string) $plan->id);

        return $plan;
    }

    public function test_signup_prune_removes_only_unfinished_registrations_older_than_seven_days(): void
    {
        $this->freezeTime();
        $old = Signup::create(['email' => 'antigo@teste.test']);
        $boundary = Signup::create(['email' => 'limite@teste.test']);
        $completed = Signup::create(['email' => 'concluido@teste.test', 'completed_at' => now()->subDays(8)]);
        $old->forceFill(['created_at' => now()->subDays(7)->subSecond()])->save();
        $boundary->forceFill(['created_at' => now()->subDays(7)])->save();
        $completed->forceFill(['created_at' => now()->subDays(8)])->save();

        $this->artisan('signup:prune')->assertSuccessful();

        $this->assertModelMissing($old);
        $this->assertModelExists($boundary);
        $this->assertModelExists($completed);
    }

    public function test_public_signup_is_unavailable_without_sms(): void
    {
        Setting::put('signup.enabled', '1');
        $this->get(route('signup'))->assertOk()->assertInertia(fn ($p) => $p->component('Auth/Signup')->where('step', 'email')->where('available', false));
        $this->get(route('login'))->assertInertia(fn ($p) => $p->where('signup', false));
        $this->post(route('signup.start'), ['email' => 'alguem@teste.test'])->assertSessionHas('error');
        $this->assertSame(0, Signup::count());
    }

    public function test_public_signup_creates_the_account_only_after_the_sms_code(): void
    {
        $plan = $this->signupReady();
        $this->get(route('signup'))->assertInertia(fn ($p) => $p->where('available', true)->where('plan.name', 'Starter'));
        $this->get(route('login'))->assertInertia(fn ($p) => $p->where('signup', true));

        $this->post(route('signup.start'), ['email' => 'Nova@Empresa.test', 'marketing' => true])->assertRedirect(route('signup'));
        $this->get(route('signup'))->assertInertia(fn ($p) => $p->where('step', 'details')->where('email', 'nova@empresa.test'));
        $this->post(route('signup.details'), ['first_name' => 'Nova', 'last_name' => 'Pessoa', 'phone' => '+1 415 555 2671', 'password' => '123456'])->assertSessionHasErrors('phone');
        $this->post(route('signup.details'), ['first_name' => 'Nova', 'last_name' => 'Pessoa', 'company' => 'Empresa Nova', 'phone' => '(11) 98765-4321', 'password' => '12345'])->assertSessionHasErrors('password');
        $this->post(route('signup.details'), ['first_name' => 'Nova', 'last_name' => 'Pessoa', 'company' => 'Empresa Nova', 'phone' => '(11) 98765-4321', 'password' => '123456'])->assertRedirect(route('signup'));
        $this->assertSame(0, Account::where('name', 'Empresa Nova')->count(), 'nada é criado antes do código');
        $this->get(route('signup'))->assertInertia(fn ($p) => $p->where('step', 'code')->where('masked', '+55 11 •••••-4321'));

        $code = $this->lastCode();
        $this->assertMatchesRegularExpression('/^\d{6}$/', $code);
        $this->assertStringContainsString('codigo de confirmacao', $this->lastText());
        $sms = SmsMessage::where('action', 'signup_verification')->first();
        $this->assertSame([false, Signup::first()->id], [$sms->counts_quota, $sms->signup_id]);

        $this->post(route('signup.verify'), ['code' => $code === '000000' ? '111111' : '000000'])->assertSessionHasErrors('code');
        $this->assertGuest();
        $this->post(route('signup.verify'), ['code' => $code])->assertRedirect(route('home'));

        $user = User::where('email', 'nova@empresa.test')->first();
        $this->assertAuthenticatedAs($user);
        $this->assertSame(['Nova Pessoa', 'admin', '5511987654321'], [$user->name, $user->role, $user->phone]);
        $this->assertNotNull($user->phone_verified_at);
        $this->assertTrue(Hash::check('123456', $user->password));
        $this->assertSame(['Empresa Nova', $plan->id, true], [$user->account->name, $user->account->plan_id, $user->account->setting('signup.marketing_opt_in')]);
        $this->assertNotNull(Signup::first()->completed_at);
        $this->get(route('home'))->assertOk();
    }

    public function test_signup_existing_email_honeypot_used_phone_and_disabled_states(): void
    {
        $this->signupReady();
        User::factory()->create(['email' => 'ja@existe.test', 'phone' => '5511911112222', 'phone_verified_at' => now()]);
        $this->post(route('signup.start'), ['email' => 'JA@existe.test'])->assertRedirect(route('signup'))->assertSessionHas('signup_existing', 'ja@existe.test');
        $this->post(route('signup.start'), ['email' => 'robo@teste.test', 'website' => 'spam'])->assertSessionHasErrors('website');

        $this->post(route('signup.start'), ['email' => 'outra@teste.test']);
        $this->post(route('signup.details'), ['first_name' => 'Ou', 'last_name' => 'Tra', 'phone' => '(11) 91111-2222', 'password' => '123456'])->assertSessionHasErrors('phone');
        $this->assertSame([], $this->sends());

        Setting::put('signup.enabled', '0');
        $this->post(route('signup.start'), ['email' => 'mais@teste.test'])->assertSessionHas('error');
        $this->assertContains('O cadastro público está desligado (Superadmin › Configurações gerais › Cadastro público).', app(SignupService::class)->issues());
    }

    public function test_signup_phone_change_invalidates_the_old_code_and_limits_codes_per_phone(): void
    {
        $this->signupReady();
        $this->post(route('signup.start'), ['email' => 'troca@teste.test']);
        $this->post(route('signup.details'), ['first_name' => 'Tro', 'last_name' => 'Ca', 'phone' => '(11) 98765-4321', 'password' => '123456']);
        $old = $this->lastCode();
        $this->post(route('signup.edit'));
        $this->get(route('signup'))->assertInertia(fn ($p) => $p->where('step', 'details'));
        $this->travel(61)->seconds();
        $this->post(route('signup.details'), ['first_name' => 'Tro', 'last_name' => 'Ca', 'phone' => '(21) 99876-5432', 'password' => '123456'])->assertSessionHasNoErrors();
        $this->post(route('signup.verify'), ['code' => $old])->assertSessionHasErrors('code');
        $this->post(route('signup.verify'), ['code' => $this->lastCode()])->assertRedirect(route('home'));
        $this->assertSame('5521998765432', User::where('email', 'troca@teste.test')->value('phone'));

        Auth::logout();
        SmsMessage::query()->delete();
        foreach (range(1, SignupService::MAX_SMS_PER_PHONE_DAY) as $i) {
            SmsMessage::create(['action' => 'signup_verification', 'to' => '5511955554444', 'status' => 'accepted']);
        }
        $this->post(route('signup.restart'));
        $this->post(route('signup.start'), ['email' => 'limite@teste.test']);
        $this->post(route('signup.details'), ['first_name' => 'Li', 'last_name' => 'Mite', 'phone' => '(11) 95555-4444', 'password' => '123456'])->assertSessionHasErrors('phone');
    }

    public function test_signup_limits_sms_from_one_ip_across_different_phones(): void
    {
        $this->signupReady();
        $details = ['first_name' => 'Ana', 'last_name' => 'Silva', 'password' => '123456'];
        foreach (range(1, SignupService::MAX_SMS_PER_IP_HOUR) as $i) {
            $this->post(route('signup.start'), ['email' => 'cadastro'.$i.'@teste.test'])->assertSessionHasNoErrors();
            $this->post(route('signup.details'), $details + ['phone' => '1198765430'.$i])->assertSessionHasNoErrors();
            $this->travel(61)->seconds();
        }

        $this->post(route('signup.details'), $details + ['phone' => '11987654309'])->assertSessionHasErrors(['phone' => 'Muitos códigos pedidos a partir desta conexão. Tente de novo em uma hora.']);
        $this->assertCount(SignupService::MAX_SMS_PER_IP_HOUR, $this->sends());
    }

    public function test_signup_completion_rechecks_the_phone_and_the_signup_switch(): void
    {
        $this->signupReady();
        $this->post(route('signup.start'), ['email' => 'dupla@teste.test']);
        $this->post(route('signup.details'), ['first_name' => 'Du', 'last_name' => 'Pla', 'phone' => '(11) 97777-6666', 'password' => '123456'])->assertSessionHasNoErrors();
        $code = $this->lastCode();
        // Outro cadastro com o mesmo celular (os dois recebem o código) terminou antes: este não cria a segunda conta.
        User::factory()->create(['email' => 'primeira@teste.test', 'phone' => '5511977776666', 'phone_verified_at' => now()]);
        $this->post(route('signup.verify'), ['code' => $code])->assertSessionHasErrors(['code' => 'Este celular já está confirmado em outra conta. Entre com ela ou use outro número.']);
        $this->assertGuest();
        $this->assertFalse(User::where('email', 'dupla@teste.test')->exists());

        // Cadastro desligado pelo Superadmin depois do código enviado: a conta não nasce.
        $this->post(route('signup.restart'));
        $this->post(route('signup.start'), ['email' => 'desligado@teste.test']);
        $this->post(route('signup.details'), ['first_name' => 'Des', 'last_name' => 'Ligado', 'phone' => '(11) 96666-5555', 'password' => '123456'])->assertSessionHasNoErrors();
        $code = $this->lastCode();
        $this->travel(61)->seconds();
        Setting::put('signup.enabled', '0');
        $sent = count($this->sends());
        $this->post(route('signup.resend'))->assertSessionHasErrors(['code' => 'O cadastro está indisponível no momento. Tente mais tarde.']);
        $this->assertCount($sent, $this->sends());
        $this->post(route('signup.verify'), ['code' => $code])->assertSessionHasErrors('code');
        $this->assertGuest();
        $this->assertFalse(User::where('email', 'desligado@teste.test')->exists());
        $this->assertNull(Signup::where('email', 'desligado@teste.test')->value('completed_at'));
    }

    public function test_superadmin_configures_public_signup_in_general_settings(): void
    {
        $plan = Plan::factory()->create(['name' => 'Starter', 'price' => 0]);
        $sa = User::factory()->superadmin()->create();
        $this->actingAs($sa)->get(route('superadmin.settings.general'))->assertInertia(fn ($p) => $p->where('settings.signup_enabled', false)->where('signup.url', route('signup'))->has('signup.issues'));
        $this->post(route('superadmin.system.settings'), ['app_name' => 'ODSign', 'signup_enabled' => true, 'signup_terms_url' => 'nao-e-url'])->assertSessionHasErrors('signup_terms_url');
        // O plano das novas contas é escolhido em Planos (módulo Planos); Configurações gerais ignora o campo antigo.
        $this->put(route('superadmin.plans.signup'), ['plan_id' => $plan->id])->assertSessionHas('success');
        $this->assertTrue(ActivityLog::where('action', 'signup_plan_changed')->where('target_id', $plan->id)->exists());
        $this->post(route('superadmin.system.settings'), ['app_name' => 'ODSign', 'signup_enabled' => true, 'signup_plan_id' => null, 'signup_terms_url' => 'https://odsign.test/termos', 'signup_privacy_url' => null])->assertSessionHas('success');
        $signup = app(SignupService::class);
        $this->assertTrue($signup->enabled());
        $this->assertSame($plan->id, $signup->plan()->id);
        $this->get(route('superadmin.plans.index'))->assertInertia(fn ($p) => $p->where('signup.plan_id', $plan->id)->where('signup.default_plan', 'Starter'));
        $this->get(route('superadmin.settings.general'))->assertInertia(fn ($p) => $p->where('signup.default_plan', 'Starter')->missing('settings.signup_plan_id'));
        $this->put(route('superadmin.plans.signup'), ['plan_id' => Plan::factory()->create(['active' => false])->id])->assertSessionHasErrors('plan_id');
        $this->assertSame('https://odsign.test/termos', $signup->termsUrl());
        // Salvar sem os campos do cadastro (outra tela/versão) não desliga o cadastro.
        $this->post(route('superadmin.system.settings'), ['app_name' => 'ODSign'])->assertSessionHas('success');
        $this->assertTrue($signup->enabled());
    }

    // ---------------------------------------------------------------- forma de envio SMS e cota

    protected function sentEnvelope(User $sender, array $recipient): Envelope
    {
        $this->actingAs($sender)->post(route('envelopes.store'))->assertRedirect();
        $env = Envelope::latest()->first();
        $this->postJson(route('documents.store', $env), ['files' => [$this->fixturePdf()]])->assertOk();
        $this->put(route('envelopes.update', $env), ['subject' => 'Contrato de teste', 'recipients' => [array_replace(['type' => 'signer', 'name' => 'Maria Teste', 'email' => 'maria@teste.test', 'routing_order' => 1], $recipient)]])->assertSessionHasNoErrors();
        $env->refresh()->load(['documents', 'recipients']);
        $this->syncFields($env, [['document_id' => $env->documents[0]->id, 'recipient_id' => $env->recipients[0]->id, 'type' => 'signature', 'page' => 1, 'x' => 72, 'y' => 560, 'width' => 140, 'height' => 44]]);

        return $env->fresh();
    }

    public function test_sms_as_delivery_channel_counts_on_the_plan_quota_and_never_goes_by_whatsapp(): void
    {
        $this->smsReady();
        $this->fakeComtele();
        $plan = Plan::factory()->create(['max_sms_month' => 2]);
        $sender = User::factory()->create(['account_id' => Account::factory()->create(['plan_id' => $plan->id])->id]);
        $env = $this->sentEnvelope($sender, ['channel' => 'sms', 'email' => null, 'phone' => '(11) 99234-5678']);
        $this->get(route('envelopes.prepare', $env))->assertInertia(fn ($p) => $p->where('sms.available', true)->where('sms.limit', 2)->where('envelope.recipients.0.channel', 'sms'));
        $this->assertSame(['sms', null, '5511992345678'], [$env->recipients[0]->channel(), $env->recipients[0]->email, $env->recipients[0]->phone]);
        $this->post(route('envelopes.send', $env))->assertSessionHasNoErrors();

        $m = SmsMessage::where('action', 'signing_invite')->first();
        $this->assertSame(['accepted', true, $sender->account_id, '5511992345678'], [$m->status, $m->counts_quota, $m->account_id, $m->to]);
        $this->assertMatchesRegularExpression('#https://ods\.li/[A-Za-z0-9]{11}$#', $this->lastText(), 'o link pessoal vai por extenso, no domínio curto');
        $this->assertStringContainsString('Ola, Maria', $this->lastText());
        $this->assertDoesNotMatchRegularExpression('#ods\.li/[A-Za-z0-9]{11}#', (string) $m->body, 'o token do link não fica no histórico');
        $this->assertSame(0, WhatsappMessage::count());
        $this->assertTrue(AuditEvent::where('envelope_id', $env->id)->where('action', 'sms_sent')->exists());
        $this->assertSame(['limit' => 2, 'used' => 1, 'remaining' => 1], app(SmsService::class)->quota($sender->account->fresh()));

        $this->post(route('envelopes.resend', $env));
        $this->assertSame(2, SmsMessage::countingQuota($sender->account_id)->count());
        $this->post(route('envelopes.resend', $env));
        $this->assertSame('skipped', SmsMessage::latest('id')->first()->status, 'cota esgotada: não enviado');
    }

    public function test_only_the_essential_goes_by_sms(): void
    {
        $this->smsReady();
        $this->fakeComtele();
        $sender = User::factory()->create(['phone' => '5521999998888', 'phone_verified_at' => now()]);
        $env = $this->sentEnvelope($sender, ['channel' => 'sms', 'email' => null, 'phone' => '(11) 99234-5678']);
        $this->post(route('envelopes.send', $env))->assertSessionHasNoErrors();
        $this->post(route('envelopes.resend', $env))->assertSessionHasNoErrors();
        $this->assertTrue(AuditEvent::where('envelope_id', $env->id)->where('description', 'like', 'Convite reenviado enviado por SMS%')->exists());
        $env->update(['expires_at' => now()->addDays(2)]);
        $r = $env->recipients()->first();
        $notifier = app(Notifier::class);
        $notifier->expiring($env->fresh(), $r, $r->issueToken());
        $notifier->voided($env->fresh(), $r);
        $notifier->completed($env->fresh(), $r, 'https://exemplo.test', $r->issueToken());

        Auth::logout();
        $this->post(route('signing.decline', $r->issueToken()), ['reason' => 'Valor errado'])->assertRedirect();
        $this->assertSame(['signing_invite', 'signing_invite', 'signing_reminder', 'envelope_completed'], SmsMessage::orderBy('id')->pluck('action')->all());
        $this->assertFalse(SmsMessage::where('to', '5521999998888')->exists(), 'remetente não recebe avisos por SMS');
        $this->assertSame(0, WhatsappMessage::count());
    }

    public function test_plan_without_sms_hides_the_option_and_blocks_sending(): void
    {
        $this->smsReady();
        $plan = Plan::factory()->create(['max_sms_month' => 0]);
        $sender = User::factory()->create(['account_id' => Account::factory()->create(['plan_id' => $plan->id])->id]);
        $this->assertFalse(app(SmsService::class)->senderOptions($sender->account)['available']);
        $env = $this->sentEnvelope($sender, ['channel' => 'sms', 'email' => null, 'phone' => '(11) 99234-5678']);
        $this->post(route('envelopes.send', $env))->assertSessionHasErrors('envelope');
        $this->assertSame('created', $env->fresh()->status);
    }

    public function test_signer_must_confirm_the_sms_code_before_opening_the_document(): void
    {
        $this->smsReady();
        $this->fakeComtele();
        $sender = User::factory()->create();
        $env = $this->sentEnvelope($sender, ['channel' => 'sms', 'email' => null, 'phone' => '(11) 99234-5678', 'sms_auth' => true]);
        $this->assertTrue((bool) $env->recipients[0]->sms_auth);
        $this->post(route('envelopes.send', $env))->assertSessionHasNoErrors();
        $token = $env->recipients[0]->fresh()->issueToken();
        Auth::logout();

        $this->get(route('signing.show', $token))->assertInertia(fn ($p) => $p->where('needsSms', true)->where('sms.sent', false)->where('sms.masked', '+55 11 •••••-5678'));
        $doc = $env->documents[0];
        $this->get(route('signing.document', [$token, $doc->id]))->assertForbidden();
        $this->post(route('signing.sms.send', $token))->assertSessionHasNoErrors();
        $code = $this->lastCode();
        $this->assertSame('signing_code', SmsMessage::latest('id')->first()->action);
        $this->post(route('signing.sms.verify', $token), ['code' => $code === '000000' ? '111111' : '000000'])->assertSessionHasErrors('code');
        $this->post(route('signing.sms.verify', $token), ['code' => $code])->assertRedirect(route('signing.show', $token));
        $this->get(route('signing.show', $token))->assertInertia(fn ($p) => $p->where('needsSms', false));
        $this->assertTrue(AuditEvent::where('envelope_id', $env->id)->where('action', 'sms_verified')->exists());
    }

    // ---------------------------------------------------------------- confirmação do celular e senha

    public function test_phone_confirmation_by_sms_when_required(): void
    {
        $this->smsReady(['phone_verification', 'password_reset']);
        $this->fakeComtele();
        $user = User::factory()->create(['phone' => '5511987654321']);
        $this->actingAs($user)->get(route('home'))->assertOk(); // sem "Exigir", ninguém fica preso
        SmsAction::find('phone_verification')->update(['options' => ['required' => true]]);
        app(SmsService::class)->forget();
        $this->get(route('home'))->assertRedirect(route('phone.show'));
        $this->get(route('phone.show'))->assertInertia(fn ($p) => $p->where('channel', 'sms')->where('channels.0.value', 'sms'));

        $this->post(route('phone.send'), ['phone' => '(11) 98765-4321', 'channel' => 'sms'])->assertSessionHas('success');
        $this->assertSame(1, SmsCode::count());
        $this->assertStringContainsString('confirmar o celular', $this->lastText());
        $this->post(route('phone.verify'), ['code' => $this->lastCode()])->assertRedirect(route('home'));
        $this->assertNotNull($user->fresh()->phone_verified_at);
    }

    public function test_password_reset_by_sms_code(): void
    {
        $this->smsReady(['password_reset']);
        $this->fakeComtele();
        $user = User::factory()->create(['email' => 'bia@teste.test', 'phone' => '5511987654321', 'phone_verified_at' => now()]);
        $this->get(route('password.request'))->assertInertia(fn ($p) => $p->where('sms', true)->where('whatsapp', false));
        $this->post(route('password.sms'), ['email' => 'ninguem@teste.test'])->assertRedirect(route('password.code'));
        $this->assertSame([], $this->sends());
        $this->post(route('password.sms'), ['email' => 'bia@teste.test'])->assertRedirect(route('password.code'));
        $this->get(route('password.code'))->assertInertia(fn ($p) => $p->where('channel', 'sms'));
        $res = $this->post(route('password.code.verify'), ['code' => $this->lastCode()]);
        $this->assertStringContainsString('/redefinir-senha/', (string) $res->headers->get('Location'));
        $this->assertSame(0, SmsMessage::countingQuota($user->account_id)->count(), 'códigos da conta não contam na cota');
    }

    // ---------------------------------------------------------------- lembretes de cobrança

    public function test_billing_reminders_before_due_skip_card_subscriptions_and_overdue_reminders_run_once(): void
    {
        $this->smsReady(['billing_reminder', 'billing_overdue']);
        $this->fakeComtele();
        $today = Carbon::parse('2026-11-10');
        $account = Account::factory()->create(['name' => 'Cliente Boleto', 'plan_id' => Plan::factory()->create(['name' => 'Team'])->id]);
        User::factory()->create(['account_id' => $account->id, 'name' => 'Carla Admin', 'phone' => '5511987650001', 'phone_verified_at' => now()]);
        User::factory()->create(['account_id' => $account->id, 'role' => 'sender', 'phone' => '5511987650002', 'phone_verified_at' => now()]);
        $boleto = Payment::create(['account_id' => $account->id, 'value' => 29.9, 'due_date' => '2026-11-13', 'status' => 'pending', 'billing_type' => 'BOLETO', 'invoice_url' => 'https://www.asaas.com/i/abc']);

        $card = Account::factory()->create();
        User::factory()->create(['account_id' => $card->id, 'phone' => '5511987650003', 'phone_verified_at' => now()]);
        $sub = Subscription::create(['account_id' => $card->id, 'status' => 'active', 'value' => 69.9, 'billing_type' => 'CREDIT_CARD']);
        Payment::create(['account_id' => $card->id, 'subscription_id' => $sub->id, 'value' => 69.9, 'due_date' => '2026-11-13', 'status' => 'pending', 'billing_type' => 'CREDIT_CARD']);

        $late = Account::factory()->create();
        User::factory()->create(['account_id' => $late->id, 'phone' => '5511987650004']);
        $overdue = Payment::create(['account_id' => $late->id, 'subscription_id' => Subscription::create(['account_id' => $late->id, 'status' => 'overdue', 'value' => 69.9, 'billing_type' => 'CREDIT_CARD'])->id, 'value' => 69.9, 'due_date' => '2026-11-09', 'status' => 'overdue', 'billing_type' => 'CREDIT_CARD']);
        $nobody = Account::factory()->create();
        Payment::create(['account_id' => $nobody->id, 'value' => 10, 'due_date' => '2026-11-09', 'status' => 'pending', 'billing_type' => 'PIX']);

        $sent = app(BillingReminders::class)->run($today);
        $this->assertSame(['before' => 1, 'overdue' => 1], $sent);
        $before = SmsMessage::where('action', 'billing_reminder')->get();
        $this->assertSame([['5511987650001', $boleto->id, 'before:3', false]], $before->map(fn ($m) => [$m->to, $m->payment_id, $m->reference, $m->counts_quota])->all(), 'só o administrador; cartão não recebe antes do vencimento');
        $this->assertTrue(collect($this->sends())->contains(fn (HttpRequest $r) => str_contains($r['message'], 'Carla, sua fatura de R$ 29,90 vence em 13/11/2026') && str_contains($r['message'], 'https://www.asaas.com/i/abc')));
        $this->assertSame(1, SmsMessage::where('action', 'billing_overdue')->where('payment_id', $overdue->id)->where('reference', 'overdue:1')->whereNotNull('request_id')->count(), 'cartão recusado em atraso recebe');
        $this->assertSame('skipped', SmsMessage::where('account_id', $nobody->id)->value('status'), 'sem celular de administrador');

        $this->assertSame(['before' => 0, 'overdue' => 0], app(BillingReminders::class)->run($today), 'rodar de novo não duplica');

        $sa = User::factory()->superadmin()->create();
        $this->actingAs($sa)->put(route('superadmin.billing.reminders'), ['before_enabled' => true, 'before_days' => [], 'overdue_enabled' => false, 'overdue_days' => []])->assertSessionHasErrors('before_days');
        $this->put(route('superadmin.billing.reminders'), ['before_enabled' => true, 'before_days' => [5, 1], 'overdue_enabled' => false, 'overdue_days' => []])->assertSessionHas('success');
        $this->assertSame(['before_enabled' => true, 'before_days' => [5, 1], 'overdue_enabled' => false, 'overdue_days' => []], BillingReminders::settings());
        $this->get(route('superadmin.billing.index', ['tab' => 'reminders']))->assertInertia(fn ($p) => $p->where('reminders.before_days', [5, 1])->where('reminders.before_ready.ready', true)->where('reminders.sent_month', 2));
    }

    // ---------------------------------------------------------------- planos e contas

    public function test_plan_and_account_sms_limits(): void
    {
        $sa = User::factory()->superadmin()->create();
        $this->actingAs($sa)->post(route('superadmin.plans.store'), ['name' => 'Com SMS', 'price' => 10, 'cycle' => 'monthly', 'max_sms_month' => 25, 'active' => true])->assertSessionHas('success');
        $plan = Plan::where('name', 'Com SMS')->first();
        $this->assertSame(25, $plan->max_sms_month);
        $account = Account::factory()->create(['plan_id' => $plan->id]);
        $this->assertSame(25, $account->limit('max_sms_month'));
        $this->put(route('superadmin.accounts.update', $account), ['name' => $account->name, 'plan_id' => $plan->id, 'custom_limits' => ['max_sms_month' => 3]])->assertSessionHas('success');
        $this->assertSame(3, $account->fresh()->limit('max_sms_month'));
        $this->get(route('superadmin.accounts.show', $account))->assertInertia(fn ($p) => $p->where('usage.sms_month', 0)->where('usage.max_sms_month', 3));
        $this->assertSame(0, collect(PlanCatalogSeeder::catalog())->firstWhere('name', 'Team')['max_sms_month'], 'o catálogo à venda não tem cota de SMS');
    }
}
