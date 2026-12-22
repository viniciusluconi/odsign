<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Models\AuditEvent;
use App\Models\Envelope;
use App\Models\Integration;
use App\Models\Payment;
use App\Models\Plan;
use App\Models\SmsAction;
use App\Models\SmsCode;
use App\Models\SmsMessage;
use App\Models\Subscription;
use App\Models\User;
use App\Models\WhatsappMessage;
use App\Services\Billing\BillingReminders;
use App\Services\IntegrationConfigurator;
use App\Services\Notifier;
use App\Services\Sms\SmsActions;
use App\Services\Sms\SmsService;
use App\Services\Sms\SmsText;
use Database\Seeders\PlanCatalogSeeder;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * SMS da plataforma pela SMS Mais (com SMS longo, para os textos com link): texto e partes, painel do Superadmin,
 * token do webhook, forma de envio SMS com cota por plano, código do
 * signatário, confirmação do celular, recuperação de senha e lembretes de cobrança. O cliente da SMS Mais, a pausa
 * e o webhook de entrega ficam em SmsProvidersTest. Nunca chama a SMS Mais de verdade (Http::fake).
 */
class SmsIntegrationTest extends TestCase
{
    protected const TOKEN = 'tokenDaSmsMais0123456789abcdefABCDEF';

    protected const HOOK = 'TokenSecretoDoWebhookSms1234567890abcd';

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
    }

    /** SMS Mais ativa (com SMS longo) e as ações ligadas com o texto padrão. */
    protected function smsReady(array $only = []): void
    {
        Integration::create(['type' => 'smsmais', 'active' => true, 'credentials' => ['token' => self::TOKEN, 'long_sms' => true, 'webhook_token' => self::HOOK]]);
        app(IntegrationConfigurator::class)->apply();
        foreach (array_keys(SmsActions::ACTIONS) as $key) {
            if (! $only || in_array($key, $only, true)) {
                SmsAction::create(['action' => $key, 'active' => true]);
            }
        }
        app(SmsService::class)->forget();
    }

    /** SMS Mais aceita os envios; devolve um id diferente por SMS. */
    protected function fakeSms(): void
    {
        $n = 0;
        Http::fake([
            'smsmais.com/send' => function (HttpRequest $r) use (&$n) {
                $n++;
                $m = $r['messages'][0];

                return Http::response([['id' => 1000 + $n, 'schedule' => null, 'nome' => '', 'to' => $m['destinations'][0]['to'], 'msg' => $m['msg'], 'externalId' => $m['id']]]);
            },
            'smsmais.com/saldo' => Http::response(['success' => true, 'data' => ['saldo' => 16.56, 'total_recargas' => 16.8, 'preco_sms_atual' => 0.08, 'sms_equivalente' => 207]]),
        ]);
    }

    /** @return list<HttpRequest> envios de SMS registrados */
    protected function sends(): array
    {
        return collect(Http::recorded())->map(fn ($pair) => $pair[0])->filter(fn (HttpRequest $r) => str_contains($r->url(), 'smsmais.com/send'))->values()->all();
    }

    protected function lastText(): string
    {
        $last = collect($this->sends())->last();

        return (string) ($last?->data()['messages'][0]['msg'] ?? '');
    }

    protected function lastCode(): string
    {
        preg_match('/\b(\d{6})\b/', $this->lastText(), $m);

        return $m[1] ?? '';
    }

    protected function webhook(array $payload, string $token = self::HOOK)
    {
        return $this->postJson(route('webhooks.smsmais', $token), $payload);
    }

    // ---------------------------------------------------------------- texto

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
        $this->assertContains('Conecte um provedor de SMS (SMS Mais) em Superadmin › SMS › Conexão.', $sms->status('signing_invite')['issues']);
        Integration::create(['type' => 'smsmais', 'active' => true, 'credentials' => ['token' => self::TOKEN]]);
        $sms->providers()->save(['smsmais'], ['smsmais']);
        $sms->forget(); // credenciais lidas uma vez por instância (por requisição ou job)
        $this->assertContains('Ligue um provedor de SMS em Superadmin › SMS.', $sms->status('signing_invite')['issues']);
        $sms->providers()->save(['smsmais'], []);
        $sms->forget();
        $this->assertSame(['Ação desligada.'], $sms->status('signing_invite')['issues']);
        SmsAction::create(['action' => 'signing_invite', 'active' => true, 'body' => 'Sem link']);
        $sms->forget();
        $this->assertSame(['O texto precisa ter {{link}}.'], $sms->status('signing_invite')['issues']);

        [$text, $stored] = $sms->compose('phone_verification', ['codigo' => '482910', 'nome' => 'Ana']);
        $this->assertStringContainsString('482910', $text);
        $this->assertStringNotContainsString('482910', $stored);
        $this->assertStringNotContainsString('ó', $text, 'acentos removidos por padrão');
        [, $stored] = $sms->compose('signing_reminder', ['link' => 'https://app.test/s/abcdefghijklmnopqrstuvwxyz0123456789ABCD']);
        $this->assertStringContainsString('/s/abc...', $stored);
        $this->assertStringNotContainsString('defghijk', $stored);
        [, $stored] = $sms->compose('signing_reminder', ['link' => 'https://app.test/s/k3J9xQ2mWvR']);
        $this->assertStringContainsString('/s/k3J...', $stored, 'com o token de 11 caracteres também só ficam 3');
        $this->assertStringNotContainsString('9xQ2mWvR', $stored);
    }

    // ---------------------------------------------------------------- integração e painel

    public function test_sms_credentials_live_in_the_connection_tab_and_only_smsmais_is_an_sms_integration(): void
    {
        $this->smsReady();
        $sa = User::factory()->superadmin()->create();
        // As credenciais e o webhook ficam na aba Conexão de Superadmin › SMS (o antigo Integrações › SMS Mais leva para lá).
        $this->actingAs($sa)->get(route('superadmin.integrations.index', ['tab' => 'smsmais']))->assertRedirect(route('superadmin.sms.index', ['tab' => 'conexao']));
        $this->get(route('superadmin.sms.index', ['tab' => 'conexao']))->assertInertia(fn ($p) => $p->has('providers', 1)->where('providers.0.key', 'smsmais')
            ->where('providers.0.credentials.token', '••••CDEF')->where('providers.0.webhook.url', fn ($url) => str_ends_with((string) $url, '/webhooks/smsmais/'.self::HOOK)));
        // A integração de SMS antiga (tipo "sms") não existe mais.
        $this->put(route('superadmin.integrations.update', 'sms'), ['active' => true, 'credentials' => ['api_key' => self::TOKEN]])->assertNotFound();
        $this->post(route('superadmin.integrations.test', 'sms'))->assertNotFound();
        $this->get(route('superadmin.integrations.index'))->assertInertia(fn ($p) => $p->missing('integrations.sms')->missing('envFallback.sms'));
    }

    public function test_superadmin_page_actions_texts_and_test_send(): void
    {
        $this->smsReady(['phone_verification']);
        $this->fakeSms();
        app(SmsService::class)->refreshSnapshot();
        $sa = User::factory()->superadmin()->create();
        $this->actingAs($sa)->get(route('superadmin.sms.index'))->assertOk()->assertInertia(fn ($p) => $p->component('Superadmin/Sms/Index')
            ->where('providers.0.key', 'smsmais')->where('providers.0.configured', true)->where('providers.0.max_chars', null)->where('providers.0.snapshot.balance', 16.56)
            ->has('actions', count(SmsActions::ACTIONS))->where('actions.0.key', 'phone_verification')->where('actions.0.ready', true));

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

        $this->post(route('superadmin.sms.actions.test', 'phone_verification'), ['phone' => '(11) 98765-4321'])->assertSessionHas('success');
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

    public function test_webhook_token_can_be_rotated_and_is_validated(): void
    {
        $this->smsReady();
        $sa = User::factory()->superadmin()->create();
        $save = fn (?string $token) => $this->actingAs($sa)->put(route('superadmin.integrations.update', 'smsmais'), ['active' => true, 'credentials' => ['token' => '••••CDEF', 'long_sms' => true, 'webhook_token' => $token]]);
        $token = fn () => Integration::where('type', 'smsmais')->first()->credential('webhook_token');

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
        $event = [['externalid' => 'odsign-1-abcdef12', 'delivery' => 'Delivered']];
        $this->webhook($event)->assertNotFound();
        $this->webhook($event, $new)->assertNoContent();
        $this->assertSame(self::TOKEN, Integration::where('type', 'smsmais')->first()->credential('token'), 'o token da API mascarado continua');
        $this->get(route('superadmin.integrations.index'))->assertInertia(fn ($p) => $p->where('integrations.smsmais.credentials.webhook_token', '••••'.substr($new, -4)));
    }

    public function test_webhook_is_refused_without_a_configured_token(): void
    {
        $this->postJson('/webhooks/smsmais/'.self::HOOK, [['externalid' => 'odsign-1-abcdef12', 'delivery' => 'Delivered']])->assertNotFound();
        // O endereço do webhook antigo (/webhooks/sms) não existe mais, nem com a SMS Mais configurada.
        $this->smsReady();
        $this->postJson('/webhooks/sms/'.self::HOOK, ['messageStatus' => 'Delivered'])->assertNotFound();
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
        $this->fakeSms();
        $plan = Plan::factory()->create(['max_sms_month' => 2]);
        $sender = User::factory()->create(['account_id' => Account::factory()->create(['plan_id' => $plan->id])->id]);
        $env = $this->sentEnvelope($sender, ['channel' => 'sms', 'email' => null, 'phone' => '(11) 99234-5678']);
        $this->get(route('envelopes.prepare', $env))->assertInertia(fn ($p) => $p->where('sms.available', true)->where('sms.limit', 2)->where('envelope.recipients.0.channel', 'sms'));
        $this->assertSame(['sms', null, '5511992345678'], [$env->recipients[0]->channel(), $env->recipients[0]->email, $env->recipients[0]->phone]);
        $this->post(route('envelopes.send', $env))->assertSessionHasNoErrors();

        $m = SmsMessage::where('action', 'signing_invite')->first();
        $this->assertSame(['accepted', true, $sender->account_id, '5511992345678'], [$m->status, $m->counts_quota, $m->account_id, $m->to]);
        $this->assertMatchesRegularExpression('#/s/[A-Za-z0-9]{11}$#', $this->lastText(), 'o link pessoal vai por extenso, curto (APP_URL/s/{token})');
        $this->assertStringContainsString('Ola, Maria', $this->lastText());
        $this->assertDoesNotMatchRegularExpression('#/s/[A-Za-z0-9]{11}#', (string) $m->body, 'o token do link não fica no histórico');
        $this->assertSame(0, WhatsappMessage::count());
        $this->assertTrue(AuditEvent::where('envelope_id', $env->id)->where('action', 'sms_sent')->exists());
        $this->assertSame(['limit' => 2, 'used' => 1, 'remaining' => 1], app(SmsService::class)->quota($sender->account->fresh()));

        $this->travel(6)->minutes(); // um aviso por pessoa a cada 5 minutos
        $this->post(route('envelopes.resend', $env));
        $this->assertSame(2, SmsMessage::countingQuota($sender->account_id)->count());
        $this->travel(6)->minutes(); // um aviso por pessoa a cada 5 minutos
        $this->post(route('envelopes.resend', $env));
        $this->assertSame('skipped', SmsMessage::latest('id')->first()->status, 'cota esgotada: não enviado');
    }

    public function test_only_the_essential_goes_by_sms(): void
    {
        $this->smsReady();
        $this->fakeSms();
        $sender = User::factory()->create(['phone' => '5521999998888', 'phone_verified_at' => now()]);
        $env = $this->sentEnvelope($sender, ['channel' => 'sms', 'email' => null, 'phone' => '(11) 99234-5678']);
        $this->post(route('envelopes.send', $env))->assertSessionHasNoErrors();
        $this->travel(6)->minutes(); // um aviso por pessoa a cada 5 minutos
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
        $this->fakeSms();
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
        $this->fakeSms();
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
        $this->fakeSms();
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
        $this->fakeSms();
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
        $this->assertTrue(collect($this->sends())->contains(fn (HttpRequest $r) => str_contains($r['messages'][0]['msg'], 'Carla, sua fatura de R$ 29,90 vence em 13/11/2026') && str_contains($r['messages'][0]['msg'], 'https://www.asaas.com/i/abc')));
        $this->assertSame(1, SmsMessage::where('action', 'billing_overdue')->where('payment_id', $overdue->id)->where('reference', 'overdue:1')->whereNotNull('request_id')->count(), 'cartão recusado em atraso recebe');
        $this->assertSame('skipped', SmsMessage::where('account_id', $nobody->id)->value('status'), 'sem celular de administrador');

        $this->assertSame(['before' => 0, 'overdue' => 0], app(BillingReminders::class)->run($today), 'rodar de novo não duplica');

        $sa = User::factory()->superadmin()->create();
        $this->actingAs($sa)->put(route('superadmin.billing.reminders'), ['before_enabled' => true, 'before_days' => [], 'overdue_enabled' => false, 'overdue_days' => []])->assertSessionHasErrors('before_days');
        $this->put(route('superadmin.billing.reminders'), ['before_enabled' => true, 'before_days' => [5, 1], 'overdue_enabled' => false, 'overdue_days' => []])->assertSessionHas('success');
        $this->assertSame(['before_enabled' => true, 'before_days' => [5, 1], 'overdue_enabled' => false, 'overdue_days' => []], BillingReminders::settings());
        $this->get(route('superadmin.billing.index', ['tab' => 'reminders']))->assertInertia(fn ($p) => $p->where('reminders.before_days', [5, 1])->where('reminders.before_ready.ready', true)->where('reminders.sent_month', 2));
    }

    /** Contratação aberta e não paga: o plano nem mudou, então não há dívida para lembrar nem conta para suspender. */
    public function test_order_that_never_became_a_plan_gets_no_billing_sms(): void
    {
        $this->smsReady(['billing_reminder', 'billing_overdue']);
        $this->fakeSms();
        $today = Carbon::parse('2026-11-10');
        $pay = function (string $subscription, string $due, string $status): void {
            $account = User::factory()->create(['phone' => '5511987650001', 'phone_verified_at' => now()])->account_id;
            $sub = Subscription::create(['account_id' => $account, 'status' => $subscription, 'value' => 23.8, 'billing_type' => 'PIX']);
            Payment::create(['account_id' => $account, 'subscription_id' => $sub->id, 'value' => 23.8, 'due_date' => $due, 'status' => $status, 'billing_type' => 'PIX']);
        };
        $pay('pending', '2026-11-13', 'pending');
        $pay('pending', '2026-11-09', 'overdue');
        $pay('pending', '2026-11-07', 'pending');
        $this->assertSame(['before' => 0, 'overdue' => 0], app(BillingReminders::class)->run($today));
        $this->assertSame(0, SmsMessage::count());

        // O plano em vigor que atrasou continua recebendo.
        $pay('overdue', '2026-11-09', 'overdue');
        $pay('active', '2026-11-13', 'pending');
        $this->assertSame(['before' => 1, 'overdue' => 1], app(BillingReminders::class)->run($today));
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
