<?php

namespace Tests\Feature;

use App\Mail\EnvelopeNotification;
use App\Models\AuditEvent;
use App\Models\Envelope;
use App\Models\Integration;
use App\Models\Recipient;
use App\Models\Setting;
use App\Models\User;
use App\Services\CompletionService;
use App\Services\EnvelopeService;
use App\Services\IntegrationConfigurator;
use App\Services\SigningService;
use App\Support\Branding;
use App\Support\Dates;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

/** Integração de e-mail (SMTP/SES): sempre com Mail::fake ou mock, nunca um servidor real. */
class MailNotificationTest extends TestCase
{
    /** 1x1 PNG transparente */
    protected const PNG = 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==';

    protected const APP_URL = 'https://odsign.exemplo';

    protected function setUp(): void
    {
        parent::setUp();
        // Os links dos e-mails vêm do APP_URL; as requisições abaixo chegam com um X-Forwarded-Host forjado.
        config(['app.url' => self::APP_URL]);
    }

    /** @param  array<int, array<string, mixed>>  $recipients */
    protected function sentEnvelope(User $sender, array $recipients, bool $order = true, array $settings = []): Envelope
    {
        $this->actingAs($sender)->post(route('envelopes.store'))->assertRedirect();
        $env = Envelope::latest()->latest('id')->first();
        $this->postJson(route('documents.store', $env), ['files' => [$this->fixturePdf()]])->assertOk();
        $this->put(route('envelopes.update', $env), [
            'subject' => 'Contrato de e-mail',
            'message' => 'Por favor, assine.',
            'signing_order_enabled' => $order,
            'recipients' => $recipients,
        ])->assertSessionHasNoErrors();
        $env->refresh()->load(['documents', 'recipients']);
        $fields = $env->recipients->whereIn('type', ['signer', 'in_person_signer'])->map(fn (Recipient $r) => [
            'document_id' => $env->documents[0]->id, 'recipient_id' => $r->id, 'type' => 'signature', 'page' => 1, 'x' => 72, 'y' => 560, 'width' => 140, 'height' => 44,
        ])->values()->all();
        $this->assertSame([], $this->syncFields($env, $fields));
        if ($settings) {
            $env->update($settings);
        }
        $this->withHeaders(['X-Forwarded-Host' => 'malicioso.test'])->post(route('envelopes.send', $env))->assertRedirect();

        return $env->fresh(['recipients']);
    }

    /** @return Collection<int, EnvelopeNotification> */
    protected function mailsTo(string $email, ?string $subjectPrefix = null): Collection
    {
        return Mail::queued(EnvelopeNotification::class, fn (EnvelopeNotification $m) => collect($m->to)->contains(fn ($to) => strcasecmp($to['address'], $email) === 0)
            && ($subjectPrefix === null || str_starts_with($m->mailSubject, $subjectPrefix)))->values();
    }

    protected function tokenFrom(EnvelopeNotification $m): string
    {
        $this->assertStringStartsWith(self::APP_URL.'/assinar/', (string) $m->actionUrl, 'link a partir do APP_URL, nunca do host da requisição');

        return Str::afterLast((string) $m->actionUrl, '/');
    }

    protected function sign(string $token, string $name): void
    {
        $page = ['X-Signing-Version' => app(SigningService::class)->version(Recipient::findByToken($token))];
        $this->post(route('signing.consent', $token), [], $page);
        $this->postJson(route('signing.adopt', $token), ['type' => 'draw', 'full_name' => $name, 'initials' => 'XX', 'signature' => self::PNG, 'initials_image' => self::PNG], $page)->assertOk();
        $this->post(route('signing.finish', $token), [], $page)->assertRedirect();
    }

    public function test_invitation_goes_once_to_current_routing_order_with_own_token_from_app_url(): void
    {
        $sender = User::factory()->create(['name' => 'Rita Remetente']);
        $env = $this->sentEnvelope($sender, [
            ['type' => 'signer', 'name' => 'Um', 'email' => 'um@teste.test', 'routing_order' => 1],
            ['type' => 'signer', 'name' => 'Dois', 'email' => 'dois@teste.test', 'routing_order' => 2],
            ['type' => 'cc', 'name' => 'Cópia', 'email' => 'copia@teste.test', 'routing_order' => 3],
        ]);

        $mails = $this->mailsTo('um@teste.test');
        $this->assertCount(1, $mails);
        $m = $mails[0];
        $this->assertSame('Contrato de e-mail', $m->mailSubject);
        $this->assertSame('Rita Remetente enviou um documento para você assinar', $m->heading);
        $this->assertContains('Rita Remetente enviou “Contrato de e-mail” para você assinar.', $m->lines);
        $this->assertSame(['Rita Remetente', $sender->email, 'assinar'], [$m->fromName, $m->fromEmail, $m->icon]);
        $this->assertSame('Revisar e assinar', $m->actionText);
        $this->assertTrue($m->hasReplyTo($sender->email));
        $this->assertStringNotContainsString('malicioso', (string) $m->actionUrl);
        $this->assertSame($env->recipients->firstWhere('email', 'um@teste.test')->id, Recipient::findByToken($this->tokenFrom($m))?->id);
        $this->assertCount(0, $this->mailsTo('dois@teste.test'), 'o segundo só recebe na vez dele');
        $this->assertCount(0, $this->mailsTo('copia@teste.test'), 'a cópia só recebe na conclusão');
        $this->assertCount(0, $this->mailsTo($sender->email));

        // Primeiro assina pelo link do e-mail → convite do segundo, com o token dele.
        auth()->logout();
        $this->sign($this->tokenFrom($m), 'Um');
        $second = $this->mailsTo('dois@teste.test');
        $this->assertCount(1, $second);
        $this->assertSame($env->recipients->firstWhere('email', 'dois@teste.test')->id, Recipient::findByToken($this->tokenFrom($second[0]))?->id);
        $this->assertCount(1, $this->mailsTo('um@teste.test', 'Contrato'), 'quem já assinou não recebe outro convite');
    }

