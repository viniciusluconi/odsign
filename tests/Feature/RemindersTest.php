<?php

namespace Tests\Feature;

use App\Mail\EnvelopeNotification;
use App\Models\AuditEvent;
use App\Models\Envelope;
use App\Models\FeatureOverride;
use App\Models\Recipient;
use App\Models\User;
use App\Models\UserNotification;
use App\Services\FeatureManager;
use App\Services\Notifications\NotificationCatalog;
use App\Support\Dates;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Lembretes automáticos (funcionalidade "reminders"): padrões da conta em Configurações › Dados da empresa, opção por
 * envelope em Preparar e o envio pelo comando de hora em hora (envelopes:process-schedules), com o teto de lembretes
 * (reminder_max) de cada vez na ordem e o cadeado do plano do remetente.
 */
class RemindersTest extends TestCase
{
    /** 1x1 PNG transparente */
    protected const PNG = 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==';

    protected function setUp(): void
    {
        parent::setUp();
        $this->startInTheMorning();
    }

    /** @param  array<int, array<string, mixed>>  $recipients */
    protected function sentEnvelope(User $sender, array $recipients, array $settings = []): Envelope
    {
        $this->actingAs($sender)->post(route('envelopes.store'))->assertRedirect();
        $env = Envelope::latest()->latest('id')->first();
        $this->postJson(route('documents.store', $env), ['files' => [$this->fixturePdf()]])->assertOk();
        $this->put(route('envelopes.update', $env), [
            'subject' => 'Contrato com lembretes',
            'signing_order_enabled' => true,
            'recipients' => $recipients,
        ])->assertSessionHasNoErrors();
        $env->refresh()->load(['documents', 'recipients']);
        $fields = $env->recipients->map(fn (Recipient $r) => [
            'document_id' => $env->documents[0]->id, 'recipient_id' => $r->id, 'type' => 'signature', 'page' => 1, 'x' => 72, 'y' => 560, 'width' => 140, 'height' => 44,
        ])->values()->all();
        $this->assertSame([], $this->syncFields($env, $fields));
        $env->update($settings + ['reminder_enabled' => true, 'reminder_delay_days' => 1, 'reminder_frequency_days' => 1, 'expire_enabled' => false]);
        $this->post(route('envelopes.send', $env))->assertRedirect();
        auth()->logout();

        return $env->fresh(['recipients']);
    }

    /** @return array<int, array<string, mixed>> */
    protected function twoSigners(): array
    {
        return [
            ['type' => 'signer', 'name' => 'Um', 'email' => 'um@teste.test', 'routing_order' => 1],
            ['type' => 'signer', 'name' => 'Dois', 'email' => 'dois@teste.test', 'routing_order' => 2],
        ];
    }

    /** @return Collection<int, EnvelopeNotification> */
    protected function reminders(string $email): Collection
    {
        return Mail::queued(EnvelopeNotification::class, fn (EnvelopeNotification $m) => collect($m->to)->contains(fn ($to) => strcasecmp($to['address'], $email) === 0)
            && str_starts_with($m->mailSubject, 'Lembrete: '))->values();
    }

    /** Uma execução do comando de hora em hora, 25 horas depois da anterior (frequência de 1 dia). */
    protected function nextDay(): void
    {
        $this->travel(25)->hours();
        $this->artisan('envelopes:process-schedules')->assertSuccessful();
    }

    protected function sign(EnvelopeNotification $mail, string $name): void
    {
        $token = Str::afterLast((string) $mail->actionUrl, '/');
        $this->post(route('signing.consent', $token));
        $this->postJson(route('signing.adopt', $token), ['type' => 'draw', 'full_name' => $name, 'initials' => 'XX', 'signature' => self::PNG, 'initials_image' => self::PNG])->assertOk();
        $this->post(route('signing.finish', $token))->assertRedirect();
    }

    public function test_automatic_reminders_stop_at_the_cap_of_the_turn(): void
    {
        $env = $this->sentEnvelope(User::factory()->create(), $this->twoSigners());
        $this->assertSame(3, (int) $env->reminder_max);

        foreach (range(1, 5) as $_) {
            $this->nextDay();
        }

        $this->assertCount(3, $this->reminders('um@teste.test'), 'no máximo reminder_max lembretes na vez');
        $this->assertSame(3, $env->fresh()->reminders_sent);
        $this->assertSame(3, AuditEvent::where('envelope_id', $env->id)->where('action', 'reminder_sent')->count());
        $this->assertCount(0, $this->reminders('dois@teste.test'), 'quem ainda não está na vez não recebe');
    }

