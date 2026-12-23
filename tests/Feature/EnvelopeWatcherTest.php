<?php

namespace Tests\Feature;

use App\Mail\EnvelopeNotification;
use App\Models\Account;
use App\Models\Envelope;
use App\Models\Recipient;
use App\Models\User;
use App\Models\UserNotification;
use App\Services\SigningService;
use Illuminate\Support\Facades\Mail;
use Tests\Concerns\SendsEnvelopes;
use Tests\TestCase;

/** Quem recebe os avisos do envelope: quem enviou, enquanto está ativo na conta; sem ele, um administrador dela (Envelope::watcher). */
class EnvelopeWatcherTest extends TestCase
{
    use SendsEnvelopes;

    /** @return list<string> os avisos por e-mail a quem cuida do envelope, sem o convite nem o documento de quem assina */
    private function mails(User $user): array
    {
        return Mail::queued(EnvelopeNotification::class, fn ($m) => $m->hasTo($user->email))->map(fn ($m) => $m->mailSubject)->values()->all();
    }

    /** @return list<string> */
    private function bell(User $user): array
    {
        return UserNotification::where('user_id', $user->id)->where('type', 'like', 'envelope.%')->orderBy('id')->pluck('type')->all();
    }

    /** O envelope aberto e recusado por Ana, e outro concluído por ela, depois de $change em quem enviou. @return array{User, User} */
    private function story(\Closure $change): array
    {
        Mail::fake();
        $admin = User::factory()->create(['name' => 'Administradora']);
        User::factory()->create(['account_id' => $admin->account_id, 'name' => 'Outro administrador']);
        $sender = User::factory()->role('sender')->create(['account_id' => $admin->account_id, 'name' => 'Remetente']);
        [$declined, $signed] = [$this->sent($sender, [$this->person('Ana', 'ana@teste.test')]), $this->sent($sender, [$this->person('Ana', 'ana@teste.test')])];
        $change($sender);
        auth()->logout();
        Mail::fake();
        $token = fn (Envelope $e) => Recipient::where('envelope_id', $e->id)->sole()->shareToken();
        $this->get(route('signing.show', $token($declined)))->assertOk();
        app(SigningService::class)->decline(Recipient::where('envelope_id', $declined->id)->sole(), 'Valor errado');
        $this->post(route('signing.consent', $token($signed)));
        $this->post(route('signing.finish', $token($signed)))->assertSessionHasNoErrors();
        $this->assertSame('completed', $signed->fresh()->status);

        return [$sender, $admin];
    }

    public function test_whoever_sent_and_is_active_in_the_account_is_told(): void
    {
        [$sender, $admin] = $this->story(fn (User $sender) => null);
        $this->assertCount(3, $this->mails($sender));
        $this->assertContains('envelope.declined', $this->bell($sender));
        $this->assertSame([[], []], [$this->mails($admin), $this->bell($admin)]);
    }

    public function test_without_the_sender_an_administrator_of_the_account_is_told_instead(): void
    {
        $changes = [
            'bloqueado' => fn (User $sender) => $sender->update(['status' => 'blocked']),
            'em outra conta' => fn (User $sender) => $sender->update(['account_id' => Account::factory()->create()->id]),
        ];
        foreach ($changes as $how => $change) {
            [$sender, $admin] = $this->story($change);
            $this->assertSame([[], []], [$this->mails($sender), $this->bell($sender)], $how);
            $this->assertCount(3, $this->mails($admin), $how);
            $this->assertContains('envelope.declined', $this->bell($admin), $how);
            $this->assertContains('envelope.completed', $this->bell($admin), $how);
            $this->assertSame(0, UserNotification::whereNotIn('user_id', [$admin->id, $sender->id])->where('type', 'like', 'envelope.%')->where('account_id', $admin->account_id)->count(), 'só um administrador');
        }
    }
}
