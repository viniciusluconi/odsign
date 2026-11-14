<?php

namespace Tests\Feature;

use App\Models\ActivityLog;
use App\Models\SmsMessage;
use App\Models\User;
use App\Services\Sms\SmsCodes;
use App\Services\Sms\SmsService;
use Tests\Concerns\UsesAuthDomain;
use Tests\TestCase;

/**
 * Entrar com código por SMS no endereço do login (docs/estrategia-login.md, fase 3): o e-mail digitado, o código no
 * celular confirmado da conta e a resposta sempre igual; o Superadmin fica só com a senha. SMS simulado (Comtele).
 */
class SmsLoginTest extends TestCase
{
    use UsesAuthDomain;

    protected function person(array $extra = []): User
    {
        return User::factory()->create($extra + ['phone' => '5511987654321', 'phone_verified_at' => now(), 'last_login_at' => now()->subDay()]);
    }

    public function test_the_code_goes_to_the_confirmed_phone_and_the_session_opens_on_the_app(): void
    {
        $state = $this->startLogin();
        $this->get(route('login', ['state' => $state]))->assertInertia(fn ($p) => $p->where('sms', false));
        $this->smsReady(['login_code']);
        $this->get(route('login', ['state' => $state]))->assertInertia(fn ($p) => $p->where('sms', true));
        $user = $this->person();

        $this->inertiaPost(route('login.sms'), ['email' => strtoupper($user->email), 'remember' => false])->assertRedirect(route('login.code'));
        $this->get(route('login.code'))->assertInertia(fn ($p) => $p->component('Auth/LoginCode')->where('email', strtolower($user->email)));
        $code = $this->lastSmsCode();
        $text = (string) collect($this->smsTexts())->last();
        $this->assertStringContainsString('para entrar', $text);
        // Código ligado ao endereço do login (o celular só oferece preencher lá); no histórico, mascarado.
        $this->assertStringEndsWith("\n@".self::AUTH_HOST." #{$code}", $text);
        $sms = SmsMessage::where('action', 'login_code')->sole();
        $this->assertStringNotContainsString($code, (string) $sms->body);
        $this->assertSame([false, $user->id], [$sms->counts_quota, $sms->user_id]);

        $this->inertiaPost(route('login.code.verify'), ['code' => $code === '000000' ? '111111' : '000000'])->assertSessionHasErrors('code');
        $this->assertGuest();
        $response = $this->inertiaPost(route('login.code.verify'), ['code' => $code])->assertStatus(409);
        $this->assertGuest();
        $this->get($this->handoffUrl($response))->assertRedirect($this->appUrl('/'));
        $this->assertAuthenticatedAs($user);
        $this->assertStringContainsString('(código por SMS)', (string) ActivityLog::where('action', 'login')->latest('id')->value('description'));
    }

    public function test_the_answer_is_the_same_and_nothing_is_sent_for_unknown_emails_phones_or_the_superadmin(): void
    {
        $this->smsReady(['login_code']);
        $this->startLogin();
        $noPhone = User::factory()->create(['phone' => null]);
        $unconfirmed = User::factory()->create(['phone' => '5511911112222', 'phone_verified_at' => null]);
        $sa = User::factory()->superadmin()->create(['phone' => '5511933334444', 'phone_verified_at' => now()]);
        foreach (['ninguem@empresa.test', $noPhone->email, $unconfirmed->email, $sa->email] as $email) {
            $this->inertiaPost(route('login.sms'), ['email' => $email])->assertRedirect(route('login.code'))->assertSessionHasNoErrors();
            $this->inertiaPost(route('login.code.verify'), ['code' => '123456'])->assertSessionHasErrors(['code' => 'Código incorreto ou expirado. Confira o código ou peça um novo.']);
        }
        $this->assertSame([], $this->smsTexts());
        $this->assertGuest();
    }

    public function test_requests_per_connection_are_limited_for_everyone(): void
    {
        $this->smsReady(['login_code']);
        $this->startLogin();
        for ($i = 0; $i < 10; $i++) {
            $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.7'])->post(route('login.sms'), ['email' => "pessoa{$i}@empresa.test"]);
        }
        $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.7'])->post(route('login.sms'), ['email' => 'mais@empresa.test'])->assertSessionHasErrors('email');
    }

    public function test_the_superadmin_recovers_the_password_only_by_email(): void
    {
        $this->smsReady(['password_reset']);
        $sa = User::factory()->superadmin()->create(['phone' => '5511933334444', 'phone_verified_at' => now()]);
        $this->post(route('password.sms'), ['email' => $sa->email])->assertRedirect(route('password.code'));
        $this->assertSame([], $this->smsTexts());

        // Quem não é Superadmin continua recebendo, e o código da senha também leva a linha do endereço do login.
        $user = $this->person();
        $this->post(route('password.sms'), ['email' => $user->email]);
        $this->assertStringEndsWith("\n@".self::AUTH_HOST.' #'.$this->lastSmsCode(), (string) collect($this->smsTexts())->last());
    }

    public function test_the_domain_line_only_goes_when_the_sms_still_fits(): void
    {
        $sms = app(SmsService::class);
        [$text, $stored] = $sms->compose('login_code', ['codigo' => '123456'], null, 'secure.odsign.com.br');
        $this->assertStringEndsWith("\n@secure.odsign.com.br #123456", $text);
        $this->assertStringEndsWith("\n@secure.odsign.com.br #••••••", $stored);

        [$long] = $sms->compose('login_code', ['codigo' => '123456'], str_repeat('a', 140).' {{codigo}}', 'secure.odsign.com.br');
        $this->assertStringNotContainsString('@secure', $long, 'passaria de 160 caracteres');
        // Assinatura e celular são digitados no app.
        $this->assertSame(parse_url((string) config('app.url'), PHP_URL_HOST), SmsCodes::origin('signing_code'));
        $this->assertSame(self::AUTH_HOST, SmsCodes::origin('login_code'));
    }
}
