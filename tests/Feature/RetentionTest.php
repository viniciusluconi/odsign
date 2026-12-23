<?php

namespace Tests\Feature;

use App\Models\ActivityLog;
use App\Models\AuditEvent;
use App\Models\Envelope;
use App\Models\IdentityDocument;
use App\Models\Recipient;
use App\Models\SmsMessage;
use App\Models\User;
use App\Models\Webhook;
use App\Models\WhatsappMessage;
use App\Services\Identity\IdDocumentService;
use App\Services\Storage\DocumentStorage;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Por quanto tempo o ODSign guarda o que não é prova (docs/backup.md › Prazos de guarda, 23/12/2026). */
class RetentionTest extends TestCase
{
    protected User $sender;

    protected function setUp(): void
    {
        parent::setUp();
        $this->sender = User::factory()->create();
    }

    protected function envelope(string $status, ?string $changed): Envelope
    {
        $env = Envelope::withoutGlobalScopes()->forceCreate(['account_id' => $this->sender->account_id, 'sender_id' => $this->sender->id, 'subject' => 'Contrato', 'status' => $status, 'status_changed_at' => $changed]);
        AuditEvent::create(['envelope_id' => $env->id, 'action' => 'sent', 'description' => 'O envelope foi enviado', 'actor_name' => 'Sistema', 'source' => 'web', 'created_at' => now()->subYears(2)]);

        return $env;
    }

    /** Uma pessoa que já fotografou o documento. */
    protected function photographed(Envelope $env, string $status): IdentityDocument
    {
        $r = Recipient::create(['envelope_id' => $env->id, 'type' => 'signer', 'name' => 'Ana', 'email' => 'ana@teste.test', 'channel' => 'email', 'auth_method' => 'document', 'routing_order' => 1, 'status' => $status, 'signed_at' => in_array($status, ['signed', 'completed'], true) ? now()->subMonths(3) : null]);
        $path = app(DocumentStorage::class)->put("envelopes/{$env->account_id}/{$env->id}/id-{$r->id}.bin", Crypt::encryptString('foto'));

        return IdentityDocument::create(['envelope_id' => $env->id, 'recipient_id' => $r->id, 'side' => 'front', 'document_type' => 'cnh', 'path' => $path, 'sha256' => hash('sha256', 'foto'), 'width' => 900, 'height' => 570, 'bytes' => 4, 'analysis' => []]);
    }

    public function test_photos_of_who_did_not_sign_leave_thirty_days_after_the_envelope_ends(): void
    {
        $old = now()->subDays(IdDocumentService::UNSIGNED_DAYS)->subMinute()->toDateTimeString();
        $recent = now()->subDays(IdDocumentService::UNSIGNED_DAYS)->addHour()->toDateTimeString();
        $gone = [
            'quem recusou' => $this->photographed($this->envelope('declined', $old), 'declined'),
            'anulado antes de assinar' => $this->photographed($void = $this->envelope('voided', $old), 'delivered'),
            'vencido' => $this->photographed($this->envelope('expired', $old), 'sent'),
        ];
        $stays = [
            'quem assinou, no mesmo envelope anulado' => $this->photographed($void, 'signed'),
            'recusado há menos de 30 dias' => $this->photographed($this->envelope('declined', $recent), 'declined'),
            'concluído' => $this->photographed($this->envelope('completed', $old), 'completed'),
            'em curso' => $this->photographed($this->envelope('delivered', $old), 'delivered'),
            'em correção' => $this->photographed($this->envelope('correct', $old), 'delivered'),
        ];
        $events = AuditEvent::count();

        $this->artisan('identity:prune')->assertSuccessful();

        foreach ($gone as $who => $photo) {
            $this->assertModelMissing($photo);
            Storage::disk('local')->assertMissing($photo->path);
        }
        foreach ($stays as $who => $photo) {
            $this->assertModelExists($photo);
            $this->assertSame('foto', app(IdDocumentService::class)->read($photo), $who);
        }
        $this->assertSame($events, AuditEvent::count(), 'a trilha não muda');
        $this->actingAs($this->sender)->get(route('envelopes.show', $gone['quem recusou']->envelope_id))->assertOk()
            ->assertInertia(fn ($p) => $p->where('envelope.recipients.0.identity_documents', []));
    }

