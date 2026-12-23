<?php

namespace Tests\Feature;

use App\Jobs\SendWhatsAppQrMessage;
use App\Models\ApiToken;
use App\Models\AuditEvent;
use App\Models\Envelope;
use App\Models\EnvelopeBatch;
use App\Models\Plan;
use App\Models\Recipient;
use App\Models\SmsAction;
use App\Models\SmsMessage;
use App\Models\User;
use App\Models\UserDevice;
use App\Models\UserNotification;
use App\Models\WhatsappAction;
use App\Models\WhatsappMessage;
use App\Services\Notifications\NotificationCatalog;
use App\Services\Sms\SmsService;
use App\Services\WhatsApp\MetaApiException;
use App\Services\WhatsApp\Qr\QrConnection;
use App\Services\WhatsApp\WhatsAppService;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Queue\MaxAttemptsExceededException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\Concerns\FakesSms;
use Tests\Concerns\RunsTheQueue;
use Tests\Concerns\SendsEnvelopes;
use Tests\TestCase;

/** O convite, o lembrete ou o documento concluído não chegou, por qualquer canal: o remetente fica sabendo pelo sino, uma vez. */
class UndeliveredNoticesTest extends TestCase
{
    use FakesSms, RunsTheQueue, SendsEnvelopes;

