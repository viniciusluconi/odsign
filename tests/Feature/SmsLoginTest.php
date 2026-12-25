<?php

namespace Tests\Feature;

use App\Http\Controllers\Auth\LoginController;
use App\Models\Account;
use App\Models\ActivityLog;
use App\Models\Feature;
use App\Models\FeatureOverride;
use App\Models\SmsMessage;
use App\Models\User;
use App\Services\FeatureManager;
use App\Services\Sms\SmsCodes;
use App\Services\Sms\SmsService;
use App\Services\Verification\VerificationCodes;
use Tests\Concerns\LoginHelpers;
use Tests\TestCase;

/**
 * Entrar com código por SMS (docs/estrategia-login.md, fase 3): o e-mail digitado, o código no
 * celular confirmado da conta e a resposta sempre igual; o Superadmin fica só com a senha. SMS simulado (SMS Mais).
 */
class SmsLoginTest extends TestCase
{
    use LoginHelpers;

    protected function person(array $extra = []): User
    {
        return User::factory()->create($extra + ['phone' => '5511987654321', 'phone_verified_at' => now(), 'last_login_at' => now()->subDay()]);
    }

    public function test_the_code_goes_to_the_confirmed_phone_and_the_session_opens_on_the_app(): void
    {
        $this->get(route('login'))->assertInertia(fn ($p) => $p->where('sms', false));
        $this->smsReady(['login_code']);
        $this->get(route('login'))->assertInertia(fn ($p) => $p->where('sms', true));
        $user = $this->person();

        $this->inertiaPost(route('login.sms'), ['email' => strtoupper($user->email), 'remember' => false])->assertRedirect(route('login.code'));
        $this->get(route('login.code'))->assertInertia(fn ($p) => $p->component('Auth/LoginCode')->where('email', strtolower($user->email)));
        $code = $this->lastSmsCode();
        $text = (string) collect($this->smsTexts())->last();
        // Curto, com a linha do domínio, que faz o celular sugerir o código; no histórico, mascarado.
        $this->assertSame("ODSign: seu código é {$code}\n@app.odsign.com.br #{$code}", $text);
        $sms = SmsMessage::where('action', 'login_code')->sole();
        $this->assertStringNotContainsString($code, (string) $sms->body);
        $this->assertSame([false, $user->id], [$sms->counts_quota, $sms->user_id]);

        $this->inertiaPost(route('login.code.verify'), ['code' => $code === '000000' ? '111111' : '000000'])->assertSessionHasErrors('code');
        $this->assertGuest();
        $this->inertiaPost(route('login.code.verify'), ['code' => $code])->assertRedirect(route('home'));
        $this->assertAuthenticatedAs($user);
        $this->assertStringContainsString('(código por SMS)', (string) ActivityLog::where('action', 'login')->latest('id')->value('description'));
    }