    /** A primeira execução encontra meses de fotos: um tanto por noite, com o total no log. */
    public function test_the_first_run_goes_in_batches_and_logs_the_total(): void
    {
        $env = $this->envelope('declined', now()->subMonths(4)->toDateTimeString());
        array_map(fn () => $this->photographed($env, 'delivered'), range(1, 5));
        $log = Log::spy();

        foreach ([[2, 3], [2, 1], [1, 0]] as [$erased, $left]) {
            $this->artisan('identity:prune', ['--limite' => 2])->assertSuccessful();
            $log->shouldHaveReceived('info')->with("Fotos de quem não assinou: {$erased} apagada(s), {$left} para as próximas noites.")->once();
            $this->assertSame($left, IdentityDocument::count());
        }
        $this->artisan('identity:prune')->expectsOutput('Fotos de quem não assinou: 0 apagada(s), 0 para as próximas noites.');
    }

    /** Armazenamento fora do ar: a foto continua no envelope, e nenhuma fica sem dono. */
    public function test_a_photo_whose_file_was_not_erased_keeps_its_record(): void
    {
        $photo = $this->photographed($this->envelope('declined', now()->subMonths(2)->toDateTimeString()), 'declined');
        $this->app->instance(DocumentStorage::class, new class extends DocumentStorage
        {
            public function delete(string $path): bool
            {
                return false;
            }
        });
        $this->artisan('identity:prune')->assertSuccessful();
        $this->assertModelExists($photo);
        $this->app->forgetInstance(DocumentStorage::class);
        $this->artisan('identity:prune')->assertSuccessful();
        $this->assertModelMissing($photo);
    }

    public function test_histories_have_a_term_and_the_proof_stays(): void
    {
        $done = $this->envelope('completed', now()->subYears(2)->toDateTimeString());
        $open = $this->envelope('sent', now()->subYears(2)->toDateTimeString());
        $hook = Webhook::create(['account_id' => $this->sender->account_id, 'url' => 'https://cliente.test/x', 'events' => Webhook::EVENTS, 'secret' => 'x', 'active' => true]);
        $at = fn ($model, $when) => tap($model)->forceFill(['created_at' => $when])->save();
        foreach ([now()->subDays(91), now()->subDays(89)] as $when) {
            $at($hook->deliveries()->create(['event' => 'envelope.sent', 'payload' => ['envelope' => ['id' => $done->id]]]), $when);
        }
        foreach ([SmsMessage::class, WhatsappMessage::class] as $model) {
            foreach ([[$done, 366], [null, 366], [$done, 364], [$open, 700]] as [$env, $days]) {
                $at($model::create(['account_id' => $this->sender->account_id, 'envelope_id' => $env?->id, 'action' => 'invitation', 'to' => '5511977776666', 'status' => 'delivered', 'counts_quota' => true]), now()->subDays($days));
            }
        }
        ActivityLog::query()->delete();
        foreach ([366, 364] as $days) {
            ActivityLog::create(['action' => 'login', 'user_id' => $this->sender->id, 'created_at' => now()->subDays($days)]);
        }

        $this->artisan('identity:prune')->assertSuccessful(); // o agendador só existe depois de um comando
        $cleanup = collect(app(Schedule::class)->events())->sole(fn (Event $e) => str_contains((string) $e->command, 'model:prune') && $e->expression === '10 4 * * *');
        preg_match_all("/--model='([^']+)'/", (string) $cleanup->command, $models);
        $this->artisan('model:prune', ['--model' => $models[1]])->assertSuccessful();

        $this->assertSame([now()->subDays(89)->toDateString()], $hook->deliveries()->get()->map(fn ($d) => $d->created_at->toDateString())->all());
        foreach ([SmsMessage::class, WhatsappMessage::class] as $model) {
            // A do último ano e, por mais antiga que seja, a do envelope ainda em curso.
            $this->assertSame([$done->id, $open->id], $model::orderBy('id')->pluck('envelope_id')->all());
        }
        $this->assertSame([now()->subDays(364)->toDateString()], ActivityLog::all()->map(fn ($l) => $l->created_at->toDateString())->all());
        $this->assertSame(2, AuditEvent::count(), 'a trilha dos envelopes não tem prazo');
        $this->assertCount(1, collect(app(Schedule::class)->events())->filter(fn (Event $e) => str_contains((string) $e->command, 'identity:prune')));
    }
}
