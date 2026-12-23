<?php

namespace Tests\Feature;

use App\Jobs\DeliverWebhook;
use App\Models\Envelope;
use App\Models\FeatureOverride;
use App\Models\Plan;
use App\Models\Recipient;
use App\Models\User;
use App\Models\UserNotification;
use App\Models\Webhook;
use App\Models\WebhookDelivery;
use App\Services\Docs\OpenApiSpec;
use App\Services\FeatureManager;
use App\Services\Notifications\NotificationCatalog;
use App\Services\WebhookDispatcher;
use App\Support\OutboundUrl;
use App\Support\Queues;
use App\Support\Tenant;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\Concerns\RunsTheQueue;
use Tests\TestCase;

/** Webhooks de saída (Configurações › API, aba Webhooks): isolamento, assinatura, SSRF e retentativas. Nunca chama a rede. */
class OutboundWebhookTest extends TestCase
{
    use RunsTheQueue;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        // DNS simulado: *.cliente.test é público; interno.cliente.test aponta para a rede privada.
        OutboundUrl::$resolver = fn (string $host) => match ($host) {
            'interno.cliente.test' => ['10.0.0.8'],
            'metadados.cliente.test' => ['169.254.169.254'],
            'sumiu.cliente.test' => [],
            default => ['93.184.216.34'],
        };
    }

    protected function tearDown(): void
    {
        OutboundUrl::$resolver = null;
        parent::tearDown();
    }

    protected function webhook(User $u, array $attrs = []): Webhook
    {
        return Webhook::create($attrs + ['account_id' => $u->account_id, 'url' => 'https://hooks.cliente.test/odsign', 'events' => Webhook::EVENTS, 'secret' => 'whsec_teste', 'active' => true]);
    }

    protected function delivery(Webhook $w, string $event = 'envelope.completed'): WebhookDelivery
    {
        return $w->deliveries()->create(['event' => $event, 'payload' => ['event' => $event, 'envelope' => ['id' => 1, 'subject' => 'Contrato — São Paulo/SP']]]);
    }

    // ---------------------------------------------------------------- dispatcher

    public function test_dispatcher_only_targets_active_webhooks_of_the_envelope_account_subscribed_to_the_event(): void
    {
        Queue::fake();
        $a = User::factory()->create();
        $b = User::factory()->create();
        $mine = $this->webhook($a, ['events' => ['envelope.completed']]);
        $otherEvent = $this->webhook($a, ['events' => ['envelope.sent']]);
        $inactive = $this->webhook($a, ['active' => false]);
        $otherAccount = $this->webhook($b);
        $orphan = Webhook::create(['account_id' => null, 'url' => 'https://orfao.cliente.test', 'events' => Webhook::EVENTS, 'secret' => 'x', 'active' => true]);

        // Dispatcher roda sem tenant mesmo com outra conta "logada" (ex.: link público).
        Tenant::set($b->account_id);
        $env = (new Envelope)->forceFill(['id' => 77, 'account_id' => $a->account_id, 'subject' => 'Contrato', 'status' => 'completed']);
        app(WebhookDispatcher::class)->envelope($env, 'envelope.completed');
        Tenant::clear();

        $this->assertSame(1, WebhookDelivery::count());
        $d = WebhookDelivery::first();
        $this->assertSame($mine->id, $d->webhook_id);
        $this->assertSame(77, $d->payload['envelope']['id']);
        $this->assertSame('envelope.completed', $d->payload['event']);
        Queue::assertPushed(DeliverWebhook::class, 1);
        Queue::assertPushed(DeliverWebhook::class, fn (DeliverWebhook $j) => $j->deliveryId === $d->id);
        foreach ([$otherEvent, $inactive, $otherAccount, $orphan] as $w) {
            $this->assertSame(0, $w->deliveries()->count());
        }
    }

    public function test_dispatcher_respects_the_webhooks_feature_of_the_account(): void
    {
        Queue::fake();
        $a = User::factory()->create();
        $w = $this->webhook($a);
        $env = (new Envelope)->forceFill(['id' => 78, 'account_id' => $a->account_id, 'subject' => 'Contrato', 'status' => 'sent']);
        $dispatch = fn () => app(WebhookDispatcher::class)->envelope($env, 'envelope.sent');

        // Plano sem webhooks: os já cadastrados param de receber (sem a funcionalidade a aba nem aparece para desligá-los).
        $plan = Plan::factory()->create();
        $a->account->update(['plan_id' => $plan->id]);
        $planOff = FeatureOverride::create(['feature_key' => 'webhooks', 'scope' => 'plan', 'scope_id' => $plan->id, 'enabled' => false]);
        app(FeatureManager::class)->flush();
        $dispatch();
        $this->assertSame(0, $w->deliveries()->count());

        // A conta liberada pelo Superadmin vale acima do plano; bloqueada, não recebe.
        $accountOverride = FeatureOverride::create(['feature_key' => 'webhooks', 'scope' => 'account', 'scope_id' => $a->account_id, 'enabled' => true]);
        app(FeatureManager::class)->flush();
        $dispatch();
        $this->assertSame(1, $w->deliveries()->count());

        $accountOverride->update(['enabled' => false]);
        $planOff->delete();
        app(FeatureManager::class)->flush();
        $dispatch();
        $this->assertSame(1, $w->deliveries()->count());
        Queue::assertPushed(DeliverWebhook::class, 1);
    }

    public function test_dispatch_failure_never_interrupts_the_caller_nor_the_other_webhooks(): void
    {
        Queue::fake();
        $u = User::factory()->create();
        $broken = $this->webhook($u);
        $ok = $this->webhook($u);
        // Banco/fila fora do ar na primeira entrega: as demais seguem e quem disparou não recebe a exceção.
        $first = true;
        WebhookDelivery::creating(function () use (&$first) {
            if ($first) {
                $first = false;
                throw new \RuntimeException('banco fora do ar');
            }
        });
        $env = (new Envelope)->forceFill(['id' => 79, 'account_id' => $u->account_id, 'subject' => 'Contrato', 'status' => 'sent']);

        app(WebhookDispatcher::class)->envelope($env, 'envelope.sent');

        $this->assertSame(1, WebhookDelivery::count());
        $this->assertSame(1, $broken->deliveries()->count() + $ok->deliveries()->count());
        Queue::assertPushed(DeliverWebhook::class, 1);
    }

    public function test_envelope_lifecycle_fires_sent_and_delivered_events(): void
    {
        Queue::fake([DeliverWebhook::class]);
        $u = User::factory()->create();
        $w = $this->webhook($u);
        $this->actingAs($u)->post(route('envelopes.store'));
        $env = Envelope::latest('id')->first();
        $this->postJson(route('documents.store', $env), ['files' => [$this->fixturePdf()]])->assertOk();
        $this->put(route('envelopes.update', $env), ['subject' => 'Contrato', 'recipients' => [['type' => 'signer', 'name' => 'Cliente', 'email' => 'cliente@teste.test', 'routing_order' => 1]]])->assertSessionHasNoErrors();
        $env->refresh()->load(['documents', 'recipients']);
        $this->syncFields($env, [['document_id' => $env->documents[0]->id, 'recipient_id' => $env->recipients[0]->id, 'type' => 'signature', 'page' => 1, 'x' => 72, 'y' => 560, 'width' => 140, 'height' => 44]]);
        $this->post(route('envelopes.send', $env))->assertRedirect();

        auth()->logout();
        $token = Recipient::find($env->recipients[0]->id)->issueToken();
        $this->get(route('signing.show', $token))->assertOk();
        $this->get(route('signing.show', $token))->assertOk(); // segunda abertura não repete os eventos

        $events = $w->deliveries()->pluck('event')->sort()->values()->all();
        $this->assertSame(['envelope.delivered', 'envelope.sent', 'recipient.delivered', 'recipient.sent'], $events);
    }

    // ---------------------------------------------------------------- entrega

    public function test_delivery_is_signed_over_the_exact_body_with_event_header(): void
    {
        Http::fake(['hooks.cliente.test/*' => Http::response('ok', 200)]);
        $w = $this->webhook(User::factory()->create());
        $d = $this->delivery($w);

        (new DeliverWebhook($d->id))->handle();

        Http::assertSentCount(1);
        Http::assertSent(fn (ClientRequest $r) => $r->url() === 'https://hooks.cliente.test/odsign'
            && $r->method() === 'POST'
            && $r->header('X-Signature') === [hash_hmac('sha256', $r->body(), 'whsec_teste')]
            && $r->header('X-Event') === ['envelope.completed']
            && str_starts_with($r->header('Content-Type')[0] ?? '', 'application/json')
            && json_decode($r->body(), true) === $d->payload
            && ! str_contains($r->body(), 'whsec_teste'));
        $d->refresh();
        $this->assertNotNull($d->delivered_at);
        $this->assertSame(200, $d->status_code);
        $this->assertSame(1, $d->attempts);
        $this->assertNull($d->error);
    }

    public function test_response_is_stored_truncated_and_as_valid_utf8(): void
    {
        // Sistema legado respondendo em Latin-1: 2xx é entrega feita, sem erro de gravação nem nova tentativa.
        Http::fakeSequence('hooks.cliente.test/*')->push("Recebido: a\xE7\xE3o conclu\xEDda", 200)->push(str_repeat('ã', 5000), 200);
        $w = $this->webhook(User::factory()->create());
        $latin = $this->delivery($w);
        $big = $this->delivery($w);

        $job = (new DeliverWebhook($latin->id))->withFakeQueueInteractions();
        $job->handle();
        $job->assertNotReleased();
        $latin->refresh();
        $this->assertNotNull($latin->delivered_at);
        $this->assertNull($latin->error);
        $this->assertTrue(mb_check_encoding($latin->response, 'UTF-8'));
        $this->assertStringStartsWith('Recebido: a', $latin->response);

        (new DeliverWebhook($big->id))->handle();
        $big->refresh();
        $this->assertNotNull($big->delivered_at);
        $this->assertLessThanOrEqual(DeliverWebhook::RESPONSE_BYTES, strlen($big->response));
        $this->assertGreaterThan(DeliverWebhook::RESPONSE_BYTES - 4, strlen($big->response));
        $this->assertTrue(mb_check_encoding($big->response, 'UTF-8'), 'corte sem partir caractere');
    }

    public function test_unexpected_client_error_gives_a_generic_message_and_retries(): void
    {
        Http::fake(['hooks.cliente.test/*' => fn () => throw new \LogicException('detalhe interno /var/www/app.php')]);
        $d = $this->delivery($this->webhook(User::factory()->create()));

        $job = (new DeliverWebhook($d->id))->withFakeQueueInteractions();
        $job->handle();

        $job->assertReleased(10);
        $this->assertSame('Não foi possível enviar a requisição.', $d->fresh()->error);
    }

    public function test_job_timeout_covers_the_http_timeout_and_stays_below_retry_after(): void
    {
        $job = new DeliverWebhook(1);
        $this->assertGreaterThan(60, $job->timeout);
        $this->assertLessThan((int) config('queue.connections.database.retry_after'), $job->timeout);
        $this->assertLessThan((int) config('queue.connections.redis.retry_after'), $job->timeout);
    }

    public function test_successful_delivery_is_not_sent_again(): void
    {
        Http::fake(['hooks.cliente.test/*' => Http::response('ok', 200)]);
        $d = $this->delivery($this->webhook(User::factory()->create()));

        (new DeliverWebhook($d->id))->handle();
        (new DeliverWebhook($d->id))->handle();

        Http::assertSentCount(1);
        $this->assertSame(1, $d->fresh()->attempts);
    }

    public function test_failure_is_recorded_and_retried_with_backoff_until_the_last_attempt(): void
    {
        Http::fake(['hooks.cliente.test/*' => Http::response('erro', 500)]);
        $d = $this->delivery($this->webhook(User::factory()->create()));

        $job = (new DeliverWebhook($d->id))->withFakeQueueInteractions();
        $job->handle();
        $job->assertReleased(10);
        $d->refresh();
        $this->assertSame('HTTP 500', $d->error);
        $this->assertSame(500, $d->status_code);
        $this->assertNull($d->delivered_at);
        $this->assertSame(1, $d->attempts);

        // Última tentativa, no fim das 6 horas: fica registrada, sem nova liberação na fila.
        $this->travel(DeliverWebhook::GIVE_UP_HOURS)->hours();
        $last = (new DeliverWebhook($d->id))->withFakeQueueInteractions();
        $last->job->attempts = 3;
        $last->handle();
        $last->assertNotReleased();
        $this->assertSame(2, $d->fresh()->attempts);
    }

    /** Decisão de 23/12/2026: um sistema fora do ar por algumas horas ainda recebe o evento, e o administrador sabe do que não chegou. */
    public function test_a_failed_delivery_is_retried_for_six_hours_and_then_the_admins_are_told(): void
    {
        $down = $this->withServer();
        $this->server = 'erro';
        $admin = User::firstWhere('account_id', $down->account_id);
        $sender = User::factory()->role('sender')->create(['account_id' => $down->account_id]);
        $start = now()->getTimestamp();
        [$lost, $late] = [$this->queued($down), null];
        $at = [];
        while ($next = DB::table('jobs')->min('available_at')) {
            $this->travelTo(Carbon::createFromTimestamp(max((int) $next, now()->getTimestamp())));
            $this->work();
            $at[] = now()->getTimestamp() - $start;
            if (count($at) === 8) {
                $this->assertSame(0, UserNotification::count(), 'nenhum aviso enquanto ainda tenta');
                $late = $this->queued($down);
                $this->work();
            }
            $this->server = $lost->fresh()->attempts >= 9 ? 'ok' : 'erro';
        }
        $this->assertSame([0, 10, 70, 370, 1270, 3070, 6670, 13870], array_slice($at, 0, 8));
        $this->assertSame([9, 'HTTP 500', null], [$lost->fresh()->attempts, $lost->fresh()->error, $lost->fresh()->delivered_at]);
        $this->assertSame(6 * 3600, $lost->fresh()->updated_at->getTimestamp() - $start);
        $this->assertNotNull($late->fresh()->delivered_at, 'o seguinte chegou quando o servidor voltou');
        $this->assertSame([0, 0], [DB::table('jobs')->count(), DB::table('failed_jobs')->count()]);

        $notice = NotificationCatalog::present(UserNotification::where('user_id', $admin->id)->sole());
        $this->assertSame(['Um evento não chegou a mudo.cliente.test', 'O envelope.completed não foi recebido em 6 horas de tentativas. HTTP 500. Os próximos eventos continuam saindo.', route('settings.api', ['tab' => 'webhooks'], false)], [$notice['title'], $notice['body'], $notice['url']]);
        $this->assertSame(0, UserNotification::where('user_id', $sender->id)->count());
        // Muitos eventos perdidos no mesmo dia: um aviso só.
        (new DeliverWebhook($this->delivery($down)->id))->failed(null);
        $this->assertSame(1, UserNotification::count());
        $this->travel(1)->days();
        (new DeliverWebhook($this->delivery($down)->id))->failed(null);
        $this->assertSame(2, UserNotification::count());
    }

    /** Trabalho da versão anterior, com o limite de 3 tentativas gravado nele: segue pelas 6 horas, sem cair em failed_jobs. */
    public function test_a_job_with_the_old_limit_of_attempts_goes_on(): void
    {
        $down = $this->withServer();
        $this->server = 'erro';
        $d = $this->queued($down);
        $row = DB::table('jobs')->sole();
        DB::table('jobs')->update(['payload' => json_encode(['maxTries' => 3] + json_decode($row->payload, true))]);
        $this->workFor(8);
        $this->server = 'ok';
        $this->travel(15)->minutes();
        $this->work();
        $this->assertNotNull($d->fresh()->delivered_at);
        $this->assertSame([5, 0], [$d->fresh()->attempts, DB::table('failed_jobs')->count()]);
    }

    public function test_connection_failure_gives_a_clear_message_and_retries(): void
    {
        Http::fake(['hooks.cliente.test/*' => fn () => throw new ConnectionException('cURL error 28: timed out for https://hooks.cliente.test/odsign')]);
        config(['services.webhooks.timeout' => 7]);
        $d = $this->delivery($this->webhook(User::factory()->create()));

        $job = (new DeliverWebhook($d->id))->withFakeQueueInteractions();
        $job->handle();

        $job->assertReleased(10);
        $this->assertSame('Sem resposta do servidor (tempo limite de 7 s ou falha de conexão).', $d->fresh()->error);
    }

    /** Quem recebe separa a repetição do evento novo pelo X-Delivery, e o contrato anuncia os cabeçalhos que a entrega manda. */
    public function test_every_attempt_of_a_delivery_carries_the_same_id(): void
    {
        $this->useQueue();
        $this->freezeTime();
        $answers = [Http::response('', 500), new ConnectionException('cURL error 28'), Http::response('ok')];
        $sent = [];
        Http::fake(function (ClientRequest $r) use (&$answers, &$sent) {
            $sent[] = $r;
            $answer = array_shift($answers) ?? Http::response('ok');

            return $answer instanceof \Throwable ? throw $answer : $answer;
        });
        $w = $this->webhook(User::factory()->create());
        $first = $this->queued($w);
        $this->workFor(2);
        $second = $this->queued($w);
        $this->work();

        $this->assertNotNull($first->fresh()->delivered_at);
        $this->assertSame([$first->id, $first->id, $first->id, $second->id], array_map(fn (ClientRequest $r) => (int) $r->header('X-Delivery')[0], $sent));
        $contract = OpenApiSpec::document()['webhooks'][$second->event]['post']['parameters'];
        $this->assertEqualsCanonicalizing(array_column($contract, 'name'), array_values(array_filter(array_keys($sent[3]->headers()), fn (string $h) => str_starts_with($h, 'X-'))));
    }

    // ---------------------------------------------------------------- servidor que não responde

    /** O servidor de https://mudo.cliente.test: 'ok', 'erro' (HTTP 500) ou 'mudo' (10 s até o tempo limite). Os outros respondem na hora. */
    protected string $server = 'mudo';

    /** Pedidos que chegaram a ele. */
    protected int $calls = 0;

    protected function withServer(): Webhook
    {
        $this->useQueue();
        // De manhã: as 6 horas de tentativas não atravessam a meia-noite de Brasília, que separa os avisos por dia.
        $this->travelTo(now()->setTime(12, 0));
        Http::fake(function (ClientRequest $r) {
            if (! str_contains(strtolower($r->url()), 'mudo.cliente.test')) {
                return Http::response('ok');
            }
            $this->calls++;
            if ($this->server === 'mudo') {
                $this->travel(10)->seconds();
                throw new ConnectionException('cURL error 28: Operation timed out after 10001 milliseconds');
            }

            return Http::response('', $this->server === 'ok' ? 200 : 500);
        });

        return $this->webhook(User::factory()->create(), ['url' => 'https://mudo.cliente.test/odsign']);
    }

    /** Entrega na fila de verdade, como a de um evento. */
    protected function queued(Webhook $w): WebhookDelivery
    {
        $d = $this->delivery($w);
        DeliverWebhook::dispatch($d->id);

        return $d;
    }

    /** A fila anda pelos próximos minutos, de 10 em 10 segundos. */
    protected function workFor(int $minutes): void
    {
        $until = now()->addMinutes($minutes);
        while (now()->lt($until)) {
            $this->work();
            $this->travel(10)->seconds();
        }
    }

    /** Segundos que um webhook e um carimbo de outras contas, postos agora na fila, levam para sair. */
    protected function othersTake(): array
    {
        $start = now()->getTimestamp();
        $other = $this->queued($this->webhook(User::factory()->create()));
        dispatch(fn () => cache()->forever('carimbo', now()->getTimestamp()))->onQueue(Queues::SLOW);
        $this->work();

        return [cache('carimbo') - $start, $other->fresh()->delivered_at->getTimestamp() - $start];
    }

    /** Vinte entregas de uma conta a um servidor mudo: a fila espera uma, e o carimbo e o webhook das outras contas passam. */
    public function test_silent_server_holds_only_its_own_deliveries(): void
    {
        $mute = $this->withServer();
        $waiting = collect(range(1, 20))->map(fn () => $this->queued($mute));
        $this->assertSame([0, 10], $this->othersTake());
        // Quem espera não gastou tentativa nem aparece como falha.
        $this->assertSame([1, 19], [$this->calls, $waiting->map->fresh()->filter(fn (WebhookDelivery $d) => ! $d->attempts && ! $d->error)->count()]);

        // A primeira segue as próprias tentativas, nas mesmas horas de sempre: 10 s e 1 min depois de cada falha.
        $this->travel(10)->seconds();
        $this->work();
        $this->travel(60)->seconds();
        $this->work();
        $this->assertSame([3, 3], [$this->calls, $waiting[0]->fresh()->attempts]);

        // Cinco minutos depois ele volta: tudo o que esperava chega, e nada se perde.
        $this->workFor(5);
        $this->assertLessThanOrEqual(12, $this->calls);
        $this->server = 'ok';
        $this->workFor(10);
        $this->assertSame(20, $waiting->map->fresh()->filter(fn (WebhookDelivery $d) => $d->delivered_at)->count());
        $this->assertSame([0, 0], [DB::table('jobs')->count(), DB::table('failed_jobs')->count()]);
    }

    /** Endereço guardado antes, com maiúscula ou com "#": a pausa vale do mesmo jeito. */
    public function test_silent_server_is_recognized_however_the_address_was_written(): void
    {
        $mute = $this->withServer();
        $mute->forceFill(['url' => 'https://Mudo.Cliente.test/odsign#eventos'])->saveQuietly();
        collect(range(1, 5))->each(fn () => $this->queued($mute));
        $this->work();
        $this->assertSame(1, $this->calls);
    }

    /** O servidor recusava com erro e parou de responder: as entregas que já tinham uma tentativa também esperam a vez. */
    public function test_server_that_goes_silent_in_the_middle_of_the_attempts(): void
    {
        $mute = $this->withServer();
        $this->server = 'erro';
        $deliveries = collect(range(1, 20))->map(fn () => $this->queued($mute));
        $this->work();
        $this->assertSame([20, 20], [$this->calls, $deliveries->map->fresh()->where('attempts', 1)->count()]);

        $this->server = 'mudo';
        $this->travel(10)->seconds();
        $this->assertSame([0, 10], $this->othersTake());
        $this->assertSame(21, $this->calls);

        $this->server = 'ok';
        $this->workFor(2);
        $this->assertSame([20, 2], [WebhookDelivery::where('webhook_id', $mute->id)->whereNotNull('delivered_at')->count(), (int) $deliveries->map->fresh()->min('attempts')]);
    }

    /** O servidor que não volta: as entregas não se acumulam na fila para sempre, e a tela diz por que esta não saiu. */
    public function test_waiting_for_a_silent_server_has_an_end(): void
    {
        $mute = $this->withServer();
        $deliveries = collect(range(1, 6))->map(fn () => $this->queued($mute));
        $start = now()->getTimestamp();
        while ($next = DB::table('jobs')->min('available_at')) {
            $this->travelTo(Carbon::createFromTimestamp(max((int) $next, now()->getTimestamp())));
            $this->work();
        }
        $this->assertLessThan(7 * 3600, now()->getTimestamp() - $start);
        $this->assertSame(0, DB::table('failed_jobs')->count());
        $this->assertLessThan(54, $this->calls, 'as 6 entregas dariam 54 pedidos: um por pausa, que cresce até 15 minutos');
        $this->assertSame(1, UserNotification::count(), 'um aviso só ao administrador');
        foreach ($deliveries->map->fresh() as $d) {
            $this->assertSame($d->attempts ? 'Sem resposta do servidor (tempo limite de 10 s ou falha de conexão).' : 'O servidor não respondeu às entregas anteriores, e esta não foi enviada.', $d->error);
        }

        $this->travel(15)->minutes(); // o fim da última pausa
        // O botão Testar chama na hora, e a resposta acaba com a pausa para os eventos novos.
        [$first, $second] = [$this->queued($mute), $this->queued($mute)];
        $this->work();
        $this->assertSame([1, 0], [$first->fresh()->attempts, $second->fresh()->attempts]);
        $this->server = 'ok';
        $this->actingAs(User::firstWhere('account_id', $mute->account_id))->post(route('settings.webhooks.test', $mute))->assertSessionHas('success');
        $new = $this->queued($mute);
        $this->work();
        $this->assertNotNull($new->fresh()->delivered_at);
    }

    /** Entregas já gravadas na fila slow, da versão anterior, continuam saindo. */
    public function test_deliveries_queued_by_the_previous_version_still_go_out(): void
    {
        $mute = $this->withServer();
        $deliveries = collect([$this->queued($mute), $this->queued($mute), $this->queued($this->webhook(User::factory()->create()))]);
        foreach (DB::table('jobs')->get() as $row) {
            $payload = json_decode($row->payload, true);
            $job = unserialize($payload['data']['command']);
            unset($job->waitingSince);
            $job->queue = Queues::SLOW;
            $payload['data']['command'] = serialize($job);
            DB::table('jobs')->where('id', $row->id)->update(['queue' => Queues::SLOW, 'payload' => json_encode($payload)]);
        }
        $this->work();
        $this->assertSame([1, 0, 1], $deliveries->map(fn (WebhookDelivery $d) => $d->fresh()->attempts)->all());
        $this->server = 'ok';
        $this->workFor(2);
        $this->assertSame(3, WebhookDelivery::whereNotNull('delivered_at')->count());
    }

    public function test_redirects_are_not_followed(): void
    {
        Http::fake(['hooks.cliente.test/*' => Http::response('', 302, ['Location' => 'http://169.254.169.254/latest/meta-data'])]);
        $d = $this->delivery($this->webhook(User::factory()->create()));

        (new DeliverWebhook($d->id))->handle();

        Http::assertSentCount(1);
        $this->assertNull($d->fresh()->delivered_at);
        $this->assertSame('HTTP 302', $d->fresh()->error);
    }

    public function test_internal_address_is_blocked_at_delivery_time_without_retries(): void
    {
        // URL antiga (gravada antes da validação) ou DNS trocado depois do cadastro.
        $w = $this->webhook(User::factory()->create(), ['url' => 'https://interno.cliente.test/hook']);
        $d = $this->delivery($w);

        $job = (new DeliverWebhook($d->id))->withFakeQueueInteractions();
        $job->handle();

        Http::assertNothingSent();
        $job->assertNotReleased();
        $this->assertSame('A URL aponta para um endereço interno ou reservado.', $d->fresh()->error);
    }

    public function test_deleted_or_disabled_webhook_is_not_delivered(): void
    {
        $u = User::factory()->create();
        $deleted = $this->webhook($u);
        $dDeleted = $this->delivery($deleted);
        $deleted->delete();
        $disabled = $this->webhook($u, ['active' => false]);
        $dDisabled = $this->delivery($disabled);

        (new DeliverWebhook($dDeleted->id))->handle();
        (new DeliverWebhook($dDisabled->id))->handle();

        Http::assertNothingSent();
        $this->assertNull($dDeleted->fresh(), 'as entregas saem com o webhook');
        $this->assertSame(0, $dDisabled->fresh()->attempts);
    }

    public function test_superadmin_timeout_is_validated(): void
    {
        $this->actingAs(User::factory()->superadmin()->create());
        $this->put(route('superadmin.integrations.update', 'webhooks'), ['active' => true, 'credentials' => ['timeout' => 0]])->assertSessionHasErrors('credentials.timeout');
        $this->put(route('superadmin.integrations.update', 'webhooks'), ['active' => true, 'credentials' => ['timeout' => 61]])->assertSessionHasErrors('credentials.timeout');
        $this->put(route('superadmin.integrations.update', 'webhooks'), ['active' => true, 'credentials' => ['timeout' => 15]])->assertSessionHasNoErrors();
        $this->assertSame(15, config('services.webhooks.timeout'));
    }

    // ---------------------------------------------------------------- telas (Configurações › API, aba Webhooks)

    public function test_create_validates_url_against_ssrf_and_shows_the_secret_once(): void
    {
        $u = User::factory()->create();
        $this->actingAs($u);
        foreach ([
            'http://localhost/hook', 'http://127.0.0.1:8000/x', 'http://169.254.169.254/latest/meta-data', 'http://10.1.2.3/', 'http://192.168.0.10/',
            'http://[::1]/x', 'http://[::ffff:127.0.0.1]/x', 'http://0.0.0.0/', 'http://100.100.100.200/', 'ftp://hooks.cliente.test/x', 'file:///etc/passwd',
            'https://interno.cliente.test/x', 'https://metadados.cliente.test/x', 'https://sumiu.cliente.test/x', 'https://user:senha@hooks.cliente.test/x',
            'https://hooks.cliente.test/'.str_repeat('a', 260),
        ] as $url) {
            $res = $this->post(route('settings.webhooks.store'), ['url' => $url, 'events' => ['envelope.completed']]);
            $this->assertTrue(Webhook::withoutGlobalScopes()->doesntExist(), "deveria recusar {$url}");
            $res->assertSessionHasErrors('url');
        }
        $this->post(route('settings.webhooks.store'), ['url' => 'https://hooks.cliente.test/x', 'events' => ['nao.existe']])->assertSessionHasErrors('events.0');
        $this->post(route('settings.webhooks.store'), ['url' => 'https://hooks.cliente.test/x', 'events' => []])->assertSessionHasErrors('events');
        $this->assertSame(0, Webhook::withoutGlobalScopes()->count());

        $res = $this->post(route('settings.webhooks.store'), ['url' => 'https://hooks.cliente.test/odsign', 'events' => ['envelope.completed', 'recipient.signed']])
            ->assertSessionHasNoErrors()->assertRedirect(route('settings.api', ['tab' => 'webhooks']));
        $w = Webhook::first();
        $this->assertSame($u->account_id, $w->account_id);
        $this->assertTrue($w->active);
        $this->assertStringStartsWith('whsec_', $w->secret);
        $res->assertSessionHas('newWebhookSecret', $w->secret);
        $this->assertStringNotContainsString($w->secret, (string) session('success'));
        $this->assertStringNotContainsString($w->secret, (string) \DB::table('webhooks')->value('secret'), 'segredo cifrado no banco');

        // Logo após criar (redirect), o segredo aparece num aviso fixo da aba Webhooks; depois, nunca mais.
        $this->get(route('settings.api', ['tab' => 'webhooks']))->assertInertia(fn ($p) => $p->component('Settings/Api')->where('tab', 'webhooks')
            ->where('webhooks.0.url', 'https://hooks.cliente.test/odsign')
            ->missing('webhooks.0.secret')->missing('webhooks.0.secret_hint')->where('newSecret', $w->secret)
            ->where('events.0', ['key' => 'envelope.sent', 'description' => OpenApiSpec::EVENT_DESCRIPTIONS['envelope.sent']]));
        $this->get(route('settings.api', ['tab' => 'webhooks']))->assertInertia(fn ($p) => $p->where('newSecret', null)->missing('webhooks.0.secret'));
    }

    public function test_update_validates_and_keeps_the_account(): void
    {
        $u = User::factory()->create();
        $w = $this->webhook($u);
        $this->actingAs($u);

        $this->put(route('settings.webhooks.update', $w), ['url' => 'http://127.0.0.1/', 'events' => ['envelope.sent']])->assertSessionHasErrors('url');
        $this->put(route('settings.webhooks.update', $w), ['url' => 'https://novo.cliente.test/h', 'events' => ['envelope.sent'], 'active' => false, 'account_id' => 999])->assertSessionHas('success');
        $w->refresh();
        $this->assertSame('https://novo.cliente.test/h', $w->url);
        $this->assertSame(['envelope.sent'], $w->events);
        $this->assertFalse($w->active);
        $this->assertSame($u->account_id, $w->account_id);
    }

    public function test_accounts_cannot_see_or_touch_each_others_webhooks(): void
    {
        $a = User::factory()->create();
        $b = User::factory()->create();
        $w = $this->webhook($a);
        $this->delivery($w);

        $this->actingAs($b)->get(route('settings.api', ['tab' => 'webhooks']))->assertInertia(fn ($p) => $p->has('webhooks', 0));
        $this->put(route('settings.webhooks.update', $w), ['url' => 'https://x.cliente.test', 'events' => ['envelope.sent']])->assertNotFound();
        $this->post(route('settings.webhooks.test', $w))->assertNotFound();
        $this->delete(route('settings.webhooks.destroy', $w))->assertNotFound();
        $this->assertModelExists($w);
        Http::assertNothingSent();
    }

    public function test_user_without_account_cannot_manage_webhooks(): void
    {
        $sa = User::factory()->superadmin()->create(['account_id' => null]);
        $other = $this->webhook(User::factory()->create());

        $this->actingAs($sa)->get(route('settings.api', ['tab' => 'webhooks']))->assertForbidden();
        $this->post(route('settings.webhooks.store'), ['url' => 'https://hooks.cliente.test/x', 'events' => ['envelope.sent']])->assertForbidden();
        $this->post(route('settings.webhooks.test', $other))->assertForbidden();
        $this->assertSame(1, Webhook::withoutGlobalScopes()->count());
    }

    public function test_non_admin_and_plan_without_feature_are_blocked(): void
    {
        $sender = User::factory()->role('sender')->create();
        $this->actingAs($sender)->get(route('settings.api', ['tab' => 'webhooks']))->assertForbidden();

        // Sem a funcionalidade no plano, a página da API abre só com os tokens (sem a aba Webhooks) e a escrita é recusada.
        $admin = User::factory()->create();
        $this->webhook($admin);
        FeatureOverride::create(['feature_key' => 'webhooks', 'scope' => 'account', 'scope_id' => $admin->account_id, 'enabled' => false]);
        app(FeatureManager::class)->flush();
        $this->actingAs($admin)->get(route('settings.api', ['tab' => 'webhooks']))->assertOk()
            ->assertInertia(fn ($p) => $p->component('Settings/Api')->where('tab', 'tokens')->where('webhooks', null)->where('newSecret', null));
        $this->post(route('settings.webhooks.store'), ['url' => 'https://hooks.cliente.test/x', 'events' => ['envelope.sent']])->assertForbidden();
    }

    public function test_old_address_opens_the_webhooks_tab_of_the_api_page(): void
    {
        $this->actingAs(User::factory()->create())->get('/configuracoes/webhooks')->assertRedirect(route('settings.api', ['tab' => 'webhooks']));
        $this->assertStringEndsWith('/configuracoes/api?tab=webhooks', route('settings.api', ['tab' => 'webhooks']));
        $this->assertStringEndsWith('/configuracoes/api/webhooks', route('settings.webhooks.store'));
    }

    public function test_delete_is_soft_with_undo(): void
    {
        $u = User::factory()->create();
        $w = $this->webhook($u);
        $this->actingAs($u)->delete(route('settings.webhooks.destroy', $w))
            ->assertSessionHas('success', 'Webhook excluído.')->assertSessionMissing('undo')
            ->assertRedirect(route('settings.api', ['tab' => 'webhooks']));
        $this->assertModelMissing($w);
    }

    public function test_manual_test_sends_a_signed_ping_and_reports_the_result(): void
    {
        Http::fakeSequence('hooks.cliente.test/*')->push('ok', 200)->push('erro', 503);
        $u = User::factory()->create();
        $w = $this->webhook($u, ['active' => false]);
        $this->actingAs($u);

        $this->post(route('settings.webhooks.test', $w))->assertSessionHas('success', 'Teste entregue (HTTP 200).');
        Http::assertSent(fn (ClientRequest $r) => $r->header('X-Event') === ['test.ping'] && $r->header('X-Signature') === [hash_hmac('sha256', $r->body(), 'whsec_teste')]);
        $this->post(route('settings.webhooks.test', $w))->assertSessionHas('error', 'Falha no teste: HTTP 503');
        $this->assertSame(2, $w->deliveries()->where('event', 'test.ping')->count());

        $w->update(['url' => 'https://interno.cliente.test/x']);
        $this->post(route('settings.webhooks.test', $w))->assertSessionHas('error', 'Falha no teste: A URL aponta para um endereço interno ou reservado.');
        Http::assertSentCount(2);
    }

    public function test_outbound_url_classifies_addresses(): void
    {
        foreach (['93.184.216.34', '8.8.8.8', '2606:4700:4700::1111', '2804:14c::1', '::ffff:8.8.8.8'] as $ip) {
            $this->assertTrue(OutboundUrl::isPublic($ip), $ip);
        }
        // Multicast, faixas do IPv6 que levam um IPv4 dentro e blocos que não são da internet.
        foreach (['224.0.0.1', '239.255.255.250', '192.88.99.1', 'ff02::1', 'fec0::1', '::7f00:1', '::10.0.0.1', '64:ff9b::7f00:1', '64:ff9b:1::1', '2002:7f00:1::', '2001:db8::1', '3fff::1', 'não é ip'] as $ip) {
            $this->assertFalse(OutboundUrl::isPublic($ip), $ip);
        }
        foreach (['127.0.0.1', '10.0.0.1', '172.16.5.4', '192.168.1.1', '169.254.169.254', '100.64.0.1', '0.0.0.0', '::1', 'fe80::1', 'fc00::1', '::ffff:10.0.0.1', '::ffff:7f00:1', '::ffff:a9fe:a9fe', '::', '255.255.255.255'] as $ip) {
            $this->assertFalse(OutboundUrl::isPublic($ip), $ip);
        }
        $this->assertSame(['curl' => [CURLOPT_RESOLVE => ['hooks.cliente.test:443:93.184.216.34']]], OutboundUrl::pinOptions('https://hooks.cliente.test/x', ['93.184.216.34']));
        $this->assertSame(['curl' => [CURLOPT_RESOLVE => ['hooks.cliente.test:8080:[2606:4700::1]']]], OutboundUrl::pinOptions('http://hooks.cliente.test:8080/x', ['2606:4700::1']));
        $this->assertSame([], OutboundUrl::pinOptions('https://93.184.216.34/x', ['93.184.216.34']));
    }

    public function test_the_address_is_stored_checked_and_called_in_one_form(): void
    {
        $sent = [];
        Http::fake(function (ClientRequest $r, array $options) use (&$sent) {
            $sent[] = [$r->url(), $options['curl'][CURLOPT_RESOLVE][0] ?? null];

            return Http::response('ok');
        });
        $u = User::factory()->create(['role' => 'admin']);
        $this->actingAs($u);
        foreach ([
            'https://Hooks.Cliente.Test/Caminho?Chave=A' => ['https://hooks.cliente.test/Caminho?Chave=A', 'hooks.cliente.test:443:93.184.216.34'],
            'http://hooks.cliente.test.:8080/x' => ['http://hooks.cliente.test:8080/x', 'hooks.cliente.test:8080:93.184.216.34'],
            'HTTPS://hooks.cliente.test./x#resumo' => ['https://hooks.cliente.test/x', 'hooks.cliente.test:443:93.184.216.34'],
        ] as $typed => [$url, $pin]) {
            $this->post(route('settings.webhooks.store'), ['url' => $typed, 'events' => ['envelope.sent']])->assertSessionHasNoErrors();
            $w = Webhook::latest('id')->first();
            $this->assertSame($url, $w->url);
            // Um endereço guardado antes, como foi digitado, sai do mesmo jeito.
            $w->forceFill(['url' => $typed])->save();
            DeliverWebhook::dispatchSync($this->delivery($w)->id);
            $this->assertSame([$url, $pin], end($sent));
        }
        $this->put(route('settings.webhooks.update', $w), ['url' => 'https://NOVO.cliente.test./y', 'events' => ['envelope.sent']])->assertSessionHasNoErrors();
        $this->assertSame('https://novo.cliente.test/y', $w->fresh()->url);

        foreach (['http://interno.cliente.test./', 'http://localhost./', 'http://hooks.cliente.test:0/', 'http://hooks%2ecliente.test/', 'http://usuario@hooks.cliente.test/', 'ftp://hooks.cliente.test/'] as $url) {
            $this->assertNotNull(OutboundUrl::problem($url), $url);
        }
    }
}
