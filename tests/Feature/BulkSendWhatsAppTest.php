<?php

namespace Tests\Feature;

use App\Jobs\SendWhatsAppQrMessage;
use App\Models\Envelope;
use App\Models\EnvelopeBatch;
use App\Models\Integration;
use App\Models\User;
use App\Models\WhatsappMessage;
use App\Services\BulkSend;
use App\Services\WhatsApp\Qr\QrConnection;
use App\Services\WhatsApp\Qr\QrSender;
use App\Services\WhatsApp\WhatsAppService;
use App\Support\Dates;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\Concerns\RunsTheQueue;
use Tests\Concerns\SendsEnvelopes;
use Tests\TestCase;

/**
 * Envio em massa com o WhatsApp por QR Code (decisão de 23/12/2026): quem tem e-mail recebe por ele, e o que sobra para o número,
 * que é um só para todas as contas, vai numa fila que nunca atrasa os outros avisos e continua no dia seguinte.
 */
class BulkSendWhatsAppTest extends TestCase
{
    use RunsTheQueue, SendsEnvelopes;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        $this->travelTo(Carbon::parse('2026-12-28 10:00', Dates::tz())->utc());
        $this->freezeTime();
        $this->whatsappReady();
        $this->limits(60, 400, 20);
    }

    protected function limits(int $hour, int $day, int $interval): void
    {
        $i = Integration::where('type', 'whatsapp_qr')->first();
        $i->update(['credentials' => ['min_interval' => $interval, 'hourly_limit' => $hour, 'daily_limit' => $day] + $i->credentials]);
        app(QrConnection::class)->forget();
    }

    protected function template(User $sender, array $person = []): Envelope
    {
        $this->actingAs($sender)->post(route('templates.store'))->assertRedirect();
        $tpl = Envelope::templates()->latest()->latest('id')->first();
        $this->postJson(route('documents.store', $tpl), ['files' => [$this->fixturePdf()]])->assertOk();
        $this->put(route('envelopes.update', $tpl), ['template_name' => 'Matrícula', 'subject' => 'Matrícula 2027', 'recipients' => [
            $person + ['type' => 'signer', 'role_name' => 'Aluno', 'name' => null, 'email' => null, 'routing_order' => 1, 'channel' => 'whatsapp', 'auth_method' => 'link', 'require_tax_id' => false, 'sign_as' => []],
        ], 'close' => true])->assertSessionHasNoErrors();

        return $tpl->fresh();
    }

    protected function queueMessages(int $n, bool $bulk, string $prefix = '55119800'): void
    {
        for ($i = 0; $i < $n; $i++) {
            app(WhatsAppService::class)->queue('signing_invite', $prefix.str_pad((string) $i, 5, '0', STR_PAD_LEFT), ['nome' => "Pessoa {$i}", 'documento' => 'Contrato', 'link' => 'abcdefghijk'], [], null, $bulk);
        }
    }

    /** Roda a fila, no relógio dela, até a hora pedida ou até acabar. */
    protected function runQueueUntil(?Carbon $end = null): void
    {
        while (($next = DB::table('jobs')->min('available_at')) && (! $end || $next <= $end->timestamp)) {
            $this->travelTo(Carbon::createFromTimestamp(max((int) $next, now()->timestamp)));
            $this->work();
        }
        $end && $this->travelTo($end);
    }

    public function test_who_has_an_email_in_the_sheet_gets_it_by_email(): void
    {
        $tpl = $this->template($sender = User::factory()->create());
        $csv = "Aluno - Nome;Aluno - E-mail;Aluno - Celular\nAna;ana@exemplo.com;(11) 98000-0001\nBia;;(11) 98000-0002\nCaio;;(11) 98000-0003\n";
        $preview = app(BulkSend::class)->parse($tpl, $csv, $sender->account);

        $this->assertSame(['email', 'whatsapp', 'whatsapp'], array_map(fn ($r) => $r['people'][0]['channel'], $preview['rows']));
        $this->assertSame(['2 convites vão pelo WhatsApp, aos poucos: até 30 por hora e 200 por dia. O que passar disso sai no dia seguinte. Devem sair em cerca de 1 hora. Quem tem e-mail na planilha recebe por e-mail.'], $preview['warnings']);

        // Só e-mail: nada a dizer. Muita gente: a conta é em dias.
        $this->assertSame([], app(BulkSend::class)->parse($tpl, "Aluno - Nome;Aluno - E-mail\nAna;ana@exemplo.com\n", $sender->account)['warnings']);
        $this->assertSame('cerca de 3 dias', app(QrSender::class)->bulkEstimate(500));
    }

    public function test_the_cloud_api_keeps_the_channel_of_the_template(): void
    {
        // Função que já recebe pelo WhatsApp no modelo, com o e-mail e o celular na linha.
        $tpl = $this->template($sender = User::factory()->create(), ['name' => 'Escola', 'phone' => '(11) 98000-0009']);
        $csv = "Aluno - Nome;Aluno - E-mail;Aluno - Celular\nAna;ana@exemplo.com;(11) 98000-0001\n";
        $this->assertSame('email', app(BulkSend::class)->parse($tpl, $csv, $sender->account)['rows'][0]['people'][0]['channel'], 'QR Code');
        $this->mock(WhatsAppService::class, function ($m) {
            $m->shouldReceive('senderOptions')->andReturn(['available' => true, 'invite' => true, 'reminder' => true, 'code' => true, 'limit' => null, 'used' => 0, 'remaining' => null]);
            $m->shouldReceive('qrMode')->andReturn(false);
            $m->shouldReceive('ready')->andReturn(true);
            $m->shouldIgnoreMissing();
        });
        $preview = app(BulkSend::class)->parse($tpl, $csv, $sender->account);
        $this->assertSame('whatsapp', $preview['rows'][0]['people'][0]['channel']);
        $this->assertSame([], $preview['warnings']);
    }

    public function test_a_batch_never_delays_the_notices_of_other_accounts(): void
    {
        $this->useQueue();
        $this->queueMessages(130, bulk: true);
        $this->assertSame(130, DB::table('jobs')->where('queue', 'slow')->count());
        // Duas horas depois, com o lote saindo: 25 convites de outra conta saem no ritmo de sempre, como se ele não existisse.
        $this->runQueueUntil(now()->addHours(2));
        $sent = WhatsappMessage::where('bulk', true)->where('status', 'accepted')->count();
        $this->assertGreaterThan(40, $sent);
        $this->assertLessThanOrEqual(60, $sent, 'no máximo metade do limite da hora');
        $start = now();
        $this->queueMessages(25, bulk: false, prefix: '55119700');
        $this->runQueueUntil(now()->addMinutes(20));
        $others = WhatsappMessage::where('bulk', false);
        $this->assertSame(25, (clone $others)->where('status', 'accepted')->count());
        $this->assertLessThan(18 * 60, $start->diffInSeconds(Carbon::parse((clone $others)->max('sent_at'))));
        $this->assertNull(app(QrSender::class)->blocked(), 'o código das duas etapas sai na hora');
        // Nenhum aviso do lote no meio dos outros.
        $this->assertLessThanOrEqual(1, WhatsappMessage::where('bulk', true)->whereBetween('sent_at', [$start, (clone $others)->max('sent_at')])->count());
        // E o lote termina, no ritmo dele.
        $this->runQueueUntil();
        $this->assertSame(130, WhatsappMessage::where('bulk', true)->where('status', 'accepted')->count());
    }

    public function test_what_passes_the_day_limit_leaves_on_the_next_day_in_daytime(): void
    {
        $this->useQueue();
        $this->limits(40, 60, 20);
        $this->travelTo(Carbon::parse('2026-12-28 18:00', Dates::tz())->utc());
        $this->queueMessages(70, bulk: true);
        $this->runQueueUntil();

        $this->assertSame(['accepted' => 70], WhatsappMessage::selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status')->map(fn ($n) => (int) $n)->all());
        $at = WhatsappMessage::orderBy('sent_at')->pluck('sent_at')->map(fn ($d) => Carbon::parse($d));
        for ($i = 30; $i < 70; $i++) {
            $this->assertGreaterThanOrEqual(86400, abs($at[$i - 30]->diffInSeconds($at[$i])), 'nunca mais que 30 em 24 horas');
        }
        // O primeiro que ficou para depois não sai de madrugada, nem 24 horas depois do limite, que cairia à noite.
        $this->assertSame('29/12 18', Dates::local($at[30])->format('d/m H'));
        $this->assertGreaterThanOrEqual(8, (int) Dates::local($at[45])->format('H'));
    }

    public function test_an_invite_waits_days_and_the_reminders_count_from_when_it_left(): void
    {
        $this->useQueue();
        $sender = User::factory()->create();
        $tpl = $this->template($sender);
        $bulk = app(BulkSend::class);
        $preview = $bulk->parse($tpl, "Aluno - Nome;Aluno - Celular\nBia;(11) 98000-0002\nCaio;(11) 98000-0003\n", $sender->account);
        $batch = $bulk->create($tpl, $sender, $bulk->remember($tpl, $sender, $preview));
        app(QrConnection::class)->remember(['status' => 'FAILED']);
        $this->work();

        $this->assertSame([true, true], WhatsappMessage::orderBy('id')->pluck('bulk')->all());
        $this->assertSame('done', EnvelopeBatch::withoutGlobalScopes()->find($batch->id)->status);
        $this->get(route('batches.show', $batch))->assertInertia(fn ($p) => $p->where('batch.whatsapp', 'Faltam sair 2 convites pelo WhatsApp. Eles vão aos poucos: até 30 por hora e 200 por dia. O que passar disso sai no dia seguinte. Não precisa enviar de novo.'));

        // Três dias depois, o número volta: os dois saem (antes, venciam em 24 horas).
        $this->runQueueUntil(now()->addDays(3));
        $this->artisan('envelopes:process-schedules');
        app(QrConnection::class)->remember(['status' => 'WORKING']);
        $this->runQueueUntil(now()->addHours(2));
        $this->assertSame(['accepted', 'accepted'], WhatsappMessage::orderBy('id')->pluck('status')->all());
        $env = Envelope::withoutGlobalScopes()->where('batch_id', $batch->id)->with('recipients')->first();
        $this->assertGreaterThan($env->sent_at->addDays(2)->timestamp, $env->recipients[0]->sent_at->timestamp);
        $this->assertSame(0, (int) $env->reminders_sent);
        $this->get(route('batches.show', $batch))->assertInertia(fn ($p) => $p->where('batch.whatsapp', null));

        // Reenviar, no envelope, é de uma pessoa só: não espera o lote.
        $this->travel(1)->hours();
        $this->actingAs($sender)->post(route('envelopes.resend', $env))->assertSessionHasNoErrors();
        $this->assertFalse((bool) WhatsappMessage::latest('id')->first()->bulk);
        // Os lembretes automáticos do lote vão juntos, e por isso na fila dele.
        $this->travel(4)->days();
        $env->update(['reminder_enabled' => true, 'reminder_delay_days' => 1, 'reminder_max' => 3]);
        $this->runQueueUntil(now());
        $this->artisan('envelopes:process-schedules');
        $last = WhatsappMessage::where('envelope_id', $env->id)->latest('id')->first();
        $this->assertSame(['signing_reminder', true], [$last->action, $last->bulk]);
    }

    /** O trabalho posto na fila pela versão anterior, sem os dados novos, continua saindo. */
    public function test_a_job_queued_by_the_previous_version_still_runs(): void
    {
        $message = WhatsappMessage::create(['action' => 'signing_invite', 'to' => '5511980000001', 'provider' => 'qr', 'status' => 'queued']);
        $old = str_replace(':9:"waitHours";i:24;', '', $raw = serialize(new SendWhatsAppQrMessage($message->id, 'Olá')));
        $old = preg_replace_callback('/^(O:\d+:"[^"]+":)(\d+)/', fn ($m) => $m[1].($m[2] - 1), str_replace('s:9:"waitHours";i:24;', '', $raw));
        $job = unserialize($old);
        $this->assertFalse((new \ReflectionProperty($job, 'waitHours'))->isInitialized($job));
        $job->handle(app(QrSender::class));
        $this->assertSame('accepted', $message->fresh()->status);
    }
}
