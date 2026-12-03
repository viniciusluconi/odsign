<?php

namespace Tests\Feature;

use App\Jobs\SendSmsMessage;
use App\Models\Account;
use App\Models\Integration;
use App\Models\Setting;
use App\Models\SmsAction;
use App\Models\SmsCode;
use App\Models\SmsMessage;
use App\Models\User;
use App\Services\Sms\SmsActions;
use App\Services\Sms\SmsCodes;
use App\Services\Sms\SmsException;
use App\Services\Sms\SmsMaisClient;
use App\Services\Sms\SmsProviders;
use App\Services\Sms\SmsService;
use GuzzleHttp\Exception\NetworkTimeoutException;
use GuzzleHttp\Promise\Create;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * SMS com dois provedores: SMS Mais como principal e Comtele como reserva automática. Cliente da SMS Mais,
 * reserva só quando o principal com certeza não aceitou, pausa do provedor, SMS sem confirmação nunca reenviado
 * por outro provedor (conferido pela consulta da situação), webhook da SMS Mais e o painel do Superadmin.
 * Nunca chama as APIs de verdade (Http::fake + preventStrayRequests).
 */
class SmsProvidersTest extends TestCase
{
    protected const TOKEN = 'tokenDaSmsMais0123456789abcdefABCDEF';

    protected const HOOK = 'TokenDoWebhookSmsMais1234567890abcdefgh';

