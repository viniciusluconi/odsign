<?php

namespace Tests\Feature;

use App\Jobs\FollowSmsCode;
use App\Jobs\SendSmsMessage;
use App\Models\ActivityLog;
use App\Models\Envelope;
use App\Models\Feature;
use App\Models\Recipient;
use App\Models\SmsAction;
use App\Models\SmsMessage;
use App\Models\User;
use App\Services\Auth\PhoneLogin;
use App\Services\FeatureManager;
use App\Services\Sms\PhoneOtpService;
use App\Services\Sms\SmsCodes;
use App\Services\Sms\SmsException;
use App\Services\Sms\SmsProviders;
use App\Services\Sms\SmsService;
use App\Services\Sms\SmsText;
use App\Support\Queues;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Sleep;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\FakesComtele;
use Tests\Concerns\LoginHelpers;
use Tests\TestCase;

/**
 * Códigos da conta por SMS gerados e conferidos pelo ODSign e enviados pela SMS Mais, com a Comtele de reserva
 * (docs/integracoes/sms.md): entrar com o celular no site e nos apps, confirmar o celular e nova senha, com a validade, as
 * tentativas, o intervalo, os limites e a reserva. Comtele e SMS Mais simuladas.
 */
class PhoneOtpTest extends TestCase
{
    use FakesComtele, LoginHelpers;

    protected const PHONE = '5511987654321';

    protected const WRONG = 'Código incorreto ou expirado. Confira o código ou peça um novo.';

    /** Resposta da SMS Mais, trocada pelo teste; null: aceita. @var \Closure(HttpRequest): mixed|null */
    protected ?\Closure $smsMaisSend = null;

    /** Situação na consulta da SMS Mais; null: o teste não a espera. */
    protected ?string $status = null;

    protected function setUp(): void
    {
        parent::setUp();
        Sleep::fake();
        // A conferência do código aceito roda quando o teste pedir (follow).
        Queue::fake([FollowSmsCode::class]);
        Http::preventStrayRequests();
        // Antes do smsReady: a resposta da SMS Mais que o teste pedir vale no lugar do aceite.
        Http::fake([
            'smsmais.com/send' => fn (HttpRequest $r) => $this->smsMaisSend ? ($this->smsMaisSend)($r) : null,
            'smsmais.com/status*' => fn () => $this->status ? Http::response([['entrega' => $this->status, 'entrega_voz' => '', 'to' => self::PHONE, 'data' => now()->tz('America/Sao_Paulo')->format('Y-m-d H:i:s')]]) : null,
        ]);
        $this->smsReady();
        $this->comteleReady();
        Feature::where('key', PhoneLogin::FEATURE)->update(['default_enabled' => true]);
        app(FeatureManager::class)->flush();
    }

    // ---------------------------------------------------------------- solicitar e conferir

    public function test_the_code_goes_by_sms_mais_with_the_exact_text_and_opens_the_session(): void
    {
        $user = $this->person();
        $this->ask(['phone' => '(11) 98765-4321'])->assertRedirect(route('login.code'))->assertSessionHasNoErrors();

        $code = $this->lastSmsCode();
        $this->assertMatchesRegularExpression('/^\d{6}$/', $code);
        $this->assertSame(["ODSign: seu código é {$code}\n@app.odsign.com.br #{$code}"], $this->smsTexts());
        $this->assertSame(1, SmsText::measure($this->smsTexts()[0])['segments'], 'um SMS só, com os acentos');
        $this->assertSame([], $this->comteleSends(), 'a Comtele é só a reserva');
        $this->assertSame(0, Http::recorded(fn ($r) => str_contains($r->url(), 'googleapis.com'))->count(), 'nada passa pelo Google');

        // A tela diz a validade nova e não carrega o reCAPTCHA do Google.
        $this->get(route('login.code'))->assertInertia(fn ($p) => $p->where('ttl', 5)->where('resendIn', 60)->where('channel', 'sms')->missing('captcha'));

        $this->answer($this->other($code))->assertSessionHasErrors(['code' => self::WRONG]);
        $this->assertGuest();
        $this->answer($code)->assertRedirect(route('home'));
        $this->assertAuthenticatedAs($user);
        $this->assertStringContainsString('(código por SMS)', (string) ActivityLog::where('action', 'login')->latest('id')->value('description'));
        $this->assertSame(['smsmais', 'accepted', 'login_code'], array_values(SmsMessage::sole()->only(['provider', 'status', 'action'])));
    }

