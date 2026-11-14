<?php

namespace Tests\Feature;

use App\Models\Contact;
use App\Models\User;
use Tests\TestCase;

/**
 * Lista de contatos: ordenação por coluna (A–Z / Z–A), contatos da conta toda (sem pessoal nem compartilhado) e ações em
 * lote (eliminar com Desfazer e restaurar).
 */
class ContactListTest extends TestCase
{
    public function test_contacts_are_sorted_by_the_chosen_column_in_both_directions(): void
    {
        $user = User::factory()->role('sender')->create();
        foreach ([['Carla', 'c@x.test', 'Beta', '5511990000003'], ['Ana', 'z@x.test', null, '5511990000001'], ['Bruno', 'a@x.test', 'Alfa', '5511990000002']] as [$name, $email, $company, $phone]) {
            Contact::create(['account_id' => $user->account_id, 'user_id' => $user->id, 'name' => $name, 'email' => $email, 'company' => $company, 'phone' => $phone]);
        }
        $names = fn (array $query) => collect($this->actingAs($user)->get(route('contacts.index', $query))->viewData('page')['props']['contacts']['data'])->pluck('name')->all();

        $this->assertSame(['Ana', 'Bruno', 'Carla'], $names([]));
        $this->assertSame(['Carla', 'Bruno', 'Ana'], $names(['sort' => 'name', 'dir' => 'desc']));
        $this->assertSame(['Bruno', 'Carla', 'Ana'], $names(['sort' => 'email']));
        $this->assertSame(['Carla', 'Bruno', 'Ana'], $names(['sort' => 'phone', 'dir' => 'desc']));
        $this->assertSame(['Ana', 'Bruno', 'Carla'], $names(['sort' => 'shared']), 'a coluna Tipo saiu');
        $this->get(route('contacts.index', ['sort' => 'company', 'dir' => 'desc']))->assertInertia(fn ($p) => $p->where('filters.sort', 'company')->where('filters.dir', 'desc'));
    }

    public function test_every_user_of_the_account_sees_edits_and_removes_any_contact_and_other_accounts_do_not(): void
    {
        $user = User::factory()->role('sender')->create();
        $viewer = User::factory()->role('viewer')->create(['account_id' => $user->account_id]);
        $outsider = User::factory()->create();
        $mine = Contact::create(['account_id' => $user->account_id, 'user_id' => $user->id, 'name' => 'Meu', 'email' => 'meu@x.test']);
        $colleague = Contact::create(['account_id' => $user->account_id, 'user_id' => $viewer->id, 'name' => 'Do colega', 'email' => 'colega@x.test']);
        $foreign = Contact::create(['account_id' => $outsider->account_id, 'user_id' => $outsider->id, 'name' => 'De fora', 'email' => 'fora@x.test']);

        // Quem não cadastrou (e nem é administrador) vê, edita e elimina: a agenda é da conta.
        $this->actingAs($viewer)->get(route('contacts.index'))->assertInertia(fn ($p) => $p->has('contacts.data', 2)->missing('contacts.data.0.shared')->missing('contacts.data.0.can_edit'));
        $this->put(route('contacts.update', $mine), ['name' => 'Meu (editado)', 'email' => 'meu@x.test'])->assertSessionHasNoErrors();
        $this->assertSame('Meu (editado)', $mine->fresh()->name);
        $this->put(route('contacts.update', $foreign), ['name' => 'Outra conta'])->assertNotFound();
        $this->delete(route('contacts.destroy', $foreign))->assertNotFound();

        $ids = [$mine->id, $colleague->id, $foreign->id];
        $this->post(route('contacts.bulk'), ['action' => 'delete', 'ids' => $ids])
            ->assertSessionHas('success', '2 contato(s) eliminado(s).')
            ->assertSessionHas('undo', fn ($undo) => $undo['data'] === ['action' => 'restore', 'ids' => [$mine->id, $colleague->id]]);
        $this->assertSame(2, Contact::onlyTrashed()->count());
        $this->assertNotSoftDeleted($foreign);

        $this->post(route('contacts.bulk'), ['action' => 'restore', 'ids' => $ids])->assertSessionHas('success', '2 contato(s) restaurado(s).');
        $this->assertSame(0, Contact::onlyTrashed()->count());
        $this->post(route('contacts.bulk'), ['action' => 'share', 'ids' => $ids])->assertSessionHasErrors('action');
        $this->post(route('contacts.bulk'), ['action' => 'apagar-tudo', 'ids' => $ids])->assertSessionHasErrors('action');
    }
}
