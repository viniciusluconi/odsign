<?php

namespace Tests\Feature;

use App\Models\AuditEvent;
use App\Models\Envelope;
use App\Models\EnvelopeBatch;
use App\Models\Recipient;
use App\Models\SmsMessage;
use App\Models\User;
use App\Models\UserNotification;
use App\Models\WhatsappAction;
use App\Models\WhatsappMessage;
use App\Services\Notifications\NotificationCatalog;
use App\Services\WhatsApp\MetaApiException;
use App\Services\WhatsApp\Qr\QrConnection;
use App\Services\WhatsApp\WhatsAppService;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;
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
        $waiting = 'O convite de “Proposta” ainda não saiu para Bruno e Bia | O envio por WhatsApp está parado. A mensagem sai sozinha quando ele voltar. Se tiver pressa, corrija a forma de envio ou copie o link de assinatura no envelope.';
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
        $this->assertSame(['Os convites do envio em massa “Alunos 2027” ainda não saíram | O envio por WhatsApp está parado. A mensagem sai sozinha quando ele voltar.'], $this->bell());
        $this->assertSame(route('batches.show', $batch, false), NotificationCatalog::present(UserNotification::where('user_id', $this->sender->id)->where('type', 'envelope.delivery_failed')->sole())['url']);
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
