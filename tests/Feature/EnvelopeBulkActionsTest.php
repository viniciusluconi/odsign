<?php

namespace Tests\Feature;

use App\Models\Envelope;
use App\Models\FeatureOverride;
use App\Models\Folder;
use App\Models\User;
use App\Services\FeatureManager;
use Tests\TestCase;

/**
 * Ações em lote nos envelopes (funcionalidade `bulk_actions`, `envelopes.bulk`): excluir com Desfazer só do que este
 * pedido excluiu, restaurar, mover para uma pasta própria (sem tirar da pasta quando a escolhida não vale), a regra de
 * quem altera (remetente ou administrador) e o isolamento entre contas.
 */
class EnvelopeBulkActionsTest extends TestCase
{
    private const NOTHING_CHANGED = 'Nenhum envelope foi alterado: só quem enviou o envelope ou um administrador da conta pode alterá-lo. Atualize a página e confira.';

    protected function envelope(User $sender, string $subject, string $status = 'created', bool $template = false): Envelope
    {
        return Envelope::forceCreate(['account_id' => $sender->account_id, 'sender_id' => $sender->id, 'subject' => $subject, 'status' => $status, 'is_template' => $template]);
    }

    public function test_delete_skips_in_progress_and_others_and_undo_restores_only_what_was_deleted(): void
    {
        $sender = User::factory()->role('sender')->create();
        $colleague = User::factory()->role('sender')->create(['account_id' => $sender->account_id]);
        $draft = $this->envelope($sender, 'Rascunho');
        $completed = $this->envelope($sender, 'Concluído', 'completed');
        $sent = $this->envelope($sender, 'Em curso', 'sent');
        $theirs = $this->envelope($colleague, 'Do colega');
        $template = $this->envelope($sender, 'Modelo', template: true);
        // Já estava em Eliminados: o Desfazer deste lote não pode trazê-lo de volta.
        $old = $this->envelope($sender, 'Eliminado antes');
        $old->delete();

        $ids = [$draft->id, $completed->id, $sent->id, $theirs->id, $template->id, $old->id];
        $this->actingAs($sender)->post(route('envelopes.bulk'), ['action' => 'delete', 'ids' => $ids])
            ->assertSessionHas('success', '2 envelope(s) excluído(s). 1 em curso não foi alterado (anule antes).')
            ->assertSessionHas('undo', fn (array $undo) => $undo['url'] === route('envelopes.bulk') && $undo['data']['action'] === 'restore'
                && collect($undo['data']['ids'])->sort()->values()->all() === collect([$draft->id, $completed->id])->sort()->values()->all());
        $this->assertSoftDeleted($draft);
        $this->assertSoftDeleted($completed);
        $this->assertNotSoftDeleted($sent);
        $this->assertNotSoftDeleted($theirs);
        $this->assertNotSoftDeleted($template);
        $this->assertSame(1, $draft->auditEvents()->where('action', 'deleted')->count());

        // Desfazer (o que o aviso manda): volta só o que foi eliminado agora.
        $this->post(route('envelopes.bulk'), ['action' => 'restore', 'ids' => [$draft->id, $completed->id]])->assertSessionHas('success', '2 envelope(s) restaurado(s).');
        $this->assertNotSoftDeleted($draft);
        $this->assertNotSoftDeleted($completed);
        $this->assertSoftDeleted($old);

        // Restaurar da pasta Eliminados: o próprio sim, o do colega não.
        $theirs->delete();
        $this->post(route('envelopes.bulk'), ['action' => 'restore', 'ids' => [$old->id, $theirs->id]])->assertSessionHas('success', '1 envelope(s) restaurado(s).');
        $this->assertNotSoftDeleted($old);
        $this->assertSoftDeleted($theirs);
    }