    public function test_resend_and_correction_send_new_links_only_to_pending_recipients(): void
    {
        $sender = User::factory()->create();
        $env = $this->sentEnvelope($sender, [
            ['type' => 'signer', 'name' => 'Um', 'email' => 'um@teste.test', 'routing_order' => 1],
            ['type' => 'signer', 'name' => 'Dois', 'email' => 'dois@teste.test', 'routing_order' => 2],
        ]);
        $first = $this->tokenFrom($this->mailsTo('um@teste.test')[0]);

        $this->travel(6)->minutes(); // um aviso por pessoa a cada 5 minutos
        $this->post(route('envelopes.resend', $env))->assertSessionHas('success');
        $mails = $this->mailsTo('um@teste.test');
        $this->assertCount(2, $mails);
        $new = $this->tokenFrom($mails[1]);
        $this->assertNotSame($first, $new);
        $this->assertNotNull(Recipient::findByToken($new), 'o novo link funciona');
        $this->assertNotNull(Recipient::findByToken($first), 'o link do primeiro convite continua valendo');
        $this->assertCount(0, $this->mailsTo('dois@teste.test'));
        // Reenviar de novo repete o link, e as três mensagens abrem o documento.
        $this->travel(6)->minutes(); // um aviso por pessoa a cada 5 minutos
        $this->post(route('envelopes.resend', $env))->assertSessionHas('success');
        $this->assertSame($new, $this->tokenFrom($this->mailsTo('um@teste.test')[2]));
        $this->get(route('signing.show', $first))->assertOk();
        $this->get(route('signing.show', $new))->assertOk();

        $env->forceFill(['expire_warned' => true])->save();
        $this->post(route('envelopes.correct', $env))->assertSessionHasNoErrors();
        $this->post(route('envelopes.send', $env))->assertRedirect();
        $this->assertFalse((bool) $env->fresh()->expire_warned, 'novo prazo após a correção ganha novo aviso de expiração');
        $corrected = $this->mailsTo('um@teste.test', 'Corrigido: ');
        $this->assertCount(1, $corrected);
        $this->assertSame('Corrigido: Contrato de e-mail', $corrected[0]->mailSubject);
        $this->assertCount(0, $this->mailsTo('dois@teste.test'));
        // A correção que não mexeu na pessoa também não troca o link dela.
        $this->get(route('signing.show', $first))->assertOk();
        $this->get(route('signing.show', $this->tokenFrom($corrected[0])))->assertOk();

        // Anulado: os links só dizem o que houve, sem dar acesso ao documento.
        $this->post(route('envelopes.void', $env), ['reason' => 'Teste'])->assertSessionHasNoErrors();
        foreach ([$first, $new] as $t) {
            $this->get(route('signing.show', $t))->assertInertia(fn ($p) => $p->where('state', 'voided')->where('documents', []));
            $this->get(route('signing.document', [$t, $env->documents()->first()]))->assertForbidden();
        }
    }

    /** Com o envelope em curso, o prazo que conta é o dele: a validade antiga guardada no link não barra ninguém. */
    public function test_link_works_while_the_envelope_is_in_progress(): void
    {
        $sender = User::factory()->create();
        $env = $this->sentEnvelope($sender, [['type' => 'signer', 'name' => 'Um', 'email' => 'um@teste.test', 'routing_order' => 1]]);
        $first = $this->tokenFrom($this->mailsTo('um@teste.test')[0]);
        $env->recipients()->first()->update(['token_expires_at' => now()->subDay()]);
        $this->get(route('signing.show', $first))->assertOk();

        $this->travel(6)->minutes(); // um aviso por pessoa a cada 5 minutos
        $this->post(route('envelopes.resend', $env))->assertSessionHas('success');
        $this->get(route('signing.show', $first))->assertOk();
        $this->get(route('signing.show', $this->tokenFrom($this->mailsTo('um@teste.test')[1])))->assertOk();
    }

    public function test_resend_is_blocked_while_correcting(): void
    {
        $sender = User::factory()->create();
        $env = $this->sentEnvelope($sender, [['type' => 'signer', 'name' => 'Um', 'email' => 'um@teste.test', 'routing_order' => 1]]);
        $this->post(route('envelopes.correct', $env))->assertSessionHasNoErrors();

        $this->post(route('envelopes.resend', $env))->assertSessionHasErrors('envelope');
        $this->assertCount(1, $this->mailsTo('um@teste.test'), 'em correção o convite só sai ao enviar as correções');
    }

    public function test_correction_changing_email_or_order_invalidates_old_link_and_invites_on_their_turn(): void
    {
        $sender = User::factory()->create();
        $env = $this->sentEnvelope($sender, [
            ['type' => 'signer', 'name' => 'Um', 'email' => 'um@teste.test', 'routing_order' => 1],
            ['type' => 'signer', 'name' => 'Dois', 'email' => 'dois@teste.test', 'routing_order' => 1],
            ['type' => 'signer', 'name' => 'Três', 'email' => 'tres@teste.test', 'routing_order' => 2],
        ]);
        $oldUm = $this->tokenFrom($this->mailsTo('um@teste.test')[0]);
        $oldDois = $this->tokenFrom($this->mailsTo('dois@teste.test')[0]);
        [$um, $dois, $tres] = [$env->recipients->firstWhere('email', 'um@teste.test'), $env->recipients->firstWhere('email', 'dois@teste.test'), $env->recipients->firstWhere('email', 'tres@teste.test')];

        // Correção: o e-mail do Um estava errado e o Dois passa a assinar por último.
        $this->post(route('envelopes.correct', $env))->assertSessionHasNoErrors();
        $this->put(route('envelopes.update', $env), ['signing_order_enabled' => true, 'recipients' => [
            ['id' => $um->id, 'type' => 'signer', 'name' => 'Um', 'email' => 'novo@teste.test', 'routing_order' => 1],
            ['id' => $dois->id, 'type' => 'signer', 'name' => 'Dois', 'email' => 'dois@teste.test', 'routing_order' => 3],
            ['id' => $tres->id, 'type' => 'signer', 'name' => 'Três', 'email' => 'tres@teste.test', 'routing_order' => 2],
        ]])->assertSessionHasNoErrors();
        $this->post(route('envelopes.send', $env))->assertRedirect();

        $this->assertNull(Recipient::findByToken($oldUm), 'o endereço antigo perde o acesso');
        $this->assertNull(Recipient::findByToken($oldDois), 'quem mudou de ordem não assina antes da vez dele');
        $novo = $this->mailsTo('novo@teste.test');
        $this->assertCount(1, $novo);
        $this->assertSame('Contrato de e-mail', $novo[0]->mailSubject, 'o endereço corrigido nunca viu a versão anterior: convite normal, sem "Corrigido:"');
        $this->assertStringContainsString('enviou um documento', $novo[0]->heading);
        $this->assertSame($um->id, Recipient::findByToken($this->tokenFrom($novo[0]))?->id);
        $this->assertCount(1, $this->mailsTo('dois@teste.test'), 'Dois ainda não é chamado');

        auth()->logout();
        $this->sign($this->tokenFrom($novo[0]), 'Um');
        $this->sign($this->tokenFrom($this->mailsTo('tres@teste.test')[0]), 'Três');
        $again = $this->mailsTo('dois@teste.test');
        $this->assertCount(2, $again, 'na vez dele, Dois recebe um novo convite');
        $this->assertSame($dois->id, Recipient::findByToken($this->tokenFrom($again[1]))?->id);
    }

