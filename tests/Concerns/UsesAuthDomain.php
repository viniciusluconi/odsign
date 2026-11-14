<?php

namespace Tests\Concerns;

use App\Models\Integration;
use App\Models\Plan;
use App\Models\Setting;
use App\Models\SmsAction;
use App\Services\IntegrationConfigurator;
use App\Services\Sms\SmsActions;
use App\Services\Sms\SmsService;
use App\Support\AuthDomain;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;

/**
 * Testes com o endereço do login ligado (AUTH_DOMAIN): as rotas dele são registradas na inicialização, então o valor
 * entra no ambiente antes de criar o app e volta a vazio no fim (o phpunit.xml fixa vazio para o resto da suíte).
 * Traz também o SMS falso da Comtele (como em SmsIntegrationTest) para o cadastro e os códigos.
 */
trait UsesAuthDomain
{
    public const AUTH_HOST = 'secure.odsign.test';

    public function createApplication()
    {
        self::setAuthDomain(self::AUTH_HOST);

        return parent::createApplication();
    }

    protected function tearDown(): void
    {
        parent::tearDown();
        self::setAuthDomain('');
    }

    protected static function setAuthDomain(string $value): void
    {
        putenv("AUTH_DOMAIN={$value}");
        $_ENV['AUTH_DOMAIN'] = $value;
        $_SERVER['AUTH_DOMAIN'] = $value;
    }

    /** Começa pelo /entrar do app e abre a tela do secure., como o navegador; devolve o estado. */
    protected function startLogin(array $query = []): string
    {
        $location = $this->get(AuthDomain::appUrl('/entrar', $query))->assertRedirect()->headers->get('Location');
        $this->assertSame(self::AUTH_HOST, parse_url($location, PHP_URL_HOST));
        $this->get($location)->assertOk();
        parse_str((string) parse_url($location, PHP_URL_QUERY), $q);

        return $q['state'];
    }

    /**
     * Endereço absoluto no app: depois de um pedido ao secure., um caminho relativo (ou o route() de uma rota sem
     * domínio) sairia com o host do secure.
     */
    protected function appUrl(string $path, array $query = []): string
    {
        return AuthDomain::appUrl($path, $query);
    }

    /** Pedido do Inertia (XHR), como o formulário do login. */
    protected function inertiaPost(string $url, array $data = []): TestResponse
    {
        return $this->post($url, $data, ['X-Inertia' => 'true', 'X-Requested-With' => 'XMLHttpRequest']);
    }

    /** Endereço de retorno ao app que o secure. mandou abrir (409 do Inertia ou redirecionamento comum). */
    protected function handoffUrl(TestResponse $response): string
    {
        $url = $response->status() === 409 ? $response->headers->get('X-Inertia-Location') : $response->headers->get('Location');
        $this->assertNotNull($url, 'o secure. devolve o endereço de retorno');
        $this->assertStringStartsWith(rtrim((string) config('app.url'), '/').'/entrar/retorno?', $url);

        return $url;
    }

    protected function smsReady(array $only = []): void
    {
        Integration::create(['type' => 'sms', 'active' => true, 'credentials' => ['api_key' => '11111111-2222-3333-4444-555555555555', 'api' => 'v4', 'route' => 17, 'webhook_token' => 'TokenSecretoDoWebhookSms1234567890abcd']]);
        app(IntegrationConfigurator::class)->apply();
        foreach (array_keys(SmsActions::ACTIONS) as $key) {
            if (! $only || in_array($key, $only, true)) {
                SmsAction::create(['action' => $key, 'active' => true]);
            }
        }
        app(SmsService::class)->forget();
        $n = 0;
        Http::fake([
            'api.comtele.com.br/messages/sms/send' => function () use (&$n) {
                $n++;

                return Http::response(['hasError' => false, 'message' => null, 'totalRecords' => 1, 'errors' => null, 'object' => ['requestId' => "00000000-0000-0000-0000-00000000000{$n}", 'status' => 'queued']]);
            },
        ]);
    }

    /** @return list<string> textos dos SMS enviados */
    protected function smsTexts(): array
    {
        return collect(Http::recorded())->map(fn ($pair) => $pair[0])
            ->filter(fn (HttpRequest $r) => str_contains($r->url(), '/messages/sms/send'))
            ->map(fn (HttpRequest $r) => (string) ($r->data()['message'] ?? ''))->values()->all();
    }

    protected function lastSmsCode(): string
    {
        preg_match('/\b(\d{6})\b/', (string) collect($this->smsTexts())->last(), $m);

        return $m[1] ?? '';
    }

    protected function signupReady(): Plan
    {
        $this->smsReady();
        $plan = Plan::factory()->create(['name' => 'Starter', 'price' => 0, 'max_users' => 1, 'max_envelopes_month' => 5]);
        Setting::put('signup.enabled', '1');
        Setting::put('signup.plan_id', (string) $plan->id);

        return $plan;
    }
}