    public function test_the_apps_get_the_same_device_token(): void
    {
        $user = $this->person();
        $this->askInApp()->assertOk()->assertExactJson([
            'phone' => '+55 11 •••••-4321', 'channel' => 'sms', 'channels' => ['sms'], 'sms_reserve' => false, 'ttl' => 5, 'resend_in' => 60,
        ]);
        $code = $this->lastSmsCode();
        $this->answerInApp($this->other($code))->assertUnprocessable()->assertJsonPath('errors.code.0', self::WRONG);
        $token = $this->answerInApp($code)->assertOk()->assertJsonPath('status', 'signed_in')->assertJsonPath('data.user.email', $user->email)->json('token');
        $this->getJson(route('mobile.me'), ['Authorization' => "Bearer {$token}"])->assertOk();
        $this->answerInApp($code)->assertUnprocessable();
        $this->assertSame([], $this->comteleSends(), 'os apps também saem pela SMS Mais');
    }

    public function test_the_phone_is_confirmed_by_the_code_without_the_browser_talking_to_google(): void
    {
        $user = User::factory()->create(['phone' => null, 'phone_verified_at' => null]);
        $this->actingAs($user);

        $this->post(route('phone.send'), ['phone' => '(11) 98765-4321', 'channel' => 'sms'])->assertSessionHasNoErrors();
        $this->assertCount(1, $this->smsTexts());
        $this->get(route('phone.show'))->assertInertia(fn ($p) => $p->missing('firebase')->where('ttl', 5)->where('step', 'code'));

        $this->post(route('phone.verify'), ['code' => $this->other($this->lastSmsCode())])->assertSessionHasErrors('code');
        $this->post(route('phone.verify'), ['code' => $this->lastSmsCode()])->assertSessionHasNoErrors();
        $this->assertSame(self::PHONE, $user->fresh()->phone);
        $this->assertNotNull($user->fresh()->phone_verified_at);
    }

    public function test_the_new_password_code_goes_by_sms_mais(): void
    {
        $user = $this->person();
        $this->get(route('password.request'))->assertInertia(fn ($p) => $p->where('sms', true)->missing('captcha'));
        $this->post(route('password.sms'), ['email' => $user->email])->assertRedirect(route('password.code'));
        $this->get(route('password.code'))->assertInertia(fn ($p) => $p->where('ttl', 5)->missing('captcha'));
        $this->post(route('password.code.verify'), ['code' => $this->lastSmsCode()])->assertSessionHasNoErrors()->assertRedirectContains('/redefinir-senha/');
        $this->assertSame([], $this->comteleSends());
    }

    public function test_the_answer_never_says_whether_the_number_has_an_account(): void
    {
        $this->person(['phone' => '5511911112222', 'phone_verified_at' => null]);
        $known = $this->person();
        foreach (['5511911112222', '5511933334444', (string) $known->phone] as $phone) {
            $response = $this->ask(['phone' => $phone])->assertRedirect(route('login.code'))->assertSessionHasNoErrors();
            $this->assertSame((string) strlen((string) $response->getContent()), $response->headers->get('Content-Length'), 'A resposta termina antes do envio.');
            $this->answer('123456')->assertSessionHasErrors(['code' => self::WRONG]);
            $this->askInApp(['phone' => $phone])->assertOk()->assertJsonPath('ttl', 5);
        }
        $this->assertCount(1, $this->smsTexts(), 'só o dono do número confirmado recebe');
        $this->ask(['phone' => '1234'])->assertSessionHasErrors('phone');
    }

    // ---------------------------------------------------------------- validade, tentativas e uso único

    public function test_the_code_expires_in_five_minutes(): void
    {
        $user = $this->person();
        $codes = app(SmsCodes::class);
        $codes->send('login', $user, self::PHONE);
        $this->travel(301)->seconds();
        $this->assertSame('O código expirou. Peça um novo.', $this->refusal(fn () => $codes->verify('login', $user, $this->lastSmsCode())));

        $codes->send('login', $user, self::PHONE);
        $this->travel(299)->seconds();
        $this->assertNotNull($codes->verify('login', $user, $this->lastSmsCode())->consumed_at);
    }

