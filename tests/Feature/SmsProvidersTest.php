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
use App\Models\UserNotification;
use App\Services\Sms\SmsActions;
use App\Services\Sms\SmsException;
use App\Services\Sms\SmsMaisClient;
use App\Services\Sms\SmsProviders;
use App\Services\Sms\SmsService;
use GuzzleHttp\Exception\NetworkTimeoutException;
use GuzzleHttp\Promise\Create;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * SMS da plataforma pela SMS Mais: cliente da SMS Mais, recusa e pausa do provedor, SMS sem confirmação nunca
 * reenviado às cegas (conferido pela consulta da situação), webhook da SMS Mais e o painel do Superadmin.
 * Nunca chama as APIs de verdade (Http::fake + preventStrayRequests).
 */
class SmsProvidersTest extends TestCase
{
    protected const TOKEN = 'tokenDaSmsMais0123456789abcdefABCDEF';

    protected const HOOK = 'TokenDoWebhookSmsMais1234567890abcdefgh';

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
    }

    /** SMS Mais ativa; ações ligadas com o texto padrão. */
    protected function providersReady(): void
    {
        Integration::create(['type' => 'smsmais', 'active' => true, 'credentials' => ['token' => self::TOKEN, 'long_sms' => false, 'webhook_token' => self::HOOK]]);
        foreach (array_keys(SmsActions::ACTIONS) as $key) {
            SmsAction::create(['action' => $key, 'active' => true]);
        }
    }

    /** @var array{send: mixed, status: mixed} respostas atuais (trocadas a cada fake()) */
    protected array $stubs = [];

    protected bool $faked = false;

    /**
     * /send da SMS Mais responde com $send e /status com $status (padrão: 404). Chamado de novo, só troca as
     * respostas e zera o registro (o Http::fake acumula stubs).
     */
    protected function fake(mixed $send, mixed $status = null): void
    {
        $this->stubs = [
            'send' => $send,
            'status' => $status ?? Http::response('Messages not found', 404),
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

    /** @return list<HttpRequest> envios à SMS Mais */
    protected function sends(): array
    {
        return collect(Http::recorded())->map(fn ($pair) => $pair[0])
            ->filter(fn (HttpRequest $r) => str_contains($r->url(), 'smsmais.com/send'))->values()->all();
    }

    protected function lastCode(): string
    {
        $last = collect($this->sends())->last();
        preg_match('/\b(\d{6})\b/', (string) $last?->data()['messages'][0]['msg'], $m);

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
        $this->assertSame(['request_id' => '98765', 'note' => null, 'pause' => null], $client->send('+55 (11) 98765-4321', 'Oi', 'phone_verification', 'odsign-1-abcdef12'));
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
        $this->assertSame(['status' => 'Delivered', 'sent_at' => '2026-11-11 10:05:23'], $client->lookup('odsign-1-abcdef12'));
        $this->assertNull($client->lookup('odsign-3-abcdef12'), '404: a SMS Mais não conhece a mensagem');
        $this->assertTrue((new SmsMaisClient('sbx_teste'))->sandbox());
        $this->assertSame(160, $client->maxChars());
        $this->assertNull((new SmsMaisClient(self::TOKEN, true))->maxChars(), 'com SMS longo, sem limite');
    }

    // ---------------------------------------------------------------- recusa e pausa

    public function test_refused_send_fails_pauses_the_provider_and_the_next_accepted_send_resumes_it(): void
    {
        $this->providersReady();
        // Só o 2º envio volta sem saldo; os demais são aceitos.
        $calls = 0;
        $this->fake(function (HttpRequest $r) use (&$calls) {
            return ++$calls === 2 ? Http::response(['error' => 'insufficient_balance'], 402) : ($this->accepts())($r);
        });
        $user = User::factory()->create(['phone' => '5511987654321']);
        $this->actingAs($user);

        $this->post(route('phone.send'), ['phone' => '(11) 98765-4321', 'channel' => 'sms'])->assertSessionHas('success');
        $first = SmsMessage::latest('id')->first();
        $this->assertSame(['smsmais', 'accepted', '98765', false], [$first->provider, $first->status, $first->request_id, $first->usedFallback()]);
        $this->assertSame($first->externalId(), $this->sends()[0]['messages'][0]['id']);
        $this->post(route('phone.verify'), ['code' => $this->lastCode()])->assertRedirect(route('home'));

        // Sem saldo na SMS Mais (402: nada foi inserido): o código falha e a SMS Mais entra em pausa. Com o celular já
        // confirmado, a troca de número pede a senha atual (RecentPassword).
        $this->travel(2)->minutes();
        $this->post(route('phone.send'), ['phone' => '(11) 98765-1111', 'channel' => 'sms', 'current_password' => 'password'])->assertSessionHasErrors('phone');
        $second = SmsMessage::latest('id')->first();
        $this->assertSame(['failed', null], [$second->status, $second->provider]);
        $this->assertSame(['smsmais' => 'rejected'], collect($second->attempts)->pluck('outcome', 'provider')->all());
        $this->assertSame(402, app(SmsProviders::class)->paused('smsmais')['status']);

        // Em pausa, sem outro provedor, ela continua como último recurso; o envio aceito tira a pausa.
        $this->travel(2)->minutes();
        $this->post(route('phone.send'), ['phone' => '(11) 98765-2222', 'channel' => 'sms', 'current_password' => 'password'])->assertSessionHas('success');
        $this->assertCount(3, $this->sends());
        $this->assertSame(['smsmais', 'accepted'], [SmsMessage::latest('id')->first()->provider, SmsMessage::latest('id')->first()->status]);
        $this->assertNull(app(SmsProviders::class)->paused('smsmais'));

        // Texto acima de 160 caracteres sem SMS longo: recusado sem chamar a SMS Mais.
        app(SmsService::class)->queue('billing_overdue', '5511987654321', ['nome' => 'Carla', 'valor' => 'R$ 1.234,56', 'vencimento' => '09/11/2026', 'fatura' => 'https://www.asaas.com/i/'.str_repeat('a1b2c3d4', 8)]);
        $long = SmsMessage::latest('id')->first();
        $this->assertSame('failed', $long->status);
        $this->assertSame(['smsmais' => 'rejected'], collect($long->attempts)->pluck('outcome', 'provider')->all());
        $this->assertStringContainsString('160', (string) $long->error);
        $this->assertCount(3, $this->sends(), 'a SMS Mais não foi chamada para o texto longo');
    }

    public function test_notice_waits_in_the_queue_when_the_provider_is_down(): void
    {
        $this->providersReady();
        $this->fake(Http::failedConnection());
        $queued = SmsMessage::create(['action' => 'billing_reminder', 'to' => '5511987654321', 'status' => 'queued']);
        $job = new SendSmsMessage($queued->id, 'Lembrete');
        try {
            $job->handle(app(SmsService::class));
            $this->fail('deveria relançar para a fila tentar de novo');
        } catch (SmsException $e) {
            $this->assertTrue($e->transient());
        }
        $queued->refresh();
        $this->assertSame('queued', $queued->status, 'o registro segue na fila, sem duplicar');
        $this->assertSame(['smsmais' => 'unavailable'], collect($queued->attempts)->pluck('outcome', 'provider')->all());
    }

    // ---------------------------------------------------------------- sem confirmação

    public function test_uncertain_smsmais_send_is_never_resent_blindly_and_is_settled_by_the_status_lookup(): void
    {
        $this->providersReady();
        $this->fake($this->timesOut());
        Bus::fake([SendSmsMessage::class]);
        $user = User::factory()->create(['phone' => '5511987654321']);

        // O código pode ter chegado: a pessoa segue para digitar, o código vale e nada é reenviado na hora.
        $this->actingAs($user)->post(route('phone.send'), ['phone' => '(11) 98765-4321', 'channel' => 'sms'])->assertSessionHas('success');
        $m = SmsMessage::latest('id')->first();
        $this->assertSame(['uncertain', 'smsmais'], [$m->status, $m->provider]);
        $this->assertCount(1, $this->sends());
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
        $this->assertCount(0, $this->sends());

        // Outra sem confirmação que a SMS Mais não recebeu (404): sai de novo pela SMS Mais com o mesmo identificador.
        $other = SmsMessage::create(['action' => 'signing_invite', 'to' => '5511987654321', 'status' => 'uncertain', 'provider' => 'smsmais', 'attempts' => [['provider' => 'smsmais', 'outcome' => 'uncertain']]]);
        $this->fake($this->accepts());
        (new SendSmsMessage($other->id, 'Convite'))->handle(app(SmsService::class));
        $other->refresh();
        $this->assertSame(['accepted', 'smsmais'], [$other->status, $other->provider]);
        $this->assertSame($other->externalId(), $this->sends()[0]['messages'][0]['id']);
        $this->assertCount(1, $this->sends());
    }

    public function test_odd_status_lookup_keeps_the_message_uncertain_and_nothing_is_resent(): void
    {
        $this->providersReady();
        // Consulta com HTTP 200 e corpo vazio: só o 404 diz "não recebeu"; sem isso, nada sai de novo.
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
        $this->assertCount(0, $this->sends());
        $this->assertNotNull(app(SmsService::class)->reconcile($m->fresh(), 'Convite'), 'sem a fila, devolve o erro e continua sem confirmação');
        $this->assertCount(0, $this->sends());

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

    public function test_smsmais_webhook_ignores_identifiers_without_the_hmac(): void
    {
        $this->providersReady();
        $viaSmsMais = SmsMessage::create(['action' => 'signing_invite', 'to' => '5511987654321', 'status' => 'accepted', 'provider' => 'smsmais', 'request_id' => '98765']);

        // Formato antigo "odsign:{id}" (sem HMAC): ignorado.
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
        $this->assertSame(['2026-11-11 13:00:00', '2026-11-11 13:05:23'], [$m->sent_at->format('Y-m-d H:i:s'), $m->delivered_at->format('Y-m-d H:i:s')], 'saída e entrega; o horário da SMS Mais é de Brasília');
        $this->assertNotNull(Setting::get(SmsService::WEBHOOK_KEYS['smsmais']));

        $failed = SmsMessage::create(['action' => 'signing_invite', 'to' => '5511900000000', 'status' => 'accepted', 'provider' => 'smsmais', 'counts_quota' => true, 'account_id' => $account->id]);
        $viaOther = SmsMessage::create(['action' => 'signing_invite', 'to' => '5511900000001', 'status' => 'accepted', 'provider' => 'outro']);
        $this->postJson(route('webhooks.smsmais', self::HOOK), [['externalid' => $failed->externalId(), 'delivery' => 'Undelivered'], ['externalid' => $viaOther->externalId(), 'delivery' => 'Delivered']])->assertNoContent();
        $this->assertSame('failed', $failed->fresh()->status);
        $this->assertStringContainsString('não informa o motivo', (string) $failed->fresh()->error, 'sem adivinhar "fora de área"');
        $this->assertSame('accepted', $viaOther->fresh()->status, 'aviso da SMS Mais não vale para SMS que saiu por outro provedor');
        $this->assertSame(1, SmsMessage::countingQuota($account->id)->count(), 'falha não conta na cota');
    }

    public function test_the_lookup_says_when_the_sms_left_and_only_the_webhook_says_when_it_arrived(): void
    {
        $this->providersReady();
        $this->travelTo('2026-12-25 19:58:20');
        [$m, $lost, $quiet] = array_map(fn (string $to) => SmsMessage::create(['action' => 'login_code', 'to' => $to, 'status' => 'accepted', 'provider' => 'smsmais']), ['5511987654321', '5511987654322', '5511987654323']);
        $said = [$m->externalId() => ['Delivered', '2026-12-25 16:58:08'], $lost->externalId() => ['Undelivered', '2026-12-25 16:58:08'], $quiet->externalId() => ['Sent', null]];
        $this->fake($this->accepts(), function (HttpRequest $r) use ($said) {
            [$status, $at] = $said[(string) str($r->url())->after('ext_id=')];

            return Http::response([['entrega' => $status, 'entrega_voz' => '', 'to' => '5511987654321', 'data' => $at]]);
        });
        $times = fn (SmsMessage $m) => collect($m->fresh()->only(['sent_at', 'delivered_at', 'failed_at']))->map(fn ($at) => $at?->format('H:i:s'))->values()->all();

        foreach ([$m, $lost, $quiet] as $sms) {
            app(SmsService::class)->check($sms);
        }
        $this->assertSame(['delivered', 'failed', 'sent'], [$m->fresh()->status, $lost->fresh()->status, $quiet->fresh()->status]);
        $this->assertSame([null, null, null], $times($quiet), 'enviado sem hora: nenhuma é inventada');
        $this->assertSame(['19:58:08', null, null], $times($m), 'entregue, sem a hora: a consulta só diz a da saída');
        $this->assertSame([null, null, '19:58:20'], $times($lost), 'a falha fica com a hora em que se soube dela');

        $this->postJson(route('webhooks.smsmais', self::HOOK), [['externalid' => $m->externalId(), 'delivery' => 'Delivered', 'data' => '2026-12-25 16:58:08', 'data_entrega' => '2026-12-25 16:59:01']])->assertNoContent();
        $this->assertSame(['19:58:08', '19:59:01', null], $times($m), 'o webhook completa a hora da entrega');
    }

    public function test_sync_reads_balance_statuses_without_webhook_and_replies(): void
    {
        $this->providersReady();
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

    /** O saldo que não cobre um SMS põe a SMS Mais em pausa, e a equipe é avisada quando ele acaba, não a cada consulta. */
    public function test_an_account_without_balance_is_paused_and_the_team_hears_it_once(): void
    {
        $this->providersReady();
        User::factory()->superadmin()->create();
        $balance = 0.07;
        Http::fake([
            'smsmais.com/saldo' => function () use (&$balance) {
                return Http::response(['success' => true, 'data' => ['saldo' => $balance, 'preco_sms_atual' => 0.08, 'sms_equivalente' => 0]]);
            },
            'smsmais.com/buscar_respostas*' => Http::response(['sucesso' => true, 'ultimo_id' => 0, 'respostas' => []]),
        ]);
        $alerts = fn () => UserNotification::where('type', 'platform.sms_paused')->count();
        $this->artisan('sms:sync')->assertSuccessful();
        $this->assertSame(402, app(SmsProviders::class)->paused('smsmais')['status']);
        $first = $alerts();
        $this->travel(2)->hours();
        $this->artisan('sms:sync')->assertSuccessful();
        $this->assertSame([1, 1], [$first, $alerts()], 'não a cada hora');

        app(SmsProviders::class)->pause('smsmais', SmsProviders::PAUSE_LONG, 'Sem saldo', 402);
        $balance = 50;
        $this->artisan('sms:sync')->assertSuccessful();
        $this->assertNull(app(SmsProviders::class)->paused('smsmais'), 'recarregada, volta na hora');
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

        // Registro antigo que saiu por outro provedor depois da recusa da SMS Mais (a reserva) segue no indicador.
        SmsMessage::create(['action' => 'signing_invite', 'to' => '5511987654321', 'status' => 'delivered', 'provider' => 'outro', 'attempts' => [['provider' => 'smsmais', 'outcome' => 'rejected'], ['provider' => 'outro', 'outcome' => 'accepted']]]);
        SmsMessage::create(['action' => 'signing_invite', 'to' => '5511987654321', 'status' => 'skipped']);
        $this->get(route('superadmin.sms.index'))->assertOk()->assertInertia(fn ($p) => $p->component('Superadmin/Sms/Index')
            ->where('kpis.month_total', 1)->where('kpis.delivered', 1)->where('kpis.skipped', 1)->where('kpis.fallback', 1)
            ->where('providers.0.key', 'smsmais')->where('providers.0.configured', true)->where('providers.0.credentials.token', '••••CDEF')
            ->where('providers.0.snapshot.balance', 16.56)->where('providers.0.max_chars', 160)
            ->where('providers.0.webhook.url', fn ($url) => str_ends_with($url, '/webhooks/smsmais/'.$i->credential('webhook_token')))
            ->has('providers', 1));

        $this->put(route('superadmin.sms.providers.update'), ['order' => ['smsmais'], 'disabled' => []])->assertSessionHas('success');
        $this->assertSame(['smsmais'], app(SmsProviders::class)->order());
        $this->put(route('superadmin.sms.providers.update'), ['order' => ['smsmais'], 'disabled' => ['smsmais']])->assertSessionHas('error');
        $this->assertSame([], app(SmsProviders::class)->route(), 'SMS Mais desligada: nenhum provedor');
        $this->put(route('superadmin.sms.providers.update'), ['order' => ['outro'], 'disabled' => []])->assertSessionHasErrors('order.0');

        app(SmsProviders::class)->pause('smsmais', SmsProviders::PAUSE_LONG, 'Sem saldo', 402);
        $this->post(route('superadmin.sms.providers.resume', 'smsmais'))->assertSessionHas('success');
        $this->assertNull(app(SmsProviders::class)->paused('smsmais'));
    }
}