    public function test_concurrent_activation_does_not_send_the_invitation_twice(): void
    {
        $sender = User::factory()->create();
        $env = $this->sentEnvelope($sender, [
            ['type' => 'signer', 'name' => 'Um', 'email' => 'um@teste.test', 'routing_order' => 1],
            ['type' => 'signer', 'name' => 'Dois', 'email' => 'dois@teste.test', 'routing_order' => 2],
        ]);
        auth()->logout();
        $this->sign($this->tokenFrom($this->mailsTo('um@teste.test')[0]), 'Um');
        $first = $this->mailsTo('dois@teste.test');
        $this->assertCount(1, $first);

        // Outra requisição (assinatura simultânea) leu o Dois ainda como "Aguardando".
        $stale = true;
        Recipient::retrieved(function (Recipient $r) use (&$stale) {
            if ($stale && $r->email === 'dois@teste.test') {
                $r->status = 'created';
            }
        });
        app(EnvelopeService::class)->activateRoutingOrder($env->fresh());
        $stale = false;

        $this->assertCount(1, $this->mailsTo('dois@teste.test'), 'um convite só');
        $this->assertNotNull(Recipient::findByToken($this->tokenFrom($first[0])), 'o link do primeiro convite continua valendo');
    }

    public function test_completion_is_notified_once_even_if_run_again(): void
    {
        $sender = User::factory()->create(['email' => 'remetente@teste.test']);
        $env = $this->sentEnvelope($sender, [
            ['type' => 'signer', 'name' => 'Um', 'email' => 'um@teste.test', 'routing_order' => 1],
            ['type' => 'cc', 'name' => 'Cópia', 'email' => 'copia@teste.test', 'routing_order' => 2],
        ]);
        auth()->logout();
        $this->sign($this->tokenFrom($this->mailsTo('um@teste.test')[0]), 'Um');
        $env->refresh();
        $this->assertSame('completed', $env->status);
        $sha = $env->final_sha256;
        $signerLink = $this->tokenFrom($this->mailsTo('um@teste.test', 'Concluído: ')[0]);

        app(CompletionService::class)->complete($env);
        $this->artisan('envelopes:process-schedules')->assertSuccessful();

        $this->assertCount(1, $this->mailsTo('remetente@teste.test', 'Concluído: '));
        $this->assertCount(1, $this->mailsTo('um@teste.test', 'Concluído: '));
        $this->assertCount(1, $this->mailsTo('copia@teste.test', 'Cópia: '));
        $this->assertSame($sha, $env->fresh()->final_sha256);
        $this->assertNotNull(Recipient::findByToken($signerLink), 'o link de conclusão já enviado continua valendo');
        $this->assertSame(2, AuditEvent::where('envelope_id', $env->id)->where('action', 'copy_sent')->count());
    }

    public function test_reminders_and_expiration_warning_are_sent_once_to_current_signers(): void
    {
        $this->startInTheMorning();
        $sender = User::factory()->create();
        $env = $this->sentEnvelope($sender, [
            ['type' => 'signer', 'name' => 'Um', 'email' => 'um@teste.test', 'routing_order' => 1],
            ['type' => 'signer', 'name' => 'Dois', 'email' => 'dois@teste.test', 'routing_order' => 2],
        ], settings: ['reminder_enabled' => true, 'reminder_delay_days' => 1, 'reminder_frequency_days' => 3, 'reminder_max' => 5, 'expire_enabled' => true, 'expire_after_days' => 10, 'expire_warn_days' => 2]);
        $this->assertFalse((bool) $env->expire_warned);

        $this->travel(2)->days();
        $this->artisan('envelopes:process-schedules')->assertSuccessful();
        $this->artisan('envelopes:process-schedules')->assertSuccessful();
        $reminders = $this->mailsTo('um@teste.test', 'Lembrete: ');
        $this->assertCount(1, $reminders, 'a segunda execução não repete o lembrete');
        $this->assertSame('Um documento aguarda sua assinatura', $reminders[0]->heading);
        $this->assertSame(['lembrete', 'Assinar agora'], [$reminders[0]->icon, $reminders[0]->actionText]);
        $this->assertSame('um@teste.test', Recipient::findByToken($this->tokenFrom($reminders[0]))?->email);
        $this->assertCount(0, $this->mailsTo('dois@teste.test'), 'lembrete respeita a ordem de assinatura');
        $this->assertCount(0, $this->mailsTo('um@teste.test', 'Expira em breve: '));

        $this->travel(7)->days();
        $this->artisan('envelopes:process-schedules')->assertSuccessful();
        $this->artisan('envelopes:process-schedules')->assertSuccessful();
        $warnings = $this->mailsTo('um@teste.test', 'Expira em breve: ');
        $this->assertCount(1, $warnings);
        $this->assertSame('O documento expira em breve', $warnings[0]->heading);
        $this->assertSame('um@teste.test', Recipient::findByToken($this->tokenFrom($warnings[0]))?->email);
        $this->assertCount(0, $this->mailsTo('dois@teste.test'));
        $this->assertCount(1, $this->mailsTo('um@teste.test', 'Lembrete: '), 'o aviso de expiração vale como lembrete do ciclo (sem 2º e-mail que invalidaria o link)');
    }

