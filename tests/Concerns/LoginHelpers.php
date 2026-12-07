<?php

namespace Tests\Concerns;

use App\Mail\EnvelopeNotification;
use App\Models\Integration;
use App\Models\Plan;
use App\Models\Setting;
use App\Models\SmsAction;
use App\Services\IntegrationConfigurator;
use App\Services\Sms\SmsActions;
use App\Services\Sms\SmsService;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Testing\TestResponse;

/**
 * Ajudantes dos testes de login e cadastro: o SMS falso da SMS Mais (como em SmsIntegrationTest) para os códigos, o
 * cadastro público pronto, com o código por e-mail, e os pedidos do Inertia.
 */
trait LoginHelpers
{
    /** Host do app (APP_URL), o da linha "@host #código" dos SMS. */
    protected function appHost(): string
    {
        return (string) parse_url((string) config('app.url'), PHP_URL_HOST);
    }

    /** Endereço absoluto no app (APP_URL), com a consulta. */
    protected function appUrl(string $path, array $query = []): string
    {
        $path = ltrim($path, '/');
        $url = rtrim((string) config('app.url'), '/').($path !== '' ? '/'.$path : '');
        $query = array_filter($query, fn ($v) => $v !== null && $v !== '');

        return $query ? $url.'?'.http_build_query($query) : $url;
    }

    /** Abre a tela de entrar, como o navegador. */
    protected function startLogin(): void
    {
        $this->get(route('login'))->assertOk();
    }

    /** Quem foi conferido entra: a resposta leva à página do app (a que a pessoa queria ou o início). */
    protected function entered(TestResponse $response): TestResponse
    {
        return $response->assertRedirect();
    }

    /** Pedido do Inertia (XHR), como o formulário do login. */
    protected function inertiaPost(string $url, array $data = []): TestResponse
    {
        return $this->post($url, $data, ['X-Inertia' => 'true', 'X-Requested-With' => 'XMLHttpRequest']);
    }

    /** O "Manter conectado" ficou ligado (a resposta grava o cookie remember_web_*)? */
    protected function remembered(TestResponse $response): bool
    {
        foreach ($response->headers->getCookies() as $cookie) {
            if (str_starts_with($cookie->getName(), 'remember_web_')) {
                return true;
            }
        }

        return false;
    }

    protected function smsReady(array $only = []): void
    {
        Integration::create(['type' => 'smsmais', 'active' => true, 'credentials' => ['token' => 'tokenDaSmsMais0123456789abcdefABCDEF', 'long_sms' => true, 'webhook_token' => 'TokenSecretoDoWebhookSms1234567890abcd']]);
        app(IntegrationConfigurator::class)->apply();
        foreach (array_keys(SmsActions::ACTIONS) as $key) {
            if (! $only || in_array($key, $only, true)) {
                SmsAction::create(['action' => $key, 'active' => true]);
            }
        }
        app(SmsService::class)->forget();
        $n = 0;
        Http::fake([
            'smsmais.com/send' => function (HttpRequest $r) use (&$n) {
                $n++;
                $m = $r['messages'][0];

                return Http::response([['id' => 1000 + $n, 'schedule' => null, 'nome' => '', 'to' => $m['destinations'][0]['to'], 'msg' => $m['msg'], 'externalId' => $m['id']]]);
            },
        ]);
    }

    /** @return list<string> textos dos SMS enviados */
    protected function smsTexts(): array
    {
        return collect(Http::recorded())->map(fn ($pair) => $pair[0])
            ->filter(fn (HttpRequest $r) => str_contains($r->url(), 'smsmais.com/send'))
            ->map(fn (HttpRequest $r) => (string) ($r->data()['messages'][0]['msg'] ?? ''))->values()->all();
    }

    protected function lastSmsCode(): string
    {
        preg_match('/\b(\d{6})\b/', (string) collect($this->smsTexts())->last(), $m);

        return $m[1] ?? '';
    }

    /** Código do cadastro no último e-mail enviado (Mail::fake do TestCase). */
    protected function lastSignupCode(): string
    {
        return (string) Mail::sent(EnvelopeNotification::class, fn (EnvelopeNotification $m) => $m->heading === 'Confirme o seu e-mail')->last()?->code;
    }

    protected function signupReady(): Plan
    {
        $plan = Plan::factory()->create(['name' => 'Starter', 'price' => 0, 'max_users' => 1, 'max_envelopes_month' => 5]);
        Setting::put('signup.enabled', '1');
        Setting::put('signup.plan_id', (string) $plan->id);

        return $plan;
    }
}