    public function test_an_admin_changes_any_envelope_of_the_account_but_never_of_another_account(): void
    {
        $admin = User::factory()->create();
        $sender = User::factory()->role('sender')->create(['account_id' => $admin->account_id]);
        $outsider = User::factory()->create();
        $ours = $this->envelope($sender, 'Da conta');
        $foreign = $this->envelope($outsider, 'De outra conta');

        $this->actingAs($admin)->post(route('envelopes.bulk'), ['action' => 'delete', 'ids' => [$ours->id, $foreign->id]])
            ->assertSessionHas('success', '1 envelope(s) excluído(s).');
        $this->assertSoftDeleted($ours);
        $this->assertNotSoftDeleted($foreign);

        $foreign->delete();
        $this->post(route('envelopes.bulk'), ['action' => 'restore', 'ids' => [$foreign->id]])
            ->assertSessionHas('error', self::NOTHING_CHANGED)->assertSessionMissing('success');
        $this->assertSoftDeleted($foreign);
    }

    public function test_nothing_changed_is_an_error_and_not_a_zero_success(): void
    {
        $sender = User::factory()->role('sender')->create();
        $colleague = User::factory()->role('sender')->create(['account_id' => $sender->account_id]);
        $folder = Folder::create(['account_id' => $sender->account_id, 'user_id' => $sender->id, 'name' => 'Clientes']);
        $theirs = $this->envelope($colleague, 'Do colega');
        $mine = $this->envelope($sender, 'Meu');

        // Só envelopes do colega (por exemplo, em Aguardando você): nada muda e o aviso é de erro, sem Desfazer.
        $this->actingAs($sender)->post(route('envelopes.bulk'), ['action' => 'delete', 'ids' => [$theirs->id]])
            ->assertSessionHas('error', self::NOTHING_CHANGED)->assertSessionMissing('success')->assertSessionMissing('undo');
        $this->post(route('envelopes.bulk'), ['action' => 'move', 'ids' => [$theirs->id], 'folder_id' => $folder->id])
            ->assertSessionHas('error', self::NOTHING_CHANGED);
        $this->assertNotSoftDeleted($theirs);
        $this->assertNull($theirs->fresh()->folder_id);

        // O segundo pedido de um clique duplo (já excluídos): o primeiro aviso, com o Desfazer, não é trocado por "0".
        $this->post(route('envelopes.bulk'), ['action' => 'delete', 'ids' => [$mine->id]])->assertSessionHas('undo');
        $this->post(route('envelopes.bulk'), ['action' => 'delete', 'ids' => [$mine->id]])->assertSessionHas('error', self::NOTHING_CHANGED);
        $this->assertSoftDeleted($mine);

        // Só envelopes em curso: o aviso conta os que ficaram de fora, no plural.
        $a = $this->envelope($sender, 'A', 'sent');
        $b = $this->envelope($sender, 'B', 'correct');
        $this->post(route('envelopes.bulk'), ['action' => 'delete', 'ids' => [$a->id, $b->id]])
            ->assertSessionHas('success', '0 envelope(s) excluído(s). 2 em curso não foram alterados (anule antes).')->assertSessionMissing('undo');
        $this->assertNotSoftDeleted($a);
        $this->assertNotSoftDeleted($b);
    }

    public function test_move_only_to_an_own_folder_and_remove_from_folder(): void
    {
        $user = User::factory()->role('sender')->create();
        $colleague = User::factory()->role('sender')->create(['account_id' => $user->account_id]);
        $mine = Folder::create(['account_id' => $user->account_id, 'user_id' => $user->id, 'name' => 'Clientes']);
        $other = Folder::create(['account_id' => $user->account_id, 'user_id' => $user->id, 'name' => 'Fornecedores']);
        $theirs = Folder::create(['account_id' => $user->account_id, 'user_id' => $colleague->id, 'name' => 'Do colega']);
        $a = $this->envelope($user, 'A');
        $b = $this->envelope($user, 'B', 'sent');

        $this->actingAs($user)->post(route('envelopes.bulk'), ['action' => 'move', 'ids' => [$a->id, $b->id], 'folder_id' => $mine->id])
            ->assertSessionHas('success', '2 envelope(s) movido(s).')->assertSessionMissing('undo');
        $this->assertSame([$mine->id, $mine->id], [$a->fresh()->folder_id, $b->fresh()->folder_id]);

        // Pasta de outra pessoa, eliminada ou inexistente: nada muda (antes, os envelopes saíam da pasta).
        $other->delete();
        foreach ([$theirs->id, $other->id, 999999] as $folderId) {
            $this->post(route('envelopes.bulk'), ['action' => 'move', 'ids' => [$a->id], 'folder_id' => $folderId])
                ->assertSessionHas('error', 'A pasta escolhida não existe mais. Atualize a página e tente de novo.')->assertSessionMissing('success');
            $this->assertSame($mine->id, $a->fresh()->folder_id);
        }

        // Remover da pasta.
        $this->post(route('envelopes.bulk'), ['action' => 'move', 'ids' => [$a->id], 'folder_id' => null])->assertSessionHas('success', '1 envelope(s) movido(s).');
        $this->assertNull($a->fresh()->folder_id);
        $this->assertSame($mine->id, $b->fresh()->folder_id);
    }