    public function test_reminder_waits_for_the_latest_invitation_of_the_current_order_and_resend(): void
    {
        $this->startInTheMorning();
        $sender = User::factory()->create();
        $env = $this->sentEnvelope($sender, [
            ['type' => 'signer', 'name' => 'Um', 'email' => 'um@teste.test', 'routing_order' => 1],
            ['type' => 'signer', 'name' => 'Dois', 'email' => 'dois@teste.test', 'routing_order' => 2],
        ], settings: ['reminder_enabled' => true, 'reminder_delay_days' => 1, 'reminder_frequency_days' => 3, 'reminder_max' => 5, 'expire_enabled' => false]);
        auth()->logout();

        // Dia 2: lembrete ao Um. Quase no dia 5 o Um assina e o Dois é convidado.
        $this->travel(2)->days();
        $this->artisan('envelopes:process-schedules')->assertSuccessful();
        $this->assertCount(1, $this->mailsTo('um@teste.test', 'Lembrete: '));
        $this->travel(71)->hours();
        $this->sign($this->tokenFrom($this->mailsTo('um@teste.test', 'Lembrete: ')[0]), 'Um');
        $invite = $this->mailsTo('dois@teste.test');
        $this->assertCount(1, $invite);

        // Dia 5 (frequência do último lembrete): o Dois acabou de receber o convite, não um lembrete que trocaria o link.
        $this->travel(2)->hours();
        $this->artisan('envelopes:process-schedules')->assertSuccessful();
        $this->assertCount(0, $this->mailsTo('dois@teste.test', 'Lembrete: '));
        $this->assertNotNull(Recipient::findByToken($this->tokenFrom($invite[0])), 'o link do convite continua valendo');

        // Reenvio também conta como convite: o lembrete espera o prazo inicial a partir dele.
        $this->travel(6)->minutes(); // um aviso por pessoa a cada 5 minutos
        $this->actingAs($sender)->post(route('envelopes.resend', $env))->assertSessionHas('success');
        auth()->logout();
        $resent = $this->mailsTo('dois@teste.test');
        $this->assertCount(2, $resent);
        $this->travel(20)->hours();
        $this->artisan('envelopes:process-schedules')->assertSuccessful();
        $this->assertCount(0, $this->mailsTo('dois@teste.test', 'Lembrete: '));
        $this->assertNotNull(Recipient::findByToken($this->tokenFrom($resent[1])));

        $this->travel(5)->hours();
        $this->artisan('envelopes:process-schedules')->assertSuccessful();
        $reminder = $this->mailsTo('dois@teste.test', 'Lembrete: ');
        $this->assertCount(1, $reminder, 'um dia depois do último convite, o lembrete sai');
        $this->assertSame('dois@teste.test', Recipient::findByToken($this->tokenFrom($reminder[0]))?->email);
    }

    public function test_expiration_warning_does_not_replace_an_invitation_sent_inside_the_warning_window(): void
    {
        $this->startInTheMorning();
        $sender = User::factory()->create();
        $env = $this->sentEnvelope($sender, [['type' => 'signer', 'name' => 'Um', 'email' => 'um@teste.test', 'routing_order' => 1]],
            settings: ['reminder_enabled' => false, 'expire_enabled' => true, 'expire_after_days' => 2, 'expire_warn_days' => 3]);
        $invite = $this->mailsTo('um@teste.test');
        $this->assertCount(1, $invite);
        $this->assertContains(['label' => 'Disponível até', 'value' => Dates::date($env->expires_at)], $invite[0]->details);

        $this->travel(1)->hours();
        $this->artisan('envelopes:process-schedules')->assertSuccessful();
        $this->artisan('envelopes:process-schedules')->assertSuccessful();

        $this->assertCount(0, $this->mailsTo('um@teste.test', 'Expira em breve: '), 'o convite já trouxe a data limite');
        $this->assertNotNull(Recipient::findByToken($this->tokenFrom($invite[0])), 'o link do convite continua valendo');
        $this->assertTrue((bool) $env->fresh()->expire_warned);
    }

    /** "Expira em breve" sai às 9h de Brasília, uma vez, e nunca no dia em que a pessoa foi convidada: o convite já diz a data. */
    #[TestWith([10, 2, '2026-12-30 09:00'])]
    #[TestWith([3, 3, null])]
    #[TestWith([4, 3, '2026-12-23 09:00'])]
    public function test_the_expiration_warning_leaves_in_the_morning(int $days, int $before, ?string $when): void
    {
        $this->travelTo(Carbon::parse('2026-12-22 14:30', 'America/Sao_Paulo'));
        $sender = User::factory()->create();
        $env = $this->sentEnvelope($sender, [['type' => 'signer', 'name' => 'Um', 'email' => 'um@teste.test', 'routing_order' => 1]],
            settings: ['reminder_enabled' => false, 'expire_enabled' => true, 'expire_after_days' => $days, 'expire_warn_days' => $before]);
        $left = [];
        for ($hour = Carbon::parse('2026-12-22 15:00', 'America/Sao_Paulo'); $env->fresh()->status !== 'expired'; $hour->addHour()) {
            $this->travelTo($hour->copy());
            $this->artisan('envelopes:process-schedules')->assertSuccessful();
            for ($i = count($left), $n = $this->mailsTo('um@teste.test', 'Expira em breve: ')->count(); $i < $n; $i++) {
                $left[] = $hour->format('Y-m-d H:i');
            }
        }
        $this->assertSame($when ? [$when] : [], $left);
    }

    public function test_queued_mail_is_encrypted_so_links_and_tokens_are_not_readable_in_the_jobs_table(): void
    {
        config(['queue.default' => 'database']);
        $mail = new EnvelopeNotification('Assunto', 'Título', [], 'Assinar', self::APP_URL.'/assinar/TokenSecreto1');
        $mail->to('um@teste.test');
        $mail->queue(app('queue'));

        $payload = (string) DB::table('jobs')->value('payload');
        $this->assertNotSame('', $payload);
        $this->assertStringNotContainsString('TokenSecreto1', $payload);
        $this->assertStringNotContainsString('um@teste.test', $payload);
        $this->assertStringContainsString('TokenSecreto1', (string) decrypt(json_decode($payload, true)['data']['command']));
    }