    public function test_the_fifth_wrong_attempt_ends_the_code(): void
    {
        $user = $this->person();
        $codes = app(SmsCodes::class);
        $codes->send('login', $user, self::PHONE);
        $code = $this->lastSmsCode();
        foreach (['ainda tem 4', 'ainda tem 3', 'ainda tem 2', 'ainda tem 1', 'esgotadas'] as $expected) {
            $this->assertStringContainsString($expected, $this->refusal(fn () => $codes->verify('login', $user, $this->other($code))));
        }
        $this->assertStringContainsString('esgotadas', $this->refusal(fn () => $codes->verify('login', $user, $code)), 'nem o código certo entra mais');
        $this->assertNull($codes->pending('login', $user));

        $this->travel(61)->seconds();
        $codes->send('login', $user, self::PHONE);
        $this->assertNotNull($codes->verify('login', $user, $this->lastSmsCode())->consumed_at);
    }

    public function test_the_code_works_only_once_and_only_for_what_it_was_asked(): void
    {
        $user = $this->person();
        $codes = app(SmsCodes::class);
        $codes->send('login', $user, self::PHONE);
        $code = $this->lastSmsCode();
        $this->assertStringContainsString('Peça um código', $this->refusal(fn () => $codes->verify('password', $user, $code)));
        $codes->verify('login', $user, $code);
        $this->assertStringContainsString('Peça um código', $this->refusal(fn () => $codes->verify('login', $user, $code)));
    }

    public function test_only_the_last_code_of_the_number_works_whatever_it_is_for(): void
    {
        $user = $this->person();
        $other = $this->person(['phone' => '5511922223333']);
        $codes = app(SmsCodes::class);
        $codes->send('login', $other, '5511922223333');
        $untouched = $this->lastSmsCode();
        $codes->send('login', $user, self::PHONE);
        $first = $this->lastSmsCode();

        $this->travel(61)->seconds();
        $codes->send('password', $user, self::PHONE);
        $this->assertStringContainsString('Peça um código', $this->refusal(fn () => $codes->verify('login', $user, $first)));
        $this->assertNotNull($codes->verify('password', $user, $this->lastSmsCode())->consumed_at);
        $this->assertNotNull($codes->verify('login', $other, $untouched)->consumed_at, 'o código de outro número continua valendo');
    }

    public function test_only_the_keyed_hash_is_stored(): void
    {
        $user = $this->person();
        app(SmsCodes::class)->send('login', $user, self::PHONE);
        $code = $this->lastSmsCode();
        $row = (array) DB::table('sms_codes')->first();
        $this->assertMatchesRegularExpression('/^[a-f0-9]{64}$/', $row['code_hash']);
        $this->assertNotSame(hash('sha256', $code), $row['code_hash'], 'sem a chave do app, um milhão de tentativas não acham o código');
        foreach (['sms_codes', 'sms_messages', (new ActivityLog)->getTable()] as $table) {
            $this->assertStringNotContainsString($code, json_encode(DB::table($table)->get(), JSON_UNESCAPED_UNICODE), $table);
        }
        $this->assertSame("ODSign: seu código é ••••••\n@app.odsign.com.br #••••••", SmsMessage::sole()->body);
    }

    // ---------------------------------------------------------------- intervalo e limites

    public function test_a_number_waits_sixty_seconds_between_codes_and_says_so_to_who_is_signed_in(): void
    {
        $user = User::factory()->create(['phone' => null, 'phone_verified_at' => null]);
        $this->actingAs($user)->post(route('phone.send'), ['phone' => self::PHONE, 'channel' => 'sms'])->assertSessionHasNoErrors();
        $this->travel(20)->seconds();
        $this->post(route('phone.send'), ['phone' => self::PHONE, 'channel' => 'sms'])->assertSessionHasErrors(['phone' => 'Aguarde 40 s para pedir um novo código.']);

        // O intervalo é do número: outra pessoa pedindo para o mesmo celular também espera.
        $this->actingAs(User::factory()->create(['phone' => null, 'phone_verified_at' => null]));
        $this->post(route('phone.send'), ['phone' => self::PHONE, 'channel' => 'sms'])->assertSessionHasErrors(['phone' => 'Aguarde 40 s para pedir um novo código.']);
        $this->assertCount(1, $this->smsTexts());
        $this->travel(41)->seconds();
        $this->post(route('phone.send'), ['phone' => self::PHONE, 'channel' => 'sms'])->assertSessionHasNoErrors();
        $this->assertCount(2, $this->smsTexts());
    }

