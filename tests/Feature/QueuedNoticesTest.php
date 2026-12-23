<?php

namespace Tests\Feature;

use App\Jobs\HandleWhatsAppSigningReply;
use App\Jobs\SendWhatsAppMessage;
use App\Jobs\SendWhatsAppSigningDocument;
use App\Models\AuditEvent;
use App\Models\Integration;
use App\Models\Payment;
use App\Models\Recipient;
use App\Models\SmsMessage;
use App\Models\User;
use App\Models\UserNotification;
use App\Models\WhatsappAction;
use App\Models\WhatsappMessage;
use App\Services\AuditLogger;
use App\Services\Sms\SmsCodes;
use App\Services\Sms\SmsService;
use App\Services\WhatsApp\Qr\QrConnection;
use App\Services\WhatsApp\WhatsAppService;
use App\Support\Trail;
use GuzzleHttp\Exception\ConnectException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\Concerns\FakesSms;
use Tests\Concerns\RunsTheQueue;
use Tests\Concerns\SendsEnvelopes;
use Tests\TestCase;

/**
 * Avisos que esperam na fila (número do WhatsApp fora do ar, provedor de e-mail fora, fila parada): na hora de sair, só vai o
 * que ainda vale, uma vez, e a trilha registra o envio quando o canal o aceita.
 */
class QueuedNoticesTest extends TestCase
{
    use FakesSms, RunsTheQueue, SendsEnvelopes;