    public function test_viewed_notice_is_sent_once_when_the_first_opening_happens_twice_at_the_same_time(): void
    {
        $sender = User::factory()->create(['email' => 'remetente@teste.test']);
        $env = $this->sentEnvelope($sender, [['type' => 'signer', 'name' => 'Um', 'email' => 'um@teste.test', 'routing_order' => 1]]);
        auth()->logout();
        $t = $this->tokenFrom($this->mailsTo('um@teste.test')[0]);
        // Outra requisição (segunda aba, antivírus do e-mail) leu o destinatário antes da primeira abertura gravar.
        $stale = Recipient::findByToken($t);
        $this->get(route('signing.show', $t))->assertOk();

        app(SigningService::class)->open($stale);

        $this->assertCount(1, $this->mailsTo('remetente@teste.test', 'Um visualizou'));
        $this->assertSame(1, AuditEvent::where('envelope_id', $env->id)->where('action', 'opened')->count());
    }

    public function test_viewed_notice_goes_once_to_sender_and_not_when_sender_opens_own_envelope(): void
    {
        $sender = User::factory()->create(['email' => 'remetente@teste.test']);
        $env = $this->sentEnvelope($sender, [
            ['type' => 'signer', 'name' => 'Um', 'email' => 'um@teste.test', 'routing_order' => 1],
            ['type' => 'signer', 'name' => 'Eu Mesmo', 'email' => 'Remetente@Teste.test', 'routing_order' => 1],
        ], order: false);
        auth()->logout();

        $t = $this->tokenFrom($this->mailsTo('um@teste.test')[0]);
        $this->get(route('signing.show', $t))->assertOk();
        $this->get(route('signing.show', $t))->assertOk();
        $viewed = $this->mailsTo('remetente@teste.test', 'Um visualizou');
        $this->assertCount(1, $viewed);
        $viewed[0]->assertDontSeeInHtml('/email/icone-', false);
        $this->assertSame(self::APP_URL.'/envelopes/'.$env->id, $viewed[0]->actionUrl);

        $own = $this->tokenFrom($this->mailsTo('Remetente@Teste.test', 'Contrato')[0]);
        $this->get(route('signing.show', $own))->assertOk();
        $this->assertCount(0, $this->mailsTo('remetente@teste.test', 'Eu Mesmo visualizou'));
    }

    public function test_decline_notifies_sender_and_other_notified_recipients_once_without_exposing_email(): void
    {
        $sender = User::factory()->create(['email' => 'remetente@teste.test']);
        $env = $this->sentEnvelope($sender, [
            ['type' => 'signer', 'name' => 'Eu Mesmo', 'email' => 'REMETENTE@teste.test', 'routing_order' => 1],
            ['type' => 'signer', 'name' => 'Outro', 'email' => 'outro@teste.test', 'routing_order' => 1],
            ['type' => 'signer', 'name' => 'Recusa', 'email' => 'recusa@teste.test', 'routing_order' => 1],
            ['type' => 'cc', 'name' => 'Cópia', 'email' => 'copia@teste.test', 'routing_order' => 2],
        ], order: false);
        auth()->logout();

        $t = $this->tokenFrom($this->mailsTo('recusa@teste.test')[0]);
        $this->post(route('signing.decline', $t), ['reason' => 'Valor errado'])->assertRedirect();

        $toSender = $this->mailsTo('remetente@teste.test', 'Recusa recusou');
        $this->assertCount(1, $toSender, 'remetente que também assina recebe um aviso só');
        $this->assertSame('Recusa recusou: Contrato de e-mail', $toSender[0]->mailSubject);
        $this->assertSame(['Recusa', 'recusa@teste.test', 'Recusado por'], [$toSender[0]->fromName, $toSender[0]->fromEmail, $toSender[0]->fromLabel]);
        $this->assertContains(['label' => 'Motivo da recusa', 'text' => 'Valor errado'], $toSender[0]->messages);
        $toSender[0]->assertSeeInHtml('recusa@teste.test');
        $this->assertSame(self::APP_URL.'/envelopes/'.$env->id, $toSender[0]->actionUrl);

        $toOther = $this->mailsTo('outro@teste.test', 'Recusa recusou');
        $this->assertCount(1, $toOther);
        $this->assertNull($toOther[0]->fromEmail, 'e-mail de quem recusou só vai ao remetente');
        $toOther[0]->assertDontSeeInHtml('recusa@teste.test');
        $toOther[0]->assertDontSeeInText('recusa@teste.test');
        $this->assertNull($toOther[0]->actionUrl);
        $this->assertCount(0, $this->mailsTo('recusa@teste.test', 'Recusa recusou'));
        $this->assertCount(0, $this->mailsTo('copia@teste.test'), 'cópia ainda não notificada não recebe a recusa');
    }

    public function test_void_notifies_only_already_notified_recipients(): void
    {
        $sender = User::factory()->create();
        $env = $this->sentEnvelope($sender, [
            ['type' => 'signer', 'name' => 'Um', 'email' => 'um@teste.test', 'routing_order' => 1],
            ['type' => 'signer', 'name' => 'Dois', 'email' => 'dois@teste.test', 'routing_order' => 2],
        ]);
        $this->post(route('envelopes.void', $env), ['reason' => 'Erro no contrato'])->assertSessionHas('success');

        $voided = $this->mailsTo('um@teste.test', 'Anulado: ');
        $this->assertCount(1, $voided);
        $this->assertContains(['label' => 'Motivo da anulação', 'text' => 'Erro no contrato'], $voided[0]->messages);
        $this->assertSame('cancelado', $voided[0]->icon);
        $this->assertNull($voided[0]->actionUrl);
        $this->assertCount(0, $this->mailsTo('dois@teste.test'));
        $this->assertCount(0, $this->mailsTo($sender->email));
    }