    public function test_the_login_never_shows_the_wait_and_the_first_code_keeps_working(): void
    {
        $user = $this->person();
        $this->ask();
        $code = $this->lastSmsCode();
        $this->ask()->assertRedirect(route('login.code'))->assertSessionHasNoErrors();
        $this->assertCount(1, $this->smsTexts());
        $this->answer($code)->assertRedirect(route('home'));
        $this->assertAuthenticatedAs($user);
    }

    public function test_the_hourly_limits_are_by_number_and_by_connection(): void
    {
        $codes = app(SmsCodes::class);
        $user = $this->person();
        foreach (range(1, PhoneOtpService::PER_PHONE_HOUR) as $i) {
            // Finalidades alternadas: o limite é do número, e não de cada uma.
            $codes->send($i % 2 ? 'login' : 'password', $user, self::PHONE);
            $this->travel(61)->seconds();
        }
        $this->assertStringContainsString('para este número', $this->refusal(fn () => $codes->send('login', $user, self::PHONE)));
        $this->assertStringContainsString('para este número', $this->refusal(fn () => $codes->send('login', $user, '551187654321')), 'sem o nono dígito é o mesmo número');

        $left = PhoneOtpService::PER_CONNECTION_HOUR - PhoneOtpService::PER_PHONE_HOUR;
        foreach (range(1, $left) as $i) {
            $codes->send('login', $this->person(['phone' => $phone = '55119000000'.sprintf('%02d', $i)]), $phone);
        }
        $last = $this->person(['phone' => '5511900000099']);
        $this->assertStringContainsString('desta conexão', $this->refusal(fn () => $codes->send('login', $last, '5511900000099')));
        $this->assertCount(PhoneOtpService::PER_CONNECTION_HOUR, $this->smsTexts());

        $this->travel(61)->minutes();
        $codes->send('login', $user, self::PHONE);
        $this->assertCount(PhoneOtpService::PER_CONNECTION_HOUR + 1, $this->smsTexts());
    }

    public function test_what_did_not_go_out_does_not_count(): void
    {
        $this->onlyComtele();
        $codes = app(SmsCodes::class);
        $user = $this->person();
        $codes->send('login', $user, self::PHONE);
        $this->travel(61)->seconds();

        $this->comteleSend = fn () => Http::response('', 503);
        foreach (range(1, PhoneOtpService::PER_PHONE_HOUR) as $_) {
            $this->assertStringContainsString('Não foi possível enviar o SMS agora', $this->refusal(fn () => $codes->send('login', $user, self::PHONE)));
        }
        $this->assertNotNull($codes->pending('login', $user), 'o código que já chegou continua valendo');
        $this->comteleSend = null;
        $codes->send('login', $user, self::PHONE);
        $this->assertNotNull($codes->verify('login', $user, $this->comteleCode())->consumed_at);
    }

    // ---------------------------------------------------------------- reserva

    public function test_when_sms_mais_surely_refuses_the_same_code_goes_by_comtele(): void
    {
        $user = $this->person();
        $this->smsMaisSend = fn () => Http::response(['error' => 'insufficient_balance'], 402);
        $this->ask()->assertRedirect(route('login.code'));
        $this->assertSame($this->smsTexts(), $this->comteleTexts(), 'o mesmo texto, com o mesmo código');
        $message = SmsMessage::sole();
        $this->assertSame(['comtele', true], [$message->provider, $message->usedFallback()]);
        $this->assertSame(402, app(SmsProviders::class)->paused('smsmais')['status'], 'sem saldo, a SMS Mais espera a recarga');
        $this->assertSame(['comtele', 'smsmais'], array_keys(app(SmsProviders::class)->route('login_code')), 'em pausa, a reserva passa à frente');
        Queue::assertNotPushed(FollowSmsCode::class);
        $this->answer($this->lastSmsCode())->assertRedirect(route('home'));
        $this->assertAuthenticatedAs($user);
    }

    public function test_without_an_answer_nothing_is_sent_twice_and_the_next_code_goes_by_the_reserve(): void
    {
        $this->person();
        $this->smsMaisSend = fn () => Http::response('Gateway Timeout', 504);
        Queue::fake([SendSmsMessage::class, FollowSmsCode::class]);
        $this->ask();
        $this->assertSame([], $this->comteleSends());
        $this->assertSame('uncertain', SmsMessage::sole()->status);
        Queue::assertPushedOn(Queues::CODES, SendSmsMessage::class);

        $this->travel(61)->seconds();
        $this->ask();
        $this->assertCount(1, $this->smsTexts());
        $this->assertCount(1, $this->comteleSends());
        $this->answer($this->comteleCode())->assertRedirect(route('home'));
    }