    public function test_the_next_turn_in_the_signing_order_gets_its_own_reminders(): void
    {
        $env = $this->sentEnvelope(User::factory()->create(), $this->twoSigners());
        foreach (range(1, 3) as $_) {
            $this->nextDay();
        }
        $this->assertCount(3, $this->reminders('um@teste.test'));

        // O Um assina pelo último lembrete; chega a vez do Dois, que recebe o convite e o teto recomeça.
        $this->sign($this->reminders('um@teste.test')->last(), 'Um');
        $env->refresh();
        $this->assertSame(2, $env->current_routing_order);
        $this->assertSame(0, $env->reminders_sent);

        $this->travel(2)->hours();
        $this->artisan('envelopes:process-schedules')->assertSuccessful();
        $this->assertCount(0, $this->reminders('dois@teste.test'), 'o primeiro lembrete espera o prazo inicial depois do convite');

        foreach (range(1, 4) as $_) {
            $this->nextDay();
        }
        $reminders = $this->reminders('dois@teste.test');
        $this->assertCount(3, $reminders, 'antes, a primeira ordem gastava o teto e a segunda não recebia nenhum');
        $this->assertSame('dois@teste.test', Recipient::findByToken(Str::afterLast((string) $reminders->last()->actionUrl, '/'))?->email);
        $this->assertCount(3, $this->reminders('um@teste.test'), 'quem já assinou não recebe mais');
    }

    public function test_sending_the_corrections_restarts_the_cap(): void
    {
        $sender = User::factory()->create();
        $env = $this->sentEnvelope($sender, [['type' => 'signer', 'name' => 'Um', 'email' => 'um@teste.test', 'routing_order' => 1]]);
        foreach (range(1, 3) as $_) {
            $this->nextDay();
        }
        $this->assertSame(3, $env->fresh()->reminders_sent);

        $this->actingAs($sender)->post(route('envelopes.correct', $env))->assertRedirect();
        $this->put(route('envelopes.update', $env), ['subject' => 'Contrato corrigido', 'send' => true])->assertSessionHasNoErrors();
        auth()->logout();
        $this->assertSame('sent', $env->fresh()->status);
        $this->assertSame(0, $env->fresh()->reminders_sent);

        $this->nextDay();
        $this->assertCount(4, $this->reminders('um@teste.test'), 'depois das correções, os lembretes voltam a sair');
    }

    public function test_without_the_feature_for_the_sender_no_automatic_reminder_is_sent(): void
    {
        $sender = User::factory()->create();
        FeatureOverride::create(['feature_key' => 'reminders', 'scope' => 'account', 'scope_id' => $sender->account_id, 'enabled' => false]);
        $env = $this->sentEnvelope($sender, $this->twoSigners());
        $this->assertTrue($env->reminder_enabled, 'a opção do envelope fica guardada');

        foreach (range(1, 3) as $_) {
            $this->nextDay();
        }

        $this->assertCount(0, $this->reminders('um@teste.test'));
        $this->assertSame(0, $env->fresh()->reminders_sent);

        // Com a funcionalidade de volta (ex.: troca de plano), o envelope em curso passa a lembrar.
        FeatureOverride::where('feature_key', 'reminders')->delete();
        app(FeatureManager::class)->flush();
        $this->nextDay();
        $this->assertCount(1, $this->reminders('um@teste.test'));
    }

    public function test_reminders_turned_off_in_the_envelope_are_not_sent(): void
    {
        $env = $this->sentEnvelope(User::factory()->create(), $this->twoSigners(), ['reminder_enabled' => false]);
        foreach (range(1, 3) as $_) {
            $this->nextDay();
        }
        $this->assertCount(0, $this->reminders('um@teste.test'));
        $this->assertNull($env->fresh()->last_reminder_at);
    }