    public function test_completion_notifies_sender_signers_and_cc_once_each_with_own_links(): void
    {
        $sender = User::factory()->create(['email' => 'remetente@teste.test']);
        $env = $this->sentEnvelope($sender, [
            ['type' => 'signer', 'name' => 'Eu Mesmo', 'email' => 'Remetente@teste.test', 'routing_order' => 1],
            ['type' => 'signer', 'name' => 'Um', 'email' => 'um@teste.test', 'routing_order' => 2],
            ['type' => 'cc', 'name' => 'Cópia', 'email' => 'copia@teste.test', 'routing_order' => 3],
        ]);
        auth()->logout();
        $this->sign($this->tokenFrom($this->mailsTo('Remetente@teste.test', 'Contrato')[0]), 'Eu Mesmo');
        $this->sign($this->tokenFrom($this->mailsTo('um@teste.test', 'Contrato')[0]), 'Um');
        $this->assertSame('completed', $env->fresh()->status);

        $toSender = $this->mailsTo('remetente@teste.test', 'Concluído: ');
        $this->assertCount(1, $toSender, 'remetente que também assinou recebe um aviso só');
        $this->assertSame(self::APP_URL.'/envelopes/'.$env->id, $toSender[0]->actionUrl);

        $toSigner = $this->mailsTo('um@teste.test', 'Concluído: ');
        $this->assertCount(1, $toSigner);
        $this->assertSame('um@teste.test', Recipient::findByToken($this->tokenFrom($toSigner[0]))?->email);

        $cc = $this->mailsTo('copia@teste.test');
        $this->assertCount(1, $cc);
        $this->assertSame('Cópia: Contrato de e-mail', $cc[0]->mailSubject);
        $this->assertSame('copia@teste.test', Recipient::findByToken($this->tokenFrom($cc[0]))?->email);
        $this->assertSame('completed', $env->recipients->firstWhere('type', 'cc')->fresh()->status);
        $this->get(route('signing.show', $this->tokenFrom($cc[0])))->assertInertia(fn ($p) => $p->where('state', 'completed'));
        $this->assertSame(2, AuditEvent::where('envelope_id', $env->id)->where('action', 'copy_sent')->count());
    }

    public function test_mail_failure_does_not_break_the_flow_and_log_hides_credentials(): void
    {
        config(['mail.mailers.smtp.username' => 'usuario-smtp', 'mail.mailers.smtp.password' => 'senha-secreta-smtp']);
        Log::spy();
        $sender = User::factory()->create();
        $this->actingAs($sender);
        Mail::shouldReceive('to')->andThrow(new \RuntimeException('Failed to authenticate on SMTP server with username "usuario-smtp" and password "senha-secreta-smtp".'));

        $env = $this->sentEnvelope($sender, [['type' => 'signer', 'name' => 'Um', 'email' => 'um@teste.test', 'routing_order' => 1]]);

        $this->assertSame('sent', $env->status);
        $this->assertSame('sent', $env->recipients[0]->status);
        Log::shouldHaveReceived('warning')->withArgs(fn ($msg, $ctx) => $msg === 'Falha ao enviar e-mail'
            && $ctx['to'] === 'um@teste.test'
            && ! str_contains($ctx['error'], 'senha-secreta-smtp')
            && ! str_contains($ctx['error'], 'usuario-smtp'));
    }

    public function test_rendered_mail_is_portuguese_escapes_user_text_and_uses_logo_from_app_url(): void
    {
        Setting::put('app.logo_path', 'branding/logo-abc123.png');
        $this->assertSame(self::APP_URL.'/marca/logo?v=logo-abc123', Branding::emailLogoUrl());

        $mail = new EnvelopeNotification('Assunto', 'Título', ["Linha 1\nLinha 2", 'Clique [aqui](https://malicioso.test) <b>agora</b>'], 'Revisar documento', self::APP_URL.'/assinar/abc', 'Nota final',
            icon: 'concluido', lead: 'Frase <i>de apoio</i>', fromName: 'Rita <Remetente>', fromEmail: 'rita@teste.test',
            messages: [['label' => 'Mensagem do remetente', 'text' => '<script>x</script>']],
            details: [['label' => 'Status', 'value' => 'Concluído', 'tone' => 'success']]);
        $mail->assertSeeInHtml('Todos os direitos reservados.');
        $mail->assertSeeInHtml(config('app.name').'. Todos os direitos reservados.', false); // sem razão social: o nome do produto
        config(['legal.company' => 'Empresa Exemplo Ltda', 'legal.address' => 'Rua Exemplo, 100, Curitiba - PR']);
        $this->assertSame('Empresa Exemplo Ltda. Todos os direitos reservados. Rua Exemplo, 100, Curitiba - PR', EnvelopeNotification::company());
        config(['legal.address' => null]);
        $this->assertSame('Empresa Exemplo Ltda. Todos os direitos reservados.', EnvelopeNotification::company(), 'o endereço só vai quando configurado');
        $mail->assertDontSeeInHtml('All rights reserved', false);
        $mail->assertSeeInHtml('Linha 1<br>Linha 2', false);
        $mail->assertSeeInHtml('[aqui](https://malicioso.test)', false);
        $mail->assertDontSeeInHtml('href="https://malicioso.test"', false);
        $mail->assertSeeInHtml('&lt;b&gt;agora&lt;/b&gt;', false);
        $mail->assertSeeInHtml('Frase &lt;i&gt;de apoio&lt;/i&gt;', false);
        $mail->assertSeeInHtml('Rita &lt;Remetente&gt;', false);
        $mail->assertDontSeeInHtml('<script>x</script>', false);
        $mail->assertSeeInHtml('Esta mensagem foi enviada por Rita &lt;Remetente&gt; por meio do', false);
        // Logotipo enviado (PNG) substitui o do cabeçalho; o resto do layout é só texto (v2, 11/12/2026: sem ícones nem
        // fundos escuros).
        $mail->assertSeeInHtml(self::APP_URL.'/marca/logo?v=logo-abc123', false);
        $mail->assertDontSeeInHtml('/email/logo.png', false);
        $mail->assertDontSeeInHtml('/email/simbolo.png', false);
        $mail->assertDontSeeInHtml('/email/icone-', false);
        $mail->assertDontSeeInHtml('background:#0E132F', false);
        $this->assertSame(1, substr_count($mail->render(), '<img'), 'a única imagem é o logotipo');
        $mail->assertSeeInHtml('href="'.self::APP_URL.'/assinar/abc"', false);
        $mail->assertSeeInText('Revisar documento: '.self::APP_URL.'/assinar/abc');
        $mail->assertSeeInText('Mensagem do remetente: <script>x</script>');
        $mail->assertDontSeeInText('<img', false);

        Setting::put('app.logo_path', null);
        $default = new EnvelopeNotification('Assunto', 'Título', icon: 'inexistente');
        $default->assertSeeInHtml(self::APP_URL.'/email/logo.png', false);
        $default->assertDontSeeInHtml('/email/icone-', false);
        $this->assertSame('assinar', $default->icon, 'modelo desconhecido vira o convite');
        $default->assertSeeInHtml('Esta mensagem foi enviada automaticamente pelo', false);
    }