    // ---------------------------------------------------------------- aceito e não entregue

    public function test_a_code_the_carrier_did_not_deliver_goes_out_again_by_the_reserve_once(): void
    {
        $user = $this->person();
        $this->ask();
        $this->statusIs('Undelivered');
        $this->follow();
        $this->assertSame($this->smsTexts(), $this->comteleTexts(), 'o mesmo código');
        $message = SmsMessage::sole();
        $this->assertSame(['comtele', 'accepted', null, true], [$message->provider, $message->status, $message->failed_at, $message->usedFallback()]);

        // Um aviso atrasado da SMS Mais não muda o que já é da reserva, e nada sai uma terceira vez.
        app(SmsService::class)->handleSmsMaisWebhook([['externalid' => $message->externalId(), 'delivery' => 'Undelivered']]);
        $this->assertSame('accepted', $message->refresh()->status);
        $message->update(['status' => 'failed']);
        app()->call([new FollowSmsCode($message->id, 'texto', 5), 'handle']);
        $this->assertSame([1, 1], [count($this->smsTexts()), count($this->comteleSends())]);
        $this->answer($this->lastSmsCode())->assertRedirect(route('home'));
        $this->assertAuthenticatedAs($user);
    }

    public function test_a_failure_told_by_the_webhook_also_calls_the_reserve(): void
    {
        $this->person();
        $this->ask();
        app(SmsService::class)->handleSmsMaisWebhook([['externalid' => SmsMessage::sole()->externalId(), 'delivery' => 'Rejected']]);
        $this->assertSame('failed', SmsMessage::sole()->status);
        $this->follow();
        $this->assertSame('comtele', SmsMessage::sole()->provider);
    }

    public function test_the_news_that_takes_minutes_still_calls_the_reserve(): void
    {
        $user = $this->person();
        $this->ask();
        $this->statusIs('Waiting');
        foreach (SmsService::FOLLOW_SECONDS as $step => $wait) {
            $this->travel($wait)->seconds();
            if ($step === array_key_last(SmsService::FOLLOW_SECONDS)) {
                $this->assertSame([], $this->comteleSends());
                $this->statusIs('Undelivered');
            }
            $this->follow();
        }
        $this->assertGreaterThan(149, array_sum(SmsService::FOLLOW_SECONDS), 'a SMS Mais levou 2 min 29 s para dizer que a operadora não entregou');
        $this->assertSame($this->smsTexts(), $this->comteleTexts());
        $this->answer($this->lastSmsCode())->assertRedirect(route('home'));
        $this->assertAuthenticatedAs($user);
    }

    public function test_a_code_already_used_or_replaced_by_the_whatsapp_one_never_goes_by_the_reserve(): void
    {
        $user = $this->person();
        $this->ask();
        $this->answer($this->lastSmsCode())->assertRedirect(route('home'));
        $this->statusIs('Undelivered');
        $this->follow();

        $this->travel(61)->seconds();
        app(SmsCodes::class)->send('phone', $user, self::PHONE, ['user_id' => $user->id]);
        app(SmsCodes::class)->cancel('phone', $user);
        $this->follow();
        $this->assertSame([], $this->comteleSends());
        $this->assertCount(2, Queue::pushed(FollowSmsCode::class), 'nem é conferido de novo');
    }

    public function test_a_delivered_code_ends_the_follow_up_and_silence_is_never_a_new_send(): void
    {
        $this->person();
        $this->ask();
        Queue::assertPushedOn(Queues::CODES, FollowSmsCode::class);
        $this->statusIs('Waiting');
        foreach (SmsService::FOLLOW_SECONDS as $_) {
            $this->follow();
        }
        $this->assertCount(count(SmsService::FOLLOW_SECONDS), Queue::pushed(FollowSmsCode::class), 'a última conferência não marca outra');

        $this->travel(61)->seconds();
        $this->ask();
        $this->statusIs('Delivered');
        $this->follow();
        $this->assertSame('delivered', SmsMessage::latest('id')->first()->status);
        $this->assertCount(count(SmsService::FOLLOW_SECONDS) + 1, Queue::pushed(FollowSmsCode::class));
        $this->assertSame([], $this->comteleSends());
    }