    public function test_prepare_shows_the_lock_and_the_cap(): void
    {
        $sender = User::factory()->create();
        $this->actingAs($sender)->post(route('envelopes.store'))->assertRedirect();
        $env = Envelope::latest()->latest('id')->first();
        $this->get(route('envelopes.prepare', $env))->assertInertia(fn ($p) => $p->component('Envelopes/Prepare')
            ->where('remindersEnabled', true)->where('reminderMax', 3));

        FeatureOverride::create(['feature_key' => 'reminders', 'scope' => 'account', 'scope_id' => $sender->account_id, 'enabled' => false]);
        app(FeatureManager::class)->flush();
        $this->get(route('envelopes.prepare', $env))->assertInertia(fn ($p) => $p->where('remindersEnabled', false));
    }

    public function test_prepare_validates_the_reminder_days(): void
    {
        $sender = User::factory()->create();
        $this->actingAs($sender)->post(route('envelopes.store'))->assertRedirect();
        $env = Envelope::latest()->latest('id')->first();

        $this->put(route('envelopes.update', $env), ['reminder_delay_days' => 0, 'reminder_frequency_days' => 61])
            ->assertSessionHasErrors(['reminder_delay_days', 'reminder_frequency_days']);
        $this->put(route('envelopes.update', $env), ['reminder_delay_days' => null])->assertSessionHasErrors('reminder_delay_days');
        $this->put(route('envelopes.update', $env), ['reminder_enabled' => false, 'reminder_delay_days' => 4, 'reminder_frequency_days' => 7])->assertSessionHasNoErrors();
        $this->assertSame([false, 4, 7], [$env->fresh()->reminder_enabled, $env->fresh()->reminder_delay_days, $env->fresh()->reminder_frequency_days]);
    }

    public function test_account_defaults_apply_to_new_envelopes_and_only_admins_change_them(): void
    {
        $admin = User::factory()->create();
        $this->actingAs($admin)->get(route('settings.account'))->assertInertia(fn ($p) => $p->where('account.reminders', ['enabled' => true, 'delay' => 1, 'frequency' => 2]));

        $payload = ['name' => 'Empresa Teste', 'reminders' => ['enabled' => true, 'delay' => 3, 'frequency' => 5], 'expiration' => ['enabled' => true, 'days' => 30, 'warn' => 2]];
        $this->put(route('settings.account.update'), array_replace_recursive($payload, ['reminders' => ['delay' => 0, 'frequency' => 61]]))
            ->assertSessionHasErrors(['reminders.delay', 'reminders.frequency']);
        $this->put(route('settings.account.update'), $payload)->assertSessionHasNoErrors();
        $this->get(route('settings.account'))->assertInertia(fn ($p) => $p->where('account.reminders', ['enabled' => true, 'delay' => 3, 'frequency' => 5]));

        $this->post(route('envelopes.store'))->assertRedirect();
        $env = Envelope::latest()->latest('id')->first();
        $this->assertSame([true, 3, 5], [$env->reminder_enabled, $env->reminder_delay_days, $env->reminder_frequency_days]);

        $this->put(route('settings.account.update'), array_replace_recursive($payload, ['reminders' => ['enabled' => false]]))->assertSessionHasNoErrors();
        $this->post(route('envelopes.store'))->assertRedirect();
        $this->assertSame(1, Envelope::where('reminder_enabled', false)->count(), 'o segundo rascunho sai sem lembretes');

        $sender = User::factory()->role('sender')->create(['account_id' => $admin->account_id]);
        $this->actingAs($sender)->put(route('settings.account.update'), $payload)->assertForbidden();
        $this->assertFalse((bool) $admin->account->fresh()->setting('reminders.enabled', true));
    }

