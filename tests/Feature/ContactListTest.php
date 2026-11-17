<?php

namespace Tests\Feature;

use App\Models\ActivityLog;
use App\Models\Contact;
use App\Models\Envelope;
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
            ->assertSessionHas('success', '2 contato(s) excluído(s).')
            ->assertSessionHas('undo', fn ($undo) => $undo['data'] === ['action' => 'restore', 'ids' => [$mine->id, $colleague->id]]);
        $this->assertSame(2, Contact::onlyTrashed()->count());
        $this->assertNotSoftDeleted($foreign);

        $this->post(route('contacts.bulk'), ['action' => 'restore', 'ids' => $ids])->assertSessionHas('success', '2 contato(s) restaurado(s).');
        $this->assertSame(0, Contact::onlyTrashed()->count());
        $this->post(route('contacts.bulk'), ['action' => 'share', 'ids' => $ids])->assertSessionHasErrors('action');
        $this->post(route('contacts.bulk'), ['action' => 'apagar-tudo', 'ids' => $ids])->assertSessionHasErrors('action');

        // Restaurar (também o eliminado) de outra conta: não existe para quem não é dela.
        $foreign->delete();
        $this->post(route('contacts.restore', $foreign->id))->assertNotFound();
        $this->assertSoftDeleted($foreign);
    }

    public function test_a_user_without_an_account_has_no_contact_book(): void
    {
        $owner = User::factory()->create();
        $contact = Contact::create(['account_id' => $owner->account_id, 'user_id' => $owner->id, 'name' => 'Ana Lima', 'email' => 'ana@x.test']);
        // Sem conta (Superadmin da plataforma) não há tenant: sem a barreira, o escopo por conta não valeria.
        $sa = User::factory()->superadmin()->create(['account_id' => null]);
        $this->actingAs($sa);

        $this->get(route('contacts.index'))->assertForbidden();
        $this->getJson(route('contacts.search', ['q' => 'Ana']))->assertForbidden();
        $this->post(route('contacts.store'), ['name' => 'Sem conta'])->assertForbidden();
        $this->put(route('contacts.update', $contact), ['name' => 'Trocado'])->assertForbidden();
        $this->delete(route('contacts.destroy', $contact))->assertForbidden();
        $this->post(route('contacts.bulk'), ['action' => 'delete', 'ids' => [$contact->id]])->assertForbidden();
        $this->post(route('contacts.restore', $contact->id))->assertForbidden();
        $this->getJson(route('search', ['q' => 'Ana']))->assertOk()->assertJsonCount(0, 'contacts');

        $this->assertSame(['Ana Lima', null], [$contact->fresh()->name, $contact->fresh()->deleted_at]);
        $this->assertSame(1, Contact::withoutGlobalScopes()->count());
    }

    public function test_searching_for_zero_filters_and_restoring_twice_logs_once(): void
    {
        $user = User::factory()->create();
        Contact::create(['account_id' => $user->account_id, 'user_id' => $user->id, 'name' => 'Loja 10', 'email' => 'loja@x.test']);
        Contact::create(['account_id' => $user->account_id, 'user_id' => $user->id, 'name' => 'Ana', 'email' => 'ana@x.test']);
        $this->actingAs($user);

        $names = fn (array $query) => collect($this->get(route('contacts.index', $query))->viewData('page')['props']['contacts']['data'])->pluck('name')->all();
        $this->assertSame(['Loja 10'], $names(['q' => '0']), 'o texto "0" também é pesquisa');
        $this->assertSame(['Loja 10'], array_column($this->getJson(route('contacts.search', ['q' => '0']))->assertOk()->json(), 'name'));

        $ana = Contact::firstWhere('name', 'Ana');
        $this->delete(route('contacts.destroy', $ana))->assertSessionHas('undo');
        $this->post(route('contacts.restore', $ana->id))->assertSessionHas('success', 'Contato restaurado.');
        $this->post(route('contacts.restore', $ana->id))->assertSessionHas('success', 'Contato restaurado.');
        $this->assertNotSoftDeleted($ana);
        $this->assertSame(1, ActivityLog::where('target_type', 'Contact')->where('target_id', $ana->id)->where('action', 'restored')->count());
    }

    public function test_send_document_starts_an_envelope_with_the_contact_as_the_first_recipient(): void
    {
        $user = User::factory()->role('sender')->create();
        $contact = Contact::create(['account_id' => $user->account_id, 'user_id' => $user->id, 'name' => 'Ana Lima', 'email' => 'Ana@X.test', 'phone' => '5511990000001']);
        $outsider = User::factory()->create();
        $foreign = Contact::create(['account_id' => $outsider->account_id, 'user_id' => $outsider->id, 'name' => 'De fora', 'email' => 'fora@x.test']);
        $created = function (array $data) use ($user): Envelope {
            $before = Envelope::withoutGlobalScopes()->pluck('id');
            $this->actingAs($user)->post(route('envelopes.store'), $data)->assertRedirect();

            return Envelope::withoutGlobalScopes()->whereNotIn('id', $before)->sole();
        };

        // Contatos › Enviar documento: o rascunho já traz o contato (nome, e-mail, celular e o vínculo com a agenda).
        $env = $created(['contact_id' => $contact->id]);
        $this->assertSame([$user->id, 'created', false], [$env->sender_id, $env->status, $env->is_template]);
        $r = $env->recipients()->sole();
        $this->assertSame(['signer', 'Ana Lima', 'ana@x.test', '5511990000001', $contact->id, 1], [$r->type, $r->name, $r->email, $r->phone, $r->contact_id, $r->routing_order]);
        $this->get(route('envelopes.prepare', $env))->assertInertia(fn ($p) => $p->component('Envelopes/Prepare')
            ->where('envelope.recipients.0.contact_id', $contact->id)->where('envelope.recipients.0.contact_name', 'Ana Lima'));

        // Contato de outra conta ou na lixeira: só o envelope vazio, como o botão Enviar para assinatura.
        $this->assertSame(0, $created(['contact_id' => $foreign->id])->recipients()->count());
        $contact->delete();
        $this->assertSame(0, $created(['contact_id' => $contact->id])->recipients()->count());
        $this->assertSame(0, $created([])->recipients()->count());

        // Quem só visualiza não envia.
        $viewer = User::factory()->role('viewer')->create(['account_id' => $user->account_id]);
        $this->actingAs($viewer)->post(route('envelopes.store'), ['contact_id' => $contact->id])->assertForbidden();
    }
}