    protected const KEY = '11111111-2222-3333-4444-555555555555';

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
    }

    /** SMS Mais (principal) e, opcionalmente, Comtele (reserva) ativas; ações ligadas com o texto padrão. */
    protected function providersReady(bool $comtele = true): void
    {
        Integration::create(['type' => 'smsmais', 'active' => true, 'credentials' => ['token' => self::TOKEN, 'long_sms' => false, 'webhook_token' => self::HOOK]]);
        if ($comtele) {
            Integration::create(['type' => 'sms', 'active' => true, 'credentials' => ['api_key' => self::KEY, 'api' => 'v4', 'route' => 17, 'webhook_token' => 'TokenSecretoDoWebhookSms1234567890abcd']]);
        }
        foreach (array_keys(SmsActions::ACTIONS) as $key) {
            SmsAction::create(['action' => $key, 'active' => true]);
        }
    }

    /** @var array{send: mixed, status: mixed, comtele: mixed} respostas atuais (trocadas a cada fake()) */
    protected array $stubs = [];

    protected bool $faked = false;

    /**
     * /send da SMS Mais responde com $send, /status com $status (padrão: 404) e o envio da Comtele com $comtele
     * (padrão: aceita). Chamado de novo, só troca as respostas e zera o registro (o Http::fake acumula stubs).
     */
    protected function fake(mixed $send, mixed $status = null, mixed $comtele = null): void
    {
        $n = 0;
        $this->stubs = [
            'send' => $send,
            'status' => $status ?? Http::response('Messages not found', 404),
            'comtele' => $comtele ?? function () use (&$n) {
                $n++;

                return Http::response(['hasError' => false, 'object' => ['requestId' => "req-{$n}"]]);
            },
        ];
        if ($this->faked) {
            Http::fake([]);

            return;
        }
        $this->faked = true;
        $use = fn (string $k) => fn (HttpRequest $r) => is_callable($this->stubs[$k]) ? ($this->stubs[$k])($r) : $this->stubs[$k];
        Http::fake([
            'smsmais.com/send' => $use('send'),
            'smsmais.com/saldo' => Http::response(['success' => true, 'data' => ['saldo' => 16.56, 'total_recargas' => 16.8, 'preco_sms_atual' => 0.08, 'sms_equivalente' => 207]]),
            'smsmais.com/status*' => $use('status'),
            'api.comtele.com.br/messages/sms/send' => $use('comtele'),
        ]);
    }

    /** SMS Mais aceita: devolve o item com o id interno e o ext_id enviado. */
    protected function accepts(): \Closure
    {
        return fn (HttpRequest $r) => Http::response([['id' => 98765, 'schedule' => null, 'nome' => '', 'to' => $r['messages'][0]['destinations'][0]['to'], 'msg' => $r['messages'][0]['msg'], 'externalId' => $r['messages'][0]['id']]]);
    }

    /** Tempo de resposta esgotado depois do pedido enviado (pode ter sido aceito). */
    protected function timesOut(): \Closure
    {
        return fn (HttpRequest $r) => Create::rejectionFor(new NetworkTimeoutException('cURL error 28: Operation timed out after 20001 milliseconds with 0 bytes received', $r->toPsrRequest()));
    }

    /** @return list<HttpRequest> */
    protected function sends(string $host): array
    {
        return collect(Http::recorded())->map(fn ($pair) => $pair[0])
            ->filter(fn (HttpRequest $r) => str_contains($r->url(), $host === 'smsmais' ? 'smsmais.com/send' : '/messages/sms/send'))->values()->all();
    }

    protected function lastCode(string $host): string
    {
        $last = collect($this->sends($host))->last();
        preg_match('/\b(\d{6})\b/', (string) ($host === 'smsmais' ? $last?->data()['messages'][0]['msg'] : $last?->data()['message']), $m);

        return $m[1] ?? '';
    }

    // ---------------------------------------------------------------- cliente

    public function test_smsmais_client_uses_bearer_and_ext_id_and_classifies_every_failure(): void
    {
        Http::fake([
            'smsmais.com/send' => Http::sequence()
                ->pushResponse($this->accepts())
                ->push(['error' => 'unauthorized'], 401)
                ->push(['error' => 'insufficient_balance', 'saldo' => 0.02, 'custo' => 0.08], 402)
                ->push([['status' => 'chars_exceeded', 'message' => 'Texto com 170 caracteres']], 422)
                ->push([['id' => null, 'status' => 'optout']])
                ->push('<html>Bad gateway</html>', 503)
                ->pushFailedConnection()
                ->pushResponse($this->timesOut())
                ->push(['algo' => 'inesperado']),
            'smsmais.com/saldo' => Http::response(['success' => true, 'data' => ['saldo' => 16.56, 'preco_sms_atual' => 0.08, 'sms_equivalente' => 207]]),
            'smsmais.com/status*' => fn (HttpRequest $r) => str_contains($r->url(), 'ext_id=odsign-1-') ? Http::response([['entrega' => 'Delivered', 'entrega_voz' => '', 'to' => '5511987654321', 'data' => '2026-11-11 10:05:23']]) : Http::response('Messages not found', 404),
        ]);
        $client = new SmsMaisClient(self::TOKEN);
        $this->assertSame(['request_id' => '98765', 'note' => null, 'pause' => null], $client->send('+55 (11) 98765-4321', 'Oi', 'signup_verification', 'odsign-1-abcdef12'));
        Http::assertSent(fn (HttpRequest $r) => $r->url() === 'https://smsmais.com/send' && $r->hasHeader('Authorization', 'Bearer '.self::TOKEN) && $r->hasHeader('Idempotency-Key', 'odsign-1-abcdef12')
            && $r['messages'] === [['id' => 'odsign-1-abcdef12', 'destinations' => [['to' => '5511987654321']], 'msg' => 'Oi']]);

        $outcomes = [];
        foreach (range(1, 8) as $_) {
            try {
                $client->send('5511987654321', 'Oi', 't', 'odsign-2-abcdef12');
                $outcomes[] = 'accepted';
            } catch (SmsException $e) {
                $this->assertStringNotContainsString(self::TOKEN, $e->getMessage());
                $outcomes[] = [$e->outcome, $e->pause, $e->getMessage()];
            }
        }
        [$auth, $balance, $long, $optout, $down, $refused, $timeout, $odd] = $outcomes;
        $this->assertSame([SmsException::REJECTED, SmsProviders::PAUSE_LONG], [$auth[0], $auth[1]]);
        $this->assertStringContainsString('token inválido', $auth[2]);
        $this->assertSame([SmsException::REJECTED, SmsProviders::PAUSE_LONG], [$balance[0], $balance[1]]);
        $this->assertStringContainsString('saldo insuficiente', $balance[2]);
        $this->assertSame([SmsException::REJECTED, null], [$long[0], $long[1]]);
        $this->assertStringContainsString('160 caracteres', $long[2]);
        $this->assertSame(SmsException::REJECTED, $optout[0], 'situação "não enviado" na resposta 200 é recusa');
        $this->assertSame([SmsException::UNAVAILABLE, SmsProviders::PAUSE_SHORT], [$down[0], $down[1]]);
        $this->assertSame(SmsException::UNAVAILABLE, $refused[0], 'sem conexão o pedido não saiu');
        $this->assertSame(SmsException::UNCERTAIN, $timeout[0], 'tempo esgotado depois do envio deixa dúvida');
        $this->assertSame(SmsException::UNCERTAIN, $odd[0], 'resposta que não dá para interpretar deixa dúvida');

        $this->assertSame(['balance' => 16.56, 'price' => 0.08, 'sms' => 207, 'sandbox' => false], $client->account());
        $this->assertSame(['status' => 'Delivered', 'at' => '2026-11-11 10:05:23'], $client->lookup('odsign-1-abcdef12'));
        $this->assertNull($client->lookup('odsign-3-abcdef12'), '404: a SMS Mais não conhece a mensagem');
        $this->assertTrue((new SmsMaisClient('sbx_teste'))->sandbox());
        $this->assertSame(160, $client->maxChars());
        $this->assertNull((new SmsMaisClient(self::TOKEN, true))->maxChars(), 'com SMS longo, sem limite');
    }

    // ---------------------------------------------------------------- reserva

    public function test_smsmais_is_the_primary_and_comtele_takes_over_only_when_smsmais_surely_refused(): void
    {
        $this->providersReady();
        $this->fake(Http::sequence()->pushResponse($this->accepts())->push(['error' => 'insufficient_balance'], 402)->whenEmpty($this->accepts()));
        $user = User::factory()->create(['phone' => '5511987654321']);
        $this->actingAs($user);

        // Principal aceita: a Comtele não é chamada.
        $this->post(route('phone.send'), ['phone' => '(11) 98765-4321', 'channel' => 'sms'])->assertSessionHas('success');
        $first = SmsMessage::latest('id')->first();
        $this->assertSame(['smsmais', 'accepted', '98765', false], [$first->provider, $first->status, $first->request_id, $first->usedFallback()]);
        $this->assertCount(0, $this->sends('comtele'));
        $this->assertSame($first->externalId(), $this->sends('smsmais')[0]['messages'][0]['id']);
        $this->post(route('phone.verify'), ['code' => $this->lastCode('smsmais')])->assertRedirect(route('home'));

        // Sem saldo na SMS Mais (402: nada foi inserido): a Comtele envia na hora e a SMS Mais entra em pausa. Com o
        // celular já confirmado, a troca de número pede a senha atual (RecentPassword).
        $this->travel(2)->minutes();
        $this->post(route('phone.send'), ['phone' => '(11) 98765-1111', 'channel' => 'sms', 'current_password' => 'password'])->assertSessionHas('success');
        $second = SmsMessage::latest('id')->first();
        $this->assertSame(['comtele', 'accepted', true], [$second->provider, $second->status, $second->usedFallback()]);
        $this->assertSame(['smsmais' => 'rejected', 'comtele' => 'accepted'], collect($second->attempts)->pluck('outcome', 'provider')->all());
        $this->assertSame(402, app(SmsProviders::class)->paused('smsmais')['status']);

        // Em pausa: o próximo vai direto para a Comtele, sem esperar o mesmo erro.
        $this->travel(2)->minutes();
        $this->post(route('phone.send'), ['phone' => '(11) 98765-2222', 'channel' => 'sms', 'current_password' => 'password'])->assertSessionHas('success');
        $this->assertCount(2, $this->sends('smsmais'));
        $this->assertSame('comtele', SmsMessage::latest('id')->first()->provider);

        // Retomada (saldo atualizado ou "Retomar agora"): texto acima de 160 caracteres pula a SMS Mais sem chamá-la.
        app(SmsProviders::class)->resume('smsmais');
        app(SmsService::class)->queue('billing_overdue', '5511987654321', ['nome' => 'Carla', 'valor' => 'R$ 1.234,56', 'vencimento' => '09/11/2026', 'fatura' => 'https://www.asaas.com/i/'.str_repeat('a1b2c3d4', 8)]);
        $long = SmsMessage::latest('id')->first();
        $this->assertSame(['comtele', 'accepted'], [$long->provider, $long->status]);
        $this->assertSame(['smsmais' => 'skipped', 'comtele' => 'accepted'], collect($long->attempts)->pluck('outcome', 'provider')->all());
        $this->assertCount(2, $this->sends('smsmais'), 'a SMS Mais não foi chamada para o texto longo');
    }

    public function test_notice_falls_back_when_smsmais_is_down_and_waits_in_the_queue_when_both_are(): void
    {
        $this->providersReady();
        $this->fake(Http::failedConnection());
        app(SmsService::class)->queue('billing_reminder', '5511987654321', ['nome' => 'Ana', 'valor' => 'R$ 9,90', 'vencimento' => '13/11/2026', 'fatura' => 'https://www.asaas.com/i/x']);
        $m = SmsMessage::latest('id')->first();
        $this->assertSame(['comtele', 'accepted', 'req-1'], [$m->provider, $m->status, $m->request_id], 'SMS Mais fora do ar: a Comtele assume');
        $this->assertSame(['smsmais' => 'unavailable', 'comtele' => 'accepted'], collect($m->attempts)->pluck('outcome', 'provider')->all());

        // Os dois fora do ar: a fila tenta de novo depois (o registro segue na fila, sem duplicar).
        app(SmsProviders::class)->resume('smsmais');
        $this->fake(Http::failedConnection(), comtele: Http::failedConnection());
        $queued = SmsMessage::create(['action' => 'billing_reminder', 'to' => '5511987654321', 'status' => 'queued']);
        $job = new SendSmsMessage($queued->id, 'Lembrete');
        try {
            $job->handle(app(SmsService::class));
            $this->fail('deveria relançar para a fila tentar de novo');
        } catch (SmsException $e) {
            $this->assertTrue($e->transient());
        }
        $this->assertSame('queued', $queued->fresh()->status);
    }

    // ---------------------------------------------------------------- sem confirmação

    public function test_uncertain_smsmais_send_is_never_resent_by_comtele_and_is_settled_by_the_status_lookup(): void
    {
        $this->providersReady();
        $this->fake($this->timesOut());
        Bus::fake([SendSmsMessage::class]);
        $user = User::factory()->create(['phone' => '5511987654321']);

        // O código pode ter chegado: a pessoa segue para digitar, o código vale e a Comtele não manda outro.
        $this->actingAs($user)->post(route('phone.send'), ['phone' => '(11) 98765-4321', 'channel' => 'sms'])->assertSessionHas('success');
        $m = SmsMessage::latest('id')->first();
        $this->assertSame(['uncertain', 'smsmais'], [$m->status, $m->provider]);
        $this->assertCount(0, $this->sends('comtele'));
        $this->assertSame(1, SmsCode::whereNull('consumed_at')->count());
        $job = null;
        Bus::assertDispatched(SendSmsMessage::class, function (SendSmsMessage $j) use ($m, &$job) {
            $job = $j;

            return $j->messageId === $m->id && $j->delay !== null;
        });

        // A consulta acha a mensagem: segue a situação da SMS Mais, sem reenviar nada.
        $this->fake($this->accepts(), Http::response([['entrega' => 'Delivered', 'entrega_voz' => '', 'to' => '5511987654321', 'data' => '2026-11-11 10:05:23']]));
        $job->handle(app(SmsService::class));
        $m->refresh();
        $this->assertSame(['delivered', 'Delivered'], [$m->status, $m->provider_status]);
        $this->assertCount(0, $this->sends('smsmais'));
        $this->assertCount(0, $this->sends('comtele'));

        // Outra sem confirmação que a SMS Mais não recebeu (404): sai de novo pela SMS Mais com o mesmo identificador.
        $other = SmsMessage::create(['action' => 'signing_invite', 'to' => '5511987654321', 'status' => 'uncertain', 'provider' => 'smsmais', 'attempts' => [['provider' => 'smsmais', 'outcome' => 'uncertain']]]);
        $this->fake($this->accepts());
        (new SendSmsMessage($other->id, 'Convite'))->handle(app(SmsService::class));
        $other->refresh();
        $this->assertSame(['accepted', 'smsmais'], [$other->status, $other->provider]);
        $this->assertSame($other->externalId(), $this->sends('smsmais')[0]['messages'][0]['id']);
        $this->assertCount(0, $this->sends('comtele'));

        // Comtele sem confirmação: sem consulta, nada é reenviado (espera o webhook).
        $comtele = SmsMessage::create(['action' => 'signing_invite', 'to' => '5511987654321', 'status' => 'uncertain', 'provider' => 'comtele']);
        (new SendSmsMessage($comtele->id, 'Convite'))->handle(app(SmsService::class));
        $this->assertSame('uncertain', $comtele->fresh()->status);
        $this->assertCount(0, $this->sends('comtele'));
    }

    public function test_odd_status_lookup_keeps_the_message_uncertain_and_nothing_is_resent(): void
    {
        $this->providersReady();
        // Consulta com HTTP 200 e corpo vazio: só o 404 diz "não recebeu"; sem isso, nada sai de novo (nem pela Comtele).
        $this->fake(Http::response(['error' => 'insufficient_balance'], 402), Http::response([]));
        $m = SmsMessage::create(['action' => 'signing_invite', 'to' => '5511987654321', 'status' => 'uncertain', 'provider' => 'smsmais', 'attempts' => [['provider' => 'smsmais', 'outcome' => 'uncertain']]]);
        $job = new SendSmsMessage($m->id, 'Convite');
        try {
            $job->handle(app(SmsService::class));
            $this->fail('deveria relançar para a fila conferir de novo');
        } catch (SmsException $e) {
            $this->assertTrue($e->uncertain());
        }
        $this->assertSame('uncertain', $m->fresh()->status);
        $this->assertCount(0, $this->sends('smsmais'));
        $this->assertCount(0, $this->sends('comtele'));
        $this->assertNotNull(app(SmsService::class)->reconcile($m->fresh(), 'Convite'), 'sem a fila, devolve o erro e continua sem confirmação');
        $this->assertCount(0, $this->sends('comtele'));

        // Na consulta de hora em hora, a resposta estranha de uma não trava as demais.
        $m->delete();
        $this->travel(1)->hours();
        $odd = SmsMessage::create(['action' => 'signing_invite', 'to' => '5511987654321', 'status' => 'accepted', 'provider' => 'smsmais']);
        $ok = SmsMessage::create(['action' => 'signing_invite', 'to' => '5511987654322', 'status' => 'accepted', 'provider' => 'smsmais']);
        SmsMessage::whereKey($odd->id)->update(['updated_at' => now()->subMinutes(30)]);
        SmsMessage::whereKey($ok->id)->update(['updated_at' => now()->subMinutes(20)]);
        $this->fake($this->accepts(), fn (HttpRequest $r) => str_contains($r->url(), 'ext_id='.$odd->externalId()) ? Http::response('ok') : Http::response([['entrega' => 'Delivered', 'to' => '5511987654322', 'data' => '2026-11-11 10:05:23']]));
        $this->assertSame(1, app(SmsService::class)->syncStatuses());
        $this->assertSame(['accepted', 'delivered'], [$odd->fresh()->status, $ok->fresh()->status]);
    }

    public function test_webhooks_only_touch_messages_of_the_provider_that_sent_them(): void
    {
        $this->providersReady();
        // O id da SMS Mais (request_id) coincide com o messageId de um aviso da Comtele: vale só o SMS da Comtele.
        $viaSmsMais = SmsMessage::create(['action' => 'signing_invite', 'to' => '5511987654321', 'status' => 'accepted', 'provider' => 'smsmais', 'request_id' => '98765']);
        $viaComtele = SmsMessage::create(['action' => 'signing_invite', 'to' => '5511987654322', 'status' => 'accepted', 'provider' => 'comtele', 'request_id' => '98765']);
        $this->postJson(route('webhooks.sms', 'TokenSecretoDoWebhookSms1234567890abcd'), ['messageId' => '98765', 'messageStatus' => 'Delivered', 'webhookType' => 'Status'])->assertNoContent();
        $this->assertSame(['accepted', 'delivered'], [$viaSmsMais->fresh()->status, $viaComtele->fresh()->status]);

        // Formato antigo "odsign:{id}" (sem HMAC) só existe na Comtele: no webhook da SMS Mais é ignorado.
        $this->postJson(route('webhooks.smsmais', self::HOOK), [['externalid' => 'odsign:'.$viaSmsMais->id, 'delivery' => 'Undelivered']])->assertNoContent();
        $this->assertSame('accepted', $viaSmsMais->fresh()->status);
        $this->postJson(route('webhooks.smsmais', self::HOOK), [['externalid' => $viaSmsMais->externalId(), 'delivery' => 'Delivered']])->assertNoContent();
        $this->assertSame('delivered', $viaSmsMais->fresh()->status);
    }

    // ---------------------------------------------------------------- webhook e sincronização

    public function test_smsmais_webhook_requires_the_token_and_only_moves_the_status_forward(): void
    {
        $this->providersReady();
        $account = Account::factory()->create();
        $m = SmsMessage::create(['action' => 'signing_invite', 'to' => '5511987654321', 'status' => 'accepted', 'provider' => 'smsmais', 'counts_quota' => true, 'account_id' => $account->id]);
        $event = fn (string $status, array $extra = []) => [['externalid' => $m->externalId(), 'to' => '5511987654321', 'delivery' => $status, 'msg' => 'x', 'data' => '2026-11-11 10:00:00'] + $extra];

        $this->postJson(route('webhooks.smsmais', 'TokenErradoTokenErradoTokenErrado123'), $event('Delivered'))->assertNotFound();
        $this->postJson(route('webhooks.smsmais', self::HOOK), $event('Delivered'), ['Authorization' => 'Bearer outro-token'])->assertUnauthorized();
        $this->assertSame('accepted', $m->fresh()->status);

        $this->postJson(route('webhooks.smsmais', self::HOOK), $event('Sent'))->assertNoContent();
        $this->postJson(route('webhooks.smsmais', self::HOOK), $event('Delivered', ['data_entrega' => '2026-11-11 10:05:23']), ['Authorization' => 'Bearer '.self::HOOK])->assertNoContent();
        $this->postJson(route('webhooks.smsmais', self::HOOK), [...$event('Sent'), ...$event('Duplicate'), ['externalid' => 'odsign-999-abcdef12', 'delivery' => 'Delivered']])->assertNoContent();
        $m->refresh();
        $this->assertSame(['delivered', 'Delivered'], [$m->status, $m->provider_status], 'atrasado e duplicado não fazem voltar');
        $this->assertSame('2026-11-11 13:05:23', $m->delivered_at->utc()->format('Y-m-d H:i:s'), 'horário da SMS Mais é de Brasília');
        $this->assertNotNull(Setting::get(SmsService::WEBHOOK_KEYS['smsmais']));

        $failed = SmsMessage::create(['action' => 'signing_invite', 'to' => '5511900000000', 'status' => 'accepted', 'provider' => 'smsmais', 'counts_quota' => true, 'account_id' => $account->id]);
        $viaComtele = SmsMessage::create(['action' => 'signing_invite', 'to' => '5511900000001', 'status' => 'accepted', 'provider' => 'comtele']);
        $this->postJson(route('webhooks.smsmais', self::HOOK), [['externalid' => $failed->externalId(), 'delivery' => 'Undelivered'], ['externalid' => $viaComtele->externalId(), 'delivery' => 'Delivered']])->assertNoContent();
        $this->assertSame('failed', $failed->fresh()->status);
        $this->assertStringContainsString('não informa o motivo', (string) $failed->fresh()->error, 'sem adivinhar "fora de área"');
        $this->assertSame('accepted', $viaComtele->fresh()->status, 'aviso da SMS Mais não vale para SMS que saiu pela Comtele');
        $this->assertSame(1, SmsMessage::countingQuota($account->id)->count(), 'falha não conta na cota');
    }

    public function test_code_the_operator_did_not_deliver_goes_once_through_the_fallback_while_it_is_valid(): void
    {
        $this->providersReady();
        $this->fake($this->accepts());
        $user = User::factory()->create(['phone' => '5511987654321']);
        $this->actingAs($user);
        $undelivered = fn (SmsMessage $m) => $this->postJson(route('webhooks.smsmais', self::HOOK), [['externalid' => $m->externalId(), 'to' => $m->to, 'delivery' => 'Undelivered', 'data_entrega' => '2026-12-03 18:16:33']])->assertNoContent();

        // SMS Mais aceitou e avisou "Undelivered" segundos depois: o mesmo código sai pela Comtele (a fila roda na hora).
        $this->post(route('phone.send'), ['phone' => '(11) 98765-4321', 'channel' => 'sms'])->assertSessionHas('success');
        $m = SmsMessage::latest('id')->first();
        $code = $this->lastCode('smsmais');
        $this->assertSame(['smsmais', 'accepted'], [$m->provider, $m->status]);
        $undelivered($m);
        $m->refresh();
        $this->assertSame(['comtele', 'accepted', true, null], [$m->provider, $m->status, $m->usedFallback(), $m->failed_at]);
        $this->assertSame([['smsmais', 'accepted'], ['smsmais', 'rejected'], ['comtele', 'accepted']], collect($m->attempts)->map(fn ($a) => [$a['provider'], $a['outcome']])->all());
        $this->assertCount(1, $this->sends('comtele'));
        $this->assertStringContainsString($code, (string) $this->sends('comtele')[0]['message'], 'o mesmo código, que continua valendo');
        $this->assertNull(Cache::get(SmsService::RETRY_KEY.$m->id), 'uma vez só');

        // Aviso repetido ou atrasado da SMS Mais não derruba nem reenvia o que saiu pela Comtele.
        $undelivered($m);
        $this->assertSame(['comtele', 'accepted'], [$m->fresh()->provider, $m->fresh()->status]);
        $this->assertCount(1, $this->sends('comtele'));
        $this->post(route('phone.verify'), ['code' => $code])->assertRedirect(route('home'));

        // Número inválido não vai para a reserva (o problema é do número).
        $this->travel(2)->minutes();
        $this->post(route('phone.send'), ['phone' => '(11) 98765-1111', 'channel' => 'sms', 'current_password' => 'password'])->assertSessionHas('success');
        $invalid = SmsMessage::latest('id')->first();
        $this->postJson(route('webhooks.smsmais', self::HOOK), [['externalid' => $invalid->externalId(), 'delivery' => 'Invalid']])->assertNoContent();
        $this->assertSame(['failed', 'smsmais'], [$invalid->fresh()->status, $invalid->fresh()->provider]);
        $this->assertCount(1, $this->sends('comtele'));

        // Falha avisada depois que o código expirou: fica como "Falhou", sem reserva.
        $this->travel(2)->minutes();
        $this->post(route('phone.send'), ['phone' => '(11) 98765-2222', 'channel' => 'sms', 'current_password' => 'password'])->assertSessionHas('success');
        $late = SmsMessage::latest('id')->first();
        $this->travel(SmsCodes::TTL_MINUTES + 1)->minutes();
        $undelivered($late);
        $this->assertSame('failed', $late->fresh()->status);
        $this->assertCount(1, $this->sends('comtele'));

        // Aviso de envelope (não é código) não volta por outro provedor.
        $notice = SmsMessage::create(['action' => 'signing_invite', 'to' => '5511987654321', 'status' => 'accepted', 'provider' => 'smsmais', 'attempts' => [['provider' => 'smsmais', 'outcome' => 'accepted']]]);
        $undelivered($notice);
        $this->assertSame('failed', $notice->fresh()->status);
        $this->assertCount(1, $this->sends('comtele'));

        // Sem reserva pronta, o código fica como "Falhou" com o motivo da SMS Mais.
        Integration::where('type', 'sms')->update(['active' => false]);
        $this->travel(2)->minutes();
        $this->post(route('phone.send'), ['phone' => '(11) 98765-3333', 'channel' => 'sms', 'current_password' => 'password'])->assertSessionHas('success');
        $alone = SmsMessage::latest('id')->first();
        $undelivered($alone);
        $this->assertSame(['failed', 'smsmais'], [$alone->fresh()->status, $alone->fresh()->provider]);
        $this->assertStringContainsString('não entregou', (string) $alone->fresh()->error);
        $this->assertCount(1, $this->sends('comtele'));
    }

    public function test_sync_reads_balance_statuses_without_webhook_and_replies(): void
    {
        $this->providersReady(comtele: false);
        $sent = SmsMessage::create(['action' => 'signing_invite', 'to' => '5511987654321', 'status' => 'accepted', 'provider' => 'smsmais']);
        SmsMessage::whereKey($sent->id)->update(['updated_at' => now()->subHour()]);
        Http::fake([
            'smsmais.com/saldo' => Http::response(['success' => true, 'data' => ['saldo' => 5.2, 'preco_sms_atual' => 0.08, 'sms_equivalente' => 65]]),
            'smsmais.com/status*' => Http::response([['entrega' => 'Delivered', 'entrega_voz' => '', 'to' => '5511987654321', 'data' => '2026-11-11 10:05:23']]),
            'smsmais.com/buscar_respostas*' => Http::response(['sucesso' => true, 'ultimo_id' => 7, 'respostas' => [['id' => 7, 'destinatario' => '5511987654321', 'resposta' => 'Recebido', 'recebida_em' => '2026-11-11 10:06:00', 'mensagem_respondida' => ['ext_id' => $sent->externalId()]]]]),
        ]);
        $this->artisan('sms:sync')->assertSuccessful();
        $sent->refresh();
        $this->assertSame(['delivered', 'Recebido'], [$sent->status, $sent->reply]);
        $this->assertSame(5.2, app(SmsService::class)->snapshot('smsmais')['balance']);
        $this->assertSame('7', Setting::get('sms.smsmais.replies_cursor'));
    }

    // ---------------------------------------------------------------- painel

    public function test_superadmin_configures_smsmais_and_sets_the_provider_order(): void
    {
        $this->fake($this->accepts());
        $sa = User::factory()->superadmin()->create();
        $this->actingAs($sa)->put(route('superadmin.integrations.update', 'smsmais'), ['active' => true, 'credentials' => ['token' => " tokenDaSmsMais0123456789\nabcdefABCDEF ", 'long_sms' => false]])->assertSessionHas('success');
        $i = Integration::where('type', 'smsmais')->first();
        $this->assertSame([self::TOKEN, false, 40], [$i->credential('token'), $i->credential('long_sms'), strlen((string) $i->credential('webhook_token'))]);
        $this->post(route('superadmin.integrations.test', 'smsmais'))->assertSessionHas('success', fn ($msg) => str_contains($msg, 'saldo R$ 16,56'));

        SmsMessage::create(['action' => 'signing_invite', 'to' => '5511987654321', 'status' => 'delivered', 'provider' => 'comtele', 'attempts' => [['provider' => 'smsmais', 'outcome' => 'rejected'], ['provider' => 'comtele', 'outcome' => 'accepted']]]);
        SmsMessage::create(['action' => 'signing_invite', 'to' => '5511987654321', 'status' => 'skipped']);
        $this->get(route('superadmin.sms.index'))->assertOk()->assertInertia(fn ($p) => $p->component('Superadmin/Sms/Index')
            ->where('kpis.month_total', 1)->where('kpis.delivered', 1)->where('kpis.skipped', 1)->where('kpis.fallback', 1)
            ->where('providers.0.key', 'smsmais')->where('providers.0.configured', true)->where('providers.0.credentials.token', '••••CDEF')
            ->where('providers.0.snapshot.balance', 16.56)->where('providers.0.max_chars', 160)
            ->where('providers.0.webhook.url', fn ($url) => str_ends_with($url, '/webhooks/smsmais/'.$i->credential('webhook_token')))
            ->where('providers.1.key', 'comtele')->where('providers.1.configured', false));

        $this->put(route('superadmin.sms.providers.update'), ['order' => ['comtele', 'smsmais'], 'disabled' => []])->assertSessionHas('success');
        $this->assertSame(['comtele', 'smsmais'], app(SmsProviders::class)->order());
        $this->put(route('superadmin.sms.providers.update'), ['order' => ['smsmais', 'comtele'], 'disabled' => ['smsmais']])->assertSessionHas('error');
        $this->assertSame([], app(SmsProviders::class)->route(), 'SMS Mais desligada e Comtele sem credenciais: nenhum provedor');
        $this->put(route('superadmin.sms.providers.update'), ['order' => ['smsmais', 'outro'], 'disabled' => []])->assertSessionHasErrors('order.1');

        app(SmsProviders::class)->pause('smsmais', SmsProviders::PAUSE_LONG, 'Sem saldo', 402);
        $this->post(route('superadmin.sms.providers.resume', 'smsmais'))->assertSessionHas('success');
        $this->assertNull(app(SmsProviders::class)->paused('smsmais'));
    }
}
