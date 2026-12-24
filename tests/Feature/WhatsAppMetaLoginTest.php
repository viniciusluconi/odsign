<?php

namespace Tests\Feature;

use App\Models\Integration;
use App\Models\User;
use App\Services\IntegrationConfigurator;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

/** Conexão da Cloud API pela tela da Meta (MetaLogin). Nunca chama a Meta de verdade (Http::fake). */
class WhatsAppMetaLoginTest extends TestCase
{
    protected const USER_TOKEN = 'TOKEN-DA-PESSOA-123';

    protected const NEW_TOKEN = 'TOKEN-PERMANENTE-456';

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        Integration::create(['type' => 'whatsapp', 'active' => true, 'credentials' => [
            'token' => 'TOKEN-ANTIGO-789', 'waba_id' => '111', 'phone_number_id' => '222', 'app_id' => '333', 'app_secret' => 'segredo-do-app',
            'verify_token' => 'verifica-123', 'api_version' => 'v27.0', 'login_config_id' => '444',
        ]]);
        app(IntegrationConfigurator::class)->apply();
        $this->actingAs(User::factory()->superadmin()->create());
    }

    /** A Meta com um portfólio, uma conta e um número. $replace troca a resposta de um caminho. */
    protected function fakeMeta(array $replace = []): void
    {
        $routes = $replace + [
            'oauth/access_token' => ['access_token' => self::USER_TOKEN],
            'debug_token' => ['data' => ['is_valid' => true, 'type' => 'USER', 'app_id' => '333', 'application' => 'ODSign', 'scopes' => ['business_management', 'whatsapp_business_management', 'whatsapp_business_messaging']]],
            'me/businesses' => ['data' => [['id' => '10', 'name' => 'Portfólio de exemplo']]],
            '10/owned_whatsapp_business_accounts' => ['data' => [['id' => '20', 'name' => 'Conta de exemplo']]],
            '20/phone_numbers' => ['data' => [['id' => '30', 'display_phone_number' => '+55 11 90000-0000', 'verified_name' => 'Exemplo', 'status' => 'CONNECTED']]],
            '10/system_users' => ['data' => [['id' => '40', 'name' => 'admin', 'role' => 'ADMIN']]],
            'POST 10/system_users' => ['id' => '41'],
            'POST 20/assigned_users' => ['success' => true],
            'POST 40/applications' => ['success' => true], 'POST 41/applications' => ['success' => true],
            'POST 40/access_tokens' => ['access_token' => self::NEW_TOKEN], 'POST 41/access_tokens' => ['access_token' => self::NEW_TOKEN],
            'POST 333/subscriptions' => ['success' => true], 'POST 20/subscribed_apps' => ['success' => true],
            '20/subscribed_apps' => ['data' => [['id' => '333']]], '20/message_templates' => ['data' => []],
            '20' => ['id' => '20', 'name' => 'Conta de exemplo'], '30' => ['id' => '30'],
        ];
        Http::fake(function (HttpRequest $r) use ($routes) {
            $path = preg_replace('~^/v27\.0/~', '', (string) parse_url($r->url(), PHP_URL_PATH));
            $body = $routes[($r->method() === 'GET' ? '' : $r->method().' ').$path] ?? null;
            if ($body === null) {
                return Http::response(['error' => ['message' => 'sem rota no teste: '.$r->method().' '.$path, 'code' => 100]], 400);
            }

            return isset($body['error']) ? Http::response($body, 400) : Http::response($body);
        });
    }

    /** Vai à Meta e devolve o state da ida. */
    protected function go(): string
    {
        $url = $this->post(route('superadmin.whatsapp.meta.start'), [], ['X-Inertia' => 'true'])->assertStatus(409)->headers->get('X-Inertia-Location');
        $this->assertStringStartsWith('https://www.facebook.com/v27.0/dialog/oauth?', $url);
        parse_str((string) parse_url($url, PHP_URL_QUERY), $q);
        $this->assertSame(['333', '444', route('superadmin.whatsapp.meta.callback'), 'code'], [$q['client_id'], $q['config_id'], $q['redirect_uri'], $q['response_type']]);

        return $q['state'];
    }

    protected function goAndReturn()
    {
        return $this->get(route('superadmin.whatsapp.meta.callback', ['code' => 'CODIGO', 'state' => $this->go()]));
    }

    protected function saved(string $key): mixed
    {
        return Integration::where('type', 'whatsapp')->first()->credential($key);
    }

    public function test_connects_the_chosen_number_with_a_permanent_token(): void
    {
        $this->fakeMeta();
        $this->goAndReturn()->assertRedirect(route('superadmin.whatsapp.index', ['tab' => 'conexao']))->assertSessionMissing('error');
        $this->assertSame('TOKEN-ANTIGO-789', $this->saved('token'), 'nada muda antes da escolha');

        $page = $this->get(route('superadmin.whatsapp.index', ['tab' => 'conexao']))->assertOk()
            ->assertInertia(fn (AssertableInertia $p) => $p->where('connection.meta.choices.0.numbers.0.id', '30')->where('connection.meta.choices.0.system_users.0.name', 'admin')->where('connection.meta.in_use', false));
        $this->assertStringNotContainsString(self::USER_TOKEN, $page->getContent());

        $this->post(route('superadmin.whatsapp.meta.finish'), ['phone_number_id' => '30'])->assertSessionHas('success')->assertSessionMissing('error');
        $this->assertSame([self::NEW_TOKEN, '20', '30', '333', 'verifica-123'], array_map($this->saved(...), ['token', 'waba_id', 'phone_number_id', 'app_id', 'verify_token']));
        $this->assertTrue(Integration::where('type', 'whatsapp')->first()->last_test_ok);
        Http::assertSent(fn (HttpRequest $r) => str_contains($r->url(), '/20/assigned_users') && $r['user'] === '41' && $r['tasks'] === ['MANAGE']);
        Http::assertSent(fn (HttpRequest $r) => str_contains($r->url(), '/41/access_tokens') && $r['business_app'] === '333' && ! isset($r['set_token_expires_in_60_days']));
        Http::assertSent(fn (HttpRequest $r) => str_contains($r->url(), '/20/subscribed_apps') && $r->method() === 'POST' && $r->hasHeader('Authorization', 'Bearer '.self::NEW_TOKEN));
        $this->get(route('superadmin.whatsapp.index'))->assertInertia(fn (AssertableInertia $p) => $p->where('connection.meta.choices', null)->where('connection.meta.in_use', true));

        // O token colado à mão volta a conexão para a manual; os outros campos, não.
        $this->put(route('superadmin.integrations.update', 'whatsapp'), ['active' => true, 'credentials' => ['login_config_id' => '555']]);
        $this->assertSame('meta', $this->saved('connected_via'));
        $this->put(route('superadmin.integrations.update', 'whatsapp'), ['active' => true, 'credentials' => ['token' => 'OUTRO-TOKEN-000']]);
        $this->assertNull($this->saved('connected_via'));
    }

    public function test_uses_the_chosen_system_user_without_creating_another(): void
    {
        $this->fakeMeta();
        $this->goAndReturn();
        $this->post(route('superadmin.whatsapp.meta.finish'), ['phone_number_id' => '30', 'system_user_id' => '999'])->assertSessionHas('error');
        $this->post(route('superadmin.whatsapp.meta.finish'), ['phone_number_id' => '30', 'system_user_id' => '40'])->assertSessionHas('success');
        Http::assertNotSent(fn (HttpRequest $r) => $r->method() === 'POST' && str_contains($r->url(), '/10/system_users'));
    }

    public function test_a_failure_in_meta_keeps_the_credentials_in_use(): void
    {
        $this->fakeMeta(['POST 41/access_tokens' => ['error' => ['message' => 'recusado '.self::USER_TOKEN, 'code' => 200]]]);
        $this->goAndReturn();
        $this->post(route('superadmin.whatsapp.meta.finish'), ['phone_number_id' => '30'])
            ->assertSessionHas('error', fn (string $m) => ! str_contains($m, self::USER_TOKEN));
        $this->assertSame(['TOKEN-ANTIGO-789', '222'], [$this->saved('token'), $this->saved('phone_number_id')]);
        // Um número que a pessoa não autorizou também não entra.
        $this->post(route('superadmin.whatsapp.meta.finish'), ['phone_number_id' => '31'])->assertSessionHas('error');
        $this->assertSame('222', $this->saved('phone_number_id'));
    }

    public function test_a_webhook_failure_keeps_the_connection_and_says_so(): void
    {
        $this->fakeMeta(['POST 333/subscriptions' => ['error' => ['message' => 'endereço recusado', 'code' => 2200]]]);
        $this->goAndReturn();
        $this->post(route('superadmin.whatsapp.meta.finish'), ['phone_number_id' => '30'])->assertSessionHas('error', fn (string $m) => str_starts_with($m, 'Conectado, mas o webhook'));
        $this->assertSame(self::NEW_TOKEN, $this->saved('token'));
    }

    public function test_refuses_a_return_that_this_session_did_not_start(): void
    {
        $this->fakeMeta();
        $this->get(route('superadmin.whatsapp.meta.callback', ['code' => 'CODIGO', 'state' => 'x']))->assertSessionHas('error');
        $state = $this->go();
        $this->get(route('superadmin.whatsapp.meta.callback', ['code' => 'CODIGO', 'state' => 'outro']))->assertSessionHas('error');
        $this->get(route('superadmin.whatsapp.meta.callback', ['code' => 'CODIGO', 'state' => $state]))->assertSessionHas('error');
        $state = $this->go();
        $this->travel(16)->minutes();
        $this->get(route('superadmin.whatsapp.meta.callback', ['code' => 'CODIGO', 'state' => $state]))->assertSessionHas('error');
        Http::assertNothingSent();
        $this->travelBack();
        $this->get(route('superadmin.whatsapp.meta.callback', ['error' => 'access_denied', 'state' => $this->go()]))->assertSessionHas('error', 'Conexão pela Meta cancelada. Nada mudou.');
        $this->post(route('superadmin.whatsapp.meta.finish'), ['phone_number_id' => '30'])->assertSessionHas('error');
    }

    public function test_explains_a_wrong_login_configuration(): void
    {
        $token = ['is_valid' => true, 'type' => 'SYSTEM_USER', 'app_id' => '333', 'scopes' => ['business_management', 'whatsapp_business_management', 'whatsapp_business_messaging']];
        $this->fakeMeta(['debug_token' => ['data' => $token]]);
        $this->goAndReturn()->assertSessionHas('error', fn (string $m) => str_contains($m, 'Token de acesso do usuário'));
    }

    public function test_says_which_permission_is_missing(): void
    {
        $this->fakeMeta(['debug_token' => ['data' => ['is_valid' => true, 'type' => 'USER', 'app_id' => '333', 'scopes' => ['whatsapp_business_management', 'whatsapp_business_messaging']]]]);
        $this->goAndReturn()->assertSessionHas('error', fn (string $m) => str_contains($m, 'business_management.'));
    }

    public function test_canceling_discards_the_access_and_needs_the_app_saved(): void
    {
        $this->fakeMeta();
        $this->goAndReturn();
        $this->delete(route('superadmin.whatsapp.meta.cancel'));
        $this->post(route('superadmin.whatsapp.meta.finish'), ['phone_number_id' => '30'])->assertSessionHas('error');
        $this->assertSame('TOKEN-ANTIGO-789', $this->saved('token'));

        $this->put(route('superadmin.integrations.update', 'whatsapp'), ['active' => true, 'credentials' => ['login_config_id' => '']]);
        $this->post(route('superadmin.whatsapp.meta.start'))->assertSessionHas('error');
    }

    public function test_only_the_integrations_module_reaches_it(): void
    {
        $this->actingAs(User::factory()->create());
        $this->post(route('superadmin.whatsapp.meta.start'))->assertForbidden();
        $this->get(route('superadmin.whatsapp.meta.callback'))->assertForbidden();
    }
}