    public function test_an_old_or_expired_code_never_goes_by_the_reserve(): void
    {
        $this->person();
        $this->ask();
        $this->statusIs('Undelivered');
        $first = Queue::pushed(FollowSmsCode::class)->sole();
        $this->travel(61)->seconds();
        $this->ask();
        app()->call([$first, 'handle']);
        $this->assertSame([], $this->comteleSends(), 'já há um código mais novo');
        $this->travel(6)->minutes();
        $this->follow();
        $this->assertSame([], $this->comteleSends(), 'o código venceu');
    }

    public function test_the_code_of_who_signs_and_the_codes_without_reserve_are_not_followed(): void
    {
        app(SmsService::class)->sendNow('signing_code', self::PHONE, ['codigo' => '482915']);
        config(['services.comtele.api_key' => null]);
        app(SmsService::class)->forget();
        app(SmsService::class)->sendNow('login_code', self::PHONE, ['codigo' => '482915', 'minutos' => '5']);
        Queue::assertNotPushed(FollowSmsCode::class);
    }

    public function test_a_reserve_without_balance_says_the_code_did_not_go(): void
    {
        $this->comteleBalance = 0.05;
        $this->smsMaisSend = fn () => Http::response('', 503);
        $this->assertStringContainsString('Não foi possível enviar o SMS agora', $this->refusal(fn () => app(SmsCodes::class)->send('login', $this->person(), self::PHONE)));
        $this->assertSame([], $this->comteleSends(), 'ela aceitaria o pedido, e o SMS não sairia');
        $this->assertSame('failed', SmsMessage::sole()->status);
        $this->assertSame(402, app(SmsProviders::class)->paused('comtele')['status']);
    }

    /** A SMS Mais ficou sem confirmação e a fila demorou: vale o prazo do código que saiu. */
    public function test_a_late_queue_never_sends_an_expired_code_again(): void
    {
        $this->person();
        $check = $this->unconfirmed(fn () => $this->ask());

        $this->travel(4)->minutes();
        $check();
        $this->assertCount(2, $this->smsTexts(), 'o provedor não recebeu e o código ainda vale: sai de novo');
        $this->travel(2)->minutes();
        $check();
        $this->assertCount(2, $this->smsTexts());
        $this->assertSame(['failed', 'O código venceu antes de sair.'], array_values(SmsMessage::sole()->only(['status', 'error'])));
    }

    /** A reserva por SMS do código do WhatsApp (WhatsAppCodes) vale 10 minutos e não 5. */
    public function test_a_late_queue_still_sends_the_whatsapp_code_that_is_valid(): void
    {
        $check = $this->unconfirmed(fn () => app(SmsService::class)->sendNow('login_code', self::PHONE, ['codigo' => '482915', 'minutos' => '10']));

        $this->travel(9)->minutes();
        $check();
        $this->assertCount(2, $this->smsTexts());
        $this->travel(2)->minutes();
        $check();
        $this->assertCount(2, $this->smsTexts());
        $this->assertSame('failed', SmsMessage::sole()->status);
    }

    /** Gerar o código aqui é o padrão, e ele não depende da chave da Comtele. */
    public function test_the_own_codes_are_the_default_and_do_not_need_the_comtele_key(): void
    {
        $this->assertSame(['domain' => 'app.odsign.com.br'], (require config_path('services.php'))['phone_otp']);
        config(['services.comtele.api_key' => null]);
        app(SmsService::class)->forget();
        $user = $this->person();
        $this->ask()->assertRedirect(route('login.code'))->assertSessionHasNoErrors();
        $this->get(route('login.code'))->assertInertia(fn ($p) => $p->where('ttl', 5)->missing('captcha'));
        $this->assertSame([], $this->comteleSends());
        $this->assertSame(["ODSign: seu código é {$this->lastSmsCode()}\n@app.odsign.com.br #{$this->lastSmsCode()}"], $this->smsTexts());
        $this->assertSame(['smsmais', false], [SmsMessage::sole()->provider, SmsMessage::sole()->usedFallback()]);
        $this->answer($this->lastSmsCode())->assertRedirect(route('home'));
        $this->assertAuthenticatedAs($user);
    }

    public function test_comtele_alone_is_enough_for_the_codes_and_for_nothing_else(): void
    {
        $this->onlyComtele();
        $sms = app(SmsService::class);
        foreach (PhoneOtpService::PURPOSES as $action) {
            $this->assertTrue($sms->ready($action), $action);
        }
        foreach (['signing_code', 'signing_invite', 'billing_reminder'] as $action) {
            $this->assertFalse($sms->ready($action), $action);
        }
        $this->assertSame(['comtele'], array_keys($sms->providers()->route('login_code')));
        $this->assertSame([], $sms->providers()->route());
    }

