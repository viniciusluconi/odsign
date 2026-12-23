<?php

namespace Tests\Feature;

use App\Mail\EnvelopeNotification;
use App\Models\Integration;
use App\Models\User;
use App\Services\IntegrationConfigurator;
use App\Services\Mail\MailApiNotSentException;
use App\Services\Mail\MailApiTransportException;
use App\Services\Mail\MailFailure;
use App\Services\Notifier;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mailer\Exception\UnexpectedResponseException;
use Tests\Concerns\RunsTheQueue;
use Tests\Concerns\SendsEnvelopes;
use Tests\TestCase;

/** E-mail na fila quando o provedor falha: o que é tentado de novo, o que termina na hora e por qual caminho sai. */
class MailDeliveryTest extends TestCase
{
    use RunsTheQueue, SendsEnvelopes;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        $this->useQueue();
    }

    /** SMTP numa porta fechada: a reserva fora do ar. */
    protected const SMTP_DOWN = ['host' => '127.0.0.1', 'port' => 9, 'encryption' => 'none', 'username' => 'u', 'password' => 'p'];

    /** @return list<array<string, mixed>> mensagens que chegaram à API da Hostinger */
    protected function viaApi(): array
    {
        return collect(Http::recorded())->map(fn ($pair) => $pair[0])->filter(fn (HttpRequest $r) => str_contains($r->url(), 'api.mail.hostinger.com'))->map->data()->values()->all();
    }

    public function test_short_outage_only_delays_the_email(): void
    {
        $this->freezeTime();
        $this->hostingerMail();
        $down = true;
        Http::fake(['api.mail.hostinger.com/*' => function () use (&$down) {
            return $down ? Http::response(['error' => 'Service Unavailable'], 503) : Http::response(null, 204);
        }]);
        app(Notifier::class)->plain('ana@teste.test', 'Convite', 'x', ['x']);
        $this->work();
        $this->assertCount(1, $this->viaApi(), 'uma tentativa, e a seguinte só depois do intervalo');

        $this->travel(61)->seconds();
        $down = false;
        $this->work();
        $this->assertCount(2, $this->viaApi());
        $this->assertSame([0, 0], [DB::table('jobs')->count(), DB::table('failed_jobs')->count()]);
    }

    public function test_long_outage_is_tried_for_hours_before_failing(): void
    {
        $this->freezeTime();
        $this->hostingerMail();
        Http::fake(['api.mail.hostinger.com/*' => Http::response(['error' => 'Service Unavailable'], 503)]);
        app(Notifier::class)->plain('ana@teste.test', 'Convite', 'x', ['x']);
        for ($minutes = 0; $minutes < 270; $minutes += 5) {
            $this->work();
            $this->travel(5)->minutes();
        }
        $this->assertCount(6, $this->viaApi());
        $this->assertSame([0, 1], [DB::table('jobs')->count(), DB::table('failed_jobs')->count()]);
    }

    /** Link que a pessoa espera na tela (senha, convite, novo e-mail): não saiu na hora, sai pela fila enquanto valer. */
    public function test_link_that_did_not_leave_right_away_goes_by_the_queue_while_it_is_valid(): void
    {
        $this->freezeTime();
        $this->hostingerMail();
        $down = true;
        Http::fake(['api.mail.hostinger.com/*' => function () use (&$down) {
            return $down ? Http::response(['error' => 'Service Unavailable'], 503) : Http::response(null, 204);
        }]);
        $user = User::factory()->create(['email' => 'ana@teste.test']);
        $user->sendPasswordResetNotification('primeiro');
        $this->travel(1)->minutes();
        $down = false;
        $this->work();
        $this->assertCount(2, $this->viaApi());

        $down = true;
        $user->sendPasswordResetNotification('segundo');
        $this->assertSame(1, DB::table('jobs')->count());
        $this->travel(61)->minutes();
        $down = false;
        $this->work();
        $this->assertCount(3, $this->viaApi(), 'o link vale por 60 minutos: depois disso, não sai');
        $this->assertSame([0, 0], [DB::table('jobs')->count(), DB::table('failed_jobs')->count()]);
    }

    /** Recusa da própria mensagem e envio sem resposta: a segunda tentativa daria a mesma recusa ou um e-mail em dobro. */
    public function test_refused_address_and_unconfirmed_send_are_tried_once(): void
    {
        $this->hostingerMail();
        $tried = [];
        Http::fake(['api.mail.hostinger.com/*' => function (HttpRequest $r) use (&$tried) {
            $tried[] = $r['subject'];

            return $r['subject'] === 'Recusado'
                ? Http::response(['error' => 'The to.0 field must be a valid email address.', 'code' => 'validation_failed'], 422)
                : throw new ConnectionException('cURL error 28: Operation timed out after 30001 milliseconds with 0 bytes received');
        }]);
        app(Notifier::class)->plain('ana@teste.test', 'Recusado', 'x', ['x']);
        app(Notifier::class)->plain('bia@teste.test', 'Sem resposta', 'x', ['x']);
        for ($i = 0; $i < 4; $i++) {
            $this->work();
            $this->travel(5)->hours();
        }
        $this->assertSame(['Recusado', 'Sem resposta'], $tried);
        $this->assertSame([0, 2], [DB::table('jobs')->count(), DB::table('failed_jobs')->count()]);
    }

    /** O convite leva o Reply-To de quem enviou, que a API não aceita: vai pelo SMTP. Os outros vão pela API. */
    public function test_invitation_goes_by_the_smtp_and_the_rest_by_the_api(): void
    {
        $this->hostingerMail(self::SMTP_DOWN);
        config(['mail.mailers.smtp' => ['transport' => 'array']]);
        Http::fake(['api.mail.hostinger.com/*' => Http::response(null, 204)]);
        $this->sent(User::factory()->create(['email' => 'joao@empresa.test']), [$this->person('Ana', 'ana@teste.test')]);
        app(Notifier::class)->plain('bia@teste.test', 'Aviso', 'x', ['x']);
        $this->work();

        $smtp = Mail::mailer('smtp')->getSymfonyTransport()->messages();
        $this->assertCount(1, $smtp);
        $this->assertSame('joao@empresa.test', $smtp[0]->getOriginalMessage()->getReplyTo()[0]->getAddress());
        $this->assertSame(['Aviso'], array_column($this->viaApi(), 'subject'));
    }

    public function test_smtp_out_does_not_hold_the_emails_the_api_can_send(): void
    {
        $this->hostingerMail(self::SMTP_DOWN);
        Http::fake(['api.mail.hostinger.com/*' => Http::response(null, 204)]);
        $this->sent(User::factory()->create(['email' => 'joao@empresa.test']), [$this->person('Ana', 'ana@teste.test')], ['subject' => 'Contrato']);
        app(Notifier::class)->plain('bia@teste.test', 'Aviso 1', 'x', ['x']);
        app(Notifier::class)->plain('caio@teste.test', 'Aviso 2', 'x', ['x']);
        $this->work();

        $this->assertSame(['Contrato', 'Aviso 1', 'Aviso 2'], array_column($this->viaApi(), 'subject'), 'o convite também sai, sem o Reply-To');
        $this->assertSame(0, DB::table('failed_jobs')->count());
    }

    /**
     * O e-mail que a versão anterior deixou na fila leva o nome do remetente de antes (`failover`), que de fábrica termina no arquivo
     * de log: o convite sumia, contado como entregue. Sai como os outros e, com tudo fora do ar, volta para a fila.
     */
    public function test_mail_queued_by_the_previous_version_never_ends_in_the_log_file(): void
    {
        $this->hostingerMail(self::SMTP_DOWN);
        $down = true;
        Http::fake(['api.mail.hostinger.com/*' => function () use (&$down) {
            return $down ? Http::response(['error' => 'Service Unavailable'], 503) : Http::response(null, 204);
        }]);
        Mail::mailer('failover')->to('ana@teste.test')->queue(new EnvelopeNotification('Convite', 'Título', ['x']));
        $this->work();
        $this->assertSame([1, 0], [DB::table('jobs')->count(), DB::table('failed_jobs')->count()], 'espera e tenta de novo');
        $down = false;
        $this->travel(5)->minutes();
        $this->work();
        $this->assertSame([0, 0], [DB::table('jobs')->count(), DB::table('failed_jobs')->count()]);
        $this->assertSame('Convite', array_column($this->viaApi(), 'subject')[1] ?? null);

        Integration::where('type', 'mail')->first()->update(['credentials' => ['driver' => 'smtp', 'host' => 'smtp.exemplo.test']]);
        app(IntegrationConfigurator::class)->apply();
        $this->assertSame(['smtp', 'smtp.exemplo.test'], [config('mail.mailers.failover.transport'), config('mail.mailers.failover.host')]);
    }

    /** Um endereço recusado entre os e-mails da versão anterior (a fila dela, ou Reprocessar todos) não leva os outros junto. */
    public function test_a_refused_address_queued_by_the_previous_version_does_not_hold_the_others(): void
    {
        $this->hostingerMail(self::SMTP_DOWN);
        Http::fake(['api.mail.hostinger.com/*' => fn (HttpRequest $r) => $r['to'][0] === 'recusado@teste.test'
            ? Http::response(['error' => 'The to.0 field must be a valid email address.', 'code' => 'validation_failed'], 422) : Http::response(null, 204)]);
        foreach (['recusado', 'bia', 'caio'] as $name) {
            Mail::mailer('failover')->to("{$name}@teste.test")->queue(new EnvelopeNotification("Convite {$name}", 'Título', ['x']));
        }
        $this->work();
        $this->assertSame(['Convite recusado', 'Convite bia', 'Convite caio'], array_column($this->viaApi(), 'subject'));
    }

    /** Token vencido, limite ou mensagem que só a API recusa: o SMTP de reserva entrega. */
    public function test_what_the_api_does_not_accept_goes_by_the_smtp(): void
    {
        $this->hostingerMail(self::SMTP_DOWN);
        config(['mail.mailers.smtp' => ['transport' => 'array']]);
        Http::fake(['api.mail.hostinger.com/*' => Http::sequence()->push(['error' => 'Unauthorized'], 401)->push(['error' => 'The displayName is invalid.'], 422)->push(['error' => 'down'], 503)]);
        foreach (['Token', 'Validação', 'Fora do ar'] as $subject) {
            app(Notifier::class)->plain('ana@teste.test', $subject, 'x', ['x']);
        }
        $this->work();
        $this->assertSame(['Token', 'Validação', 'Fora do ar'], Mail::mailer('smtp')->getSymfonyTransport()->messages()->map(fn ($m) => $m->getOriginalMessage()->getSubject())->all());
        $this->assertSame(0, DB::table('failed_jobs')->count());
    }

    /** A mensagem que pode ter saído por um caminho nunca vai pelo outro. */
    public function test_unconfirmed_send_never_goes_by_the_other_path(): void
    {
        $this->hostingerMail(self::SMTP_DOWN);
        config(['mail.mailers.smtp' => ['transport' => 'array']]);
        Http::fake(['api.mail.hostinger.com/*' => Http::response('Gateway Timeout', 504)]);
        app(Notifier::class)->plain('ana@teste.test', 'Aviso', 'x', ['x']);
        $this->work();
        $this->assertCount(0, Mail::mailer('smtp')->getSymfonyTransport()->messages());
        $this->assertSame(1, DB::table('failed_jobs')->count());
    }

    public function test_failures_are_told_apart(): void
    {
        $smtp = function (string $class, string $message, int $code, string $debug): TransportException {
            $e = new $class($message, $code);
            $e->appendDebug($debug);

            return $e;
        };
        $rcpt = "[2026-12-22T10:00:00.1+00:00] > RCPT TO:<ana@x.test>\r\n[2026-12-22T10:00:00.2+00:00] < %d\r\n[2026-12-22T10:00:00.3+00:00] > RSET\r\n";
        $data = "[2026-12-22T10:00:00.1+00:00] > DATA\r\n[2026-12-22T10:00:00.2+00:00] < 354 End data with <CR><LF>.<CR><LF>\r\n";
        $cases = [
            'endereço recusado pelo SMTP' => [$smtp(UnexpectedResponseException::class, 'Expected response code "250/251/252" but got code "550"', 550, sprintf($rcpt, 550)), MailFailure::ADDRESS, false],
            'caixa cheia agora' => [$smtp(UnexpectedResponseException::class, 'got code "452"', 452, sprintf($rcpt, 452)), MailFailure::SERVICE, true],
            'conexão caiu depois do DATA' => [$smtp(TransportException::class, 'Connection timed out.', 0, $data), MailFailure::UNCONFIRMED, false],
            'recusado depois do DATA' => [$smtp(UnexpectedResponseException::class, 'got code "451"', 451, $data."[2026-12-22T10:00:00.4+00:00] < 451 later\r\n"), MailFailure::SERVICE, true],
            'servidor fora do ar' => [$smtp(TransportException::class, 'Connection could not be established', 0, ''), MailFailure::SERVICE, true],
            'endereço recusado pela API' => [new MailApiNotSentException('Hostinger recusou o envio (422): The to.0 field must be a valid email address.', 422), MailFailure::ADDRESS, false],
            'assunto recusado pela API' => [new MailApiNotSentException('Hostinger recusou o envio (422): The subject is too long.', 422), MailFailure::SERVICE, false],
            'token recusado pela API' => [new MailApiNotSentException('Hostinger recusou o envio (401): Unauthorized', 401), MailFailure::SERVICE, true],
            'API sem resposta' => [new MailApiTransportException('A API não respondeu', false), MailFailure::UNCONFIRMED, false],
        ];
        foreach ($cases as $case => [$e, $kind, $retry]) {
            $this->assertSame([$kind, $retry], [MailFailure::kind($e), MailFailure::retryable($e)], $case);
        }
    }
}
