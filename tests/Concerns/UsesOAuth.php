<?php

namespace Tests\Concerns;

use App\Models\OauthAuthorization;
use App\Models\OauthClient;
use App\Models\User;
use App\Services\Auth\AppLogins;
use App\Services\OAuth\OAuthServer;
use App\Support\AuthDomain;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;

/**
 * Aplicativo OAuth de teste (um cliente genérico, "Aplicativo Exemplo") e os passos do fluxo: pedido, Permitir, troca do
 * código e renovação.
 */
trait UsesOAuth
{
    public const REDIRECT = 'https://app.cliente.test/api/v1/odsign/oauth/callback';

    protected OauthClient $client;

    protected string $clientSecret;

    protected ?string $eventsSecret = null;

    protected function makeClient(array $overrides = []): OauthClient
    {
        [$client, $secret, $events] = OauthClient::register($overrides + [
            'name' => 'Aplicativo Exemplo',
            'redirect_uris' => [self::REDIRECT],
            'scopes' => array_keys(OAuthServer::SCOPES),
            'events_url' => 'https://app.cliente.test/api/v1/webhooks/odsign',
            'homepage_url' => 'https://cliente.test',
            'privacy_url' => 'https://cliente.test/privacidade',
            'terms_url' => 'https://cliente.test/termos',
        ]);
        $this->client = $client;
        $this->clientSecret = $secret;
        $this->eventsSecret = $events;

        return $client;
    }

    /** Pedido de autorização, como o aplicativo monta (o verificador fica com o aplicativo). */
    protected function authorizeQuery(string $verifier, array $overrides = []): array
    {
        return array_filter($overrides + [
            'response_type' => 'code',
            'client_id' => $this->client->client_id,
            'redirect_uri' => self::REDIRECT,
            'scope' => implode(' ', array_keys(OAuthServer::SCOPES)),
            'state' => 'estado-do-cliente-123',
            'code_challenge' => AppLogins::challengeFor($verifier),
            'code_challenge_method' => 'S256',
        ], fn ($v) => $v !== null);
    }

    protected function authorizeUrl(string $verifier, array $overrides = []): string
    {
        // Sempre no endereço do app (com o secure. ligado, um route() depois de um pedido a ele sairia com o host dele).
        return AuthDomain::appUrl('/oauth/authorize', $this->authorizeQuery($verifier, $overrides));
    }

    /** Consulta do endereço de volta ao aplicativo. */
    protected function returnQuery(TestResponse $response): array
    {
        $location = $response->status() === 409 ? $response->headers->get('X-Inertia-Location') : $response->headers->get('Location');
        $this->assertNotNull($location, 'volta ao aplicativo');
        $this->assertStringStartsWith(self::REDIRECT.'?', (string) $location);
        parse_str((string) parse_url((string) $location, PHP_URL_QUERY), $q);

        return $q;
    }

    /** Administrador abre a tela de consentimento e permite: devolve o código. */
    protected function approve(User $user, string $verifier, array $overrides = []): string
    {
        $this->actingAs($user)->get($this->authorizeUrl($verifier, $overrides))->assertOk();
        $authorization = OauthAuthorization::where('user_id', $user->id)->latest('id')->firstOrFail();
        $q = $this->returnQuery($this->post(AuthDomain::appUrl('/oauth/authorize'), ['authorization' => $authorization->id, 'decision' => 'allow']));
        $this->assertSame('estado-do-cliente-123', $q['state'] ?? null);

        return (string) $q['code'];
    }

    /** Pedido ao /oauth/token com HTTP Basic (o padrão) ou com o segredo no corpo. */
    protected function tokenRequest(array $data, bool $basic = true, ?string $secret = null): TestResponse
    {
        $secret ??= $this->clientSecret;
        if (! $basic) {
            return $this->post(AuthDomain::appUrl('/oauth/token'), $data + ['client_id' => $this->client->client_id, 'client_secret' => $secret], ['Accept' => 'application/json']);
        }

        return $this->post(AuthDomain::appUrl('/oauth/token'), $data, [
            'Authorization' => 'Basic '.base64_encode(urlencode($this->client->client_id).':'.urlencode($secret)),
            'Accept' => 'application/json',
        ]);
    }

    protected function exchange(string $code, string $verifier, array $extra = []): TestResponse
    {
        return $this->tokenRequest($extra + ['grant_type' => 'authorization_code', 'code' => $code, 'redirect_uri' => self::REDIRECT, 'code_verifier' => $verifier]);
    }

    /** Conecta o aplicativo do começo ao fim e devolve a resposta do token. */
    protected function connect(User $user, array $overrides = []): array
    {
        $verifier = Str::random(64);
        $code = $this->approve($user, $verifier, $overrides);
        auth()->guard('web')->logout();

        return $this->exchange($code, $verifier)->assertOk()->json();
    }

    protected function bearer(string $token): array
    {
        return ['Authorization' => "Bearer {$token}", 'Accept' => 'application/json'];
    }
}