    // ---------------------------------------------------------------- o que não muda

    public function test_the_code_of_who_signs_and_the_notices_stay_with_sms_mais(): void
    {
        $user = $this->person();
        $envelope = Envelope::forceCreate(['account_id' => $user->account_id, 'sender_id' => $user->id, 'subject' => 'Contrato', 'status' => 'sent']);
        $r = Recipient::create(['envelope_id' => $envelope->id, 'type' => 'signer', 'name' => 'Beto Lima', 'phone' => self::PHONE, 'channel' => 'sms', 'auth_method' => 'sms', 'routing_order' => 1, 'status' => 'sent']);
        $codes = app(SmsCodes::class);
        $codes->send('signing', $r, self::PHONE, ['recipient_id' => $r->id]);
        $this->assertSame([], $this->comteleSends());
        $this->assertStringContainsString('para assinar', $this->smsTexts()[0]);
        $this->assertStringNotContainsString('@', $this->smsTexts()[0]);
        $this->assertSame([10, 5], [$codes->ttl('signing'), $codes->ttl('login')]);
        $signing = $this->lastSmsCode();

        // O código da conta no mesmo celular não derruba o da assinatura, nem espera por ele.
        $codes->send('login', $user, self::PHONE);
        $this->travel(6)->minutes();
        $this->assertNotNull($codes->verify('signing', $r, $signing)->consumed_at);
    }

    /** Cada código da conta tem o texto dele em Superadmin › SMS › Mensagens; a última linha entra sozinha. */
    public function test_the_superadmin_edits_the_text_of_each_code_of_the_account(): void
    {
        $user = $this->person();
        $name = SmsService::firstName($user->name);
        $this->actingAs(User::factory()->superadmin()->create());
        $save = fn (string $action, ?string $body) => $this->put(route('superadmin.sms.actions.update', $action), ['active' => true, 'body' => $body]);

        $save('login_code', 'Entre sem o número')->assertSessionHasErrors('body');
        $save('login_code', str_repeat('a', 130).' {{codigo}}')->assertSessionHasErrors('body');
        $save('login_code', '{{nome}}, seu código para entrar é {{codigo}}. Vale {{minutos}} minutos.')->assertSessionHasNoErrors();
        $save('password_reset', 'Nova senha: {{codigo}}')->assertSessionHasNoErrors();
        app(SmsService::class)->forget();

        $codes = app(SmsCodes::class);
        $codes->send('login', $user, self::PHONE);
        $code = $this->lastSmsCode();
        $this->assertSame("{$name}, seu código para entrar é {$code}. Vale 5 minutos.\n@app.odsign.com.br #{$code}", $this->smsTexts()[0]);
        $this->travel(2)->minutes();
        $codes->send('password', $user, self::PHONE);
        $this->assertStringStartsWith('Nova senha: ', $this->smsTexts()[1]);
        $this->travel(2)->minutes();
        $codes->send('phone', $user, self::PHONE);
        $this->assertStringStartsWith('ODSign: seu código é ', $this->smsTexts()[2]);

        $save('login_code', PhoneOtpService::TEXT)->assertSessionHasNoErrors();
        $this->assertNull(SmsAction::find('login_code')->body, 'texto igual ao padrão é guardado vazio');
    }

    public function test_the_domain_of_the_last_line_can_change_or_be_left_out(): void
    {
        $this->assertSame("{{app}}: seu código é {{codigo}}\n@app.odsign.com.br #{{codigo}}", PhoneOtpService::text());
        config(['services.phone_otp.domain' => 'exemplo.com.br']);
        $this->assertSame("{{app}}: seu código é {{codigo}}\n@exemplo.com.br #{{codigo}}", PhoneOtpService::text());
        foreach ([null, '', 'https://odsign.com.br', 'odsign.com.br #1', 'localhost'] as $invalid) {
            config(['services.phone_otp.domain' => $invalid]);
            $this->assertSame(PhoneOtpService::TEXT, PhoneOtpService::text());
        }
    }

    // ---------------------------------------------------------------- registros

