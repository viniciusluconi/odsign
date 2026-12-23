<?php

namespace Tests\Feature;

use App\Models\ApiToken;
use App\Models\Recipient;
use App\Models\User;
use App\Models\UserDevice;
use App\Models\WhatsappMessage;
use App\Services\EnvelopeService;
use App\Services\WhatsApp\Qr\QrConnection;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;
use Tests\Concerns\RunsTheQueue;
use Tests\Concerns\SendsEnvelopes;
use Tests\TestCase;

/** Reenviar e Lembrar: um aviso por pessoa a cada 5 minutos, na tela, na API e nos apps. */
class ResendIntervalTest extends TestCase
{
    use RunsTheQueue, SendsEnvelopes;

    protected User $sender;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        Carbon::setTestNow('2026-12-22 17:30:20'); // 14:30 em Brasília
        $this->sender = User::factory()->create();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_repeated_clicks_send_one_notice_and_say_when_to_try_again(): void
    {
        $this->whatsappReady();
        $env = $this->sent($this->sender, [$this->person('Bruno', null, '(11) 98765-4321'), $this->person('Ana', 'ana@teste.test')]);
        $bruno = $env->recipients->firstWhere('name', 'Bruno');
        $this->post(route('envelopes.resend', $env))->assertSessionHas('error', 'Bruno recebeu um aviso agora há pouco. Tente de novo a partir das 14:35.');
        $this->post(route('envelopes.recipients.remind', [$env, $bruno]))->assertSessionHas('error', 'Bruno recebeu um aviso agora há pouco. Tente de novo a partir das 14:35.');
        $this->assertCount(1, $this->whatsappTexts());

        Carbon::setTestNow('2026-12-22 17:35:00');
        for ($i = 0; $i < 10; $i++) {
            $this->post(route('envelopes.resend', $env));
            $this->post(route('envelopes.recipients.remind', [$env, $bruno]));
        }
        $this->assertCount(2, $this->whatsappTexts());
        $this->assertCount(2, $this->mailsTo('ana@teste.test'));
    }

    /** Corrigir e enviar avisa todos de novo: até 5 vezes por hora em cada envelope. A recusa não grava nada, e a tela guarda o que a pessoa mudou. */
    public function test_corrections_in_a_row_do_not_flood_who_signs(): void
    {
        $env = $this->sent($this->sender, [$this->person('Ana', 'ana@teste.test'), $this->person('Bia', 'bia@teste.test')]);
        $send = fn (string $subject, array $people = []) => $this->sendFromScreen($env, [...$this->screenPayload($env->fresh()), ...$people], ['subject' => $subject]);
        for ($i = 1; $i <= 5; $i++) {
            $this->travel(10)->seconds();
            $this->post(route('envelopes.correct', $env));
            $send("Contrato {$i}")->assertSessionHasNoErrors();
        }
        $this->assertSame([6, 6], [$this->mailsTo('ana@teste.test')->count(), $this->mailsTo('bia@teste.test')->count()]);

        $this->post(route('envelopes.correct', $env));
        $limit = 'Este envelope já teve 5 correções enviadas na última hora, e cada uma avisa todos de novo. Envie a partir das 15:31.';
        $send('Contrato 6', [$this->person('Caio', 'caio@teste.test')])->assertSessionHasErrors(['envelope' => $limit]);
        $this->assertSame(['correct', 'Contrato 5', 2, 6], [$env->fresh()->status, $env->fresh()->subject, $env->recipients()->count(), $this->mailsTo('ana@teste.test')->count()]);
        // Guardar e fechar continua valendo; só o envio espera.
        $this->put(route('envelopes.update', $env), ['subject' => 'Contrato 6', 'close' => true])->assertSessionHasNoErrors();
        $this->post(route('envelopes.send', $env))->assertSessionHasErrors(['envelope' => $limit]);

        Carbon::setTestNow('2026-12-22 18:31:00');
        $send('Contrato 6', [$this->person('Caio', 'caio@teste.test')])->assertSessionHasNoErrors();
        $this->assertSame(['sent', 7, 1], [$env->fresh()->status, $this->mailsTo('ana@teste.test')->count(), $this->mailsTo('caio@teste.test')->count()]);
        $trail = fn (string $action) => $env->auditEvents()->where('action', $action)->count();
        $this->assertSame([1, 0], [$trail('recipient_added'), $trail('recipient_removed')], 'o Caio entrou uma vez, e ninguém saiu');
    }