    public function test_footer_links_are_configured_in_superadmin_and_rendered_in_design_order(): void
    {
        $sa = User::factory()->superadmin()->create();
        $base = ['app_name' => 'ODSign'];
        $this->actingAs($sa)->post(route('superadmin.system.settings'), $base + ['mail_contact_url' => 'javascript:alert(1)', 'mail_report_url' => 'nao-e-link'])
            ->assertSessionHasErrors(['mail_contact_url', 'mail_report_url']);
        $this->post(route('superadmin.system.settings'), $base + ['mail_contact_url' => ' contato@odsign.test ', 'mail_support_url' => 'https://odsign.test/ajuda', 'mail_report_url' => null])
            ->assertSessionHas('success');
        $this->assertSame('contato@odsign.test', Setting::get('mail.contact_url'));
        Setting::put('signup.terms_url', 'https://odsign.test/termos');

        $this->assertSame(['Fale conosco' => 'mailto:contato@odsign.test', 'Termos de uso' => 'https://odsign.test/termos', 'Suporte' => 'https://odsign.test/ajuda'], EnvelopeNotification::footerLinks());
        $mail = new EnvelopeNotification('Assunto', 'Título');
        $mail->assertSeeInOrderInHtml(['href="mailto:contato@odsign.test"', 'Fale conosco', 'Termos de uso', 'href="https://odsign.test/ajuda"', 'Suporte'], false);
        $mail->assertDontSeeInHtml('Denunciar e-mail');
        $mail->assertSeeInText('Suporte: https://odsign.test/ajuda');
    }

    public function test_password_reset_mail_is_portuguese_with_app_url_link_and_does_not_reveal_accounts(): void
    {
        $user = User::factory()->create(['email' => 'ana@teste.test', 'name' => 'Ana']);
        $this->withHeaders(['X-Forwarded-Host' => 'malicioso.test'])->post(route('password.email'), ['email' => 'ana@teste.test'])->assertSessionHas('status');

        $mails = Mail::sent(EnvelopeNotification::class, fn ($m) => $m->hasTo('ana@teste.test'));
        $this->assertCount(1, $mails);
        $m = $mails[0];
        $this->assertStringStartsWith('Redefinição de senha', $m->mailSubject);
        $this->assertSame('Criar nova senha', $m->actionText);
        $this->assertStringStartsWith(self::APP_URL.'/redefinir-senha/', (string) $m->actionUrl);
        $token = Str::before(Str::afterLast((string) $m->actionUrl, '/'), '?');
        $this->assertTrue(Password::broker()->tokenExists($user, $token));

        $this->post(route('password.email'), ['email' => 'ninguem@teste.test'])->assertSessionHas('status');
        $this->assertCount(0, Mail::sent(EnvelopeNotification::class, fn ($m) => $m->hasTo('ninguem@teste.test')));
    }

    public function test_superadmin_reset_link_reports_throttle(): void
    {
        $sa = User::factory()->superadmin()->create();
        $user = User::factory()->create();
        $this->actingAs($sa)->post(route('superadmin.users.reset-link', $user))->assertSessionHas('success');
        $this->post(route('superadmin.users.reset-link', $user))->assertSessionHas('error');
        $this->assertCount(1, Mail::sent(EnvelopeNotification::class, fn ($m) => $m->hasTo($user->email)));
    }

    public function test_sender_settings_precedence_and_validation(): void
    {
        Setting::put('app.name', 'Marca Painel');
        Integration::create(['type' => 'mail', 'active' => true, 'credentials' => ['driver' => 'smtp', 'host' => 'smtp.exemplo.test', 'port' => '', 'from_address' => 'integracao@exemplo.test']]);
        app(IntegrationConfigurator::class)->apply();
        $this->assertSame('smtp', config('mail.default'));
        $this->assertSame(587, config('mail.mailers.smtp.port'), 'porta vazia vira 587');
        $this->assertSame('integracao@exemplo.test', config('mail.from.address'));
        $this->assertSame('Marca Painel', config('mail.from.name'), 'nome padrão é o do painel, não o do .env');

        Setting::put('mail.from_address', 'geral@exemplo.test');
        Setting::put('mail.from_name', 'Nome Geral');
        app(IntegrationConfigurator::class)->apply();
        $this->assertSame('geral@exemplo.test', config('mail.from.address'));
        $this->assertSame('Nome Geral', config('mail.from.name'), 'nome de Configurações gerais é aplicado');

        // Endereço no nome de exibição é sinal de spam: o From sai só com o nome.
        Setting::put('mail.from_name', 'ODSign <noreply@odsign.com.br>');
        app(IntegrationConfigurator::class)->apply();
        $this->assertSame('ODSign', config('mail.from.name'));
        $this->assertSame('ODSign', IntegrationConfigurator::senderName('"ODSign" noreply@odsign.com.br'));
        $this->assertNull(IntegrationConfigurator::senderName('<noreply@odsign.com.br>'));
        $this->actingAs(User::factory()->superadmin()->create())
            ->post(route('superadmin.system.settings'), ['app_name' => 'Marca Painel', 'mail_from_address' => null, 'mail_from_name' => 'ODSign <noreply@odsign.com.br>'])
            ->assertSessionHasErrors('mail_from_name');
        $this->assertSame('ODSign <noreply@odsign.com.br>', Setting::get('mail.from_name'));
        Setting::put('mail.from_name', 'Nome Geral');
        app(IntegrationConfigurator::class)->apply();

        $ses = IntegrationConfigurator::mailConfig(['driver' => 'ses', 'key' => 'k', 'secret' => 's', 'region' => '']);
        $this->assertSame(['ses', 'us-east-1'], [$ses['mail.default'], $ses['services.ses.region']]);

        // Segurança: TLS exige STARTTLS; Nenhuma desliga; SSL usa smtps; vazio mantém o STARTTLS oportunista.
        $smtp = fn (?string $enc) => collect(IntegrationConfigurator::mailConfig(['host' => 'smtp.exemplo.test', 'encryption' => $enc]))
            ->only(['mail.mailers.smtp.scheme', 'mail.mailers.smtp.require_tls', 'mail.mailers.smtp.auto_tls'])->values()->all();
        $this->assertSame([null, true, true], $smtp('tls'));
        $this->assertSame([null, false, false], $smtp('none'));
        $this->assertSame(['smtps', false, true], $smtp('ssl'));
        $this->assertSame([null, false, true], $smtp(null));

        $sa = User::factory()->superadmin()->create();
        $this->actingAs($sa)->put(route('superadmin.integrations.update', 'mail'), ['credentials' => ['driver' => 'log', 'port' => '99999', 'encryption' => 'xyz', 'from_address' => 'não é e-mail']])
            ->assertSessionHasErrors(['credentials.driver', 'credentials.port', 'credentials.encryption', 'credentials.from_address']);
        $this->assertSame('integracao@exemplo.test', Integration::where('type', 'mail')->first()->credential('from_address'));
    }