    /** Decisão de 23/12/2026: nada de lembrete de madrugada; o que cairia fora do horário sai às 8h, uma vez só. */
    public function test_reminders_leave_only_from_8h_to_20h(): void
    {
        $this->travelTo(Carbon::parse('2027-03-01 23:10', Dates::tz())->utc());
        $env = $this->sentEnvelope($sender = User::factory()->create(), $this->twoSigners());
        $at = [];
        for ($hour = Carbon::parse('2027-03-02 00:00', Dates::tz()); $hour->lt('2027-03-05 07:00'); $hour->addHour()) {
            $this->travelTo($hour->copy()->utc());
            $before = $this->reminders('um@teste.test')->count();
            $this->artisan('envelopes:process-schedules')->assertSuccessful();
            if ($this->reminders('um@teste.test')->count() > $before) {
                $at[] = $hour->format('d H');
            }
        }
        $this->assertSame(['03 08', '04 08'], $at);

        // Lembrar, à mão, sai na hora.
        $this->travelTo(Carbon::parse('2027-03-05 22:30', Dates::tz())->utc());
        $this->actingAs($sender)->post(route('envelopes.recipients.remind', [$env, $env->recipients[0]]))->assertSessionHasNoErrors();
        $this->assertCount(3, $this->reminders('um@teste.test'));
        // E o prazo vale até a meia-noite: o envelope vencido encerra a qualquer hora.
        $env->update(['expire_enabled' => true, 'expires_at' => Carbon::parse('2027-03-05 23:59:59', Dates::tz())->utc()]);
        $this->travelTo(Carbon::parse('2027-03-06 01:00', Dates::tz())->utc());
        $this->artisan('envelopes:process-schedules')->assertSuccessful();
        $this->assertSame('expired', $env->fresh()->status);
    }

    /** O aviso de prazo sai às 9h: o lembrete que ficou da madrugada não sai uma hora antes dele. */
    public function test_the_expiration_warning_of_the_morning_takes_the_place_of_the_reminder(): void
    {
        $this->travelTo(Carbon::parse('2027-03-01 22:00', Dates::tz())->utc());
        $this->sentEnvelope(User::factory()->create(), $this->twoSigners(), ['reminder_delay_days' => 2, 'expire_warn_days' => 2, 'expires_at' => Carbon::parse('2027-03-06 23:59:59', Dates::tz())->utc()]);
        Envelope::query()->update(['expires_at' => Carbon::parse('2027-03-06 23:59:59', Dates::tz())->utc()]);
        foreach (range(0, 12) as $hour) {
            $this->travelTo(Carbon::parse('2027-03-04', Dates::tz())->setTime($hour, 0)->utc());
            $this->artisan('envelopes:process-schedules')->assertSuccessful();
        }
        $this->assertCount(0, $this->reminders('um@teste.test'));
        $this->assertCount(1, Mail::queued(EnvelopeNotification::class, fn (EnvelopeNotification $m) => str_starts_with($m->mailSubject, 'Expira em breve: ')));
    }

    /** Decisão de 23/12/2026: a correção aberta e esquecida avisa quem enviou no sino, uma vez só e nunca em bando. */
    public function test_a_forgotten_correction_tells_the_sender_once(): void
    {
        $env = $this->sentEnvelope($sender = User::factory()->create(), $this->twoSigners());
        $this->actingAs($sender)->post(route('envelopes.correct', $env))->assertRedirect();
        $bell = fn () => UserNotification::where('user_id', $sender->id)->where('type', 'envelope.correction_waiting');
        $sweep = fn () => $this->artisan('envelopes:process-schedules')->assertSuccessful();

        $this->travel(47)->hours();
        $sweep();
        $this->assertSame(0, $bell()->count());
        $this->travel(2)->hours();
        foreach (range(1, 4) as $_) {
            $sweep();
            $this->travel(1)->days();
        }
        $notice = NotificationCatalog::present($bell()->sole());
        $this->assertSame(['A correção de “Contrato com lembretes” ainda não foi enviada', route('envelopes.show', $env, false)], [$notice['title'], $notice['url']]);
        $this->assertStringEndsWith('Até você enviar as correções, ninguém consegue assinar.', $notice['body']);

        // A primeira execução encontra meses de correções esquecidas: poucos avisos por dia, e nada das mais antigas que o sino.
        foreach (range(1, 12) as $i) {
            $env->replicate(['id'])->forceFill(['subject' => "Antigo {$i}", 'status' => 'correct', 'status_changed_at' => now()->subDays(80 + $i)->addHours(1)])->save();
        }
        $sweep();
        $this->assertSame(['Contrato com lembretes', 'Antigo 1', 'Antigo 2', 'Antigo 3', 'Antigo 4', 'Antigo 5'], $bell()->orderBy('id')->get()->map(fn ($n) => $n->data['envelope'])->all());
        $sweep();
        $this->assertSame(6, $bell()->count());
        // Depois que o sino apaga os avisos velhos, nenhum volta.
        $this->travel(100)->days();
        $this->artisan('notifications:prune');
        $sweep();
        $this->assertSame(0, $bell()->count());
    }
}
