<?php

namespace Tests\Feature;

use App\Jobs\ForwardWhatsAppWebhook;
use App\Models\Integration;
use App\Models\User;
use App\Models\WhatsappMessage;
use App\Services\IntegrationConfigurator;
use App\Support\OutboundUrl;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

/**
 * Atendimento pelo Chatwoot: o webhook da Meta continua no ODSign, que repassa só o que é do atendimento, com o corpo e a
 * assinatura intactos. Nunca chama a Meta nem o Chatwoot de verdade (Http::fake).
 */
class ChatwootForwardTest extends TestCase
{
    protected const SECRET = 'segredo-do-app';

    protected const TARGET = 'https://atendimento.exemplo.com.br/webhooks/whatsapp/+554530000000';

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        OutboundUrl::$resolver = fn () => ['93.184.216.34'];
        Integration::create(['type' => 'whatsapp', 'active' => true, 'credentials' => [
            'token' => 'EAAG-TOKEN', 'waba_id' => '111', 'phone_number_id' => '222', 'app_id' => '333', 'app_secret' => self::SECRET, 'verify_token' => 'verifica-123', 'api_version' => 'v27.0',
        ]]);
        app(IntegrationConfigurator::class)->apply();
    }

    protected function tearDown(): void
    {
        OutboundUrl::$resolver = null;
        parent::tearDown();
    }

    protected function chatwoot(bool $active = true): Integration
    {
        return Integration::create(['type' => 'chatwoot', 'active' => $active, 'credentials' => ['url' => 'https://atendimento.exemplo.com.br/']]);
    }

    protected function body(array $value, string $phoneId = '222', string $field = 'messages'): string
    {
        return json_encode(['object' => 'whatsapp_business_account', 'entry' => [['id' => '111', 'changes' => [['field' => $field, 'value' => ['messaging_product' => 'whatsapp', 'metadata' => ['display_phone_number' => '+55 45 3000-0000', 'phone_number_id' => $phoneId]] + $value]]]]], JSON_UNESCAPED_UNICODE);
    }

    protected function reply(): array
    {
        return ['messages' => [['from' => '5511987654321', 'id' => 'wamid.RECEBIDA', 'type' => 'text', 'text' => ['body' => 'Olá, não recebi o código']]]];
    }

    protected function receive(string $body, ?string $signature = null)
    {
        return $this->call('POST', route('webhooks.whatsapp'), [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_X_HUB_SIGNATURE_256' => $signature ?? $this->signature($body)], $body);
    }

    protected function signature(string $body): string
    {
        return 'sha256='.hash_hmac('sha256', $body, self::SECRET);
    }

    public function test_nothing_is_forwarded_while_the_integration_is_off(): void
    {
        Queue::fake();
        $this->receive($this->body($this->reply()))->assertOk();
        $this->chatwoot(false);
        $this->receive($this->body($this->reply()))->assertOk();
        Queue::assertNothingPushed();
    }

    public function test_received_message_goes_with_the_same_body_and_signature(): void
    {
        $this->chatwoot();
        Http::fake(['atendimento.exemplo.com.br/*' => Http::response('', 200)]);
        $body = $this->body($this->reply());
        $this->receive($body)->assertOk();
        Http::assertSentCount(1);
        Http::assertSent(fn (HttpRequest $r) => $r->url() === self::TARGET && $r->method() === 'POST' && $r->body() === $body && $r->hasHeader('X-Hub-Signature-256', $this->signature($body)));
        $this->assertTrue(Integration::where('type', 'chatwoot')->sole()->last_test_ok);
        $this->assertContains(ShouldBeEncrypted::class, class_implements(ForwardWhatsAppWebhook::class));
    }

    public function test_only_support_events_of_the_platform_number_are_forwarded(): void
    {
        Queue::fake();
        $this->chatwoot();
        $message = WhatsappMessage::create(['action' => 'envelope_invite', 'to' => '5511987654321', 'status' => 'sent', 'wamid' => 'wamid.CONVITE']);
        $status = fn (string $id, array $extra = []) => ['statuses' => [['id' => $id, 'status' => 'delivered', 'timestamp' => (string) now()->timestamp] + $extra]];

        $this->receive($this->body($status('wamid.CONVITE')))->assertOk();
        // Situação que chega antes de o ODSign gravar o ID da mensagem: a marca do envio basta.
        $this->receive($this->body($status('wamid.AINDA_SEM_ID', ['biz_opaque_callback_data' => 'odsign:99'])))->assertOk();
        $this->receive($this->body($this->reply(), '999'))->assertOk();
        $this->receive($this->body(['event' => 'APPROVED'], '222', 'message_template_status_update'))->assertOk();
        $this->receive($this->body($this->reply()), 'sha256=errada')->assertUnauthorized();
        Queue::assertNothingPushed();
        $this->assertSame('delivered', $message->fresh()->status, 'o ODSign segue recebendo a situação dos envios');

        $this->receive($this->body($status('wamid.RESPOSTA_DA_EQUIPE')))->assertOk();
        Queue::assertPushed(ForwardWhatsAppWebhook::class, 1);
    }

    public function test_failure_is_retried_then_dropped_without_logging_the_content(): void
    {
        $this->chatwoot();
        Http::fake(['atendimento.exemplo.com.br/*' => Http::response('', 401)]);
        $log = Log::spy();
        $body = $this->body($this->reply());

        $job = (new ForwardWhatsAppWebhook(self::TARGET, $body, $this->signature($body)))->withFakeQueueInteractions();
        $job->handle();
        $job->assertReleased(30);
        $log->shouldNotHaveReceived('warning');

        $last = (new ForwardWhatsAppWebhook(self::TARGET, $body, $this->signature($body)))->withFakeQueueInteractions();
        $last->job->attempts = $last->tries;
        $last->handle();
        $last->assertNotReleased();
        $last->assertNotFailed();
        $log->shouldHaveReceived('warning')->once()->withArgs(fn ($m, $c) => ! str_contains($m.json_encode($c, JSON_UNESCAPED_UNICODE), 'código') && ! str_contains(json_encode($c), '5511987654321'));
        $i = Integration::where('type', 'chatwoot')->sole();
        $this->assertFalse($i->last_test_ok);
        $this->assertStringContainsString('segredo do app', $i->last_error);
    }

    public function test_turning_off_stops_what_is_already_queued_and_internal_addresses_are_refused(): void
    {
        $i = $this->chatwoot();
        OutboundUrl::$resolver = fn () => ['127.0.0.1'];
        $body = $this->body($this->reply());
        (new ForwardWhatsAppWebhook(self::TARGET, $body, $this->signature($body)))->withFakeQueueInteractions()->handle();
        $this->assertFalse($i->fresh()->last_test_ok);
        $i->update(['active' => false]);
        OutboundUrl::$resolver = fn () => ['93.184.216.34'];
        (new ForwardWhatsAppWebhook(self::TARGET, $body, $this->signature($body)))->withFakeQueueInteractions()->handle();
        Http::assertNothingSent();
    }

    public function test_superadmin_saves_and_tests_the_address(): void
    {
        $this->actingAs(User::factory()->superadmin()->create());
        $save = fn (array $data) => $this->put(route('superadmin.integrations.update', 'chatwoot'), $data);
        $save(['active' => true, 'credentials' => ['url' => '']])->assertSessionHasErrors('credentials.url');
        $save(['active' => true, 'credentials' => ['url' => 'http://atendimento.exemplo.com.br']])->assertSessionHasErrors('credentials.url');
        $this->assertDatabaseMissing('integrations', ['type' => 'chatwoot']);
        $save(['active' => false, 'credentials' => ['url' => 'https://atendimento.exemplo.com.br']])->assertSessionHasNoErrors();

        Http::fake(['atendimento.exemplo.com.br/api' => Http::sequence()->push(['version' => '4.20.3'])->push('<html></html>')]);
        $this->post(route('superadmin.integrations.test', 'chatwoot'))->assertSessionHas('success', 'Chatwoot 4.20.3 respondeu.');
        $this->post(route('superadmin.integrations.test', 'chatwoot'))->assertSessionHas('error');
        $this->get(route('superadmin.integrations.index'))->assertInertia(fn ($p) => $p->where('integrations.chatwoot.active', false)->where('integrations.chatwoot.credentials.url', 'https://atendimento.exemplo.com.br'));
    }

    public function test_configuring_the_webhook_takes_the_number_back_from_another_system(): void
    {
        $this->actingAs(User::factory()->superadmin()->create());
        $override = self::TARGET;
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
        $this->post(route('superadmin.whatsapp.subscribe'))->assertSessionHas('success', fn ($m) => str_contains($m, 'atendimento.exemplo.com.br'));
        $this->assertSame('', $override);
        $posts = fn () => collect(Http::recorded())->filter(fn ($p) => $p[0]->method() === 'POST' && parse_url($p[0]->url(), PHP_URL_PATH) === '/v27.0/222')->count();
        $this->assertSame(1, $posts());
        // Sem desvio, o número não é alterado.
        $this->post(route('superadmin.whatsapp.subscribe'))->assertSessionHas('success');
        $this->assertSame(1, $posts());
    }
}