    public function test_the_answer_is_the_same_and_nothing_is_sent_for_unknown_emails_phones_or_the_superadmin(): void
    {
        $this->smsReady(['login_code']);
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

    public function test_nothing_is_sent_with_the_feature_off_or_to_who_cannot_sign_in(): void
    {
        $this->smsReady(['login_code']);
        $off = $this->person();
        app(FeatureManager::class)->sync();
        FeatureOverride::create(['scope' => 'user', 'scope_id' => $off->id, 'feature_key' => 'login.sms', 'enabled' => false]);
        $accountOff = $this->person();
        FeatureOverride::create(['scope' => 'account', 'scope_id' => $accountOff->account_id, 'feature_key' => 'login.sms', 'enabled' => false]);
        app(FeatureManager::class)->flush();
        $blocked = $this->person(['status' => 'blocked']);
        $suspended = $this->person(['role' => 'sender', 'account_id' => Account::factory()->create(['status' => 'suspended'])->id]);

        foreach ([$off, $accountOff, $blocked, $suspended] as $user) {
            $this->inertiaPost(route('login.sms'), ['email' => $user->email])->assertRedirect(route('login.code'))->assertSessionHasNoErrors();
            $this->inertiaPost(route('login.code.verify'), ['code' => '123456'])->assertSessionHasErrors(['code' => 'Código incorreto ou expirado. Confira o código ou peça um novo.']);
        }
        $this->assertSame([], $this->smsTexts());
        $this->assertGuest();
    }

    public function test_the_resend_keeps_the_keep_signed_in_choice_and_only_the_last_code_works(): void
    {
        $this->smsReady(['login_code']);
        $user = $this->person();

        $this->inertiaPost(route('login.sms'), ['email' => $user->email, 'remember' => false])->assertRedirect(route('login.code'));
        $first = $this->lastSmsCode();
        // Reenvio da tela do código (só o e-mail), depois do intervalo de 60 s.
        $this->travel(VerificationCodes::RESEND_SECONDS + 1)->seconds();
        $this->inertiaPost(route('login.sms'), ['email' => $user->email])->assertRedirect(route('login.code'))->assertSessionHasNoErrors();
        $second = $this->lastSmsCode();
        $this->assertCount(2, $this->smsTexts());

        if ($first !== $second) {
            $this->inertiaPost(route('login.code.verify'), ['code' => $first])->assertSessionHasErrors('code');
        }
        $response = $this->inertiaPost(route('login.code.verify'), ['code' => $second])->assertRedirect(route('home'));
        $this->assertFalse($this->remembered($response), 'o reenvio não liga o "Manter conectado" desmarcado');
        $this->assertAuthenticatedAs($user);
        // O código vale uma vez e a tela do código some com ele.
        $this->assertNull(session(LoginController::SMS_SESSION));
    }

    public function test_the_code_screen_needs_a_recent_request(): void
    {
        $this->smsReady(['login_code']);
        $this->get(route('login.code'))->assertRedirect(route('login'));

        $user = $this->person();
        $this->inertiaPost(route('login.sms'), ['email' => $user->email]);
        $code = $this->lastSmsCode();
        $this->get(route('login.code'))->assertOk();
        // Passado o prazo do pedido, a tela volta ao login e o código não entra.
        $this->travel(VerificationCodes::TTL_MINUTES + 6)->minutes();
        $this->get(route('login.code'))->assertRedirect(route('login'));
        $this->inertiaPost(route('login.code.verify'), ['code' => $code])->assertSessionHasErrors('code');
        $this->assertGuest();
    }

    public function test_with_the_global_default_off_the_button_follows_the_overrides(): void
    {
        $this->smsReady(['login_code']);
        app(FeatureManager::class)->sync();
        Feature::where('key', 'login.sms')->update(['default_enabled' => false]);
        app(FeatureManager::class)->flush();
        // Ninguém pode usar: o botão não aparece (a tela do código nunca mandaria nada).
        $this->get(route('login'))->assertInertia(fn ($p) => $p->where('sms', false));

        // Uma conta liberada: o botão volta e só ela recebe o código.
        $on = $this->person();
        $off = $this->person(['phone' => '5511912345678']);
        FeatureOverride::create(['scope' => 'account', 'scope_id' => $on->account_id, 'feature_key' => 'login.sms', 'enabled' => true]);
        app(FeatureManager::class)->flush();
        $this->get(route('login'))->assertInertia(fn ($p) => $p->where('sms', true));
        $this->inertiaPost(route('login.sms'), ['email' => $off->email])->assertRedirect(route('login.code'))->assertSessionHasNoErrors();
        $this->assertSame([], $this->smsTexts());
        $this->inertiaPost(route('login.sms'), ['email' => $on->email])->assertRedirect(route('login.code'));
        $this->inertiaPost(route('login.code.verify'), ['code' => $this->lastSmsCode()])->assertRedirect(route('home'));
        $this->assertAuthenticatedAs($on);
    }

    public function test_a_code_sent_to_the_previous_phone_does_not_sign_in(): void
    {
        $this->smsReady(['login_code']);
        $user = $this->person();
        $this->inertiaPost(route('login.sms'), ['email' => $user->email])->assertRedirect(route('login.code'));
        $code = $this->lastSmsCode();

        // Outro celular confirmado depois do envio (chip perdido): o código que foi para o número antigo não entra.
        $this->travel(VerificationCodes::RESEND_SECONDS + 1)->seconds();
        $user->forceFill(['phone' => '5511900001111', 'phone_verified_at' => now()])->save();
        $this->assertTrue(LoginController::smsAllowed($user->refresh(), app(SmsService::class)), 'o celular novo está confirmado');
        $this->inertiaPost(route('login.code.verify'), ['code' => $code])->assertSessionHasErrors(['code' => 'Código incorreto ou expirado. Confira o código ou peça um novo.']);
        $this->assertGuest();

        // Um código novo vai ao celular atual e entra.
        $this->inertiaPost(route('login.sms'), ['email' => $user->email])->assertRedirect(route('login.code'));
        $this->assertCount(2, $this->smsTexts());
        $this->inertiaPost(route('login.code.verify'), ['code' => $this->lastSmsCode()])->assertSessionHasNoErrors()->assertRedirect(route('home'));
        $this->assertAuthenticatedAs($user);
    }

    public function test_requests_per_connection_are_limited_for_everyone(): void
    {
        $this->smsReady(['login_code']);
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

        // Quem não é Superadmin continua recebendo.
        $user = $this->person();
        $this->post(route('password.sms'), ['email' => $user->email]);
        $this->assertStringEndsWith("\n@app.odsign.com.br #{$this->lastSmsCode()}", (string) collect($this->smsTexts())->last());
    }

    /** A linha com o domínio vai só nos códigos da conta: o de quem assina e os da contingência seguem sem endereço. */
    public function test_only_the_account_codes_carry_the_line_with_the_domain(): void
    {
        foreach (['comtele', 'firebase'] as $provider) {
            config(['services.phone_otp.provider' => $provider]);
            foreach (SmsCodes::PURPOSES as $purpose => $action) {
                [$text, $stored] = app(SmsService::class)->compose($action, ['codigo' => '123456']);
                $this->assertStringNotContainsString('123456', $stored, $action);
                if ($provider === 'comtele' && $purpose !== 'signing') {
                    $this->assertStringEndsWith("\n@app.odsign.com.br #123456", $text, $action);
                } else {
                    $this->assertSame(1, substr_count($text, '123456'), $action);
                    $this->assertDoesNotMatchRegularExpression('/[@#\n]/', $text, $action);
                }
            }
        }
    }
}