    protected User $sender;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        $this->freezeTime();
        $this->useQueue();
        $this->sender = User::factory()->create(['name' => 'João Remetente']);
    }

    protected function number(string $status): void
    {
        app(QrConnection::class)->remember(['status' => $status]);
    }

    /** A fila anda por este tempo, de 5 em 5 minutos. */
    protected function workFor(int $minutes): void
    {
        for ($i = 0; $i <= $minutes; $i += 5) {
            $this->work();
            $this->travel(5)->minutes();
        }
    }

    /** @return list<string> ações da trilha sobre a pessoa, na ordem */
    protected function trail(Recipient $r): array
    {
        return AuditEvent::where('recipient_id', $r->id)->orderBy('id')->pluck('action')->all();
    }

    /** @return list<string> "endereço: assunto" de cada e-mail que saiu */
    protected function mails(): array
    {
        return collect(Http::recorded())->map(fn ($pair) => $pair[0])->filter(fn (HttpRequest $r) => str_contains($r->url(), 'api.mail.hostinger.com'))
            ->map(fn (HttpRequest $r) => (is_array($r['to'][0]) ? $r['to'][0]['address'] ?? $r['to'][0]['email'] : $r['to'][0]).': '.$r['subject'])->values()->all();
    }

    // ---------------------------------------------------------------- na hora de sair, o que perdeu o sentido fica

    public function test_invite_of_a_voided_envelope_does_not_leave(): void
    {
        $this->whatsappReady();
        $this->number('FAILED');
        $env = $this->sent($this->sender, [$this->person('Carlos Souza', null, '(11) 98765-4321')]);
        $this->work();
        $this->assertSame('queued', WhatsappMessage::first()->status);
        $this->post(route('envelopes.void', $env), ['reason' => 'Valor errado']);

        $this->number('WORKING');
        $this->workFor(60);
        $this->assertCount(0, $this->whatsappTexts());
        $this->assertSame(['canceled', 'Não saiu: o envelope foi anulado.'], [WhatsappMessage::first()->status, WhatsappMessage::first()->error]);
        $this->assertSame(0, WhatsappMessage::countingQuota($this->sender->account_id)->count(), 'e não conta na cota');
        $this->assertSame([], $this->trail($env->recipients->first()));
    }

    public function test_reminder_does_not_reach_who_already_signed(): void
    {
        $this->whatsappReady();
        $env = $this->sent($this->sender, [$this->person('Carlos Souza', null, '(11) 98765-4321'), $this->person('Bruna Lima', 'bruna@teste.test')]);
        $this->work();
        $carlos = $env->recipients->firstWhere('name', 'Carlos Souza');
        $this->travel(10)->minutes();
        $this->number('FAILED');
        $this->post(route('envelopes.recipients.remind', [$env, $carlos]))->assertSessionHasNoErrors();
        $this->signAs($this->tokenFromText($this->whatsappTexts()[0]));

        $this->number('WORKING');
        $this->workFor(60);
        $this->assertCount(1, $this->whatsappTexts());
    }

    /** SMS e e-mail seguem as mesmas regras. */
    public function test_sms_and_email_of_an_envelope_that_ended_do_not_leave(): void
    {
        $this->hostingerMail();
        Http::fake(['api.mail.hostinger.com/*' => Http::response(null, 204)]);
        $this->smsReady(['signing_invite', 'signing_reminder', 'envelope_completed']);
        $voided = $this->sent($this->sender, [$this->person('Ana', 'ana@teste.test'), $this->person('Bia', null, '(11) 98765-4321', ['channel' => 'sms'])], ['subject' => 'Anulado']);
        $this->post(route('envelopes.void', $voided), ['reason' => 'Valor errado']);
        $signed = $this->sent($this->sender, [$this->person('Caio', 'caio@teste.test')], ['subject' => 'Assinado']);
        $this->signAs($signed->recipients->first()->shareToken()); // pelo link copiado, com a fila parada
        $this->work();
        $this->assertSame('completed', $signed->fresh()->status);

        $this->assertNotContains('ana@teste.test: Anulado', $this->mails());
        $this->assertNotContains('caio@teste.test: Assinado', $this->mails());
        $this->assertContains('caio@teste.test: Concluído: Assinado', $this->mails());
        $this->assertSame([], $this->smsTexts());
        $this->assertSame('canceled', SmsMessage::first()->status);
    }

    /** Cinco dias de fila parada com o agendador rodando: a pessoa recebe um aviso, não um por dia. */
    public function test_notices_that_piled_up_do_not_arrive_all_at_once(): void
    {
        $this->startInTheMorning();
        $this->hostingerMail();
        Http::fake(['api.mail.hostinger.com/*' => Http::response(null, 204)]);
        $this->whatsappReady();
        $this->number('FAILED');
        $env = $this->sent($this->sender, [$this->person('Ana', 'ana@teste.test'), $this->person('Bia', null, '(11) 98765-4321')],
            ['reminder_enabled' => true, 'reminder_delay_days' => 1, 'reminder_frequency_days' => 1, 'expire_enabled' => true, 'expire_after_days' => 20]);
        for ($d = 0; $d < 5; $d++) {
            $this->travel(1)->days();
            $this->artisan('envelopes:process-schedules')->run();
        }
        $this->assertSame(3, $env->fresh()->reminders_sent);
        $this->number('WORKING');
        $this->workFor(60);
        $this->assertSame(['ana@teste.test: Contrato de teste'], $this->mails());
        $this->assertLessThanOrEqual(1, $this->whatsappTexts()->count());
        // A trilha registrou os lembretes por e-mail ao pôr na fila: registra também que não saíram.
        $ana = $env->recipients->firstWhere('name', 'Ana');
        $this->assertSame(['sent', 'reminder_sent', 'reminder_sent', 'reminder_sent', 'not_sent', 'not_sent', 'not_sent'], $this->trail($ana));
        $this->assertSame('Lembrete por e-mail a Ana [ana@teste.test] não saiu: outro aviso acabou de sair para a mesma pessoa', AuditEvent::where('action', 'not_sent')->first()->description);
    }

    /** Com o convite ainda esperando pelo número, o reenvio e o lembrete não põem outro na fila nem mandam a pessoa para o fim. */
    public function test_one_waiting_notice_per_person(): void
    {
        $this->whatsappReady();
        $this->number('FAILED');
        $env = $this->sent($this->sender, [$this->person('Bia', null, '(11) 98765-4321')]);
        $this->travel(10)->minutes();
        $this->post(route('envelopes.resend', $env));
        $this->travel(10)->minutes();
        $this->post(route('envelopes.recipients.remind', [$env, $env->recipients->first()]));
        $this->assertSame(1, WhatsappMessage::count());

        $this->number('WORKING');
        $this->workFor(60);
        $this->assertCount(1, $this->whatsappTexts());
        $this->assertSame(['sent', 'whatsapp_sent'], $this->trail($env->recipients->first()));
    }

    /** E-mail e celular na mesma pessoa (API): o lembrete sai pelos dois, e a trilha diz cada um. */
    public function test_person_with_both_channels_gets_both(): void
    {
        $this->startInTheMorning();
        $this->hostingerMail();
        Http::fake(['api.mail.hostinger.com/*' => Http::response(null, 204)]);
        $this->whatsappReady();
        $env = $this->sent($this->sender, [$this->person('Bia', 'bia@teste.test', '(11) 98765-4321', ['channel' => 'whatsapp'])], ['reminder_enabled' => true, 'reminder_delay_days' => 1]);
        $this->work();
        $this->travel(25)->hours();
        $this->artisan('envelopes:process-schedules')->run();
        $this->workFor(5);
        $this->assertSame(['bia@teste.test: Contrato de teste', 'bia@teste.test: Lembrete: Contrato de teste'], $this->mails());
        $this->assertCount(2, $this->whatsappTexts());
        $bia = $env->recipients->first();
        $this->assertSame(['sent', 'whatsapp_sent', 'reminder_sent', 'whatsapp_sent'], $this->trail($bia));
        $this->assertStringContainsString('via e-mail', Trail::describe(AuditEvent::where('recipient_id', $bia->id)->orderBy('id')->first(), $env));
    }

    public function test_correction_with_the_invite_still_in_the_queue(): void
    {
        $this->whatsappReady();
        $this->number('FAILED');
        $env = $this->sent($this->sender, [$this->person('Carlos Souza', null, '(11) 98765-4321')]);
        $r = $env->recipients->first();

        // Aberta e desistida: o convite que esperava sai do mesmo jeito.
        $this->post(route('envelopes.correct', $env))->assertSessionHasNoErrors();
        $this->number('WORKING');
        $this->workFor(30);
        $this->assertCount(0, $this->whatsappTexts(), 'em correção, o convite espera');
        $this->post(route('envelopes.correct.cancel', $env))->assertSessionHasNoErrors();
        $this->workFor(10);
        $this->assertCount(1, $this->whatsappTexts());

        // Com o celular trocado: só o número novo recebe.
        $this->number('FAILED');
        $this->travel(10)->minutes();
        $this->post(route('envelopes.resend', $env))->assertSessionHasNoErrors();
        $this->post(route('envelopes.correct', $env))->assertSessionHasNoErrors();
        $this->sendFromScreen($env->fresh(), $this->screenPayload($env, [$r->id => ['phone' => '(11) 91234-5678']]))->assertSessionHasNoErrors();
        $this->number('WORKING');
        $this->workFor(60);
        $this->assertCount(2, $this->whatsappTexts());
        $this->assertSame(['5511987654321', '5511912345678'], WhatsappMessage::where('status', 'accepted')->orderBy('id')->pluck('to')->all());
    }

    /** Código de verificação pelo SMS sem confirmação do provedor: conferido depois de vencido, não é mandado de novo. */
    public function test_expired_code_is_not_sent_again(): void
    {
        $answer = Http::response('Gateway Timeout', 504);
        Http::fake(['smsmais.com/status*' => Http::response('Messages not found', 404), 'smsmais.com/send' => function () use (&$answer) {
            return $answer;
        }]);
        $this->smsReady(['password_reset']);
        $user = User::factory()->create(['phone' => '5511987654321', 'phone_verified_at' => now()]);
        app(SmsCodes::class)->send('password', $user, $user->phone);
        $this->assertSame('uncertain', SmsMessage::first()->status);
        $this->travel(2)->hours();
        $this->work();
        $this->assertCount(1, $this->smsTexts());
        $this->assertSame(['failed', 'O código venceu antes de sair.'], [SmsMessage::first()->status, SmsMessage::first()->error]);
    }

    public function test_billing_sms_of_a_paid_invoice_does_not_leave(): void
    {
        $this->smsReady(['billing_overdue']);
        $payment = Payment::create(['account_id' => $this->sender->account_id, 'value' => 23.8, 'due_date' => now()->subDay(), 'status' => 'overdue', 'billing_type' => 'PIX']);
        $queue = fn () => app(SmsService::class)->queue('billing_overdue', '5511987654321', ['nome' => 'João', 'valor' => 'R$ 23,80', 'vencimento' => '21/12/2026', 'link' => 'https://exemplo.test/f'], ['account_id' => $payment->account_id, 'payment_id' => $payment->id]);
        $queue();
        $payment->update(['status' => 'received']);
        $this->work();
        $this->assertSame([], $this->smsTexts());
        $payment->update(['status' => 'overdue']);
        $queue();
        $this->work();
        $this->assertCount(1, $this->smsTexts());
    }

    // ---------------------------------------------------------------- a trilha diz o que aconteceu, quando aconteceu

    public function test_trail_records_the_send_when_whatsapp_accepts_it(): void
    {
        $this->whatsappReady();
        $this->number('FAILED');
        $env = $this->sent($this->sender, [$this->person('Carlos Souza', null, '(11) 98765-4321')]);
        $r = $env->recipients->first();
        $this->workFor(120);
        $this->assertSame([], $this->trail($r), 'nada saiu ainda');

        $this->number('WORKING');
        $this->workFor(15);
        $m = WhatsappMessage::first();
        $this->assertSame('accepted', $m->status);
        $events = AuditEvent::where('recipient_id', $r->id)->orderBy('id')->get();
        $this->assertSame(['Convite enviado a Carlos Souza [+55 11 98765-4321]', 'Convite enviado por WhatsApp a Carlos Souza [+55 11 •••••-4321]'], $events->pluck('description')->all());
        $this->assertTrue($events[1]->created_at->equalTo($m->sent_at));
        $this->assertSame(['Sistema', 'sistema', null], [$events[1]->actor_name, $events[1]->source, $events[1]->ip]);
    }

    public function test_trail_records_the_sms_only_when_the_provider_accepts_it(): void
    {
        $up = false;
        Http::fake(['smsmais.com/send' => function (HttpRequest $r) use (&$up) {
            return $up ? Http::response([['id' => 1, 'msg' => $r['messages'][0]['msg']]]) : Http::response(['error' => 'busy'], 503);
        }]);
        $this->smsReady(['signing_invite']);
        $env = $this->sent($this->sender, [$this->person('Bia', null, '(11) 98765-4321', ['channel' => 'sms'])]);
        $this->work();
        $this->assertSame([], $this->trail($env->recipients->first()));
        $up = true;
        $this->travel(1)->minutes();
        $this->work();
        $this->assertSame(['sent', 'sms_sent'], $this->trail($env->recipients->first()));
    }

    /** O número foi desconectado no meio do envelope: o convite do próximo espera e sai quando ele voltar. */
    public function test_invite_waits_while_the_number_is_disconnected(): void
    {
        $this->whatsappReady();
        $env = $this->sent($this->sender, [$this->person('Ana', 'ana@teste.test'), $this->person('Bruno', null, '(11) 98765-4321', ['routing_order' => 2])], ['signing_order_enabled' => true]);
        $this->number('MISSING');
        $this->signAs($env->recipients->firstWhere('name', 'Ana')->shareToken());
        $bruno = $env->recipients->firstWhere('name', 'Bruno');
        $this->workFor(60);
        $this->assertSame(['queued', []], [WhatsappMessage::first()->status, $this->trail($bruno)]);
        $this->number('WORKING');
        $this->workFor(15);
        $this->assertCount(1, $this->whatsappTexts());
        $this->assertSame(['sent', 'whatsapp_sent'], $this->trail($bruno));

        // O documento concluído também não some.
        $this->number('MISSING');
        $this->signAs($this->tokenFromText($this->whatsappTexts()[0]));
        $this->artisan('envelopes:process-schedules')->run();
        $this->work();
        $this->assertSame('completed', $env->fresh()->status);
        $this->assertNotContains('copy_sent', $this->trail($bruno));
        $this->number('WORKING');
        $this->workFor(15);
        $this->assertCount(2, $this->whatsappTexts());
        $this->assertContains('copy_sent', $this->trail($bruno));
    }

    /** Ação desligada (ou modelo pausado pela Meta) com o envelope em curso: o aviso fica registrado como falha. */
    public function test_notice_of_an_unavailable_channel_is_recorded_as_failed(): void
    {
        $this->whatsappReady();
        $this->smsReady(['signing_invite', 'signing_reminder']);
        $env = $this->sent($this->sender, [$this->person('Bruno', null, '(11) 98765-4321'), $this->person('Bia', null, '(11) 91234-5678', ['channel' => 'sms'])]);
        $this->work();
        WhatsappAction::query()->update(['active' => false]);
        DB::table('sms_actions')->update(['active' => false]);
        app(WhatsAppService::class)->forget();
        app(SmsService::class)->forget();
        $this->travel(10)->minutes();
        $this->post(route('envelopes.resend', $env))->assertSessionHas('error'); // UndeliveredNoticesTest: a tela diz por quê
        $this->work();

        foreach ([WhatsappMessage::class => 'Bruno', SmsMessage::class => 'Bia'] as $model => $name) {
            $last = $model::latest('id')->first();
            $this->assertSame('failed', $last->status, $name);
            $this->assertStringContainsString('está indisponível', $last->error);
            $this->assertNotContains('resent', $this->trail($env->recipients->firstWhere('name', $name)), $name);
        }
    }

    // ---------------------------------------------------------------- na fila, cifrado

    /** O link pessoal e o CPF só passam pela tabela da fila cifrados, em qualquer canal. */
    public function test_personal_data_in_the_queue_is_encrypted(): void
    {
        $this->hostingerMail();
        $this->whatsappReady();
        $this->smsReady(['signing_invite']);
        $env = $this->sent($this->sender, [$this->person('Ana', 'ana@teste.test'), $this->person('Bia', null, '(11) 91234-5678', ['channel' => 'sms']), $this->person('Caio', null, '(11) 98765-4321')]);
        SendWhatsAppMessage::dispatch(1, [['type' => 'button', 'parameters' => [['type' => 'text', 'text' => 'TokenPessoal']]]], 'acesse /s/TokenPessoal');
        SendWhatsAppSigningDocument::dispatch('request', $env->recipients[0]->id, 'TokenPessoal', 'invite');
        HandleWhatsAppSigningReply::dispatch(['kind' => 'flow', 'wamid' => 'x', 'context' => 'y', 'from' => '5511987654321', 'profile' => 'Caio', 'at' => 1, 'value' => ['cpf' => '52998224725']]);
        $payloads = DB::table('jobs')->pluck('payload');
        $this->assertCount(6, $payloads);
        foreach ($payloads as $payload) {
            $job = json_decode($payload, true);
            $this->assertDoesNotMatchRegularExpression('#/s/|/assinar/|TokenPessoal|52998224725|98765#', stripslashes($job['data']['command']), $job['displayName']);
        }
        $this->work();
        $this->assertCount(1, $this->whatsappTexts(), 'e o processo da fila lê normalmente');
    }

    // ---------------------------------------------------------------- nunca duas vezes

    /**
     * Quem envia (e-mail, SMS e WhatsApp) distingue a conexão que não abriu, que pode ser repetida, da resposta que não veio, com a
     * mensagem talvez já entregue, pela exceção do cliente HTTP. Num servidor de verdade: uma versão nova da biblioteca que junte
     * as duas faria o convite sair duas vezes.
     */
    public function test_a_lost_answer_is_not_a_connection_that_never_opened(): void
    {
        Http::allowStrayRequests(['http://127.0.0.1:*']);
        $server = stream_socket_server('tcp://127.0.0.1:0');
        $url = 'http://'.stream_socket_get_name($server, false);
        $reason = function () use ($url) {
            try {
                Http::connectTimeout(1)->timeout(1)->withOptions(['proxy' => ''])->post($url, ['a' => 1]);
            } catch (ConnectionException $e) {
                return $e->getPrevious() instanceof ConnectException;
            }
            $this->fail('Ninguém responde neste endereço.');
        };
        $this->assertFalse($reason(), 'recebeu o pedido e não respondeu');
        fclose($server);
        $this->assertTrue($reason(), 'ninguém atende');
    }

    /** O WhatsApp recebeu o pedido e não respondeu a tempo: a mensagem pode ter saído. */
    public function test_unanswered_whatsapp_is_not_sent_again(): void
    {
        $tries = 0;
        Http::fake(['waha:3000/api/sendText' => function () use (&$tries) {
            $tries++;
            throw new ConnectionException('cURL error 28: Operation timed out after 30001 milliseconds');
        }]);
        $this->whatsappReady();
        $env = $this->sent($this->sender, [$this->person('Carlos Souza', null, '(11) 98765-4321')]);
        $this->workFor(60);
        $this->assertSame(1, $tries);
        $this->assertSame('uncertain', WhatsappMessage::first()->status);
        $this->assertSame(1, WhatsappMessage::countingQuota($this->sender->account_id)->count());
        $this->assertSame([], $this->trail($env->recipients->first()));
        $this->assertSame([0, 0], [DB::table('jobs')->count(), DB::table('failed_jobs')->count()]);
    }

    /** Ela conta nos limites por hora e por dia, que protegem o número: o que pode ter saído pesa como o que saiu. */
    public function test_unconfirmed_message_counts_in_the_limits_of_the_number(): void
    {
        $tries = 0;
        Http::fake(['waha:3000/api/sendText' => function () use (&$tries) {
            $tries++;
            throw new ConnectionException('cURL error 28: Operation timed out after 30001 milliseconds');
        }]);
        $this->whatsappReady();
        $i = Integration::where('type', 'whatsapp_qr')->first();
        $i->update(['credentials' => ['hourly_limit' => 2, 'daily_limit' => 3] + $i->credentials]);
        app(QrConnection::class)->forget();
        $this->sent($this->sender, array_map(fn (int $n) => $this->person("Pessoa {$n}", null, "(11) 98765-432{$n}"), range(1, 5)));
        $this->workFor(50);
        $this->assertSame(2, $tries, 'por hora');
        $this->workFor(120);
        $this->assertSame(3, $tries, 'por dia');
        $this->assertSame([3, 2], [WhatsappMessage::where('status', 'uncertain')->count(), WhatsappMessage::where('status', 'queued')->count()]);
    }

    /** Resposta sem o ID da mensagem (vazia, a página de um intermediário): também pode ter saído, e quem enviou fica sabendo. */
    public function test_answer_without_the_message_id_is_not_a_confirmed_send(): void
    {
        [$tries, $answer] = [0, ''];
        Http::fake(['waha:3000/api/sendText' => function () use (&$tries, &$answer) {
            $tries++;

            return Http::response($answer, 201);
        }]);
        $this->whatsappReady();
        foreach (['', '<html>Em manutenção</html>', '[]', '{"id":null,"ack":0}', '{"id":{"fromMe":true}}'] as $i => $answer) {
            $env = $this->sent($this->sender, [$this->person('Carlos Souza', null, '(11) 98765-4321')]);
            $this->workFor(40);
            $m = WhatsappMessage::where('envelope_id', $env->id)->sole();
            $this->assertSame([$i + 1, 'uncertain', null, []], [$tries, $m->status, $m->wamid, $this->trail($env->recipients->first())], $answer);
            $this->artisan('notifications:sweep')->run();
            $bell = UserNotification::where('user_id', $this->sender->id)->where('type', 'envelope.delivery_failed')->where('subject_id', $env->id)->sole();
            $this->assertSame('unconfirmed', $bell->data['problem']);
        }
        $this->assertSame([0, 0], [DB::table('jobs')->count(), DB::table('failed_jobs')->count()]);
    }

    /** O mesmo na consulta do número: sem resposta que se entenda, nada saiu ainda, e o número não leva a culpa. */
    public function test_unreadable_answer_about_the_number_is_asked_again(): void
    {
        $page = true;
        Http::fake(['waha:3000/api/contacts/check-exists*' => function () use (&$page) {
            return $page ? Http::response('<html>Em manutenção</html>') : null;
        }]);
        $this->whatsappReady();
        $this->sent($this->sender, [$this->person('Carlos Souza', null, '(11) 98765-4321')]);
        $this->work();
        $this->assertSame(['queued', null], [WhatsappMessage::first()->status, WhatsappMessage::first()->error_code]);
        $page = false;
        $this->workFor(5);
        $this->assertSame('accepted', WhatsappMessage::first()->status);
        $this->assertCount(1, $this->whatsappTexts());
    }

    /** Aviso posto na fila antes desta versão, sem o tipo do aviso nem cifra: sai, e o envio fica uma vez só na trilha, que ela já registrava ao pôr na fila. */
    #[TestWith([false])]
    #[TestWith([true])]
    public function test_jobs_queued_by_the_previous_version_still_run(bool $recorded): void
    {
        $this->whatsappReady();
        $env = $this->sent($this->sender, [$this->person('Carlos Souza', null, '(11) 98765-4321')]);
        $row = DB::table('jobs')->first();
        $payload = json_decode($row->payload, true);
        $command = $payload['data']['command'];
        $job = unserialize(str_starts_with($command, 'O:') ? $command : decrypt($command));
        unset($job->notice);
        $payload['data']['command'] = serialize($job);
        DB::table('jobs')->where('id', $row->id)->update(['payload' => json_encode($payload)]);
        $r = $env->recipients->first();
        if ($recorded) {
            foreach (['sent', 'whatsapp_sent'] as $action) {
                app(AuditLogger::class)->log($env, $action, 'Convite enviado a Carlos Souza', $r);
            }
        }
        $this->travel(2)->hours();
        $this->work();
        $this->assertCount(1, $this->whatsappTexts());
        $this->assertSame(['sent', 'whatsapp_sent'], $this->trail($r));
        $this->assertSame(0, DB::table('failed_jobs')->count());
    }

    /** O documento concluído que a versão anterior pôs na fila e já tinha registrado: a trilha não o conta duas vezes. */
    public function test_completed_notice_queued_by_the_previous_version_is_recorded_once(): void
    {
        $this->whatsappReady();
        $env = $this->sent($this->sender, [$this->person('Bia', null, '(11) 98765-4321')]);
        $this->work();
        $this->travel(1)->hours();
        $this->signAs($this->tokenFromText($this->whatsappTexts()->last()));
        $this->number('FAILED'); // o aviso fica na fila
        $this->work();
        $row = DB::table('jobs')->where('payload', 'like', '%SendWhatsAppQrMessage%')->sole();
        $payload = json_decode($row->payload, true);
        $job = unserialize(decrypt($payload['data']['command']));
        unset($job->notice);
        $payload['data']['command'] = serialize($job);
        DB::table('jobs')->where('id', $row->id)->update(['payload' => json_encode($payload)]);
        app(AuditLogger::class)->log($env, 'copy_sent', 'Bia recebeu o documento concluído por WhatsApp', $r = $env->recipients->first());
        $this->number('WORKING');
        $this->travel(2)->hours();
        $this->work();
        $this->assertCount(2, $this->whatsappTexts());
        $this->assertSame(1, array_count_values($this->trail($r))['copy_sent']);
    }

    /** O SMS que ficou sem resposta e o provedor confirma depois de um Reenviar: os dois chegaram, e a trilha conta os dois. */
    public function test_a_send_confirmed_after_a_resend_is_also_recorded(): void
    {
        $silent = true;
        Http::fake([
            'smsmais.com/send' => function (HttpRequest $r) use (&$silent) {
                return $silent ? throw new ConnectionException('cURL error 28: Operation timed out after 15001 milliseconds')
                : Http::response([['id' => 1002, 'to' => $r['messages'][0]['destinations'][0]['to'], 'msg' => $r['messages'][0]['msg'], 'externalId' => $r['messages'][0]['id']]]);
            },
            'smsmais.com/*' => fn (HttpRequest $r) => str_ends_with($r->url(), '/send') ? null : throw new ConnectionException('cURL error 28: Operation timed out'),
        ]);
        $this->smsReady(['signing_invite']);
        $env = $this->sent($this->sender, [$this->person('Hugo', null, '(11) 98765-4321', ['channel' => 'sms'])]);
        $this->workFor(20);
        $first = SmsMessage::sole();
        $this->assertSame('uncertain', $first->status);
        $silent = false;
        $this->actingAs($this->sender)->post(route('envelopes.resend', $env));
        $this->work();
        $this->travel(5)->minutes();
        app(SmsService::class)->applyProviderStatus($first->fresh(), 'smsmais', 'Delivered', now());
        $this->assertSame(['resent', 'sms_sent', 'sent', 'sms_sent'], $this->trail($env->recipients->first()));
    }
}
