<?php

namespace Tests\Feature;

use App\Models\Integration;
use App\Models\User;
use App\Services\Ai\AiProvider;
use App\Services\Ai\AnthropicService;
use App\Services\Ai\ChatGptGrant;
use App\Services\Ai\OpenAiService;
use Firebase\JWT\JWT;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class OpenAiIntegrationTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs(User::factory()->superadmin()->create());
        Http::preventStrayRequests();
    }

    public function test_api_provides_tools_and_preserves_calls_across_turns(): void
    {
        $this->put(route('superadmin.integrations.update', 'openai'), ['active' => true, 'credentials' => ['mode' => 'api', 'api_key' => 'example-1234']])->assertSessionHas('success');
        $this->get(route('superadmin.integrations.index'))->assertInertia(fn ($p) => $p->where('integrations.openai.credentials.api_key', '••••1234'));
        $ai = app(AiProvider::class);
        $this->assertInstanceOf(OpenAiService::class, $ai);
        $call = ['type' => 'function_call', 'call_id' => 'call_1', 'name' => 'listar', 'arguments' => '{}'];
        Http::fake(['https://api.openai.com/v1/responses' => Http::sequence()
            ->push(['status' => 'completed', 'output' => [$call], 'usage' => ['input_tokens' => 12, 'input_tokens_details' => ['cached_tokens' => 5]]])
            ->push(['status' => 'completed', 'output' => [['type' => 'message', 'content' => [['type' => 'output_text', 'text' => 'OK']]]]])]);
        $tools = [['name' => 'listar', 'description' => 'Listar', 'inputSchema' => ['type' => 'object', 'properties' => []]]];
        $messages = [['role' => 'user', 'content' => 'Liste']];
        $first = $ai->turn('Sistema', $messages, $tools, 5, 100);
        $this->assertSame('call_1', $first['tools'][0]['id']);
        $this->assertSame(7, $first['usage']['input_tokens']);
        $messages[] = ['role' => 'assistant', 'content' => $first['content']];
        $messages[] = ['role' => 'user', 'content' => [['type' => 'tool_result', 'toolUseID' => 'call_1', 'content' => 'lista']]];
        $this->assertSame('OK', $ai->turn('Sistema', $messages, $tools, 5, 100)['text']);
        Http::assertSent(fn ($r) => $r->hasHeader('Authorization', 'Bearer example-1234') && $r['store'] === false && ($r['input'][3]['output'] ?? null) === 'lista');
    }

    public function test_expired_grant_requires_reconnection_without_switching_billing(): void
    {
        $owner = auth()->id();
        $issuer = 'https://auth.openai.com';
        Integration::create(['type' => 'openai_grant_'.$owner, 'credentials' => ['client_id' => 'client', 'access_token' => 'expired', 'refresh_token' => 'revoked', 'expires_at' => time() - 120]]);
        Http::fake([
            $issuer.'/.well-known/openid-configuration' => Http::response(['issuer' => $issuer, 'authorization_endpoint' => $issuer.'/authorize', 'token_endpoint' => $issuer.'/token', 'jwks_uri' => $issuer.'/keys']),
            $issuer.'/token' => Http::response(['error' => 'invalid_grant'], 400),
        ]);
        $grant = new ChatGptGrant($owner);
        try {
            $grant->token('client');
            $this->fail('Era esperada a rejeição da permissão revogada.');
        } catch (\RuntimeException $error) {
            $this->assertStringContainsString('recusou', $error->getMessage());
        }
        $this->assertFalse($grant->connected('client'));
        $this->assertTrue($grant->selected());
        $this->assertSame(['client_id' => 'client'], Integration::where('type', 'openai_grant_'.$owner)->firstOrFail()->credentials);
    }

    public function test_reports_usage_limit_after_the_stream_has_started(): void
    {
        $owner = auth()->id();
        Integration::create(['type' => 'openai', 'credentials' => ['client_id' => 'client']]);
        Integration::create(['type' => 'openai_grant_'.$owner, 'credentials' => ['client_id' => 'client', 'access_token' => 'access', 'expires_at' => time() + 600]]);
        $event = ['type' => 'response.failed', 'response' => ['error' => ['code' => 'subscription_sharing_usage_limit_exceeded']]];
        Http::fake(['https://api.openai.com/v1/responses' => Http::response('data: '.json_encode($event)."\n\n", 200)]);
        $this->post(route('superadmin.integrations.openai.test'))->assertSessionHas('error', fn ($message) => str_contains($message, 'Limite da assinatura'));
        Http::assertSentCount(1);
    }

    public function test_plan_pkce_id_token_stream_and_disconnect(): void
    {
        $issuer = 'https://auth.openai.com';
        $settings = ['mode' => 'api', 'client_id' => 'test-client'];
        $owner = auth()->id();
        $grant = new ChatGptGrant($owner);
        $route = route('superadmin.integrations.update', 'openai');
        $this->put($route, ['active' => false, 'credentials' => $settings])->assertSessionHas('success');
        $this->put($route, ['active' => true])->assertSessionHas('error');
        $key = openssl_pkey_new(['private_key_bits' => 2048]);
        $rsa = openssl_pkey_get_details($key)['rsa'];
        $url64 = fn ($v) => rtrim(strtr(base64_encode($v), '+/', '-_'), '=');
        $nonce = null;
        $verifier = null;
        Http::fake(function ($r) use ($issuer, $key, $rsa, $url64, &$nonce, &$verifier) {
            return match ($r->url()) {
                $issuer.'/.well-known/openid-configuration' => Http::response(['issuer' => $issuer, 'authorization_endpoint' => $issuer.'/authorize', 'token_endpoint' => $issuer.'/token', 'jwks_uri' => $issuer.'/keys', 'revocation_endpoint' => $issuer.'/revoke']),
                $issuer.'/revoke' => Http::response('', 200),
                $issuer.'/keys' => Http::response(['keys' => [['kty' => 'RSA', 'alg' => 'RS256', 'kid' => 'test', 'n' => $url64($rsa['n']), 'e' => $url64($rsa['e'])]]]),
                $issuer.'/token' => (function () use ($r, $issuer, $key, &$verifier, $nonce) {
                    $this->assertSame(ChatGptGrant::RESOURCE, $r['resource']);
                    if ($r['grant_type'] === 'refresh_token') {
                        $this->assertSame('refresh', $r['refresh_token']);
                        $this->assertArrayNotHasKey('client_secret', $r->data());

                        return Http::response(['access_token' => 'renewed', 'refresh_token' => 'rotated', 'expires_in' => 3600, 'token_type' => 'Bearer']);
                    }
                    $verifier = $r['code_verifier'];
                    $this->assertArrayNotHasKey('client_secret', $r->data());

                    return Http::response(['access_token' => 'sample', 'refresh_token' => 'refresh', 'expires_in' => 3600, 'token_type' => 'Bearer', 'scope' => ChatGptGrant::SCOPES, 'id_token' => JWT::encode(['iss' => $issuer, 'sub' => 'person', 'aud' => 'test-client', 'iat' => time(), 'exp' => time() + 300, 'nonce' => $nonce], $key, 'RS256', 'test')]);
                })(),
                'https://api.openai.com/v1/responses' => Http::response('data: '.json_encode(['type' => 'response.completed', 'response' => ['status' => 'completed', 'output' => [['type' => 'message', 'content' => [['type' => 'output_text', 'text' => 'OK']]]]]])."\n\n", 200, ['Content-Type' => 'text/event-stream']),
            };
        });
        $callback = route('superadmin.integrations.openai.callback');
        $this->get($callback.'?code=test&state=invalid')->assertSessionHas('error');
        $redirect = $this->post(route('superadmin.integrations.openai.connect'));
        parse_str(parse_url($redirect->headers->get('Location'), PHP_URL_QUERY), $query);
        $nonce = $query['nonce'];
        $this->get($callback.'?'.http_build_query(['code' => 'test', 'state' => $query['state']]))->assertSessionHas('success');
        $this->assertSame($url64(hash('sha256', $verifier, true)), $query['code_challenge']);
        $this->assertSame(ChatGptGrant::RESOURCE, $query['resource']);
        $this->assertSame(ChatGptGrant::SCOPES, $query['scope']);
        $this->assertTrue($grant->connected('test-client'));
        $this->assertInstanceOf(AnthropicService::class, app(AiProvider::class));
        $this->post(route('superadmin.integrations.openai.test'))->assertSessionHas('success');
        Http::assertSent(fn ($r) => $r->url() === 'https://api.openai.com/v1/responses' && $r['stream'] && ! isset($r['max_output_tokens']) && $r->hasHeader('Authorization', 'Bearer sample'));
        $record = Integration::where('type', 'openai_grant_'.$owner)->firstOrFail();
        $record->updateQuietly(['credentials' => array_replace($record->credentials, ['expires_at' => time()])]);
        $this->assertSame('renewed', $grant->token('test-client'));
        $this->assertSame('rotated', $record->fresh()->credential('refresh_token'));
        $other = User::factory()->superadmin()->create();
        $this->actingAs($other)->post(route('superadmin.integrations.openai.test'))->assertSessionHas('error');
        $this->delete(route('superadmin.integrations.openai.disconnect'));
        $this->assertTrue($grant->connected('test-client'));
        $this->actingAs(User::findOrFail($owner))->delete(route('superadmin.integrations.openai.disconnect'))->assertSessionHas('success');
        Http::assertSent(fn ($r) => $r->url() === $issuer.'/revoke' && $r['token'] === 'rotated');
        $this->assertFalse($grant->connected('test-client'));
        $this->assertInstanceOf(AnthropicService::class, app(AiProvider::class));
    }
}
