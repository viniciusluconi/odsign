<?php

namespace Tests\Feature;

use App\Http\Controllers\WebhookTestController;
use App\Models\Integration;
use App\Models\User;
use App\Services\IntegrationConfigurator;
use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class WebhookIntegrationTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs(User::factory()->superadmin()->create());
    }

    public function test_page_prefills_the_internal_test_receiver(): void
    {
        $this->get(route('superadmin.integrations.index', ['tab' => 'webhooks']))
            ->assertInertia(fn ($p) => $p->where('webhookTestUrl', route('webhooks.test-receiver')));
    }

    public function test_receiver_checks_the_signature(): void
    {
        $body = json_encode(['event' => 'test.ping']);
        $sig = hash_hmac('sha256', $body, WebhookTestController::secret());

        $this->call('POST', route('webhooks.test-receiver'), [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_X_SIGNATURE' => $sig, 'HTTP_X_EVENT' => 'test.ping'], $body)
            ->assertOk()->assertJson(['ok' => true, 'event' => 'test.ping']);
        $this->call('POST', route('webhooks.test-receiver'), [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_X_SIGNATURE' => 'errada'], $body)
            ->assertUnauthorized();
        $this->call('POST', route('webhooks.test-receiver'), [], [], [], ['CONTENT_TYPE' => 'application/json'], $body)
            ->assertUnauthorized();
    }

    public function test_successful_test_with_the_default_url_marks_the_integration_green(): void
    {
        $receiver = route('webhooks.test-receiver');
        // Encaminha a chamada ao receptor real, para validar a assinatura de ponta a ponta.
        Http::fake([$receiver => function (ClientRequest $r) {
            $res = $this->call('POST', route('webhooks.test-receiver'), [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_X_SIGNATURE' => $r->header('X-Signature')[0] ?? '', 'HTTP_X_EVENT' => $r->header('X-Event')[0] ?? ''], $r->body());

            return Http::response($res->getContent(), $res->getStatusCode());
        }]);

        $this->post(route('superadmin.integrations.test', 'webhooks'), ['url' => ''])
            ->assertSessionHas('success', 'Receptor de teste respondeu HTTP 200 e confirmou a assinatura.');

        $i = Integration::where('type', 'webhooks')->first();
        $this->assertTrue($i->active);
        $this->assertTrue($i->last_test_ok);
        $this->assertSame(10, $i->credential('timeout'));
    }

    public function test_internal_receiver_must_confirm_in_the_body(): void
    {
        Http::fake([route('webhooks.test-receiver') => Http::response('<html>login</html>', 200)]);

        $this->post(route('superadmin.integrations.test', 'webhooks'), ['url' => route('webhooks.test-receiver')])->assertSessionHas('error');
        $i = Integration::where('type', 'webhooks')->first();
        $this->assertFalse($i->last_test_ok);
        $this->assertFalse($i->active);
    }

    public function test_external_url_failure_keeps_it_red(): void
    {
        Http::fake(['cliente.test/*' => Http::response('erro', 500)]);

        $this->post(route('superadmin.integrations.test', 'webhooks'), ['url' => 'https://cliente.test/hook'])->assertSessionHas('error', 'Falha: Resposta HTTP 500');
        Http::assertSent(fn (ClientRequest $r) => $r->url() === 'https://cliente.test/hook' && $r->header('X-Event') === ['test.ping'] && $r['event'] === 'test.ping');
        $this->assertFalse(Integration::where('type', 'webhooks')->value('last_test_ok'));
    }

    public function test_panel_timeout_is_applied_to_deliveries(): void
    {
        Integration::create(['type' => 'webhooks', 'active' => true, 'credentials' => ['timeout' => 25]]);
        app(IntegrationConfigurator::class)->apply();

        $this->assertSame(25, config('services.webhooks.timeout'));
    }
}
