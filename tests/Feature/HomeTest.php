<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Models\Envelope;
use App\Models\User;
use App\Models\UserNotification;
use Tests\TestCase;

/** Início pela ordem do trabalho (24/12/2026): o que precisa da pessoa, o que está em andamento e os últimos, da conta toda. */
class HomeTest extends TestCase
{
    protected function envelope(User $sender, array $data = [], array $people = [['Ana Lima', 'ana@teste.test']]): Envelope
    {
        $e = Envelope::forceCreate($data + ['account_id' => $sender->account_id, 'sender_id' => $sender->id, 'subject' => 'Contrato', 'status' => 'sent',
            'current_routing_order' => 1, 'sent_at' => now(), 'status_changed_at' => now()->subHour()]);
        foreach ($people as [$name, $email]) {
            $e->recipients()->forceCreate(['type' => 'signer', 'name' => $name, 'email' => $email, 'routing_order' => 1, 'status' => $e->status === 'completed' ? 'completed' : 'sent']);
        }

        return $e;
    }

    /** @return array<string, mixed> */
    protected function home(User $user): array
    {
        return $this->actingAs($user)->get(route('home'))->assertOk()->viewData('page')['props'];
    }

    protected function ids(array $rows): array
    {
        return array_column(json_decode(json_encode($rows), true), 'id');
    }

    public function test_the_lists_show_the_whole_account_to_who_sees_it_and_only_their_own_to_who_just_sends(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $sender = User::factory()->create(['role' => 'sender', 'account_id' => $admin->account_id]);
        $viewer = User::factory()->create(['role' => 'viewer', 'account_id' => $admin->account_id]);
        $colleague = User::factory()->create(['role' => 'sender', 'account_id' => $admin->account_id]);
        $running = $this->envelope($colleague);
        $done = $this->envelope($colleague, ['status' => 'completed', 'completed_at' => now()]);
        $draft = $this->envelope($colleague, ['status' => 'created', 'sent_at' => null]);
        $own = $this->envelope($sender);
        // Outra conta nunca aparece.
        $this->envelope(User::factory()->create(['account_id' => Account::factory()->create()->id]));

        foreach ([$admin, $viewer] as $u) {
            $home = $this->home($u);
            $this->assertEqualsCanonicalizing([$running->id, $own->id], $this->ids($home['progress']));
            $this->assertSame([$done->id], $this->ids($home['recent']), 'o rascunho do colega não entra');
            $this->assertSame(['waiting' => 2, 'drafts' => 0, 'completed' => 1], $home['overview']);
        }
        $home = $this->home($sender);
        $this->assertSame([$own->id], $this->ids($home['progress']));
        $this->assertSame([], $this->ids($home['recent']));
        $this->assertSame(['waiting' => 1, 'drafts' => 0, 'completed' => 0], $home['overview']);
        $this->assertSame(1, $this->home($colleague)['overview']['drafts']);
        $this->assertNotNull($draft);
    }

    public function test_only_who_manages_the_envelope_reminds_from_home(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $viewer = User::factory()->create(['role' => 'viewer', 'account_id' => $admin->account_id]);
        $one = $this->envelope($admin);
        $two = $this->envelope($admin, ['updated_at' => now()->subDay()], [['Ana Lima', 'ana@teste.test'], ['Bruno Reis', 'bruno@teste.test']]);

        $rows = collect($this->home($admin)['progress'])->keyBy('id');
        $this->assertSame($one->recipients()->value('id'), $rows[$one->id]['remind']);
        $this->assertNull($rows[$two->id]['remind'], 'com duas pessoas na vez, o botão não diria quem recebe');
        $this->assertNull(collect($this->home($viewer)['progress'])->firstWhere('id', $one->id)['remind']);
    }

    public function test_what_needs_the_person_comes_first_and_no_envelope_shows_twice(): void
    {
        $user = User::factory()->create(['role' => 'admin']);
        $colleague = User::factory()->create(['role' => 'sender', 'account_id' => $user->account_id]);
        $sign = $this->envelope($colleague, [], [[$user->name, $user->email]]);
        $expiring = $this->envelope($user, ['expires_at' => now()->addDays(2)]);
        $far = $this->envelope($user, ['expires_at' => now()->addDays(30)]);
        // O prazo de um envelope do colega é com ele: fica em andamento, no alto da lista e com os dias.
        $theirs = $this->envelope($colleague, ['expires_at' => now()->addDay(), 'updated_at' => now()->subDays(3)]);

        $home = $this->home($user);
        $this->assertSame([$sign->id], $this->ids($home['tasks']));
        $this->assertSame([$expiring->id], $this->ids($home['attention']));
        $this->assertSame(['tasks' => 1, 'attention' => 1], $home['pending']);
        $this->assertSame(2, $home['attention'][0]['expires_in']);
        $this->assertSame([$theirs->id, $far->id], $this->ids($home['progress']));
        $this->assertSame(1, $home['progress'][0]['expires_in']);
        $this->assertNull($home['progress'][1]['expires_in']);
        $this->assertSame([], $this->ids($home['recent']));
    }

    public function test_the_invite_that_did_not_arrive_shows_until_the_correction_or_the_opening(): void
    {
        $user = User::factory()->create(['role' => 'admin']);
        $e = $this->envelope($user, ['expires_at' => now()->addDays(2)]);
        UserNotification::create(['user_id' => $user->id, 'type' => 'envelope.delivery_failed', 'category' => 'envelopes', 'subject_type' => 'envelope', 'subject_id' => $e->id,
            'data' => ['actor' => 'Ana Lima', 'channel' => 'whatsapp', 'action' => 'signing_invite', 'problem' => 'failed'], 'created_at' => now()]);

        $home = $this->home($user);
        $this->assertSame([$e->id], $this->ids($home['attention']));
        $this->assertSame('Ana Lima', $home['attention'][0]['undelivered']);
        $this->assertSame(1, $home['pending']['attention'], 'o prazo e o convite do mesmo envelope contam uma vez');

        $e->recipients()->update(['status' => 'delivered']);
        $this->assertNull($this->home($user)['attention'][0]['undelivered'], 'a pessoa abriu o documento');
        $e->recipients()->update(['status' => 'sent']);
        $e->update(['status_changed_at' => now()->addMinute()]);
        $this->assertNull($this->home($user)['attention'][0]['undelivered'], 'o envelope foi corrigido depois do aviso');
    }

    public function test_the_most_used_templates_start_from_home_only_for_who_sends(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $viewer = User::factory()->create(['role' => 'viewer', 'account_id' => $admin->account_id]);
        foreach ([['Aluguel', 1, true], ['Procuração', 9, true], ['Sem documento', 99, false]] as [$name, $uses, $document]) {
            $t = $this->envelope($admin, ['is_template' => true, 'status' => 'created', 'template_name' => $name, 'template_use_count' => $uses, 'sent_at' => null], []);
            if ($document) {
                $t->documents()->forceCreate(['name' => 'a.pdf', 'original_path' => 'a.pdf', 'pdf_path' => 'a.pdf']);
            }
        }

        $this->assertSame(['Procuração', 'Aluguel'], array_column($this->home($admin)['templates'], 'name'));
        $this->assertSame([], $this->home($viewer)['templates']);
    }
}
