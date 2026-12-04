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
 * Formas de entrar: Google e código por SMS entram direto no app.
 */
class LoginMethodsTest extends TestCase
{
    public function test_google_and_sms_codes_log_in_on_the_app(): void
    {
        $this->assertSame(parse_url((string) config('app.url'), PHP_URL_HOST), parse_url(route('login'), PHP_URL_HOST));
        $this->get('/entrar?email=a%40b.test')->assertRedirect(route('login', ['email' => 'a@b.test']));

        // SMS pronto (SMS Mais simulada) e a pessoa com celular confirmado.
        Integration::create(['type' => 'smsmais', 'active' => true, 'credentials' => ['token' => 'tokenDaSmsMais0123456789abcdefABCDEF', 'long_sms' => true, 'webhook_token' => 'TokenSecretoDoWebhookSms1234567890abcd']]);
        app(IntegrationConfigurator::class)->apply();
        SmsAction::create(['action' => 'login_code', 'active' => true]);
        app(SmsService::class)->forget();
        $sent = [];
        Http::fake([
            'smsmais.com/send' => function ($request) use (&$sent) {
                $m = $request->data()['messages'][0];
                $sent[] = (string) $m['msg'];

                return Http::response([['id' => 1001, 'schedule' => null, 'nome' => '', 'to' => $m['destinations'][0]['to'], 'msg' => $m['msg'], 'externalId' => $m['id']]]);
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