    public function test_without_folders_only_removing_from_a_folder_is_allowed(): void
    {
        $user = User::factory()->create();
        $folder = Folder::create(['account_id' => $user->account_id, 'user_id' => $user->id, 'name' => 'Antiga']);
        $envelope = $this->envelope($user, 'Na pasta');
        $envelope->update(['folder_id' => $folder->id]);
        $other = $this->envelope($user, 'Fora da pasta');
        FeatureOverride::create(['scope' => 'account', 'scope_id' => $user->account_id, 'feature_key' => 'folders', 'enabled' => false]);
        app(FeatureManager::class)->flush();

        $this->actingAs($user)->post(route('envelopes.bulk'), ['action' => 'move', 'ids' => [$other->id], 'folder_id' => $folder->id])->assertForbidden();
        $this->assertNull($other->fresh()->folder_id);
        $this->post(route('envelopes.bulk'), ['action' => 'move', 'ids' => [$envelope->id], 'folder_id' => null])->assertSessionHas('success', '1 envelope(s) movido(s).');
        $this->assertNull($envelope->fresh()->folder_id);
    }

    public function test_the_feature_the_account_and_the_input_are_checked(): void
    {
        $user = User::factory()->create();
        $envelope = $this->envelope($user, 'Contrato');

        // Lista: as caixas de seleção dependem da funcionalidade, que a página recebe.
        $this->actingAs($user)->get(route('envelopes.index'))->assertInertia(fn ($p) => $p->where('features.bulk_actions', true));

        $this->post(route('envelopes.bulk'), ['action' => 'archive', 'ids' => [$envelope->id]])->assertSessionHasErrors('action');
        $this->post(route('envelopes.bulk'), ['action' => 'delete', 'ids' => []])->assertSessionHasErrors('ids');
        $this->post(route('envelopes.bulk'), ['action' => 'delete', 'ids' => [['x' => $envelope->id]]])->assertSessionHasErrors('ids.0');
        $this->post(route('envelopes.bulk'), ['action' => 'delete', 'ids' => ['1 or 1=1']])->assertSessionHasErrors('ids.0');
        $this->assertNotSoftDeleted($envelope);

        FeatureOverride::create(['scope' => 'account', 'scope_id' => $user->account_id, 'feature_key' => 'bulk_actions', 'enabled' => false]);
        app(FeatureManager::class)->flush();
        $this->get(route('envelopes.index'))->assertInertia(fn ($p) => $p->where('features.bulk_actions', false));
        $this->post(route('envelopes.bulk'), ['action' => 'delete', 'ids' => [$envelope->id]])->assertForbidden();
        $this->assertNotSoftDeleted($envelope);
        // Um por vez continua valendo, pelo menu de cada linha.
        $this->delete(route('envelopes.destroy', $envelope))->assertRedirect();
        $this->assertSoftDeleted($envelope);
    }

    public function test_a_user_without_an_account_cannot_reach_envelopes_of_any_account(): void
    {
        $owner = User::factory()->create();
        $envelope = $this->envelope($owner, 'De um cliente');
        // Sem conta (Superadmin da plataforma) não há tenant: sem a barreira, o administrador alcançaria todas as contas.
        $sa = User::factory()->superadmin()->create(['account_id' => null]);

        $this->actingAs($sa)->post(route('envelopes.bulk'), ['action' => 'delete', 'ids' => [$envelope->id]])->assertForbidden();
        $this->assertNotSoftDeleted($envelope);
    }
}
