<?php

namespace Tests\Feature;

use App\Models\Envelope;
use App\Models\Folder;
use App\Models\User;
use Tests\TestCase;

/**
 * Pasta eliminada com Desfazer (como o resto do app: os envelopes continuam ligados a ela e voltam juntos) e o CSV dos
 * Relatórios com exatamente os envelopes contados na tela (mesmo período, pela criação, e mesmo recorte de remetente).
 */
class FolderAndReportExportTest extends TestCase
{
    protected function draft(User $user, string $subject, int $daysAgo = 0): Envelope
    {
        $this->actingAs($user)->post(route('envelopes.store'))->assertRedirect();
        $envelope = Envelope::envelopes()->where('sender_id', $user->id)->latest('id')->first();
        $envelope->update(['subject' => $subject]);
        if ($daysAgo) {
            Envelope::whereKey($envelope->id)->update(['created_at' => now()->subDays($daysAgo)]);
        }

        return $envelope->fresh();
    }

    public function test_deleting_a_folder_can_be_undone_and_keeps_its_envelopes(): void
    {
        $user = User::factory()->create();
        $folder = Folder::create(['account_id' => $user->account_id, 'user_id' => $user->id, 'name' => 'Clientes']);
        $envelope = $this->draft($user, 'Contrato da pasta');
        $envelope->update(['folder_id' => $folder->id]);

        $this->actingAs($user)->delete(route('folders.destroy', $folder))
            ->assertRedirect(route('envelopes.index'))
            ->assertSessionHas('undo', fn (array $undo) => $undo['url'] === route('folders.restore', $folder->id) && $undo['label'] === 'Desfazer');
        $this->assertSoftDeleted($folder);
        // O envelope continua ligado à pasta (aparece em Todos enquanto ela está eliminada).
        $this->assertSame($folder->id, $envelope->fresh()->folder_id);
        // Some do menu, e o filtro da pasta eliminada volta para Todos os envelopes.
        $this->get(route('envelopes.index'))->assertInertia(fn ($p) => $p->where('folders', []));
        $this->get(route('envelopes.index', ['folder' => 'f'.$folder->id]))->assertRedirect(route('envelopes.index'));
        $this->get(route('envelopes.index'))->assertInertia(fn ($p) => $p->where('envelopes.data.0.subject', 'Contrato da pasta'));

        // Desfazer: a pasta volta com o envelope dentro.
        $this->post(route('folders.restore', $folder->id))->assertRedirect(route('envelopes.index', ['folder' => 'f'.$folder->id]));
        $this->assertNotSoftDeleted($folder);
        $this->get(route('envelopes.index', ['folder' => 'f'.$folder->id]))->assertOk()->assertInertia(fn ($p) => $p->where('envelopes.data.0.id', $envelope->id));
    }

    public function test_only_the_owner_deletes_or_restores_a_folder(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create(['account_id' => $owner->account_id]);
        $folder = Folder::create(['account_id' => $owner->account_id, 'user_id' => $owner->id, 'name' => 'Minha']);

        $this->actingAs($other)->delete(route('folders.destroy', $folder))->assertForbidden();
        $this->assertNotSoftDeleted($folder);
        $folder->delete();
        $this->actingAs($other)->post(route('folders.restore', $folder->id))->assertForbidden();
        $this->assertSoftDeleted($folder);
    }

    public function test_report_export_has_exactly_the_envelopes_counted_in_the_period(): void
    {
        $admin = User::factory()->create();
        $sender = User::factory()->role('sender')->create(['account_id' => $admin->account_id]);
        $this->draft($admin, 'Recente do administrador', 3);
        $this->draft($admin, 'Antigo do administrador', 20);
        $this->draft($sender, 'Recente do remetente', 2);

        // 7 dias: só os criados nos últimos 7 (antes, o arquivo levava 30 dias).
        $csv = $this->actingAs($admin)->get(route('reports.export', ['days' => 7]))->assertOk()->streamedContent();
        $this->assertStringContainsString('Recente do administrador', $csv);
        $this->assertStringContainsString('Recente do remetente', $csv);
        $this->assertStringNotContainsString('Antigo do administrador', $csv);
        // A tela conta os mesmos.
        $this->get(route('reports.index', ['days' => 7]))->assertInertia(fn ($p) => $p->where('totals.drafts', 2));

        $csv = $this->get(route('reports.export', ['days' => 30]))->assertOk()->streamedContent();
        $this->assertStringContainsString('Antigo do administrador', $csv);

        // Quem não é administrador vê só o que enviou, na tela e no arquivo.
        $csv = $this->actingAs($sender)->get(route('reports.export', ['days' => 30]))->assertOk()->streamedContent();
        $this->assertStringContainsString('Recente do remetente', $csv);
        $this->assertStringNotContainsString('do administrador', $csv);
    }

    /** Os cartões dos Relatórios abrem a lista de envelopes com os filtros de Reports/Index.vue: os números batem. */
    public function test_report_cards_open_the_list_with_the_matching_filters(): void
    {
        $admin = User::factory()->create();
        $sender = User::factory()->role('sender')->create(['account_id' => $admin->account_id]);
        foreach (['completed', 'declined', 'voided', 'expired', 'sent'] as $status) {
            Envelope::whereKey($this->draft($admin, "Envelope {$status}", 2)->id)->update(['status' => $status, 'sent_at' => now()->subDay()]);
        }
        Envelope::whereKey($this->draft($sender, 'Do remetente', 1)->id)->update(['status' => 'correct', 'sent_at' => now()->subDay()]);
        $this->draft($admin, 'Rascunho');

        $total = fn (array $status, string $sender) => $this->get(route('envelopes.index', ['status' => $status, 'date' => '30d', 'sender' => $sender]))->viewData('page')['props']['envelopes']['meta']['total'];
        $cards = ['sent' => ['inprogress', 'completed', 'declined', 'voided', 'expired'], 'completed' => ['completed'], 'in_progress' => ['inprogress'], 'declined' => ['declined'], 'voided' => ['voided'], 'expired' => ['expired']];

        $totals = $this->actingAs($admin)->get(route('reports.index', ['days' => 30]))->viewData('page')['props']['totals'];
        $this->assertSame([6, 1, 2, 1, 1, 1], array_values(array_intersect_key($totals, $cards)));
        foreach ($cards as $card => $status) {
            $this->assertSame($totals[$card], $total($status, 'all'), "cartão {$card} do administrador");
        }
        // Quem não é administrador: os próprios envelopes, na tela e na lista.
        $totals = $this->actingAs($sender)->get(route('reports.index', ['days' => 30]))->viewData('page')['props']['totals'];
        foreach ($cards as $card => $status) {
            $this->assertSame($totals[$card], $total($status, 'me'), "cartão {$card} do remetente");
        }
    }
}