    protected User $sender;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        $this->freezeTime();
        $this->useQueue();
        $this->sender = User::factory()->create();
    }

    /** @return list<string> "título | texto" dos avisos ao remetente, como o sino mostra, depois da varredura */
    protected function bell(): array
    {
        $this->artisan('notifications:sweep')->run();
        $this->artisan('notifications:sweep')->run();

        return UserNotification::where('user_id', $this->sender->id)->where('type', 'envelope.delivery_failed')->orderBy('id')->get()
            ->map(fn (UserNotification $n) => NotificationCatalog::present($n))->map(fn (array $n) => $n['title'].' | '.$n['body'])->all();
    }

    protected function number(string $status): void
    {
        app(QrConnection::class)->remember(['status' => $status]);
    }

    // ---------------------------------------------------------------- e-mail

    public function test_refused_address_reaches_the_sender_and_the_trail(): void
    {
        $this->hostingerMail();
        Http::fake(['api.mail.hostinger.com/*' => fn (HttpRequest $r) => str_contains(json_encode($r['to']), 'nao-existe')
            ? Http::response(['error' => 'The to.0 field must be a valid email address.', 'code' => 'validation_failed'], 422) : Http::response(null, 204)]);
        $env = $this->sent($this->sender, [$this->person('Ana', 'ana@nao-existe.test'), $this->person('Bia', 'bia@teste.test')], ['subject' => 'Proposta']);
        $this->work();
        $this->assertSame(['O convite de “Proposta” não chegou a Ana | Por e-mail: o endereço foi recusado. Confira o e-mail e corrija o destinatário no envelope.'], $this->bell());
        $n = UserNotification::where('user_id', $this->sender->id)->sole();
        $this->assertSame(['envelope', $env->id, null], [$n->subject_type, $n->subject_id, $n->read_at], 'acende o sino e abre o envelope');
        $trail = AuditEvent::where('recipient_id', $env->recipients->firstWhere('name', 'Ana')->id)->orderBy('id')->pluck('description', 'action')->all();
        $this->assertSame(['sent' => 'Convite enviado a Ana [ana@nao-existe.test]', 'delivery_failed' => 'Convite por e-mail não entregue a Ana [ana@nao-existe.test]: o endereço foi recusado'], $trail);

        // Corrigido o e-mail, o convite novo chega e nada mais é avisado.
        $this->post(route('envelopes.correct', $env));
        $this->sendFromScreen($env->fresh(), $this->screenPayload($env, [$env->recipients->firstWhere('name', 'Ana')->id => ['email' => 'ana@teste.test']]))->assertSessionHasNoErrors();
        $this->work();
        $this->assertCount(1, $this->bell());
    }

    /** Provedor fora do ar até a última tentativa, e o documento concluído, que não dá para reenviar. */
    public function test_email_that_never_left_reaches_the_sender(): void
    {
        $this->hostingerMail();
        $down = false;
        Http::fake(['api.mail.hostinger.com/*' => function () use (&$down) {
            return $down ? Http::response(['error' => 'Service Unavailable'], 503) : Http::response(null, 204);
        }]);
        $env = $this->sent($this->sender, [$this->person('Ana', 'ana@teste.test')], ['subject' => 'Proposta']);
        $this->work();
        $down = true;
        $this->signAs($env->recipients->first()->shareToken());
        for ($i = 0; $i < 54; $i++) {
            $this->work();
            $this->travel(5)->minutes();
        }
        $this->assertSame(['O documento concluído “Proposta” não chegou a Ana | Por e-mail: não conseguimos enviar agora. Baixe o documento no envelope e mande a essa pessoa.'], $this->bell());
    }

    public function test_nobody_is_told_about_a_notice_that_no_longer_matters(): void
    {
        $this->hostingerMail();
        Http::fake(['api.mail.hostinger.com/*' => Http::response(['error' => 'The to.0 field must be a valid email address.'], 422)]);
        $this->whatsappReady();
        $signed = $this->sent($this->sender, [$this->person('Ana', 'ana@teste.test'), $this->person('Bia', 'bia@teste.test')]);
        $failed = fn (Envelope $e, Recipient $r) => WhatsappMessage::create(['action' => 'signing_invite', 'to' => '5511987654321', 'account_id' => $e->account_id, 'recipient_id' => $r->id, 'envelope_id' => $e->id, 'status' => 'failed', 'failed_at' => now()]);
        [$ana, $bia] = [$signed->recipients->firstWhere('name', 'Ana'), $signed->recipients->firstWhere('name', 'Bia')];
        $this->signAs($ana->shareToken()); // pelo link copiado
        $failed($signed, $ana);
        $this->assertSame([], $this->bell(), 'a pessoa já assinou');

        // Outra mensagem tomou o lugar da que falhou.
        $failed($signed, $bia);
        WhatsappMessage::create(['action' => 'signing_reminder', 'to' => '5511987654321', 'account_id' => $signed->account_id, 'recipient_id' => $bia->id, 'envelope_id' => $signed->id, 'status' => 'delivered']);
        $this->assertSame([], $this->bell(), 'a seguinte chegou');

        // Em correção, o convite sai de novo com ela.
        $env = $this->sent($this->sender, [$this->person('Caio', 'caio@teste.test')]);
        $failed($env, $env->recipients->first());
        $this->post(route('envelopes.correct', $env));
        $this->assertSame([], $this->bell());
        $this->post(route('envelopes.void', $env), ['reason' => 'Valor errado']);
        $this->work();
        $this->assertNotContains('Caio', array_map(fn ($t) => preg_match('/Caio/', $t) ? 'Caio' : '', $this->bell()));
    }

    // ---------------------------------------------------------------- WhatsApp e SMS

    /** Quem enviou lê o que houve e o que fazer; o erro técnico fica no Superadmin. */
    public function test_reason_in_the_bell_is_for_the_sender(): void
    {
        $this->whatsappReady();
        $env = $this->sent($this->sender, [$this->person('Bruno', null, '(11) 98765-4321')], ['subject' => 'Proposta']);
        $number = 'este número não recebe mensagens. Confira o celular e corrija o destinatário no envelope.';
        $service = 'não conseguimos enviar agora. Reenvie mais tarde, corrija a forma de envio ou copie o link de assinatura no envelope.';
        $undelivered = 'a mensagem não foi entregue a este número. Confira o celular. Se estiver certo, corrija a forma de envio ou copie o link de assinatura no envelope.';
        $cases = [
            [WhatsappMessage::class, ['error_code' => '131026', 'error' => MetaApiException::describe(131026, 'Message undeliverable')], $number],
            [WhatsappMessage::class, ['provider' => 'qr', 'error_code' => 'no_whatsapp', 'error' => 'Este número não tem WhatsApp.'], $number],
            [WhatsappMessage::class, ['error_code' => '131049', 'error' => MetaApiException::describe(131049, 'Not delivered to maintain healthy ecosystem engagement')], $undelivered],
            [WhatsappMessage::class, ['error_code' => '132015', 'error' => MetaApiException::describe(132015, 'Template is paused')], $service],
            [WhatsappMessage::class, ['error_code' => '190', 'error' => MetaApiException::describe(190, 'Error validating access token')], $service],
            [WhatsappMessage::class, ['provider' => 'qr', 'error' => 'Sem resposta do WAHA (cURL error 28: Operation timed out for http://waha:3000/api/contacts/check-exists).'], $service],
            [WhatsappMessage::class, ['provider' => 'qr', 'error' => 'O envio demorou demais e foi cancelado.'], $service],
            [SmsMessage::class, ['provider_status' => 'Invalid', 'error' => 'Número de celular inválido.'], $number],
            [SmsMessage::class, ['provider_status' => 'optout', 'error' => 'SMS Mais: o número pediu para não receber SMS (descadastro na SMS Mais).'], 'a pessoa pediu para não receber mensagens. Corrija a forma de envio ou copie o link de assinatura no envelope e mande a ela.'],
            [SmsMessage::class, ['provider_status' => 'Undelivered', 'error' => 'A operadora não entregou o SMS (a SMS Mais não informa o motivo).'], $undelivered],
            [SmsMessage::class, ['error' => 'SMS Mais: saldo insuficiente na conta da SMS Mais (HTTP 402).'], $service],
        ];
        foreach ($cases as [$model, $failure, $expected]) {
            WhatsappMessage::query()->delete();
            SmsMessage::query()->delete();
            UserNotification::query()->delete();
            $model::create($failure + ['action' => 'signing_invite', 'to' => '5511987654321', 'account_id' => $env->account_id, 'recipient_id' => $env->recipients[0]->id, 'envelope_id' => $env->id, 'status' => 'failed', 'failed_at' => now()]);
            $by = $model === SmsMessage::class ? 'Por SMS' : 'Por WhatsApp';
            $this->assertSame(["O convite de “Proposta” não chegou a Bruno | {$by}: {$expected}"], $this->bell(), $failure['error']);
        }
    }

    /** A situação que a SMS Mais devolve na recusa diz se o problema é do número. */
    public function test_sms_refusal_keeps_the_status_of_the_provider(): void
    {
        Http::fake(['smsmais.com/send' => Http::response([['id' => 1, 'status' => 'optout']])]);
        $this->smsReady(['signing_invite']);
        $this->sent($this->sender, [$this->person('Bia', null, '(11) 98765-4321', ['channel' => 'sms'])], ['subject' => 'Proposta']);
        $this->work();
        $this->assertSame(['failed', 'optout'], [SmsMessage::first()->status, SmsMessage::first()->provider_status]);
        $this->assertStringContainsString('pediu para não receber', $this->bell()[0]);
    }

    public function test_unavailable_channel_reaches_the_sender(): void
    {
        $this->whatsappReady();
        $env = $this->sent($this->sender, [$this->person('Ana', 'ana@teste.test'), $this->person('Bruno', null, '(11) 98765-4321', ['routing_order' => 2])], ['subject' => 'Proposta', 'signing_order_enabled' => true]);
        WhatsappAction::query()->update(['active' => false]);
        app(WhatsAppService::class)->forget();
        $this->signAs($env->recipients->firstWhere('name', 'Ana')->shareToken());
        $this->work();
        $this->assertStringStartsWith('O convite de “Proposta” não chegou a Bruno | Por WhatsApp: não conseguimos enviar agora.', $this->bell()[0]);

        // O documento concluído também: não há o que reenviar.
        $this->signAs($env->recipients->firstWhere('name', 'Bruno')->shareToken());
        $this->work();
        $this->assertSame('completed', $env->fresh()->status);
        $this->assertSame('O documento concluído “Proposta” não chegou a Bruno | Por WhatsApp: não conseguimos enviar agora. Baixe o documento no envelope e mande a essa pessoa.', $this->bell()[1]);
    }

    // ---------------------------------------------------------------- parado na fila

    public function test_sender_knows_when_the_invite_is_still_waiting_for_the_number(): void
    {
        $this->whatsappReady();
        $this->number('FAILED');
        $env = $this->sent($this->sender, [$this->person('Bruno', null, '(11) 98765-4321'), $this->person('Bia', null, '(11) 91234-5678'),
            $this->person('Ana', 'ana@teste.test', '(11) 91111-2222', ['channel' => 'whatsapp'])], ['subject' => 'Proposta']); // a Ana já recebeu por e-mail
        $this->travel(25)->minutes();
        $this->work();
        $this->assertSame([], $this->bell());
        $this->travel(10)->minutes();
        $this->work();
        $waiting = 'O convite de “Proposta” ainda não saiu para Bruno e Bia | O envio por WhatsApp está parado. A mensagem sai sozinha se ele voltar em até 24 horas. Se tiver pressa, corrija a forma de envio ou copie o link de assinatura no envelope.';
        $this->assertSame([$waiting], $this->bell());
        $this->travel(3)->hours();
        $this->work();
        $this->assertSame([$waiting], $this->bell(), 'uma vez');

        // Um dia sem o número: o convite falha, e aí é uma pessoa por aviso.
        for ($i = 0; $i < 100; $i++) {
            $this->travel(15)->minutes();
            $this->work();
        }
        $this->assertSame(['failed', 'failed', 'failed'], WhatsappMessage::where('envelope_id', $env->id)->pluck('status')->all());
        $this->assertCount(4, $this->bell());
    }

    /** O número está no ar e a fila anda no ritmo dele: esperar a vez não é problema. */
    /** Número bloqueado até $hours horas à frente (463): o WAHA recusa o envio e diz até quando vale. */
    protected function blockedFor(int $hours): void
    {
        $until = now()->addHours($hours);
        Http::fake([
            'waha:3000/api/sendText' => fn () => $until->isFuture() ? Http::response(['exception' => ['message' => 'server returned error 463']], 500) : Http::response(['id' => 'true_x@c.us_MSG'.uniqid(), 'ack' => 1], 201),
            'waha:3000/api/*imelock*' => Http::response(['isActive' => true, 'timeEnforcementEnds' => $until->timestamp]),
        ]);
        $this->whatsappReady();
    }

    /** A fila e a varredura por este tempo, de 20 em 20 minutos. */
    protected function hours(int $hours): void
    {
        for ($i = 0; $i < $hours * 3; $i++) {
            $this->work();
            $this->artisan('notifications:sweep')->run();
            $this->travel(20)->minutes();
        }
    }

    /** O número só volta depois do prazo da mensagem: ela não promete sair sozinha, quem enviou sabe logo, e o Reenviar de mais tarde sai. */
    public function test_number_stopped_for_longer_than_the_message_waits(): void
    {
        $this->blockedFor(30);
        $env = $this->sent($this->sender, [$this->person('Bruno', null, '(11) 98765-4321')], ['subject' => 'Proposta']);
        $this->hours(1);
        $this->assertSame('failed', WhatsappMessage::sole()->status);
        $this->assertSame(['O convite de “Proposta” não chegou a Bruno | Por WhatsApp: não conseguimos enviar agora. Reenvie mais tarde, corrija a forma de envio ou copie o link de assinatura no envelope.'], $this->bell());

        $this->hours(7);
        // Agora faltam 22 horas: a mensagem nova espera.
        $this->post(route('envelopes.resend', $env))->assertSessionHas('success', 'O convite ainda não saiu para Bruno. O envio por WhatsApp está parado. A mensagem sai sozinha se ele voltar em até 24 horas.');
        $this->hours(26);
        $this->assertSame(['failed', 'accepted'], WhatsappMessage::orderBy('id')->pluck('status')->all(), 'quando o número volta, o reenviado sai');
    }

    /** Trocado para o e-mail durante o bloqueio, o convite chegou: a mensagem antiga que vence na fila não vira aviso de falha. */
    public function test_invite_moved_to_email_is_not_reported_when_the_old_message_expires(): void
    {
        $this->number('WORKING');
        $this->whatsappReady();
        $this->number('FAILED');
        $env = $this->sent($this->sender, [$this->person('Bruno', null, '(11) 98765-4321')], ['subject' => 'Proposta']);
        $this->hours(2);
        $this->assertCount(1, $this->bell(), 'ainda não saiu');
        $this->post(route('envelopes.correct', $env))->assertSessionHasNoErrors();
        $this->sendFromScreen($env->fresh(), $this->screenPayload($env, [$env->recipients[0]->id => ['channel' => 'email', 'email' => 'bruno@teste.test', 'phone' => null]]))->assertSessionHasNoErrors();
        $message = WhatsappMessage::sole();
        (new SendWhatsAppQrMessage($message->id, 'convite'))->failed(new MaxAttemptsExceededException);
        $this->assertSame('canceled', $message->fresh()->status);
        $this->assertCount(1, $this->bell());
    }

    /** Reenviar diz para corrigir a forma de envio, e a pessoa corrige na hora: a mensagem que falhou pelo canal antigo não vira aviso. */
    #[TestWith(['email'])]
    #[TestWith(['sms'])]
    public function test_invite_moved_to_another_channel_after_failing_is_not_reported(string $channel): void
    {
        $this->blockedFor(30);
        Http::fake(['smsmais.com/send' => fn (HttpRequest $r) => Http::response([['id' => 1001, 'to' => $r['messages'][0]['destinations'][0]['to'], 'msg' => $r['messages'][0]['msg'], 'externalId' => $r['messages'][0]['id']]])]);
        $this->smsReady(['signing_invite']);
        $env = $this->sent($this->sender, [$this->person('Bruno', null, '(11) 98765-4321')], ['subject' => 'Proposta']);
        $this->work();
        $this->assertSame('failed', WhatsappMessage::sole()->status);
        $this->post(route('envelopes.correct', $env))->assertSessionHasNoErrors();
        $this->travel(1)->minutes();
        $contact = $channel === 'email' ? ['email' => 'bruno@teste.test', 'phone' => null] : ['phone' => '(11) 98765-4321'];
        $this->sendFromScreen($env->fresh(), $this->screenPayload($env, [$env->recipients[0]->id => ['channel' => $channel] + $contact]))->assertSessionHasNoErrors();
        $this->hours(1);
        $this->assertSame(1, $channel === 'email' ? $this->mailsTo('bruno@teste.test')->count() : SmsMessage::where('status', 'accepted')->count());
        $this->assertSame([], $this->bell());
    }

    /** O convite falhou e, antes da varredura, a correção abriu e ficou dias aberta: ao desistir dela, a pessoa é chamada. */
    public function test_invite_that_failed_just_before_the_correction_goes_out_when_it_is_abandoned(): void
    {
        $this->blockedFor(30);
        $env = $this->sent($this->sender, [$this->person('Bruno', null, '(11) 98765-4321')], ['subject' => 'Proposta']);
        $this->work();
        $this->assertSame('failed', WhatsappMessage::sole()->status);
        $this->travel(2)->minutes();
        $this->post(route('envelopes.correct', $env))->assertSessionHasNoErrors();
        $this->travel(3)->days();
        $this->post(route('envelopes.correct.cancel', $env))->assertSessionHasNoErrors();
        $this->hours(1);
        $this->assertSame(['failed', 'accepted'], WhatsappMessage::orderBy('id')->pluck('status')->all());
        $this->assertSame([], $this->bell());
    }

    /** O convite venceu na fila com a correção aberta por dias: quem desiste dela chama a pessoa de novo. */
    #[TestWith(['whatsapp'])]
    #[TestWith(['sms'])]
    public function test_giving_up_a_long_correction_invites_who_was_left_out(string $channel): void
    {
        $down = true;
        $sent = 0;
        Http::fake(['smsmais.com/send' => function (HttpRequest $r) use (&$down, &$sent) {
            $sent += $down ? 0 : 1;

            return $down ? Http::response(['error' => 'busy'], 503) : Http::response([['id' => 1001, 'to' => $r['messages'][0]['destinations'][0]['to'], 'msg' => $r['messages'][0]['msg'], 'externalId' => $r['messages'][0]['id']]]);
        }]);
        $channel === 'sms' ? $this->smsReady(['signing_invite', 'signing_reminder', 'envelope_completed']) : $this->whatsappReady();
        $env = $this->sent($this->sender, [$this->person('Bruno', null, '(11) 98765-4321', ['channel' => $channel])], ['subject' => 'Proposta']);
        $this->post(route('envelopes.correct', $env))->assertSessionHasNoErrors();
        $this->hours(5);
        $down = false;
        $this->travel(3)->days();
        $this->hours(1);
        $this->post(route('envelopes.correct.cancel', $env))->assertSessionHasNoErrors();
        $this->hours(1);
        $this->assertSame(1, $channel === 'sms' ? $sent : $this->whatsappTexts()->count());
        $this->assertSame([], $this->bell());
    }

    public function test_queue_moving_at_the_pace_of_the_number_is_not_a_problem(): void
    {
        $this->whatsappReady();
        $this->sent($this->sender, [$this->person('Bruno', null, '(11) 98765-4321')]);
        $this->travel(40)->minutes();
        $this->assertSame([], $this->bell());

        // Caiu agora há pouco, no meio dos envios: ainda não é hora de avisar.
        WhatsappMessage::create(['action' => 'signing_invite', 'to' => '5511911112222', 'provider' => 'qr', 'status' => 'accepted', 'sent_at' => now()->subMinutes(5)]);
        $this->number('FAILED');
        $this->assertSame([], $this->bell());
        // A que ficou sem confirmação na queda não diz que a fila anda.
        WhatsappMessage::create(['action' => 'signing_invite', 'to' => '5511911113333', 'provider' => 'qr', 'status' => 'uncertain', 'sent_at' => now()]);
        $this->travel(26)->minutes();
        $this->assertCount(1, $this->bell());
    }

    public function test_bulk_send_waiting_for_the_number_is_one_notice(): void
    {
        $this->whatsappReady();
        $this->number('FAILED');
        $batch = new EnvelopeBatch(['name' => 'Alunos 2027', 'user_id' => $this->sender->id, 'status' => 'done', 'total' => 3, 'sent' => 3]);
        $batch->account_id = $this->sender->account_id;
        foreach (['Ana', 'Bia', 'Caio'] as $i => $name) {
            $env = $this->sent($this->sender, [$this->person($name, null, '(11) 98765-432'.$i)]);
            $batch->template_id ??= $env->id;
            $batch->save();
            Envelope::whereKey($env->id)->update(['batch_id' => $batch->id]);
        }
        $this->travel(35)->minutes();
        $this->work();
        $this->assertSame(['Os convites do envio em massa “Alunos 2027” ainda não saíram | O envio por WhatsApp está parado. A mensagem sai sozinha se ele voltar em até 24 horas.'], $this->bell());
        $this->assertSame(route('batches.show', $batch, false), NotificationCatalog::present(UserNotification::where('user_id', $this->sender->id)->where('type', 'envelope.delivery_failed')->sole())['url']);
    }

    // ---------------------------------------------------------------- na hora de lembrar e de reenviar

    /** @return array{0: string, 1: string} token da API v1 e do aparelho com o app do remetente */
    protected function tokens(): array
    {
        [$device, $app] = ApiToken::issue($this->sender, 'App do celular (iPhone)', 'device');
        UserDevice::create(['user_id' => $this->sender->id, 'api_token_id' => $device->id, 'name' => 'iPhone']);

        return [ApiToken::issue($this->sender, 'teste')[1], $app];
    }

    protected function resendByApi(string $base, string $token, Envelope $env): TestResponse
    {
        $this->app['auth']->forgetGuards();

        return $this->withHeader('Authorization', "Bearer {$token}")->postJson("{$base}/envelopes/{$env->id}/resend");
    }

    /** Com o número fora, o aviso espera na fila: quem clicou sabe que ele ainda não saiu, na tela, na API e nos apps. */
    public function test_reminding_while_the_number_is_down_says_that_it_goes_out_later(): void
    {
        $this->whatsappReady();
        $env = $this->sent($this->sender, [$this->person('Bruno', null, '(11) 98765-4321')], ['subject' => 'Proposta']);
        $this->work();
        $remind = fn () => $this->travel(10)->minutes() ?? $this->post(route('envelopes.recipients.remind', [$env, $env->recipients->first()]));
        $remind()->assertSessionHas('success', 'Lembrete enviado a Bruno.');
        $this->work();
        $stopped = 'O envio por WhatsApp está parado. A mensagem sai sozinha se ele voltar em até 24 horas.';
        $sent = 2;
        foreach (['FAILED', 'MISSING', 'UNREACHABLE', 'bloqueado'] as $down) {
            app(QrConnection::class)->remember($down === 'bloqueado' ? ['paused_until' => now()->addHours(2)->toIso8601String()] : ['status' => $down]);
            $remind()->assertSessionHas('success', "O lembrete ainda não saiu para Bruno. {$stopped}");
            $this->work();
            $this->assertCount($sent, $this->whatsappTexts());
            // Voltou: sai, como a tela disse.
            $this->number('WORKING');
            $this->travel(3)->hours();
            $this->work();
            $this->assertCount(++$sent, $this->whatsappTexts(), $down);
        }

        // Na API, a frase vem na resposta; os apps publicados só a mostram numa recusa.
        [$api, $app] = $this->tokens();
        $this->number('FAILED');
        $this->travel(10)->minutes();
        $this->resendByApi('/api/v1', $api, $env)->assertOk()->assertJsonPath('message', "O convite ainda não saiu para Bruno. {$stopped}");
        WhatsappMessage::where('status', 'queued')->delete();
        $this->travel(10)->minutes();
        $this->resendByApi('/api/app', $app, $env)->assertStatus(422)->assertJsonPath('errors.envelope.0', "O convite ainda não saiu para Bruno. {$stopped}");
        $this->assertSame(1, WhatsappMessage::where('status', 'queued')->count(), 'e ele está na fila');

        $this->number('WORKING');
        $this->travel(3)->hours();
        $this->work();
        $this->resendByApi('/api/v1', $api, $env)->assertOk()->assertJsonPath('message', 'Reenviado.');
        $this->travel(10)->minutes();
        $this->work();
        $this->resendByApi('/api/app', $app, $env)->assertOk()->assertJsonPath('message', 'Reenviado para quem ainda não assinou.');
    }

    /** O canal foi desligado ou a cota acabou: não sai, e a resposta é o motivo, com o que fazer. */
    public function test_reminding_through_a_channel_that_does_not_send_says_why(): void
    {
        $this->whatsappReady();
        $this->smsReady(['signing_invite', 'signing_reminder']);
        $plan = Plan::factory()->create(['max_whatsapp_month' => null, 'max_sms_month' => null]);
        $this->sender->account->update(['plan_id' => $plan->id]);
        $env = $this->sent($this->sender, [$this->person('Bruno', null, '(11) 98765-4321'), $this->person('Bia', null, '(11) 91234-5678', ['channel' => 'sms'])], ['subject' => 'Proposta']);
        $this->work();
        $service = 'não conseguimos enviar agora. Reenvie mais tarde, corrija a forma de envio ou copie o link de assinatura no envelope.';
        $quota = 'a cota mensal do plano acabou. Corrija a forma de envio para e-mail ou fale com o administrador da conta.';
        $off = function (bool $active): void {
            foreach ([WhatsappAction::class, SmsAction::class] as $model) {
                $model::query()->update(['active' => $active]);
            }
            app(WhatsAppService::class)->forget();
            app(SmsService::class)->forget();
        };
        foreach ([[$service, fn () => $off(false)], [$quota, fn () => $off(true) ?? $plan->update(['max_whatsapp_month' => 1, 'max_sms_month' => 1])]] as [$why, $break]) {
            $break();
            $this->travel(10)->minutes();
            foreach (['Bruno' => 'WhatsApp', 'Bia' => 'SMS'] as $name => $channel) {
                $this->post(route('envelopes.recipients.remind', [$env, $env->recipients->firstWhere('name', $name)]))
                    ->assertSessionHas('error', "O lembrete não saiu para {$name}. Por {$channel}: {$why}")->assertSessionMissing('success');
            }
            foreach (array_combine(['/api/v1', '/api/app'], $this->tokens()) as $base => $token) {
                $this->resendByApi($base, $token, $env)->assertStatus(422)->assertJsonPath('errors.envelope.0', "O convite não saiu para Bruno. Por WhatsApp: {$why} O convite não saiu para Bia. Por SMS: {$why}");
            }
        }
        $this->work();
        $this->assertSame([1, 1], [$this->whatsappTexts()->count(), count($this->smsTexts())], 'só o convite');
    }

    /** Reenviar a várias pessoas: a tela diz quem não recebe agora, e os outros recebem. */
    public function test_resending_names_who_does_not_receive_now(): void
    {
        $this->whatsappReady();
        $this->smsReady(['signing_invite']);
        $env = $this->sent($this->sender, [$this->person('Ana', 'ana@teste.test'), $this->person('Bruno', null, '(11) 98765-4321'), $this->person('Caio', null, '(11) 98765-4322'),
            $this->person('Bia', null, '(11) 91234-5678', ['channel' => 'sms']),
            $this->person('Duda', 'duda@teste.test', '(11) 91111-2222', ['channel' => 'whatsapp'])], ['subject' => 'Proposta']); // a Duda recebe também por e-mail
        // Entre um clique e outro, a fila anda no ritmo do número.
        $resend = function () use ($env) {
            for ($i = 0; $i < 10; $i++) {
                $this->work();
                $this->travel(1)->minutes();
            }

            return $this->post(route('envelopes.resend', $env));
        };
        $resend()->assertSessionHas('success', '"Proposta" foi reenviado aos destinatários.');
        $resend();
        $this->number('FAILED');
        WhatsappMessage::where('status', 'queued')->delete();
        $held = '"Proposta" foi reenviado, mas ainda não saiu para Bruno e Caio. O envio por WhatsApp está parado. A mensagem sai sozinha se ele voltar em até 24 horas.';
        $resend()->assertSessionHas('success', $held);
        $resend()->assertSessionHas('success', $held); // o de antes ainda está na fila

        SmsAction::query()->update(['active' => false]);
        app(SmsService::class)->forget();
        $resend()->assertSessionHas('success', "{$held} O convite não saiu para Bia. Por SMS: não conseguimos enviar agora. Reenvie mais tarde, corrija a forma de envio ou copie o link de assinatura no envelope.");
        $this->assertCount(6, $this->mailsTo('ana@teste.test'));
    }

    /** Quem nunca foi chamado (o processo caiu no meio dos convites), com o número fora: um convite só na fila, e a tela diz que ele espera. */
    #[TestWith(['envelopes.resend', '"Proposta" foi reenviado, mas ainda não saiu para Bruno.'])]
    #[TestWith(['envelopes.recipients.remind', 'O convite ainda não saiu para Bruno.'])]
    public function test_the_invite_that_never_left_also_waits_for_the_number(string $route, string $message): void
    {
        $this->whatsappReady();
        $env = $this->sent($this->sender, [$this->person('Ana', 'ana@teste.test'), $this->person('Bruno', null, '(11) 98765-4321')], ['subject' => 'Proposta']);
        $bruno = $env->recipients->firstWhere('name', 'Bruno');
        $bruno->forceFill(['status' => 'created', 'sent_at' => null, 'token_hash' => null])->save();
        DB::table('jobs')->delete();
        WhatsappMessage::query()->delete();
        $this->travel(10)->minutes();
        $this->number('FAILED');

        $this->post(route($route, str_ends_with($route, 'remind') ? [$env, $bruno] : $env))
            ->assertSessionHas('success', "{$message} O envio por WhatsApp está parado. A mensagem sai sozinha se ele voltar em até 24 horas.");
        $this->assertSame(['signing_invite'], WhatsappMessage::pluck('action')->all());
        $this->number('WORKING');
        $this->travel(3)->hours();
        $this->work();
        $this->assertCount(1, $this->whatsappTexts());
    }

    /** WhatsApp sem resposta do serviço: pode ter saído, mas ninguém confirmou. */
    public function test_unconfirmed_message_reaches_the_sender(): void
    {
        $this->whatsappReady();
        $env = $this->sent($this->sender, [$this->person('Bruno', null, '(11) 98765-4321')], ['subject' => 'Proposta']);
        WhatsappMessage::where('envelope_id', $env->id)->update(['status' => 'uncertain']);
        $this->assertSame([], $this->bell());
        $this->travel(31)->minutes();
        $this->assertSame(['O convite de “Proposta” pode não ter chegado a Bruno | Por WhatsApp: não recebemos a confirmação do envio. Se a pessoa não recebeu, reenvie pelo envelope.'], $this->bell());
    }
}
