<?php

namespace Tests\Feature;

use App\Models\Envelope;
use App\Models\User;
use Tests\TestCase;

/**
 * Integridade dos Modelos (revisão de 28/11/2026): a barreira de quem não tem conta, o portão send para criar e duplicar,
 * a lixeira, "Usar" sem documento, a "Última alteração" que não muda ao usar, a busca com curingas e o link da busca do
 * cabeçalho para quem não edita o modelo.
 */
class TemplateIntegrityTest extends TestCase
{
    protected function template(User $user, string $name, bool $document = true): Envelope
    {
        $this->actingAs($user)->post(route('templates.store'))->assertRedirect();
        $tpl = Envelope::templates()->where('sender_id', $user->id)->latest()->first();
        $tpl->update(['template_name' => $name]);
        if ($document) {
            $this->postJson(route('documents.store', $tpl), ['files' => [$this->fixturePdf()]])->assertOk();
        }

        return $tpl->fresh();
    }

    public function test_a_user_without_an_account_reaches_no_templates(): void
    {
        $owner = User::factory()->create();
        $tpl = $this->template($owner, 'Contrato Delta');
        $before = Envelope::withoutGlobalScopes()->count();
        // Sem conta (Superadmin da plataforma) não há tenant: sem a barreira, a lista e as ações valeriam para todas as contas.
        $this->actingAs(User::factory()->superadmin()->create(['account_id' => null]));

        $this->getJson(route('templates.index'))->assertForbidden()->assertJson(['message' => 'Os modelos pertencem a uma conta.']);
        $this->post(route('templates.store'))->assertForbidden();
        $this->post(route('templates.use', $tpl))->assertForbidden();
        $this->post(route('templates.duplicate', $tpl))->assertForbidden();
        $this->delete(route('templates.destroy', $tpl))->assertForbidden();
        $this->post(route('templates.restore', $tpl->id))->assertForbidden();
        $this->getJson(route('search', ['q' => 'delta']))->assertOk()->assertJsonCount(0, 'templates');

        $this->assertSame($before, Envelope::withoutGlobalScopes()->count());
        $this->assertNull($tpl->fresh()->deleted_at);
        $this->assertSame(0, (int) $tpl->fresh()->template_use_count);
    }

    public function test_only_who_sends_creates_or_duplicates_templates(): void
    {
        $admin = User::factory()->create();
        $tpl = $this->template($admin, 'Termo do administrador');
        $this->actingAs($admin)->post(route('envelopes.store'))->assertRedirect();
        $envelope = Envelope::envelopes()->where('sender_id', $admin->id)->latest()->first();
        $viewer = User::factory()->role('viewer')->create(['account_id' => $admin->account_id]);
        $before = Envelope::withoutGlobalScopes()->count();

        // O Visualizador consulta a lista, mas não cria, não duplica nem salva um envelope como modelo.
        $this->actingAs($viewer)->get(route('templates.index'))->assertOk();
        $this->post(route('templates.store'))->assertForbidden();
        $this->post(route('templates.duplicate', $tpl))->assertForbidden();
        $this->post(route('envelopes.save-template', $envelope))->assertForbidden();
        $this->assertSame($before, Envelope::withoutGlobalScopes()->count());

        // Quem criou e virou Visualizador ainda edita e exclui o que é seu.
        $sender = User::factory()->role('sender')->create(['account_id' => $admin->account_id]);
        $own = $this->template($sender, 'Contrato do remetente');
        $sender->update(['role' => 'viewer']);
        $this->actingAs($sender->fresh())->get(route('envelopes.prepare', $own))->assertOk();
        $this->delete(route('templates.destroy', $own))->assertSessionHas('success', 'Modelo excluído.');

        $this->actingAs($admin)->post(route('templates.duplicate', $tpl))->assertRedirect()->assertSessionHas('success', 'Modelo duplicado.');
    }

    public function test_a_template_in_the_trash_is_only_restored(): void
    {
        $admin = User::factory()->create();
        $tpl = $this->template($admin, 'Modelo na lixeira');
        $this->delete(route('templates.destroy', $tpl))->assertSessionHas('undo');
        $deletedAt = $tpl->fresh()->deleted_at;
        $before = Envelope::withoutGlobalScopes()->count();
        $this->travel(1)->minutes();

        $this->post(route('templates.use', $tpl->id))->assertNotFound();
        $this->post(route('templates.duplicate', $tpl->id))->assertNotFound();
        // Excluir de novo não troca a data nem oferece outro "Desfazer".
        $this->delete(route('templates.destroy', $tpl->id))->assertNotFound();
        $this->assertSame($before, Envelope::withoutGlobalScopes()->count());
        $this->assertTrue($deletedAt->equalTo(Envelope::templates()->withTrashed()->find($tpl->id)->deleted_at));

        $this->post(route('templates.restore', $tpl->id))->assertSessionHas('success', 'Modelo restaurado.');
        $this->assertNull($tpl->fresh()->deleted_at);
    }

    public function test_using_needs_a_document_and_does_not_change_the_last_edit(): void
    {
        $admin = User::factory()->create();
        $empty = $this->template($admin, 'Sem documento', document: false);
        $before = Envelope::envelopes()->count();

        // Sem documento: a lista desabilita "Usar"; o servidor também recusa, sem criar envelope.
        $this->from(route('templates.index'))->post(route('templates.use', $empty))
            ->assertRedirect(route('templates.index'))->assertSessionHas('error', 'Adicione um documento ao modelo para usá-lo.');
        $this->assertSame($before, Envelope::envelopes()->count());
        $this->assertSame(0, (int) $empty->fresh()->template_use_count);

        $tpl = $this->template($admin, 'Com documento');
        $edited = $tpl->fresh()->updated_at;
        $this->travel(2)->hours();
        $this->post(route('templates.use', $tpl))->assertRedirect()->assertSessionHas('success');
        $this->post(route('templates.use', $tpl))->assertRedirect();

        $fresh = $tpl->fresh();
        $this->assertSame(2, (int) $fresh->template_use_count);
        $this->assertNotNull($fresh->template_last_used_at);
        $this->assertTrue($edited->equalTo($fresh->updated_at), 'Usar o modelo não é uma alteração dele.');
        $this->assertSame(2, Envelope::envelopes()->where('template_id', $tpl->id)->count());
    }

    public function test_search_treats_wildcards_as_text_and_links_to_what_the_person_can_open(): void
    {
        $admin = User::factory()->create();
        $tpl = $this->template($admin, 'Contrato Épsilon');
        $sender = User::factory()->role('sender')->create(['account_id' => $admin->account_id]);
        $names = fn (array $query) => collect($this->get(route('templates.index', $query))->viewData('page')['props']['templates']['data'])->pluck('name')->all();

        $this->actingAs($sender);
        $this->assertSame(['Contrato Épsilon'], $names(['q' => 'Épsilon']));
        $this->assertSame([], $names(['q' => '%']));
        $this->assertSame([], $names(['q' => '_']));

        // Busca do cabeçalho: quem não edita o modelo vai para a lista filtrada (Preparar daria 403); quem edita, para ele.
        $this->getJson(route('search', ['q' => 'psilon']))->assertJsonPath('templates.0.url', route('templates.index', ['q' => 'Contrato Épsilon']));
        $this->get(route('envelopes.prepare', $tpl))->assertForbidden();
        $this->actingAs($admin)->getJson(route('search', ['q' => 'psilon']))->assertJsonPath('templates.0.url', route('envelopes.prepare', $tpl));
    }
}
