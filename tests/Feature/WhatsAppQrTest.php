<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Models\AuditEvent;
use App\Models\Envelope;
use App\Models\Integration;
use App\Models\Plan;
use App\Models\Setting;
use App\Models\SmsAction;
use App\Models\User;
use App\Models\UserNotification;
use App\Models\WhatsappAction;
use App\Models\WhatsappMessage;
use App\Services\IntegrationConfigurator;
use App\Services\Sms\SmsService;
use App\Services\WhatsApp\PlainTexts;
use App\Services\WhatsApp\Qr\QrConnection;
use App\Services\WhatsApp\Qr\QrSender;
use App\Services\WhatsApp\Qr\WahaClient;
use App\Services\WhatsApp\WhatsAppCodes;
use App\Services\WhatsApp\WhatsAppService;
use App\Services\WhatsApp\WhatsAppSigning;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;
use PHPUnit\Framework\Attributes\TestWith;
use RuntimeException;
use Tests\TestCase;

/**
 * WhatsApp por QR Code (WAHA, 15/12/2026): as mesmas ações da Cloud API como mensagens comuns, o freio do número (463,
 * 475, sessão fora, limites), a reserva dos códigos (Cloud API e SMS), o webhook assinado e a conexão pelo Superadmin.
 * Nunca chama o WAHA de verdade (Http::fake).
 */
class WhatsAppQrTest extends TestCase
{
    protected const KEY = 'chave-do-waha-123';

