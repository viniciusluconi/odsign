<?php

namespace Tests\Feature;

use App\Models\Contact;
use App\Models\User;
use Tests\TestCase;

/** Lista de contatos: ordenação por coluna (A–Z / Z–A) e ações em lote (eliminar com Desfazer, restaurar, compartilhar). */
class ContactListTest extends TestCase
{
    public function test_contacts_are_sorted_by_the_chosen_column_in_both_directions(): void
    {
        $user = User::factory()->role('sender')->create();
        foreach ([['Carla', 'c@x.test', 'Beta'], ['Ana', 'z@x.test', null], ['Bruno', 'a@x.test', 'Alfa']] as [$name, $email, $company]) {
            Contact::create(['account_id' => $user->account_id, 'user_id' => $user->id, 'name' => $name, 'email' => $email, 'company' => $company]);
        }
        $names = fn (array $query) => collect($this->actingAs($user)->get(route('contacts.index', $query))->viewData('page')['props']['contacts']['data'])->pluck('name')->all();

        $this->assertSame(['Ana', 'Bruno', 'Carla'], $names([]));
        $this->assertSame(['Carla', 'Bruno', 'Ana'], $names(['sort' => 'name', 'dir' => 'desc']));
        $this->assertSame(['Bruno', 'Carla', 'Ana'], $names(['sort' => 'email']));
        $this->assertSame(['Ana', 'Bruno', 'Carla'], $names(['sort' => 'nao-existe']));
        $this->get(route('contacts.index', ['sort' => 'company', 'dir' => 'desc']))->assertInertia(fn ($p) => $p->where('filters.sort', 'company')->where('filters.dir', 'desc'));
    }

    public function test_bulk_actions_only_touch_contacts_the_user_can_edit(): void
    {
        $user = User::factory()->role('sender')->create();
        $other = User::factory()->role('sender')->create(['account_id' => $user->account_id]);
        $mine = collect(range(1, 2))->map(fn ($i) => Contact::create(['account_id' => $user->account_id, 'user_id' => $user->id, 'name' => "Meu {$i}", 'email' => "m{$i}@x.test"]));
        $shared = Contact::create(['account_id' => $user->account_id, 'user_id' => $other->id, 'name' => 'Do colega', 'email' => 'colega@x.test', 'shared' => true]);
        $ids = $mine->pluck('id')->push($shared->id)->all();

        $this->actingAs($user)->get(route('contacts.index'))->assertInertia(fn ($p) => $p->where('contacts.data', fn ($rows) => collect($rows)->firstWhere('id', $shared->id)['can_edit'] === false));

        $this->post(route('contacts.bulk'), ['action' => 'share', 'ids' => $ids])->assertSessionHas('success', '2 contato(s) compartilhado(s) com a conta. 1 de outras pessoas não foram alterados.');
        $this->assertTrue($mine->every(fn ($c) => $c->fresh()->shared));

        $this->post(route('contacts.bulk'), ['action' => 'delete', 'ids' => $ids])->assertSessionHas('undo', fn ($undo) => $undo['data']['action'] === 'restore' && $undo['data']['ids'] === $mine->pluck('id')->all());
        $this->assertSame(2, Contact::onlyTrashed()->count());
        $this->assertNotSoftDeleted($shared);

        $this->post(route('contacts.bulk'), ['action' => 'restore', 'ids' => $mine->pluck('id')->all()])->assertSessionHas('success', '2 contato(s) restaurado(s).');
        $this->assertSame(0, Contact::onlyTrashed()->count());
        $this->post(route('contacts.bulk'), ['action' => 'apagar-tudo', 'ids' => $ids])->assertSessionHasErrors('action');
    }
}