    public function test_panel_test_uses_saved_credentials_even_when_disabled(): void
    {
        $sa = User::factory()->superadmin()->create();
        Integration::create(['type' => 'mail', 'active' => false, 'credentials' => ['driver' => 'smtp', 'host' => 'smtp.painel.test', 'port' => '2525', 'username' => 'u', 'password' => 'p', 'from_address' => 'painel@exemplo.test']]);

        $this->actingAs($sa)->post(route('superadmin.integrations.test', 'mail'), ['to' => 'invalido'])->assertSessionHasErrors('to');
        $this->post(route('superadmin.integrations.test', 'mail'), ['to' => 'teste@exemplo.test'])->assertSessionHas('success', 'E-mail de teste enviado para teste@exemplo.test.');
        $this->assertSame('smtp.painel.test', config('mail.mailers.smtp.host'));
        $this->assertSame(2525, config('mail.mailers.smtp.port'));
        $this->assertSame('painel@exemplo.test', config('mail.from.address'));
        $this->assertTrue(Integration::where('type', 'mail')->first()->last_test_ok);
        // Mesmo layout dos avisos, na hora (não pela fila).
        Mail::assertSent(EnvelopeNotification::class, fn (EnvelopeNotification $m) => $m->hasTo('teste@exemplo.test') && str_starts_with($m->mailSubject, 'Teste de e-mail'));
        Mail::assertNotQueued(EnvelopeNotification::class);

        Integration::where('type', 'mail')->first()->update(['credentials' => ['driver' => 'smtp', 'host' => '']]);
        $this->post(route('superadmin.integrations.test', 'mail'))->assertSessionHas('error', 'Falha: Informe o servidor SMTP antes de testar.');
    }

    public function test_panel_test_error_hides_credentials(): void
    {
        $sa = User::factory()->superadmin()->create();
        Integration::create(['type' => 'mail', 'active' => true, 'credentials' => ['driver' => 'smtp', 'host' => 'smtp.painel.test', 'username' => 'usuario-smtp', 'password' => 'senha-secreta-smtp']]);
        Mail::shouldReceive('purge');
        Mail::shouldReceive('to')->andThrow(new \RuntimeException('Failed to authenticate on SMTP server with username "usuario-smtp" using password "senha-secreta-smtp": 535 Authentication failed'));

        $this->actingAs($sa)->post(route('superadmin.integrations.test', 'mail'))->assertSessionHas('error');
        $error = (string) session('error');
        $this->assertStringContainsString('535 Authentication failed', $error);
        $this->assertStringNotContainsString('senha-secreta-smtp', $error);
        $i = Integration::where('type', 'mail')->first();
        $this->assertFalse($i->last_test_ok);
        $this->assertStringNotContainsString('senha-secreta-smtp', (string) $i->last_error);
    }

    public function test_hostinger_token_is_checked_and_defines_the_sending_mailbox(): void
    {
        $sa = User::factory()->superadmin()->create();
        $mailboxes = [];
        $status = 401;
        Http::fake(['api.mail.hostinger.com/api/v1/me' => function () use (&$mailboxes, &$status) {
            return Http::response(['data' => ['mailboxes' => $mailboxes]], $status);
        }]);
        $save = fn (string $token) => $this->actingAs($sa)->put(route('superadmin.integrations.update', 'mail'), ['active' => true, 'credentials' => ['driver' => 'hostinger', 'api_token' => $token]]);

        $save('token-recusado')->assertSessionHasErrors('credentials.api_token');
        $status = 200;
        $save('token-sem-caixa')->assertSessionHasErrors('credentials.api_token');
        $this->assertNull(Integration::where('type', 'mail')->first()?->credential('api_token'));

        $mailboxes = [['resourceId' => 'cx_1', 'address' => 'noreply@exemplo.test']];
        $save(' token-da-caixa-1234 ')->assertSessionHasNoErrors();
        $i = Integration::where('type', 'mail')->sole();
        $this->assertSame(['token-da-caixa-1234', 'cx_1', 'noreply@exemplo.test'], [$i->credential('api_token'), $i->credential('mailbox_id'), $i->credential('address')]);
        $page = $this->get(route('superadmin.integrations.index'))->assertInertia(fn ($p) => $p->where('mailAddress', 'noreply@exemplo.test'));
        $this->assertStringNotContainsString('token-da-caixa-1234', $page->getContent());

        // Salvar com o token mascarado mantém o atual, sem consultar de novo.
        $calls = count(Http::recorded());
        $save('••••1234')->assertSessionHasNoErrors();
        $this->assertSame('token-da-caixa-1234', $i->fresh()->credential('api_token'));
        $this->assertCount($calls, Http::recorded());
    }
}
