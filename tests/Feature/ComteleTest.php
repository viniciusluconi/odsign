<?php

namespace Tests\Feature;

use App\Models\Integration;
use App\Models\Setting;
use App\Models\SmsAction;
use App\Models\SmsMessage;
use App\Models\User;
use App\Models\UserNotification;
use App\Services\Sms\ComteleClient;
use App\Services\Sms\PhoneOtpService;
use App\Services\Sms\SmsException;
use App\Services\Sms\SmsProviders;
use App\Services\Sms\SmsService;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\FakesComtele;
use Tests\TestCase;

/**
 * Comtele, a reserva dos códigos da conta: o cliente dos dois painéis (corpo do pedido, Rota Premium, erros e tempo
 * esgotado), o webhook de situação e a conexão no Superadmin. O fluxo dos códigos fica no PhoneOtpTest. Nunca chama a
 * Comtele de verdade (Http::fake + preventStrayRequests).
 */
class ComteleTest extends TestCase
{
    use FakesComtele;

    protected const TEXT = "ODSign: seu código é 482913\n@app.odsign.com.br #482913";

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        $this->fakeComtele();
    }

    // ---------------------------------------------------------------- envio

    public function test_the_new_panel_sends_by_the_premium_route_found_by_its_name(): void
    {
        $client = $this->client();
        $this->assertSame(['request_id' => '3fa85f64-5717-4562-b3fc-2c963f66afa6'], $client->send('5511987654321', self::TEXT, 'login_code', 'odsign-7-abcdef12'));
        $client->send('+55 (11) 98765-4321', self::TEXT, 'login_code', 'odsign-8-abcdef12');

        [$first, $second] = $this->comteleSends();
        $this->assertSame('https://api.comtele.com.br/messages/sms/send', $first->url());
        $this->assertTrue($first->hasHeader('x-api-key', self::COMTELE_KEY) && $first->isJson());
        $this->assertSame([
            'receivers' => ['5511987654321'], 'contactGroups' => [], 'message' => self::TEXT, 'route' => self::PREMIUM,
            'tag' => 'ODSign', 'custom' => 'odsign-7-abcdef12', 'scheduleDate' => null,
        ], $first->data(), 'nem a de Marketing nem a de RCS');
        $this->assertSame(['5511987654321'], $second['receivers']);
        $this->assertSame(1, $this->calls('/routes'), 'a rota achada fica guardada');
    }

    public function test_the_configured_route_is_used_without_looking_it_up(): void
    {
        $this->client(['route' => '40'])->send('5511987654321', self::TEXT, 'login_code', 'odsign-7-abcdef12');
        $this->assertSame(40, $this->comteleSends()[0]['route']);
        $this->assertSame(0, $this->calls('/routes'));
    }

    public function test_without_the_premium_route_nothing_goes_by_another_one(): void
    {
        $this->comteleRoutes = array_slice($this->comteleRoutes, 0, 2);
        $e = $this->failure(fn () => $this->client()->send('5511987654321', self::TEXT, 'login_code', 'odsign-7-abcdef12'));
        $this->assertSame([SmsException::REJECTED, SmsProviders::PAUSE_LONG], [$e->outcome, $e->pause]);
        $this->assertStringContainsString('nenhuma rota da conta se chama Premium', $e->getMessage());
        $this->assertSame([], $this->comteleSends());
    }

    public function test_the_old_panel_takes_the_number_as_text_without_the_country_code(): void
    {
        $this->assertSame(['request_id' => '3fa85f64-5717-4562-b3fc-2c963f66afa6'], $this->client(['api' => 'v2'])->send('5511987654321', self::TEXT, 'login_code', 'odsign-7-abcdef12'));
        $sent = $this->comteleSends()[0];
        $this->assertSame('https://sms.comtele.com.br/api/v2/send', $sent->url());
        $this->assertTrue($sent->hasHeader('auth-key', self::COMTELE_KEY) && $sent->hasHeader('Content-Type', 'application/json'));
        $this->assertSame(['Sender' => 'ODSign odsign-7-abcdef12', 'Receivers' => '11987654321', 'Content' => self::TEXT], $sent->data());
    }

    public function test_only_brazilian_mobile_numbers_go_out(): void
    {
        $this->client()->send('551187654321', self::TEXT, 't', 'odsign-1-abcdef12');
        $this->assertSame(['5511987654321'], $this->comteleSends()[0]['receivers'], 'o celular antigo ganha o nono dígito');
        foreach (['551132345678', '351912345678', '14155552671', '', '5510987654321'] as $phone) {
            $e = $this->failure(fn () => $this->client()->send($phone, self::TEXT, 't', 'odsign-1-abcdef12'));
            $this->assertSame([SmsException::REJECTED, 'invalid_number', null], [$e->outcome, $e->reason, $e->pause], $phone);
        }
        $this->assertCount(1, $this->comteleSends());
    }

    // ---------------------------------------------------------------- erros e tempo esgotado

    /** @return array<string, array{0: string, 1: int, 2: mixed, 3: string, 4: int|null, 5: int, 6: string}> */
    public static function refusals(): array
    {
        $v4 = ['hasError' => true, 'errors' => []];

        return [
            'chave recusada' => ['v4', 401, $v4 + ['message' => 'Unauthorized'], SmsException::REJECTED, SmsProviders::PAUSE_LONG, 401, 'chave da API recusada'],
            'chave recusada, sem corpo' => ['v2', 401, 'Unauthorized', SmsException::REJECTED, SmsProviders::PAUSE_LONG, 401, 'chave da API recusada'],
            'sem saldo no Painel Novo' => ['v4', 200, $v4 + ['message' => 'Saldo insuficiente.'], SmsException::REJECTED, SmsProviders::PAUSE_LONG, 402, 'Saldo insuficiente'],
            'sem saldo no Painel Antigo' => ['v2', 400, ['Success' => false, 'Message' => 'Não foi possível continuar, pois a quantidade de créditos é insuficiente.'], SmsException::REJECTED, SmsProviders::PAUSE_LONG, 402, 'créditos é insuficiente'],
            'conteúdo recusado' => ['v4', 400, $v4 + ['message' => 'Mensagem inválida'], SmsException::REJECTED, null, 400, 'Mensagem inválida (HTTP 400)'],
            'recusa com HTTP 200' => ['v2', 200, ['Success' => false, 'Object' => null, 'Message' => 'Destinatário inválido'], SmsException::REJECTED, null, 200, 'Destinatário inválido.'],
            'muitos pedidos' => ['v4', 429, '', SmsException::UNAVAILABLE, SmsProviders::PAUSE_SHORT, 429, 'limite de requisições'],
            'fora do ar' => ['v4', 503, '<html>Service Unavailable</html>', SmsException::UNAVAILABLE, SmsProviders::PAUSE_SHORT, 503, 'serviço indisponível'],
            'gateway sem resposta' => ['v4', 504, '', SmsException::UNCERTAIN, SmsProviders::PAUSE_SHORT, 504, 'serviço indisponível'],
            'resposta que não diz nada' => ['v4', 200, '<html>ok</html>', SmsException::UNCERTAIN, SmsProviders::PAUSE_SHORT, 200, 'resposta inesperada'],
        ];
    }

    #[DataProvider('refusals')]
    public function test_each_refusal_has_its_outcome_and_a_clear_message(string $api, int $status, mixed $body, string $outcome, ?int $pause, int $code, string $message): void
    {
        $this->comteleSend = fn () => Http::response($body, $status);
        $e = $this->failure(fn () => $this->client(['api' => $api])->send('5511987654321', self::TEXT, 'login_code', 'odsign-7-abcdef12'));
        $this->assertSame([$outcome, $pause, $code], [$e->outcome, $e->pause, $e->status]);
        $this->assertStringContainsString($message, $e->getMessage());
        $this->assertStringStartsWith('Comtele: ', $e->getMessage());
    }

    public function test_a_failed_connection_did_not_send_and_a_timeout_leaves_doubt(): void
    {
        $this->comteleSend = fn () => Http::failedConnection();
        $this->assertSame(SmsException::UNAVAILABLE, $this->failure(fn () => $this->client()->send('5511987654321', self::TEXT, 't', 'odsign-7-abcdef12'))->outcome);
        $this->comteleSend = $this->comteleTimesOut();
        $e = $this->failure(fn () => $this->client()->send('5511987654321', self::TEXT, 't', 'odsign-7-abcdef12'));
        $this->assertSame([SmsException::UNCERTAIN, SmsProviders::PAUSE_SHORT], [$e->outcome, $e->pause]);
        $this->assertLessThanOrEqual(10, ComteleClient::TIMEOUT, 'a pessoa espera o código na tela');
    }

    public function test_the_route_lookup_never_leaves_a_message_in_doubt(): void
    {
        Http::swap(new Factory);
        Http::preventStrayRequests();
        Http::fake(['api.comtele.com.br/routes' => $this->comteleTimesOut()]);
        $e = $this->failure(fn () => $this->client()->send('5511987654321', self::TEXT, 't', 'odsign-7-abcdef12'));
        $this->assertSame(SmsException::UNAVAILABLE, $e->outcome, 'o envio nem começou: a reserva entra na hora');
    }

    public function test_the_error_never_repeats_the_key_the_text_the_code_or_the_number(): void
    {
        $this->comteleSend = fn (HttpRequest $r) => Http::response(['hasError' => true, 'message' => 'Chave '.self::COMTELE_KEY." · texto {$r['message']} · código 482913",
            'errors' => ['para 5511987654321', 'ou 11987654321']], 400);
        $message = $this->failure(fn () => $this->client()->send('5511987654321', self::TEXT, 't', 'odsign-7-abcdef12'))->getMessage();
        foreach ([self::COMTELE_KEY, '482913', '987654321', 'seu código é'] as $secret) {
            $this->assertStringNotContainsString($secret, $message);
        }
        $this->assertStringContainsString('para +55 11 •••••-4321', $message);
    }

    // ---------------------------------------------------------------- webhook

    public function test_the_webhook_moves_the_message_forward_and_gives_the_delivery_time(): void
    {
        $this->comteleReady();
        $m = $this->message();
        $this->travel(4)->seconds();
        $event = fn (string $status, array $extra = []) => $extra + ['messageId' => 'b72bd6c8-4489-4ff1-8e91-13c634ca24b0', 'messageStatus' => $status, 'messageStatusDetails' => 'A mensagem foi entregue com confirmação no aparelho.', 'messageTag' => 'ODSign', 'messageCustom' => $m->externalId(), 'messageType' => 'Sms', 'webhookType' => 'Status'];

        $this->webhook($event('Delivered'), 'TokenErradoTokenErradoTokenErrado123')->assertNotFound();
        $this->assertSame('accepted', $m->fresh()->status);
        $this->webhook($event('Sent'))->assertNoContent();
        $this->assertSame('sent', $m->fresh()->status);
        $this->webhook($event('Delivered'))->assertNoContent();
        $this->webhook($event('Queued'))->assertNoContent();
        $m->refresh();
        $this->assertSame(['delivered', 'Delivered', 'b72bd6c8-4489-4ff1-8e91-13c634ca24b0'], [$m->status, $m->provider_status, $m->provider_message_id]);
        $this->assertSame(4, (int) $m->created_at->diffInSeconds($m->delivered_at));
        $this->assertNotNull(Setting::get(SmsService::WEBHOOK_KEYS['comtele']));

        $failed = $this->message();
        $this->webhook(['messageStatus' => 'Undeliverable', 'messageCustom' => $failed->externalId(), 'webhookType' => 'Status'])->assertNoContent();
        $this->assertSame(['failed', 'A operadora não conseguiu entregar no aparelho.'], [$failed->fresh()->status, $failed->fresh()->error]);
    }

    public function test_the_old_panel_webhook_brings_the_identifier_in_the_sender(): void
    {
        $this->comteleReady(['api' => 'v2']);
        $m = $this->message();
        $this->webhook(['Sender' => 'ODSign '.$m->externalId(), 'Status' => 'Delivered', 'PhoneNumber' => '5511987654321', 'StatusDate' => '2026-12-25T12:00:05.000Z'])->assertNoContent();
        $this->assertSame(['delivered', '2026-12-25 12:00:05'], [$m->fresh()->status, $m->fresh()->delivered_at->utc()->format('Y-m-d H:i:s')]);
    }

    public function test_the_webhook_ignores_replies_strangers_and_messages_of_other_providers(): void
    {
        $this->comteleReady();
        $m = $this->message();
        $other = $this->message('smsmais');
        $this->webhook(['webhookType' => 'Replies', 'replyContent' => 'quem é?', 'messageCustom' => $m->externalId(), 'messageStatus' => 'Delivered'])->assertNoContent();
        $this->webhook(['webhookType' => 'Status', 'messageStatus' => 'Delivered', 'messageCustom' => $other->externalId()])->assertNoContent();
        $this->webhook(['webhookType' => 'Status', 'messageStatus' => 'Delivered', 'messageCustom' => "odsign-{$m->id}-00000000"])->assertNoContent();
        $this->webhook(['webhookType' => ['x'], 'messageStatus' => ['y'], 'messageCustom' => 5])->assertNoContent();
        $this->webhook([])->assertNoContent();
        $this->assertSame(['accepted', null, 'accepted'], [$m->fresh()->status, $m->fresh()->reply, $other->fresh()->status]);

        config(['services.comtele.webhook_token' => null]);
        $this->webhook(['messageStatus' => 'Delivered', 'messageCustom' => $m->externalId()])->assertNotFound();
    }

    // ---------------------------------------------------------------- Superadmin

    public function test_the_superadmin_connects_comtele_and_the_panel_replaces_the_env(): void
    {
        $this->comteleReady(['api_key' => null]);
        $this->actingAs(User::factory()->superadmin()->create());
        $this->post(route('superadmin.integrations.test', 'comtele'))->assertSessionHas('error', fn ($m) => str_contains($m, 'Informe a chave da API da Comtele'));
        $this->put(route('superadmin.integrations.update', 'comtele'), ['active' => true, 'credentials' => ['api' => 'v3', 'route' => 'premium', 'webhook_token' => 'curto']])
            ->assertSessionHasErrors(['credentials.api', 'credentials.route', 'credentials.webhook_token']);
        $this->put(route('superadmin.integrations.update', 'comtele'), ['active' => true, 'credentials' => ['api_key' => ' '.self::COMTELE_KEY."\n", 'api' => 'v4', 'sender' => 'ODSign', 'route' => null]])->assertSessionHas('success');
        $i = Integration::where('type', 'comtele')->sole();
        $this->assertSame([self::COMTELE_KEY, 'v4', 40], [$i->credential('api_key'), $i->credential('api'), strlen((string) $i->credential('webhook_token'))]);
        $this->assertStringNotContainsString(self::COMTELE_KEY, (string) $i->getRawOriginal('credentials'), 'cifrada no banco');

        $this->post(route('superadmin.integrations.test', 'comtele'))->assertSessionHas('success', 'Conectado à Comtele · saldo R$ 50,40 · rota Premium.');
        $this->assertSame([], $this->comteleSends(), 'o teste da conexão não envia nada');

        $this->get(route('superadmin.integrations.index', ['tab' => 'comtele']))->assertRedirect(route('superadmin.sms.index', ['tab' => 'conexao']));
        $this->get(route('superadmin.sms.index', ['tab' => 'conexao']))->assertInertia(fn ($p) => $p
            ->has('providers', 1)->where('providers.0.key', 'smsmais')
            ->where('comtele.key', 'comtele')->where('comtele.enabled', true)->where('comtele.source', 'panel')->where('comtele.credentials.api_key', '••••5555')
            ->where('comtele.snapshot.route', self::PREMIUM)->where('comtele.snapshot.price', 0.12)->where('comtele.snapshot.sms', 420)
            ->where('comtele.webhook.url', fn ($url) => str_ends_with((string) $url, '/webhooks/comtele/'.$i->credential('webhook_token'))));
        // Salvar com a chave mascarada mantém a chave.
        $this->put(route('superadmin.integrations.update', 'comtele'), ['active' => true, 'credentials' => ['api_key' => '••••5555', 'route' => 99]])->assertSessionHas('success');
        $this->assertSame([self::COMTELE_KEY, 99], [$i->fresh()->credential('api_key'), $i->fresh()->credential('route')]);
        $this->post(route('superadmin.integrations.test', 'comtele'))->assertSessionHas('error', fn ($m) => str_contains($m, 'A rota 99 não é desta conta') && str_contains($m, 'Premium (ID '.self::PREMIUM.')'));
    }

    public function test_the_connection_test_warns_about_a_route_that_is_not_premium_and_about_the_old_panel(): void
    {
        $this->comteleReady(['route' => 17]);
        $this->actingAs(User::factory()->superadmin()->create());
        $this->post(route('superadmin.integrations.test', 'comtele'))->assertSessionHas('success', fn ($m) => str_contains($m, 'rota Marketing (não parece ser a Rota Premium'));
        config(['services.comtele.route' => null, 'services.comtele.api' => 'v2']);
        $this->post(route('superadmin.integrations.test', 'comtele'))->assertSessionHas('success', fn ($m) => str_contains($m, 'saldo 420 ') && str_contains($m, 'confirme com a Comtele que a conta está na Rota Premium'));
        config(['services.comtele.api' => 'v4']);
        $this->comteleRoutes = array_slice($this->comteleRoutes, 0, 1);
        $this->post(route('superadmin.integrations.test', 'comtele'))->assertSessionHas('error', fn ($m) => str_contains($m, 'Nenhuma rota da conta se chama Premium') && str_contains($m, 'Marketing (ID 17)'));
    }

    public function test_the_messages_page_shows_the_text_that_goes_out(): void
    {
        $this->comteleReady();
        SmsAction::where('action', 'login_code')->update(['body' => 'Entre com {{codigo}}']);
        $this->actingAs(User::factory()->superadmin()->create());
        $row = fn (array $actions, string $key) => collect($actions)->firstWhere('key', $key);
        $this->get(route('superadmin.sms.index', ['tab' => 'actions']))->assertInertia(fn ($p) => $p->where('actions', function ($actions) use ($row) {
            $login = $row($actions->all(), 'login_code');
            $signing = $row($actions->all(), 'signing_code');

            return $login['text'] === 'Entre com {{codigo}}' && $login['preview'] === "Entre com 483920\n@app.odsign.com.br #483920" && $login['ready'] === true
                && $login['last_line'] === '@app.odsign.com.br #{{codigo}}' && $login['max_chars'] === 160 && $login['minutes'] === '5'
                && $signing['last_line'] === '' && $signing['max_chars'] === null && ! str_contains($signing['preview'], '@');
        }));

        // O envio de teste sai pela Comtele, com o texto dos códigos.
        $this->post(route('superadmin.sms.actions.test', 'login_code'), ['phone' => '(11) 98765-4321'])->assertSessionHas('success', fn ($m) => str_contains($m, 'SMS de teste enviado pela Comtele'));
        $this->assertMatchesRegularExpression('/^Entre com (\d{6})\n@app\.odsign\.com\.br #\1$/', $this->comteleTexts()[0]);
    }

    public function test_the_general_order_never_takes_comtele(): void
    {
        $this->comteleReady();
        $this->actingAs(User::factory()->superadmin()->create());
        $this->put(route('superadmin.sms.providers.update'), ['order' => ['comtele'], 'disabled' => []])->assertSessionHasErrors('order.0');
        Setting::put('sms.providers.order', json_encode(['comtele', 'smsmais']));
        $this->assertSame(['smsmais'], app(SmsProviders::class)->order());
        foreach (PhoneOtpService::PURPOSES as $action) {
            $this->assertSame(['comtele'], array_keys(app(SmsProviders::class)->route($action)), 'sozinha, só nos códigos da conta');
        }
        $this->assertSame([], app(SmsProviders::class)->route('signing_code'));

        app(SmsProviders::class)->pause('comtele', SmsProviders::PAUSE_LONG, 'Sem saldo', 402);
        $this->post(route('superadmin.sms.providers.resume', 'comtele'))->assertSessionHas('success');
        $this->assertNull(app(SmsProviders::class)->paused('comtele'));
    }

    public function test_an_account_without_balance_sends_nothing_and_the_team_hears_it_once(): void
    {
        $this->comteleReady();
        $this->comteleBalance = 0.11; // a rota custa R$ 0,12
        $e = $this->failure(fn () => $this->client()->send('5511987654321', self::TEXT, 'login_code', 'odsign-7-abcdef12'));
        $this->assertSame([402, SmsException::REJECTED, SmsProviders::PAUSE_LONG], [$e->status, $e->outcome, $e->pause]);
        $this->assertSame([], $this->comteleSends());

        User::factory()->superadmin()->create();
        $alerts = fn () => UserNotification::where('type', 'platform.sms_paused')->count();
        $this->artisan('sms:sync')->assertSuccessful();
        $this->assertSame(402, app(SmsProviders::class)->paused('comtele')['status']);
        $first = $alerts();
        $this->travel(2)->hours();
        $this->artisan('sms:sync')->assertSuccessful();
        $this->assertSame([1, 1], [$first, $alerts()], 'não a cada hora');

        $this->comteleBalance = 50;
        $this->artisan('sms:sync')->assertSuccessful();
        $this->assertNull(app(SmsProviders::class)->paused('comtele'));
        $this->client()->send('5511987654321', self::TEXT, 'login_code', 'odsign-7-abcdef12');
        $this->assertCount(1, $this->comteleSends());
    }

    public function test_the_hourly_sync_reads_the_balance_and_refreshes_the_route(): void
    {
        $this->comteleReady();
        $this->artisan('sms:sync')->assertSuccessful()->expectsOutputToContain('Comtele: saldo 50.4 · rotas: 3');
        $this->assertSame(self::PREMIUM, app(SmsService::class)->snapshot('comtele')['route']);
        $before = $this->calls('/routes');
        $this->client()->send('5511987654321', self::TEXT, 't', 'odsign-7-abcdef12');
        $this->assertSame($before, $this->calls('/routes'), 'o envio não espera a consulta');
    }

    // ---------------------------------------------------------------- teste com um celular de verdade

    public function test_the_command_sends_a_real_code_and_measures_it(): void
    {
        $this->comteleReady();
        $phone = $this->whoeverTests();
        $this->comteleSend = function (HttpRequest $r) use ($phone) {
            $phone->code = preg_match('/\d{6}/', $r['message'], $m) ? $m[0] : '';

            return Http::response(['hasError' => false, 'message' => null, 'object' => ['requestId' => 'req-1', 'status' => 'queued']]);
        };
        $question = 'Digite o código assim que ele chegar (só Enter se não chegar)';
        $this->artisan('sms:test-code', ['celular' => '(11) 98765-4321', '--provedor' => 'comtele', '--vezes' => 2])
            ->expectsOutputToContain('Aceito pela Comtele em')
            ->expectsQuestion($question, $phone)->expectsQuestion($question, '')
            ->expectsOutputToContain('Chegou e foi digitado em')
            ->expectsOutputToContain('O código não chegou ou não é este.')
            ->expectsOutputToContain('1 de 2 chegaram')
            ->assertSuccessful();
        $this->assertCount(2, $this->comteleSends());
        $this->assertStringNotContainsString($phone->code, json_encode(SmsMessage::all(), JSON_UNESCAPED_UNICODE));
    }

    public function test_the_command_tells_the_wait_inside_sms_mais_from_the_rest(): void
    {
        $this->comteleReady();
        $this->smsMais();
        $phone = $this->whoeverTests();
        Http::fake([
            'smsmais.com/send' => function (HttpRequest $r) use ($phone) {
                $phone->code = preg_match('/\d{6}/', $r['messages'][0]['msg'], $m) ? $m[0] : '';
                $this->travel(3)->seconds();

                return Http::response([['id' => 1]]);
            },
            'smsmais.com/status*' => fn () => Http::response([['entrega' => 'Sent', 'to' => '5511987654321', 'data' => now('America/Sao_Paulo')->format('Y-m-d H:i:s')]]),
        ]);
        $question = 'Digite o código assim que ele chegar (só Enter se não chegar)';
        $this->artisan('sms:test-code', ['celular' => '11987654321', '--vezes' => 2])
            ->expectsQuestion($question, $phone)->expectsQuestion($question, $phone)
            ->expectsOutputToContain('(saiu da SMS Mais aos 3 s)')
            ->expectsOutputToContain('saíram da SMS Mais, em média, aos 3,0 s')
            ->assertSuccessful();
    }

    public function test_the_command_says_why_when_comtele_refuses_or_has_no_key(): void
    {
        $this->comteleReady(['api_key' => null]);
        $this->artisan('sms:test-code', ['celular' => '11987654321', '--provedor' => 'twilio'])->expectsOutputToContain('Provedor desconhecido')->assertFailed();
        $this->artisan('sms:test-code', ['celular' => '11987654321'])->expectsOutputToContain('Falta a chave da SMS Mais')->assertFailed();
        $this->artisan('sms:test-code', ['celular' => '11987654321', '--provedor' => 'comtele'])->expectsOutputToContain('Falta a chave da Comtele')->assertFailed();

        $this->comteleReady();
        $this->artisan('sms:test-code', ['celular' => '123', '--provedor' => 'comtele'])->expectsOutputToContain('só envia para celular do Brasil')->assertFailed();
        $this->comteleSend = fn () => Http::response(['hasError' => true, 'message' => 'Unauthorized'], 401);
        $this->artisan('sms:test-code', ['celular' => '11987654321', '--provedor' => 'comtele'])->expectsOutputToContain('chave da API recusada')->assertFailed();

        // Com a reserva pronta, o código sai por ela: o teste diz que não foi a Comtele.
        $this->smsMais();
        Http::fake(['smsmais.com/send' => Http::response([['id' => 1]])]);
        $this->artisan('sms:test-code', ['celular' => '11987654321', '--provedor' => 'comtele'])->expectsOutputToContain('foi pela reserva (SMS Mais)')->assertFailed();
    }

    // ---------------------------------------------------------------- apoio

    /** Quem testa digita o código que acabou de chegar ao celular. */
    protected function whoeverTests(): object
    {
        return new class
        {
            public string $code = '';

            public function __toString(): string
            {
                return $this->code;
            }
        };
    }

    protected function smsMais(): void
    {
        Integration::create(['type' => 'smsmais', 'active' => true, 'credentials' => ['token' => 'token-da-sms-mais']]);
        app(SmsService::class)->forget();
    }

    /** @param  array<string, mixed>  $credentials */
    protected function client(array $credentials = []): ComteleClient
    {
        return ComteleClient::fromCredentials($credentials + ['api_key' => self::COMTELE_KEY, 'api' => 'v4', 'sender' => 'ODSign']);
    }

    protected function failure(\Closure $call): SmsException
    {
        try {
            $call();
        } catch (SmsException $e) {
            return $e;
        }
        $this->fail('O envio deveria ter sido recusado.');
    }

    protected function calls(string $path): int
    {
        return Http::recorded(fn (HttpRequest $r) => str_ends_with($r->url(), $path))->count();
    }

    protected function message(string $provider = 'comtele'): SmsMessage
    {
        return SmsMessage::create(['action' => 'login_code', 'to' => '5511987654321', 'status' => 'accepted', 'provider' => $provider]);
    }

    /** @param  array<string, mixed>  $event */
    protected function webhook(array $event, string $token = self::COMTELE_HOOK): TestResponse
    {
        return $this->postJson(route('webhooks.comtele', $token), $event);
    }
}
