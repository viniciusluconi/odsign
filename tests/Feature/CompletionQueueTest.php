<?php

namespace Tests\Feature;

use App\Jobs\AnnounceCompletion;
use App\Jobs\CompleteEnvelope;
use App\Models\AuditEvent;
use App\Models\Envelope;
use App\Models\User;
use App\Models\UserNotification;
use App\Models\WhatsappMessage;
use App\Services\CompletionService;
use App\Services\EnvelopeService;
use App\Services\Proofs\ProofManager;
use App\Services\WebhookDispatcher;
use App\Services\WhatsApp\Qr\QrConnection;
use App\Support\Queues;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\TestWith;
use ReflectionClass;
use ReflectionParameter;
use Tests\Concerns\RunsTheQueue;
use Tests\Concerns\SendsEnvelopes;
use Tests\Feature\Proofs\InteractsWithProofs;
use Tests\TestCase;

/** A conclusão do envelope sai pela fila: quem assina não espera, nada se perde no meio e um envelope não segura os outros. */
class CompletionQueueTest extends TestCase
{
    use InteractsWithProofs, RunsTheQueue, SendsEnvelopes;

    protected function setUp(): void
    {
        parent::setUp();
        $this->useQueue();
    }

    /** Envelope com todos já assinados, com a conclusão ainda na fila. */
    protected function signed(int $people = 1, array $extra = []): Envelope
    {
        $env = $this->sent(User::factory()->create(['email' => 'remetente@teste.test']), array_map(fn (int $i) => $this->person("Pessoa {$i}", "p{$i}@teste.test"), range(1, $people)), $extra);
        for ($i = 1; $i <= $people; $i++) {
            $this->signAs($this->tokenFrom($this->mailsTo("p{$i}@teste.test")->first()));
        }

        return $env->fresh();
    }

    /** @return Collection<int, mixed> avisos de documento concluído para um endereço */
    protected function completedMails(string $email): Collection
    {
        return $this->mailsTo($email)->filter(fn ($m) => str_starts_with($m->mailSubject, 'Concluído'));
    }

    /** @param  class-string  $job */
    protected function queued(string $job): int
    {
        return DB::table('jobs')->where('payload', 'like', '%'.class_basename($job).'%')->count();
    }

    public function test_the_last_signature_answers_at_once_and_the_queue_completes(): void
    {
        $env = $this->signed();

        $this->assertContains($env->status, Envelope::SIGNABLE);
        $this->assertSame(1, $this->queued(CompleteEnvelope::class));
        $this->assertSame('finalizing', $this->pageState($this->tokenFrom($this->mailsTo('p1@teste.test')->first())));
        $this->assertCount(0, $this->completedMails('p1@teste.test'));

        $this->work();

        $this->assertSame('completed', $env->fresh()->status);
        $this->assertCount(1, $this->completedMails('p1@teste.test'));
        $this->assertCount(1, $this->completedMails('remetente@teste.test'));
        $this->assertSame(1, AuditEvent::where('envelope_id', $env->id)->where('action', 'completed')->count());
    }

    public function test_a_process_that_dies_right_after_the_completion_does_not_lose_the_notices(): void
    {
        $env = $this->signed(3);
        DB::table('jobs')->delete();
        $this->mock(ProofManager::class)->shouldReceive('register')->once()->shouldReceive('dispatch')->once()->andThrow(new \RuntimeException('processo encerrado'));
        rescue(fn () => app(CompletionService::class)->complete($env), report: false);

        $this->assertSame('completed', $env->fresh()->status);
        $this->assertSame(1, $this->queued(AnnounceCompletion::class), 'o aviso entra na fila na mesma transação');

        $this->work();
        foreach (['p1@teste.test', 'p2@teste.test', 'p3@teste.test', 'remetente@teste.test'] as $email) {
            $this->assertCount(1, $this->completedMails($email), $email);
        }
    }

    public function test_repeating_the_notices_after_a_failure_does_not_notify_twice(): void
    {
        $env = $this->signed(3);
        $webhooks = $this->mock(WebhookDispatcher::class);
        $webhooks->shouldReceive('envelope')->once()->andThrow(new \RuntimeException('banco recusou'));
        $webhooks->shouldReceive('envelope')->once();
        app()->forgetInstance(CompletionService::class);
        $this->work();
        $this->assertSame('completed', $env->fresh()->status);

        $this->travel(5)->minutes();
        $this->work();

        foreach (['p1@teste.test', 'p2@teste.test', 'p3@teste.test', 'remetente@teste.test'] as $email) {
            $this->assertCount(1, $this->completedMails($email), $email);
        }
        $this->assertSame(0, DB::table('jobs')->count());
        $this->assertSame(0, DB::table('failed_jobs')->count());
    }

