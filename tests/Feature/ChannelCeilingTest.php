<?php

namespace Tests\Feature;

use App\Models\ApiToken;
use App\Models\Plan;
use App\Models\SmsMessage;
use App\Models\User;
use App\Models\WhatsappMessage;
use App\Services\Sms\SmsService;
use Illuminate\Support\Carbon;
use Tests\Concerns\FakesSms;
use Tests\Concerns\RunsTheQueue;
use Tests\Concerns\SendsEnvelopes;
use Tests\TestCase;

/** Teto mensal de WhatsApp e SMS do plano (o do gratuito, 30 de cada): vale no envio, no reenvio, no lembrete, na API e no código. */
class ChannelCeilingTest extends TestCase
{
    use FakesSms, RunsTheQueue, SendsEnvelopes;

    protected User $sender;

    protected Plan $plan;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-10 15:00:00');
        $this->whatsappReady();
        $this->smsReady(['signing_invite', 'signing_reminder', 'signing_code']);
        $this->plan = Plan::factory()->create(['max_whatsapp_month' => 2, 'max_sms_month' => 2]);
        $this->sender = User::factory()->create(['phone_verified_at' => now()]);
        $this->sender->account->update(['plan_id' => $this->plan->id]);
        $this->sender = $this->sender->fresh();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    /** @return array{0: int, 1: int} mensagens que saíram de verdade por WhatsApp e SMS */
    protected function out(): array
    {
        return [$this->whatsappTexts()->count(), count($this->smsTexts())];
    }

    public function test_sending_resending_and_reminding_stop_at_the_ceiling(): void
    {
        foreach (['whatsapp' => 0, 'sms' => 1] as $channel => $i) {
            $person = fn (string $name) => $this->person($name, null, '(11) 98765-432'.random_int(0, 9), ['channel' => $channel]);
            $env = $this->sent($this->sender, [$person('Ana')], ['reminder_enabled' => true, 'reminder_after_days' => 1, 'reminder_every_days' => 1]);
            $ana = $env->recipients->first();
            Carbon::setTestNow(now()->addMinutes(6));
            $this->post(route('envelopes.resend', $env));
            $this->assertSame(2, $this->out()[$i], $channel);

            // Com o teto usado, nada mais sai: nem reenvio, nem lembrete, nem o automático.
            Carbon::setTestNow(now()->addMinutes(6));
            $this->post(route('envelopes.resend', $env))->assertSessionHas('error');
            $this->post(route('envelopes.recipients.remind', [$env, $ana]))->assertSessionHas('error');
            Carbon::setTestNow(now()->addDays(3));
            $this->artisan('envelopes:process-schedules');
            // Nem envelope novo, na tela e na API.
            $draft = $this->draft($this->sender);
            $this->sendFromScreen($draft, [$person('Bia')])->assertSessionHasErrors('envelope');
            $token = ApiToken::issue($this->sender, 'ERP')[1];
            $this->post('/api/v1/envelopes', ['subject' => 'Contrato', 'send' => true, 'files' => [$this->fixturePdf()], 'recipients' => [['name' => 'Bia', 'phone' => '11987654321', 'channel' => $channel, 'auth_method' => 'link']]], ['Authorization' => 'Bearer '.$token, 'Accept' => 'application/json'])->assertUnprocessable();
            $this->actingAs($this->sender);
            $this->assertSame(2, $this->out()[$i], $channel);
        }
        // No mês seguinte, volta.
        Carbon::setTestNow('2027-01-02 15:00:00');
        $this->sent($this->sender, [$this->person('Bia', null, '(11) 98765-4321')]);
        $this->assertSame(3, $this->out()[0]);
    }

    public function test_the_codes_of_an_envelope_need_to_fit_before_it_is_sent(): void
    {
        $people = [
            $this->person('Ana', null, '(11) 98765-4321', ['channel' => 'sms', 'auth_method' => 'sms', 'auth_methods' => ['sms']]),
            $this->person('Bia', 'bia@teste.test', '(11) 98765-4322', ['auth_method' => 'sms', 'auth_methods' => ['sms']]),
        ];
        // Um convite e dois códigos, com 2 SMS no mês.
        $draft = $this->draft($this->sender);
        $this->sendFromScreen($draft, $people)->assertSessionHasErrors(['envelope' => 'O limite mensal de SMS do seu plano não comporta os convites e os códigos deste envelope. Escolha outra forma de autenticação ou fale com o administrador da conta.']);
        $this->assertSame(['created', 0], [$draft->fresh()->status, SmsMessage::count()]);

        $this->plan->update(['max_sms_month' => 3]);
        $this->sendFromScreen($draft, $people)->assertSessionHasNoErrors();
        $this->assertSame('sent', $draft->fresh()->status);
    }

    public function test_who_is_signing_is_not_stuck_but_the_codes_also_have_a_ceiling(): void
    {
        $env = $this->sent($this->sender, [$this->person('Ana', 'ana@teste.test', '(11) 98765-4321', ['auth_method' => 'sms', 'auth_methods' => ['sms']])]);
        $this->plan->update(['max_sms_month' => 0]); // a cota acabou depois do envio
        $token = $this->tokenFrom($this->mailsTo('ana@teste.test')->last());
        auth()->logout();
        $this->post(route('signing.consent', $token));
        $ask = function () use ($token) {
            Carbon::setTestNow(now()->addMinutes(61)); // fora do intervalo e do limite por hora

            return $this->postJson(route('signing.token.send', $token));
        };
        for ($i = 1; $i <= SmsService::CODES_OVER_QUOTA; $i++) {
            $ask()->assertOk();
        }
        $ask()->assertUnprocessable()->assertJsonPath('message', 'Você já pediu muitos códigos para este documento. Fale com quem o enviou.');
        $this->assertCount(SmsService::CODES_OVER_QUOTA, $this->smsTexts());
        $this->assertSame(SmsService::CODES_OVER_QUOTA, SmsMessage::countingQuota($env->account_id)->count(), 'os códigos contam');
        $this->assertSame(0, WhatsappMessage::count());
    }
}