    protected const HOOK = 'segredo-do-webhook-qr';

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        Sleep::fake();
    }

    /** QR Code em uso, número conectado e as ações que ele envia ligadas. */
    protected function qrReady(string $status = 'WORKING', array $credentials = []): void
    {
        Integration::create(['type' => 'whatsapp_qr', 'active' => true, 'credentials' => $credentials + [
            'api_url' => 'http://waha:3000', 'api_key' => self::KEY, 'session' => 'odsign', 'webhook_secret' => self::HOOK, 'min_interval' => 5,
        ]]);
        app(QrConnection::class)->remember(['status' => $status, 'number' => '5511900001111', 'name' => 'ODSign']);
        foreach (PlainTexts::SUPPORTED as $key) {
            WhatsappAction::create(['action' => $key, 'active' => true, 'options' => $key === 'phone_verification' ? ['required' => false] : null]);
        }
    }

    /** WAHA aceita os envios; devolve um ID diferente por mensagem. */
    protected function fakeWaha(array $extra = []): void
    {
        $n = 0;
        Http::fake($extra + [
            'waha:3000/api/contacts/check-exists*' => Http::response(['numberExists' => true, 'chatId' => '123456@lid', 'pn' => '551187654321@c.us']),
            'waha:3000/api/sendText' => function () use (&$n) {
                $n++;

                return Http::response(['id' => "true_551187654321@c.us_MSG{$n}", 'ack' => 1], 201);
            },
            'waha:3000/api/startTyping' => Http::response([], 201),
            'waha:3000/api/stopTyping' => Http::response([], 201),
        ]);
    }

    /** @return list<string> textos enviados pelo WAHA */
    protected function texts(): array
    {
        return collect(Http::recorded())->map(fn ($pair) => $pair[0])->filter(fn (HttpRequest $r) => str_ends_with($r->url(), '/api/sendText'))->map(fn (HttpRequest $r) => (string) $r['text'])->values()->all();
    }

    protected function lastCode(): string
    {
        preg_match('/\*(\d{6})\*/', (string) collect($this->texts())->last(), $m);

        return $m[1] ?? '';
    }

    protected function signedHook(array $event, ?string $secret = self::HOOK)
    {
        $body = json_encode($event);
        $headers = ['CONTENT_TYPE' => 'application/json'] + ($secret ? ['HTTP_X_WEBHOOK_HMAC' => hash_hmac('sha512', $body, $secret)] : []);

        return $this->call('POST', route('webhooks.whatsapp-qr'), [], [], [], $headers, $body);
    }

    // ---------------------------------------------------------------- códigos

    public function test_password_code_goes_as_a_common_message_and_is_accepted(): void
    {
        $this->qrReady();
        $this->fakeWaha();
        $user = User::factory()->create(['email' => 'ana@teste.test', 'phone' => '5511987654321', 'phone_verified_at' => now()]);
        $this->assertSame('qr', app(WhatsAppService::class)->method());

        $this->post(route('password.whatsapp'), ['email' => 'ana@teste.test'])->assertRedirect(route('password.code'));
        $text = $this->texts()[0] ?? '';
        $this->assertMatchesRegularExpression('/^\*\d{6}\* é o seu código de verificação do \*'.preg_quote((string) config('app.name')).'\*/', $text);
        Http::assertSent(fn (HttpRequest $r) => str_ends_with($r->url(), '/api/sendText') && $r['chatId'] === '551187654321@c.us' && $r['session'] === 'odsign' && $r->hasHeader('X-Api-Key', self::KEY));
        Http::assertNotSent(fn (HttpRequest $r) => str_contains($r->url(), 'startTyping'));

        $m = WhatsappMessage::firstOrFail();
        $this->assertSame(['qr', 'password_reset', 'accepted', 'MSG1', null], [$m->provider, $m->action, $m->status, $m->wamid, $m->template_name]);
        $res = $this->post(route('password.code.verify'), ['code' => $this->lastCode()]);
        $this->assertStringContainsString('/redefinir-senha/', (string) $res->headers->get('Location'));
        $token = basename(parse_url($res->headers->get('Location'), PHP_URL_PATH));
        $this->post(route('password.update'), ['token' => $token, 'email' => 'ana@teste.test', 'password' => 'nova-senha', 'password_confirmation' => 'nova-senha'])->assertRedirect(route('login'));
        $this->assertTrue(Hash::check('nova-senha', $user->fresh()->password));
    }

    public function test_blocked_number_pauses_sending_and_the_code_goes_by_sms(): void
    {
        $this->qrReady();
        Integration::create(['type' => 'smsmais', 'active' => true, 'credentials' => ['token' => 'sms-token', 'long_sms' => true, 'webhook_token' => str_repeat('a', 30)]]);
        app(IntegrationConfigurator::class)->apply();
        SmsAction::create(['action' => 'password_reset', 'active' => true]);
        app(SmsService::class)->forget();
        $ends = now()->addHours(2)->timestamp;
        $this->fakeWaha([
            'waha:3000/api/sendText' => Http::response(['statusCode' => 500, 'exception' => ['message' => 'server returned error 463']], 500),
            'waha:3000/api/sessions/odsign/timelock' => Http::response(['enforcementType' => 'RESTRICT_ALL_COMPANIONS', 'isActive' => true, 'timeEnforcementEnds' => $ends]),
            'smsmais.com/send' => fn (HttpRequest $r) => Http::response([['id' => 1001, 'schedule' => null, 'nome' => '', 'to' => $r['messages'][0]['destinations'][0]['to'], 'msg' => $r['messages'][0]['msg'], 'externalId' => $r['messages'][0]['id']]]),
        ]);
        $user = User::factory()->create(['phone' => '5511987654321', 'phone_verified_at' => now()]);

        $codes = app(WhatsAppCodes::class);
        $codes->send('password', $user, $user->phone);
        $this->assertSame('sms', $codes->via);
        $sms = collect(Http::recorded())->map(fn ($p) => $p[0])->first(fn (HttpRequest $r) => str_contains($r->url(), 'smsmais.com/send'));
        $this->assertNotNull($sms, 'o mesmo código saiu por SMS');
        preg_match('/\b(\d{6})\b/', (string) $sms['messages'][0]['msg'], $m);
        $this->assertNotEmpty($m[1] ?? null);
        $codes->verify('password', $user, $m[1]);

        $qr = app(QrConnection::class);
        $this->assertEqualsWithDelta($ends, $qr->pausedUntil()?->timestamp, 1, 'pausado até o fim do bloqueio informado pelo WAHA');
        $this->assertSame(['failed', '463'], [WhatsappMessage::firstOrFail()->status, WhatsappMessage::firstOrFail()->error_code]);
        $this->assertStringContainsString('parados até', (string) app(QrSender::class)->blocked());

        // Com a pausa, o próximo código nem tenta o QR Code: vai direto para a reserva.
        Http::fake(['smsmais.com/send' => Http::response([['id' => 1002, 'schedule' => null, 'nome' => '', 'to' => '5511987654321', 'msg' => 'x', 'externalId' => 'x']])]);
        $this->travel(61)->seconds();
        $codes->send('password', $user, $user->phone);
        $this->assertSame('sms', $codes->via);
        $this->assertSame('skipped', WhatsappMessage::latest('id')->first()->status);
    }

    public function test_two_factor_without_qr_nor_cloud_asks_for_a_recovery_code(): void
    {
        $this->qrReady('FAILED');
        $user = User::factory()->create(['phone' => '5511987654321', 'phone_verified_at' => now()]);
        $this->assertTrue(app(WhatsAppService::class)->ready('two_factor_code'), 'sessão caída não tira a ação do ar');

        try {
            app(WhatsAppCodes::class)->send('two_factor', $user, $user->phone);
            $this->fail('devia lançar');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('código de recuperação', $e->getMessage());
        }
        Http::assertNothingSent();
    }

    // ---------------------------------------------------------------- avisos de envelope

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

    public function test_invitation_goes_as_a_common_message_with_the_link_and_counts_on_the_quota(): void
    {
        $this->qrReady();
        $this->fakeWaha();
        $sender = User::factory()->create(['account_id' => Account::factory()->create(['plan_id' => Plan::factory()->create(['max_whatsapp_month' => 5])->id])->id]);
        $env = $this->sentEnvelope($sender, ['email' => null, 'phone' => '(11) 98765-4321']);
        $this->post(route('envelopes.send', $env))->assertSessionHasNoErrors();

        $text = collect($this->texts())->last();
        $this->assertStringContainsString('Olá, Maria.', $text);
        $this->assertStringContainsString('*Contrato de teste*', $text);
        $this->assertStringContainsString(rtrim((string) config('app.url'), '/').'/s/', $text);
        Http::assertSent(fn (HttpRequest $r) => str_contains($r->url(), 'startTyping'));
        $m = WhatsappMessage::where('action', 'signing_invite')->firstOrFail();
        $this->assertSame(['qr', 'accepted', true], [$m->provider, $m->status, $m->counts_quota]);
        $this->assertSame(1, app(WhatsAppService::class)->quota($sender->account->fresh())['used']);
        $this->assertTrue(AuditEvent::where('envelope_id', $env->id)->where('action', 'whatsapp_sent')->exists());
    }

    public function test_hourly_limit_holds_the_notice_in_the_queue(): void
    {
        $this->qrReady(credentials: ['hourly_limit' => 1]);
        $this->fakeWaha();
        WhatsappMessage::create(['action' => 'signing_invite', 'provider' => 'qr', 'to' => '5511911112222', 'status' => 'accepted', 'sent_at' => now()->subMinutes(5)]);

        $m = app(WhatsAppService::class)->queue('signing_reminder', '5511987654321', ['nome' => 'Maria', 'documento' => 'Contrato', 'link' => 'abcdefghijk12']);
        $this->assertSame('queued', $m->fresh()->status, 'espera o limite por hora, sem falhar');
        $this->assertStringContainsString('por hora', (string) $m->fresh()->error);
        $this->assertSame([], $this->texts());
    }

    public function test_whatsapp_signing_is_not_offered_and_falls_back_to_the_invite(): void
    {
        $this->qrReady();
        $service = app(WhatsAppService::class);
        $status = $service->status('signing_whatsapp');
        $this->assertFalse($status['ready']);
        $this->assertStringContainsString('QR Code', $status['issues'][0]);
        $this->assertFalse(app(WhatsAppSigning::class)->availability(Account::factory()->create())['available']);
        $this->assertNull(PlainTexts::preview('signing_whatsapp'));
        $this->assertNotNull(PlainTexts::preview('signing_invite'));
    }

    // ---------------------------------------------------------------- textos editados

    public function test_default_texts_drop_empty_lines_and_keep_the_company_only_when_different(): void
    {
        $text = PlainTexts::render('signing_invite', ['nome' => '', 'remetente' => 'João Silva', 'empresa' => 'João Silva', 'documento' => 'Contrato', 'prazo' => 'sem prazo definido', 'link' => 'abc123']);
        $this->assertStringStartsWith('Olá. Você recebeu o documento *Contrato*, enviado por João Silva, para', $text);
        $this->assertStringNotContainsString('Prazo', $text);
        $this->assertStringNotContainsString('()', $text);
        $this->assertStringNotContainsString("\n\n\n", $text);
        $this->assertStringContainsString('enviado por João Silva (Imobiliária X)', PlainTexts::render('signing_invite', ['nome' => 'Maria Souza', 'remetente' => 'João Silva', 'empresa' => 'Imobiliária X', 'link' => 'abc']));
        foreach (PlainTexts::SUPPORTED as $key) {
            $this->assertNull(PlainTexts::problem($key, (string) PlainTexts::default($key)), $key);
        }
    }

    public function test_superadmin_edits_the_text_and_the_message_uses_it(): void
    {
        $this->qrReady();
        $this->fakeWaha();
        $sa = User::factory()->superadmin()->create();
        $route = route('superadmin.whatsapp.actions.update', 'signing_reminder');

        $this->actingAs($sa)->put($route, ['active' => true, 'text' => 'Oi {{nome}}, assine: {{valor}} {{link}}'])->assertSessionHasErrors(['text' => 'Variável que esta ação não oferece: {{valor}}.']);
        $this->put($route, ['active' => true, 'text' => 'Oi {{nome}}, falta assinar.'])->assertSessionHasErrors(['text' => 'O texto precisa ter {{link}}.']);
        $this->put($route, ['active' => true, 'text' => "*{{app}}*: {{nome}}, falta assinar *{{documento}}*.\n\nAcesse: {{link}}\nPrazo: {{prazo}}"])->assertSessionHasNoErrors();
        $this->assertTrue(WhatsappAction::find('signing_reminder')->active);

        app(WhatsAppService::class)->sendNow('signing_reminder', '5511987654321', ['nome' => 'Maria Souza', 'documento' => 'Contrato', 'link' => 'abcdefghijk12', 'prazo' => 'sem prazo definido']);
        $this->assertSame('*'.config('app.name').'*: Maria, falta assinar *Contrato*.'."\n\n".'Acesse: '.PlainTexts::link('abcdefghijk12'), collect($this->texts())->last());

        // O texto padrão de volta guarda vazio (acompanha as melhorias do padrão), sem mexer nas outras opções.
        $this->put(route('superadmin.whatsapp.actions.update', 'phone_verification'), ['text' => 'Código {{codigo}}'])->assertSessionHasNoErrors();
        $this->assertSame(['required' => false, 'text' => 'Código {{codigo}}'], WhatsappAction::find('phone_verification')->options);
        $this->put($route, ['text' => PlainTexts::default('signing_reminder')])->assertSessionHasNoErrors();
        $this->assertNull(WhatsappAction::find('signing_reminder')->options);
        $this->get(route('superadmin.whatsapp.index', ['tab' => 'actions']))->assertInertia(fn ($p) => $p->where('actions', function ($actions) {
            $code = collect($actions)->firstWhere('key', 'phone_verification');
            $reminder = collect($actions)->firstWhere('key', 'signing_reminder');

            return $code['text_template'] === 'Código {{codigo}}' && $code['text_preview'] === 'Código 483920'
                && $reminder['text_template'] === $reminder['text_default'] && collect($reminder['text_variables'])->pluck('key')->contains('link');
        }));
    }

    // ---------------------------------------------------------------- webhook

    public function test_webhook_needs_the_hmac_and_reads_only_session_and_acks(): void
    {
        $this->qrReady();
        $m = WhatsappMessage::create(['action' => 'signing_invite', 'provider' => 'qr', 'to' => '5511987654321', 'status' => 'accepted', 'wamid' => 'ABC123', 'sent_at' => now()]);

        $this->signedHook(['event' => 'message.ack', 'session' => 'odsign', 'payload' => ['id' => 'true_5511@c.us_ABC123', 'fromMe' => true, 'ack' => 3]], null)->assertStatus(401);
        $this->signedHook(['event' => 'message.ack', 'session' => 'odsign', 'payload' => ['id' => 'true_5511@c.us_ABC123', 'fromMe' => true, 'ack' => 3]], 'outro')->assertStatus(401);

        $this->signedHook(['event' => 'message.ack', 'session' => 'odsign', 'payload' => ['id' => 'true_5511@c.us_ABC123', 'fromMe' => true, 'ack' => 3]])->assertOk();
        $this->assertSame('read', $m->fresh()->status);
        $this->assertNotNull($m->fresh()->delivered_at);
        $this->signedHook(['event' => 'message.ack', 'session' => 'odsign', 'payload' => ['id' => 'true_5511@c.us_ABC123', 'fromMe' => true, 'ack' => 2]])->assertOk();
        $this->assertSame('read', $m->fresh()->status, 'situação atrasada não faz voltar');

        // O que chega ao número não é lido nem guardado.
        $this->signedHook(['event' => 'message', 'session' => 'odsign', 'payload' => ['body' => 'oi', 'from' => '5511999990000@c.us']])->assertOk();
        $this->assertSame(1, WhatsappMessage::count());

        User::factory()->superadmin()->create();
        $this->signedHook(['event' => 'session.status', 'session' => 'odsign', 'me' => ['id' => '5511900001111@c.us', 'pushName' => 'ODSign'], 'payload' => ['status' => 'FAILED']])->assertOk();
        $this->assertSame('FAILED', app(QrConnection::class)->state()['status']);
        $this->assertSame(1, UserNotification::where('type', 'platform.whatsapp_qr')->count(), 'a sessão caiu: aviso ao Superadmin');
    }

    // ---------------------------------------------------------------- Superadmin

    public function test_superadmin_connects_by_qr_code_and_switches_the_method(): void
    {
        $sa = User::factory()->superadmin()->create();
        $this->actingAs($sa)->put(route('superadmin.whatsapp.qr.update'), ['api_url' => 'http://waha:3000', 'api_key' => self::KEY, 'session' => 'odsign', 'active' => true])
            ->assertSessionHasErrors('active');
        $this->put(route('superadmin.whatsapp.qr.update'), ['api_url' => 'http://waha:3000', 'api_key' => self::KEY, 'session' => 'odsign'])->assertSessionHas('success');
        $i = Integration::where('type', 'whatsapp_qr')->firstOrFail();
        $this->assertFalse($i->active);
        $this->assertSame(48, strlen((string) $i->credential('webhook_secret')));

        $created = false;
        Http::fake([
            'waha:3000/api/sessions/odsign' => function () use (&$created) {
                return $created ? Http::response(['name' => 'odsign', 'status' => 'SCAN_QR_CODE', 'me' => null, 'config' => []]) : Http::response(['message' => 'not found'], 404);
            },
            'waha:3000/api/sessions' => function (HttpRequest $r) use (&$created) {
                $created = true;

                return Http::response(['name' => 'odsign', 'status' => 'STARTING'], 201);
            },
            'waha:3000/api/odsign/auth/qr*' => Http::response(['mimetype' => 'image/png', 'data' => 'iVBORw0KGgo=']),
        ]);
        $this->postJson(route('superadmin.whatsapp.qr.start'))->assertOk()->assertJsonPath('qr', 'data:image/png;base64,iVBORw0KGgo=')->assertJsonPath('connection.status', 'SCAN_QR_CODE');
        Http::assertSent(fn (HttpRequest $r) => $r->url() === 'http://waha:3000/api/sessions' && $r['config']['webhooks'][0]['events'] === ['session.status', 'message.ack']
            && $r['config']['webhooks'][0]['hmac']['key'] === $i->credential('webhook_secret') && $r['config']['webhooks'][0]['url'] === route('webhooks.whatsapp-qr')
            && $r['config']['gows']['storage'] === WahaClient::STORAGE_OFF);

        // O celular leu o QR Code: o webhook traz a sessão conectada e o método pode ser ligado.
        app(QrConnection::class)->remember(['status' => 'WORKING', 'number' => '5511900001111']);
        $this->put(route('superadmin.whatsapp.qr.update'), ['active' => true])->assertSessionHas('success');
        $this->assertSame('qr', app(WhatsAppService::class)->method());

        // Na aba Mensagens a ação liga sem modelo e mostra o texto comum.
        $this->put(route('superadmin.whatsapp.actions.update', 'signing_invite'), ['active' => true])->assertSessionHasNoErrors();
        $this->get(route('superadmin.whatsapp.index', ['tab' => 'actions']))->assertInertia(fn ($p) => $p->where('method', 'qr')
            ->where('qr.number', fn ($n) => str_contains((string) $n, '90000-1111'))
            ->where('actions', fn ($actions) => collect($actions)->firstWhere('key', 'signing_invite')['ready'] === true
                && str_contains((string) collect($actions)->firstWhere('key', 'signing_invite')['text_preview'], '/s/k3J9xQ2mWv')));
    }

    /** O motor do WAHA guarda as mensagens da sessão por padrão: a sessão diz que não, ao nascer e ao ser atualizada. */
    public function test_the_session_never_stores_what_passes_by_the_number(): void
    {
        $this->qrReady();
        $config = ['webhooks' => [['url' => route('webhooks.whatsapp-qr'), 'events' => WahaClient::EVENTS, 'hmac' => ['key' => self::HOOK]]]];
        Http::fake([
            'waha:3000/api/sessions/odsign' => function (HttpRequest $r) use (&$config) {
                $config = $r->method() === 'PUT' ? $r['config'] : $config;

                return Http::response(['name' => 'odsign', 'status' => 'WORKING', 'me' => ['id' => '5511900001111@c.us'], 'config' => $config]);
            },
            'waha:3000/*' => Http::response([]),
        ]);
        $puts = fn () => Http::recorded(fn (HttpRequest $r) => $r->method() === 'PUT')->count();
        $start = fn () => app(QrConnection::class)->client()->start(route('webhooks.whatsapp-qr'), self::HOOK);

        // Sessão criada antes, que ainda guarda: a conferência avisa e não mexe nela.
        $this->artisan('whatsapp:qr-check')->expectsOutputToContain('O WAHA guarda as mensagens')->assertSuccessful();
        $this->assertSame(0, $puts());

        $start();
        $this->assertSame(1, $puts());
        $this->assertSame(['messages', 'groups', 'chats', 'labels', 'contacts', 'messageSecrets'], array_keys($config['gows']['storage'], false, true));
        $this->artisan('whatsapp:qr-check')->doesntExpectOutputToContain('O WAHA guarda as mensagens')->assertSuccessful();

        // Já configurada: atualizar de novo reiniciaria a sessão à toa.
        $start();
        $this->assertSame(1, $puts());
        // Uma opção que falta vale como ligada.
        unset($config['gows']['storage']['contacts']);
        $start();
        $this->assertSame(2, $puts());
    }

    /** Enquanto a conferência de 5 em 5 minutos espera o WAHA, um envio pode pausar o número (475), ou a equipe, retomar: vale o que foi gravado por último. */
    #[TestWith([null, '2027-01-02T12:00:00+00:00'])]
    #[TestWith(['2027-01-02T12:00:00+00:00', null])]
    public function test_the_check_does_not_undo_what_changed_while_it_waited(?string $before, ?string $after): void
    {
        $this->qrReady();
        app(QrConnection::class)->remember(['paused_until' => $before]);
        Setting::get('app.name'); // o cache dos ajustes já está cheio
        $this->app->forgetScopedInstances(); // a conferência é outro processo
        $asked = false;
        Http::fake(function (HttpRequest $r) use (&$asked, $after) {
            if (str_contains($r->url(), '/api/sessions/') && ! $asked) {
                $asked = true;
                $row = Setting::query()->whereKey(QrConnection::STATE_KEY);
                $row->update(['value' => json_encode(['paused_until' => $after] + json_decode((string) $row->value('value'), true))]);
                Cache::store()->forget('settings.all');
            }

            return Http::response(['name' => 'odsign', 'status' => 'WORKING', 'me' => ['id' => '5511999990000@c.us', 'pushName' => 'ODSign']]);
        });
        $this->artisan('whatsapp:qr-check')->assertSuccessful();
        $this->app->forgetScopedInstances();
        $this->assertSame([true, $after], [$asked, app(QrConnection::class)->state()['paused_until']]);
    }
}