    /** Quem só recebe pelo celular entra na trilha quando a mensagem sai: com o número fora do ar, a repetição não põe a segunda na fila. */
    public function test_repeating_the_notices_does_not_queue_a_second_message_to_the_phone(): void
    {
        $this->whatsappReady();
        $env = $this->sent(User::factory()->create(['email' => 'remetente@teste.test']), [$this->person('Ana', null, '(11) 98765-4321'), $this->person('Bia', null, '(11) 98765-4322')]);
        $this->work();
        $this->travel(1)->minutes();
        $this->work();
        foreach ($this->whatsappTexts() as $text) {
            $this->signAs($this->tokenFromText($text));
        }
        app(QrConnection::class)->remember(['status' => 'FAILED']);
        $webhooks = $this->mock(WebhookDispatcher::class);
        $webhooks->shouldReceive('envelope')->twice()->andThrow(new \RuntimeException('banco recusou'));
        $webhooks->shouldReceive('envelope')->once();
        app()->forgetInstance(CompletionService::class);
        foreach ([0, 1, 3] as $minutes) {
            $this->travel($minutes)->minutes();
            $this->work();
        }
        $this->assertSame('completed', $env->fresh()->status);
        $notices = fn () => WhatsappMessage::where('action', 'envelope_completed')->pluck('status', 'recipient_id')->all();
        $this->assertSame(2, WhatsappMessage::where('action', 'envelope_completed')->count());
        $this->assertSame(['queued'], array_values(array_unique($notices())));

        app(QrConnection::class)->remember(['status' => 'WORKING']);
        for ($i = 0; $i < 10; $i++) {
            $this->travel(2)->minutes();
            $this->work();
        }
        $this->assertSame(['accepted', 'accepted'], array_values($notices()));
        $this->assertCount(1, $this->completedMails('remetente@teste.test'));
        // O link que saiu na mensagem abre o documento.
        foreach ($this->whatsappTexts()->slice(-2) as $text) {
            $this->assertSame('completed', $this->pageState($this->tokenFromText($text)));
        }
    }

    /** Assinado nos últimos segundos do prazo, com a fila concluindo depois da meia-noite: não expira, e o link em que a pessoa está mostra o documento. */
    #[TestWith([false])]
    #[TestWith([true])]
    public function test_who_signs_at_the_last_minute_sees_the_document(bool $shared): void
    {
        $this->travelTo(Carbon::parse('2026-12-20 14:00', 'America/Sao_Paulo'));
        $env = $this->sent(User::factory()->create(), [$this->person('Ana', 'ana@teste.test')], ['expire_enabled' => true, 'expire_after_days' => 3]);
        $token = $shared ? $env->recipients->first()->shareToken() : $this->tokenFrom($this->mailsTo('ana@teste.test')->first());
        $this->travelTo(Carbon::parse('2026-12-23 23:59:30', 'America/Sao_Paulo'));
        $this->signAs($token);
        $this->assertSame('finalizing', $this->pageState($token));

        $this->travelTo(Carbon::parse('2026-12-24 00:00:05', 'America/Sao_Paulo'));
        $this->assertFalse(app(EnvelopeService::class)->expire($env), 'a rotina que leu o envelope antes da última assinatura');
        $this->assertSame('finalizing', $this->pageState($token), 'a página se atualiza sozinha enquanto a fila não conclui');
        $this->work();
        $this->assertSame('completed', $env->fresh()->status);
        $this->assertSame('completed', $this->pageState($token));
    }

    /** Quem não recebe um link novo ao concluir: quem enviou e também assina, e a segunda pessoa com o mesmo e-mail. O do convite, vencido, volta a valer. */
    public function test_every_signer_opens_the_completed_document_by_the_invitation(): void
    {
        $this->travelTo(Carbon::parse('2026-12-20 14:00', 'America/Sao_Paulo'));
        $rui = User::factory()->create(['name' => 'Rui', 'email' => 'rui@teste.test']);
        $people = [$this->person('Rui', 'rui@teste.test'), $this->person('Ana', 'casa@teste.test'), $this->person('Bia', 'casa@teste.test'), $this->person('Caio', 'caio@teste.test')];
        $env = $this->sent($rui, $people, ['expire_enabled' => true, 'expire_after_days' => 3]);
        $tokens = [...$this->mailsTo('rui@teste.test'), ...$this->mailsTo('casa@teste.test')];
        $tokens = array_map(fn ($mail) => $this->tokenFrom($mail), $tokens);
        array_map(fn (string $token) => $this->signAs($token), $tokens);
        $this->travel(1)->days();
        // O prazo foi prorrogado numa correção: os links de quem já assinou guardam a validade de antes.
        $this->actingAs($rui)->post(route('envelopes.correct', $env))->assertSessionHasNoErrors();
        $this->sendFromScreen($env->fresh(), $this->screenPayload($env->fresh()), ['expire_enabled' => true, 'expire_after_days' => 30])->assertSessionHasNoErrors();
        $this->travel(9)->days();
        $this->signAs($this->tokenFrom($this->mailsTo('caio@teste.test')->last()));
        $this->work();
        $this->assertSame('completed', $env->fresh()->status);
        $this->assertSame(['completed', 'completed', 'completed'], array_map(fn (string $token) => $this->pageState($token), $tokens));
    }

