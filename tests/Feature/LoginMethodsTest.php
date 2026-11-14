<?php

namespace Tests\Feature;

use App\Models\Integration;
use App\Models\SmsAction;
use App\Models\User;
use App\Models\UserIdentity;
use App\Services\IntegrationConfigurator;
use App\Services\Sms\SmsService;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Formas de entrar sem o endereço do login (AUTH_DOMAIN vazio, o jeito de desfazer a mudança): Google e código por SMS
 * entram direto no app, sem o repasse.
 */
class LoginMethodsTest extends TestCase
{
    public function test_without_the_auth_domain_google_and_sms_codes_log_in_on_the_app(): void
    {
        $this->assertSame(parse_url((string) config('app.url'), PHP_URL_HOST), parse_url(route('login'), PHP_URL_HOST));
        $this->get('/entrar?email=a%40b.test')->assertRedirect(route('login', ['email' => 'a@b.test']));

        // SMS pronto (Comtele simulada) e a pessoa com celular confirmado.
        Integration::create(['type' => 'sms', 'active' => true, 'credentials' => ['api_key' => '11111111-2222-3333-4444-555555555555', 'api' => 'v4', 'route' => 17, 'webhook_token' => 'TokenSecretoDoWebhookSms1234567890abcd']]);
        app(IntegrationConfigurator::class)->apply();
        SmsAction::create(['action' => 'login_code', 'active' => true]);
        app(SmsService::class)->forget();
        $sent = [];
        Http::fake([
            'api.comtele.com.br/messages/sms/send' => function ($request) use (&$sent) {
                $sent[] = (string) ($request->data()['message'] ?? '');

                return Http::response(['hasError' => false, 'object' => ['requestId' => '00000000-0000-0000-0000-000000000001', 'status' => 'queued']]);
            },
            'oauth2.googleapis.com/token' => fn () => Http::response(['id_token' => 'x.'.rtrim(strtr(base64_encode((string) json_encode(['iss' => 'accounts.google.com', 'aud' => 'id.apps.googleusercontent.com', 'exp' => now()->addHour()->getTimestamp(), 'sub' => 'sub-1', 'email' => 'ana@empresa.test', 'email_verified' => true])), '+/', '-_'), '=').'.y']),
        ]);
        $user = User::factory()->create(['email' => 'ana@empresa.test', 'phone' => '5511987654321', 'phone_verified_at' => now(), 'last_login_at' => now()->subDay()]);

        $this->post(route('login.sms'), ['email' => $user->email])->assertRedirect(route('login.code'));
        preg_match('/\b(\d{6})\b/', (string) end($sent), $m);
        $this->assertStringEndsWith("\n@".parse_url((string) config('app.url'), PHP_URL_HOST).' #'.$m[1], (string) end($sent));
        $this->post(route('login.code.verify'), ['code' => $m[1]])->assertRedirect(route('home'));
        $this->assertAuthenticatedAs($user);
        $this->post(route('logout'))->assertRedirect(route('login'));

        Integration::create(['type' => 'google', 'active' => true, 'credentials' => ['client_id' => 'id.apps.googleusercontent.com', 'client_secret' => 'segredo']]);
        UserIdentity::create(['user_id' => $user->id, 'provider' => 'google', 'subject' => 'sub-1', 'email' => $user->email, 'linked_at' => now()]);
        $go = $this->get(route('google.redirect'))->headers->get('Location');
        parse_str((string) parse_url((string) $go, PHP_URL_QUERY), $q);
        $this->assertSame(rtrim((string) config('app.url'), '/').'/google/retorno', $q['redirect_uri']);
        $this->get(route('google.callback', ['state' => $q['state'], 'code' => 'abc']))->assertRedirect(route('home'));
        $this->assertAuthenticatedAs($user);
    }
}
