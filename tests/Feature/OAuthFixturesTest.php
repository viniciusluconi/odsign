<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Models\Envelope;
use App\Models\FeatureOverride;
use App\Models\OauthAuthorization;
use App\Models\Plan;
use App\Models\User;
use App\Services\FeatureManager;
use App\Services\OAuth\OAuthServer;
use App\Services\WebhookDispatcher;
use App\Support\AuthDomain;
use App\Support\OutboundUrl;
use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\UsesOAuth;
use Tests\TestCase;

/**
 * Contrato do OAuth com os aplicativos conectados (o primeiro é o Orvya), em respostas reais: conferidas aqui e, com
 * OAUTH_FIXTURES_OUT=<pasta>, gravadas como JSON para o simulado do aplicativo (no Orvya,
 * backend/tests/Fixtures/odsign, lido pelo OdsignFake). Mudou um formato: rode com a variável e copie as fixtures.
 *
 * Cada arquivo traz `status`, os cabeçalhos que importam e `body`; os eventos trazem o corpo exato (`raw`), os
 * cabeçalhos e o segredo de teste que o assina.
 */
class OAuthFixturesTest extends TestCase
{
    use UsesOAuth;

    /** Segredo dos eventos só deste teste (o das fixtures), para o aplicativo conferir a assinatura. */
    public const EVENTS_SECRET = 'whsec_fixtureFixtureFixtureFixture01';

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        OutboundUrl::$resolver = fn (string $host) => ['93.184.216.34'];
        Http::fake(['app.cliente.test/*' => Http::response('{"ok":true}', 200)]);
        $this->makeClient();
        $this->client->forceFill(['events_secret' => self::EVENTS_SECRET])->save();
        $this->eventsSecret = self::EVENTS_SECRET;
    }

    protected function tearDown(): void
    {
        OutboundUrl::$resolver = null;
        parent::tearDown();
    }

    protected function save(string $name, array $fixture): array
    {
        if ($dir = getenv('OAUTH_FIXTURES_OUT')) {
            @mkdir($dir, 0777, true);
            file_put_contents(rtrim($dir, '/')."/{$name}.json", json_encode($fixture, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)."\n");
        }

        return $fixture;
    }

    protected function response(string $name, TestResponse $response, array $headers = []): array
    {
        $body = $response->json();
        $this->assertIsArray($body);
        $kept = [];
        foreach (['Cache-Control', 'Pragma', 'WWW-Authenticate', 'Content-Type', ...$headers] as $h) {
            if ($response->headers->has($h)) {
                $kept[$h] = $response->headers->get($h);
            }
        }

        return $this->save($name, ['status' => $response->status(), 'headers' => $kept, 'body' => $body]);
    }

    protected function account(string $plan, array $planAttributes, array $accountAttributes = []): User
    {
        $plan = Plan::factory()->create(['name' => $plan] + $planAttributes);
        $account = Account::factory()->create(['name' => 'Frutuoso e Luconi Advogados', 'plan_id' => $plan->id] + $accountAttributes);

        $email = $plan->name === 'Corporate' ? 'vinicius@frutuoso.test' : 'vinicius+'.Str::lower($plan->name).'@frutuoso.test';

        return User::factory()->create(['account_id' => $account->id, 'name' => 'Vinicius Luconi', 'email' => $email, 'phone_verified_at' => now()]);
    }

    public function test_contract_for_connected_apps(): void
    {
        $this->response('metadata', $this->getJson('/.well-known/oauth-authorization-server')->assertOk());

        // Volta da autorização: Permitir e Cancelar (o endereço que o aplicativo recebe).
        $corporate = $this->account('Corporate', ['price' => 177.38, 'max_envelopes_month' => 300, 'max_whatsapp_month' => null, 'max_sms_month' => 0, 'max_users' => null]);
        $verifier = Str::random(64);
        $this->actingAs($corporate)->get($this->authorizeUrl($verifier))->assertOk();
        $deny = $this->post(AuthDomain::appUrl('/oauth/authorize'), ['authorization' => OauthAuthorization::latest('id')->first()->id, 'decision' => 'deny']);
        $this->save('authorize-denied', ['redirect' => $deny->headers->get('Location'), 'query' => $this->returnQuery($deny)]);
        $code = $this->approve($corporate, $verifier);
        $this->save('authorize-allowed', ['query' => ['code' => '<código de 48 caracteres>', 'state' => 'estado-do-cliente-123', 'iss' => OAuthServer::issuer()], 'code_pattern' => '^[A-Za-z0-9]{48}$']);
        auth()->guard('web')->logout();

        // Token: troca do código, renovação e erros.
        $tokens = $this->response('token-authorization-code', $this->exchange($code, $verifier)->assertOk());
        $this->response('token-error-code-reused', $this->exchange($code, $verifier)->assertStatus(400));
        $this->response('token-error-invalid-client', $this->tokenRequest(['grant_type' => 'refresh_token', 'refresh_token' => $tokens['body']['refresh_token']], true, 'odcs_errado')->assertStatus(401));
        $this->response('token-error-invalid-request', $this->tokenRequest(['grant_type' => 'authorization_code'])->assertStatus(400));
        // O código repetido desfez a primeira conexão: conecta de novo para seguir.
        $tokens = $this->connect($corporate);
        $refreshed = $this->response('token-refresh', $this->tokenRequest(['grant_type' => 'refresh_token', 'refresh_token' => $tokens['refresh_token']])->assertOk());
        $this->travel(OAuthServer::REUSE_GRACE_SECONDS + 5)->seconds();
        $this->response('token-error-refresh-reused', $this->tokenRequest(['grant_type' => 'refresh_token', 'refresh_token' => $tokens['refresh_token']])->assertStatus(400));
        $this->travelBack();

        // API v1: conta em cada situação e as recusas que o aplicativo trata.
        $tokens = $this->connect($corporate);
        $h = $this->bearer($tokens['access_token']);
        $this->response('account-corporate', $this->getJson('/api/v1/account', $h)->assertOk());
        $corporate->account->forceFill(['status' => 'suspended', 'settings' => [Account::AWAITING_PLAN => ['reason' => 'free']]])->save();
        $this->response('api-403-awaiting-plan', $this->getJson('/api/v1/account', $h)->assertForbidden());
        $corporate->account->forceFill(['settings' => []])->save();
        $this->response('api-403-inactive', $this->getJson('/api/v1/account', $h)->assertForbidden());
        $corporate->account->forceFill(['status' => 'active'])->save();
        $this->travel(OAuthServer::ACCESS_SECONDS + 1)->seconds();
        $this->response('api-401-invalid-token', $this->getJson('/api/v1/account', $h)->assertUnauthorized());
        $this->travelBack();

        $starter = $this->account('Starter', ['price' => 0, 'max_envelopes_month' => 5, 'max_whatsapp_month' => null, 'max_sms_month' => 0, 'max_users' => null, 'trial_days' => 30]);
        foreach (['webhooks', 'templates', 'docx_conversion', 'reminders'] as $key) {
            FeatureOverride::create(['feature_key' => $key, 'scope' => 'plan', 'scope_id' => $starter->account->plan_id, 'enabled' => false]);
        }
        app(FeatureManager::class)->flush();
        $starterTokens = $this->connect($starter, ['scope' => 'account:read envelopes:read']);
        $this->response('account-starter', $this->getJson('/api/v1/account', $this->bearer($starterTokens['access_token']))->assertOk());
        $this->response('api-403-insufficient-scope', $this->postJson('/api/v1/envelopes', [], $this->bearer($starterTokens['access_token']))->assertForbidden());

        $internal = $this->account('Interno', ['price' => 0, 'max_envelopes_month' => null, 'max_whatsapp_month' => null, 'max_sms_month' => null, 'max_users' => null, 'is_public' => false]);
        $internalTokens = $this->connect($internal);
        $this->response('account-interno', $this->getJson('/api/v1/account', $this->bearer($internalTokens['access_token']))->assertOk());

        // Eventos do aplicativo, como chegam ao aplicativo (corpo exato, cabeçalhos e o segredo das fixtures).
        $envelope = (new Envelope)->forceFill([
            'id' => '01a1cc92-f28f-73b8-8dcc-f15232d31a3f', 'account_id' => $corporate->account_id, 'subject' => 'Contrato de honorários',
            'status' => 'completed', 'sent_at' => now()->subHour(), 'completed_at' => now(), 'final_sha256' => str_repeat('ab', 32),
        ]);
        app(WebhookDispatcher::class)->envelope($envelope, 'envelope.completed');
        $this->event('event-envelope-completed', 'envelope.completed');
        $corporate->account->update(['plan_id' => Plan::factory()->create(['name' => 'Business', 'price' => 82.14])->id]);
        $this->event('event-account-plan-changed', 'account.plan_changed');
        $this->actingAs($corporate)->delete(route('settings.connections.destroy', $tokens['connection']['id']))->assertRedirect();
        $this->event('event-connection-revoked', 'connection.revoked');

        // Revogação pelo próprio aplicativo (sempre 200).
        auth()->guard('web')->logout();
        $this->response('revoke', $this->post(AuthDomain::appUrl('/oauth/revoke'), ['token' => $internalTokens['refresh_token'], 'token_type_hint' => 'refresh_token'], [
            'Authorization' => 'Basic '.base64_encode($this->client->client_id.':'.$this->clientSecret), 'Accept' => 'application/json',
        ])->assertOk());

        $this->assertSame('Bearer', $refreshed['body']['token_type']);
    }

    /** Último evento enviado ao aplicativo, com a assinatura conferida. */
    protected function event(string $name, string $event): void
    {
        $sent = collect(Http::recorded())->map(fn ($pair) => $pair[0])->filter(fn (ClientRequest $r) => ($r->header('X-Event')[0] ?? null) === $event)->last();
        $this->assertNotNull($sent, "evento {$event} enviado");
        $raw = $sent->body();
        $this->assertSame(hash_hmac('sha256', $raw, self::EVENTS_SECRET), $sent->header('X-Signature')[0]);
        $this->save($name, [
            'url' => $sent->url(),
            'headers' => ['X-Event' => $sent->header('X-Event')[0], 'X-Signature' => $sent->header('X-Signature')[0], 'X-Delivery' => $sent->header('X-Delivery')[0], 'X-Timestamp' => $sent->header('X-Timestamp')[0], 'Content-Type' => $sent->header('Content-Type')[0] ?? 'application/json'],
            'secret' => self::EVENTS_SECRET,
            'raw' => $raw,
            'body' => json_decode($raw, true),
        ]);
    }
}