    public function test_an_envelope_that_does_not_complete_never_holds_the_others(): void
    {
        $broken = $this->signed();
        Storage::disk('local')->delete($broken->documents()->value('pdf_path'));
        DB::table('jobs')->delete();
        $late = $this->sent(User::factory()->create(), [$this->person('Bruno', 'bruno@teste.test')], ['expire_enabled' => true, 'expire_after_days' => 1]);
        DB::table('jobs')->delete();
        $this->travel(3)->days();

        // Duas voltas da rotina: o pedido é um só, e quem conclui é a fila.
        $this->artisan('envelopes:process-schedules')->assertSuccessful();
        $this->artisan('envelopes:process-schedules')->assertSuccessful();

        $this->assertSame('expired', $late->fresh()->status);
        $this->assertSame(1, $this->queued(CompleteEnvelope::class));

        for ($i = 0; $i < 6; $i++) {
            $this->work();
            $this->travel(11)->minutes();
        }
        $this->assertContains($broken->fresh()->status, Envelope::SIGNABLE);
        $this->assertSame(1, DB::table('failed_jobs')->count(), 'as tentativas acabam, e a equipe é avisada pela varredura de jobs com falha');
    }

    public function test_the_document_waits_for_the_certificate_authority_before_going_out_without_the_seal(): void
    {
        $this->setUpProofs();
        config(['queue.default' => 'sync']);
        $team = $this->enableProofIntegrations(freetsa: false);
        $this->useQueue();
        $env = $this->signed();
        $this->pkiOverrides = ['*' => ['', 503]];
        cache()->flush();

        $this->work();
        $this->assertContains($env->fresh()->status, Envelope::SIGNABLE, 'a autoridade fora do ar por um momento só atrasa a conclusão');

        for ($i = 0; $i < 3; $i++) {
            $this->travel(11)->minutes();
            $this->work();
        }
        $this->assertSame('completed', $env->fresh()->status);
        $this->assertFalse(AuditEvent::where('envelope_id', $env->id)->where('action', 'document_sealed')->exists());
        $this->assertSame('selo do documento', UserNotification::where('user_id', $team->id)->where('type', 'platform.proof_failed')->first()?->data['kind'], 'a equipe fica sabendo');
    }

    public function test_workers_never_repeat_a_job_that_is_still_running(): void
    {
        $longest = 0;
        foreach (File::files(app_path('Jobs')) as $file) {
            $class = 'App\\Jobs\\'.$file->getFilenameWithoutExtension();
            if (is_subclass_of($class, ShouldQueue::class)) {
                $job = new ReflectionClass($class);
                $timeout = $job->getDefaultProperties()['timeout'] ?? null;
                if ($timeout === null && $job->hasProperty('timeout')) {
                    // Calculado ao criar o job, a partir da configuração.
                    $timeout = $job->newInstanceArgs(array_map(fn (ReflectionParameter $p) => (string) $p->getType() === 'int' ? 1 : '1',
                        array_filter($job->getConstructor()->getParameters(), fn (ReflectionParameter $p) => ! $p->isOptional())))->timeout;
                }
                $this->assertNotNull($timeout, "{$class} diz quanto pode demorar: sem isso, o worker o interrompe em 60 segundos");
                $longest = max($longest, $timeout);
            }
        }
        $this->assertLessThan(config('queue.connections.database.retry_after'), $longest);

        $compose = File::get(base_path('docker-compose.yml'));
        preg_match('/^  queue: &queue\n(?:(?!^  \S).*\n)*?    stop_grace_period: (\d+)s$/m', $compose, $grace);
        $this->assertGreaterThan($longest, (int) ($grace[1] ?? 0), 'parar o contêiner espera o trabalho em andamento');
        preg_match_all('/queue:work --queue=(\S+)/', $compose, $workers);
        // Um dos processos nunca pega trabalho demorado: códigos e convites não esperam por ele. O outro atende todas as filas, na
        // ordem em que App\Support\Queues as traz: os códigos por SMS na frente, nos dois, e os webhooks por último.
        $rest = array_diff(array_values((new ReflectionClass(Queues::class))->getConstants()), [Queues::CODES]);
        $this->assertContains(implode(',', [Queues::CODES, 'default', ...$rest]), $workers[1]);
        $this->assertContains('codes,default,slow,webhooks', $workers[1]);
        $this->assertContains('codes,default', $workers[1]);
    }
}