    public function test_no_log_and_no_history_carries_the_code_even_when_the_provider_repeats_it(): void
    {
        $logs = [];
        Event::listen(MessageLogged::class, function (MessageLogged $e) use (&$logs) {
            $logs[] = $e->message.' '.json_encode($e->context, JSON_UNESCAPED_UNICODE);
        });
        $this->comteleSend = fn ($r) => Http::response(['hasError' => true, 'message' => "Conteúdo recusado: {$r['message']}", 'errors' => ["código {$this->codeIn($r['message'])} para {$r['receivers'][0]}"]], 400);
        $this->onlyComtele();
        $user = $this->person();
        $this->refusal(fn () => app(SmsCodes::class)->send('login', $user, self::PHONE));

        $code = $this->comteleCode();
        $message = SmsMessage::sole();
        $this->assertNotEmpty($logs);
        $this->assertStringContainsString('Conteúdo recusado', $message->attempts[0]['detail']);
        foreach ([...$logs, json_encode($message->getAttributes(), JSON_UNESCAPED_UNICODE)] as $text) {
            $this->assertStringNotContainsString($code, $text);
            $this->assertStringNotContainsString(self::COMTELE_KEY, $text);
        }
        foreach ($logs as $text) {
            $this->assertStringNotContainsString(self::PHONE, $text);
        }
        $this->assertSame('failed', $message->status);
    }

    // ---------------------------------------------------------------- apoio

    protected function person(array $extra = []): User
    {
        return User::factory()->create($extra + ['phone' => self::PHONE, 'phone_verified_at' => now(), 'last_login_at' => now()->subDay()]);
    }

    protected function ask(array $data = []): TestResponse
    {
        return $this->inertiaPost(route('login.phone'), $data + ['phone' => self::PHONE, 'channel' => 'sms', 'remember' => true]);
    }

    /**
     * Um código que a SMS Mais deixou sem confirmação, com a Comtele fora do ar. Devolve a conferência que a fila faz depois: a
     * consulta diz que ele não chegou ao provedor.
     */
    protected function unconfirmed(\Closure $send): \Closure
    {
        Queue::fake([SendSmsMessage::class, FollowSmsCode::class]);
        $this->comteleSend = fn () => Http::response('', 503);
        $this->smsMaisSend = fn () => Http::response('Gateway Timeout', 504);
        Http::fake(['smsmais.com/status*' => Http::response('Messages not found', 404)]);
        $send();
        $this->assertSame(['smsmais', 'uncertain'], array_values(SmsMessage::sole()->only(['provider', 'status'])));
        $job = Queue::pushed(SendSmsMessage::class)->sole();

        return function () use ($job) {
            try {
                app()->call([$job, 'handle']);
            } catch (SmsException) {
                // Sem confirmação de novo: a fila tentaria outra vez.
            }
        };
    }

    /** O que a SMS Mais responde à consulta da situação daqui em diante. */
    protected function statusIs(string $status): void
    {
        $this->status = $status;
    }

    /** Roda a última conferência marcada. */
    protected function follow(): void
    {
        app()->call([Queue::pushed(FollowSmsCode::class)->last(), 'handle']);
    }

    protected function answer(string $code): TestResponse
    {
        return $this->inertiaPost(route('login.code.verify'), ['code' => $code]);
    }

    protected function askInApp(array $data = []): TestResponse
    {
        return $this->postJson(route('mobile.auth.phone.code'), $data + ['phone' => self::PHONE, 'channel' => 'sms']);
    }

    protected function answerInApp(string $code): TestResponse
    {
        return $this->postJson(route('mobile.auth.phone.verify'), ['phone' => self::PHONE, 'code' => $code, 'device' => ['platform' => 'ios', 'name' => 'iPhone de Ana']]);
    }

    /** Um código errado. */
    protected function other(string $code): string
    {
        return $code === '000000' ? '111111' : '000000';
    }

    protected function codeIn(string $text): string
    {
        return preg_match('/\d{6}/', $text, $m) ? $m[0] : '';
    }

    /** A mensagem com que o pedido foi recusado. @param \Closure(): Model $call */
    protected function refusal(\Closure $call): string
    {
        try {
            $call();
        } catch (\RuntimeException $e) {
            return $e->getMessage();
        }

        return '';
    }

    /** A SMS Mais desligada: só a Comtele envia os códigos da conta. */
    protected function onlyComtele(): void
    {
        $sms = app(SmsService::class);
        $sms->providers()->save(['smsmais'], ['smsmais']);
        $sms->forget();
    }
}