    /** Quem recebeu há pouco fica de fora; os outros recebem. O lembrete automático também conta. */
    public function test_only_who_was_not_reached_recently_receives(): void
    {
        $env = $this->sent($this->sender, [$this->person('Ana', 'ana@teste.test'), $this->person('Bia', 'bia@teste.test')]);
        $this->travel(1)->hours();
        $this->post(route('envelopes.recipients.remind', [$env, $env->recipients->firstWhere('name', 'Ana')]))->assertSessionHas('success');
        $this->travel(2)->minutes();
        $this->post(route('envelopes.resend', $env))->assertSessionHas('success');
        $this->assertSame([2, 2], [$this->mailsTo('ana@teste.test')->count(), $this->mailsTo('bia@teste.test')->count()]);

        $env->update(['last_reminder_at' => now()->addHour()]);
        $this->travel(62)->minutes();
        $this->post(route('envelopes.resend', $env))->assertSessionHas('error');
    }

    public function test_api_and_apps_answer_with_the_reason(): void
    {
        $env = $this->sent($this->sender, [$this->person('Ana', 'ana@teste.test')]);
        $reason = 'Ana recebeu um aviso agora há pouco. Tente de novo a partir das 14:35.';
        auth()->logout();
        [$token, $device] = ApiToken::issue($this->sender, 'App do celular (iPhone)', 'device');
        UserDevice::create(['user_id' => $this->sender->id, 'api_token_id' => $token->id, 'name' => 'iPhone']);
        [, $api] = ApiToken::issue($this->sender, 'teste');
        foreach (['/api/app' => $device, '/api/v1' => $api] as $base => $plain) {
            $this->app['auth']->forgetGuards();
            $this->withHeader('Authorization', "Bearer {$plain}")->postJson("{$base}/envelopes/{$env->id}/resend")->assertStatus(422)->assertJsonPath('errors.envelope.0', $reason);
        }
        $this->assertCount(1, $this->mailsTo('ana@teste.test'));
    }

    /** O aviso que não chegou não conta: corrigido o problema, dá para reenviar na hora. */
    public function test_notice_that_did_not_arrive_can_be_sent_again_right_away(): void
    {
        $this->whatsappReady();
        $env = $this->sent($this->sender, [$this->person('Bruno', null, '(11) 98765-4321')]);
        WhatsappMessage::where('envelope_id', $env->id)->update(['status' => 'failed']);
        $this->post(route('envelopes.resend', $env))->assertSessionHas('success');
        $this->assertCount(2, $this->whatsappTexts());

        $this->hostingerMail();
        $this->useQueue();
        Http::fake(['api.mail.hostinger.com/*' => Http::sequence()->push(['error' => 'The to.0 field must be a valid email address.'], 422)->push(null, 204)]);
        $mail = $this->sent($this->sender, [$this->person('Ana', 'ana@teste.test')]);
        $this->work();
        $this->post(route('envelopes.resend', $mail))->assertSessionHas('success');
        $this->work();
        $this->post(route('envelopes.resend', $mail))->assertSessionHas('error');
    }

    public function test_notice_still_in_the_queue_is_not_sent_again(): void
    {
        $this->whatsappReady();
        $this->useQueue();
        app(QrConnection::class)->remember(['status' => 'FAILED']);
        $env = $this->sent($this->sender, [$this->person('Bruno', null, '(11) 98765-4321')]);
        $this->travel(1)->hours();
        $this->post(route('envelopes.resend', $env))->assertSessionHas('error', 'O aviso de Bruno ainda está na fila por WhatsApp e sai sozinho, sem precisar reenviar.');
        $this->assertSame(1, WhatsappMessage::count());
    }

    /** Dois pedidos ao mesmo tempo, os dois com a hora antiga em mãos: sai um aviso. */
    public function test_two_requests_at_the_same_time_send_one_notice(): void
    {
        $env = $this->sent($this->sender, [$this->person('Ana', 'ana@teste.test')]);
        [$a, $b] = [Recipient::find($env->recipients[0]->id), Recipient::find($env->recipients[0]->id)];
        $this->travel(1)->hours();
        app(EnvelopeService::class)->remind($env, $a);
        try {
            app(EnvelopeService::class)->remind($env, $b);
            $this->fail('o segundo pedido não envia');
        } catch (ValidationException) {
        }
        $this->assertCount(2, $this->mailsTo('ana@teste.test'));
    }
}
