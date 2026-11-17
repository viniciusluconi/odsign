<?php

namespace Tests\Feature;

use App\Models\Envelope;
use App\Models\User;
use Tests\TestCase;

/**
 * Lista de modelos: as visões Todos · Meus · Lixeira (?view=, em pílulas no topo da página), Usar como ação principal
 * (só quem envia), Duplicar e Excluir com Desfazer.
 */
class TemplateListTest extends TestCase
{
    protected function template(User $user, string $name, bool $document = true): Envelope
    {
        $this->actingAs($user)->post(route('templates.store'))->assertRedirect();
        $tpl = Envelope::templates()->where('sender_id', $user->id)->latest()->first();
        $tpl->update(['template_name' => $name, 'subject' => $name]);
        if ($document) {
            $this->postJson(route('documents.store', $tpl), ['files' => [$this->fixturePdf()]])->assertOk();
        }

        return $tpl->fresh();
    }

    public function test_views_use_duplicate_and_trash(): void
    {
        $admin = User::factory()->create();
        $sender = User::factory()->role('sender')->create(['account_id' => $admin->account_id]);
        $viewer = User::factory()->role('viewer')->create(['account_id' => $admin->account_id]);
        $mine = $this->template($sender, 'Contrato do remetente');
        $this->template($admin, 'Termo do administrador');
        $names = fn (array $query) => collect($this->get(route('templates.index', $query))->viewData('page')['props']['templates']['data'])->pluck('name')->sort()->values()->all();

        $this->actingAs($sender);
        $this->assertSame(['Contrato do remetente', 'Termo do administrador'], $names([]));
        $this->assertSame(['Contrato do remetente'], $names(['view' => 'mine']));
        $this->assertSame([], $names(['view' => 'deleted']));

        // Usar (o botão principal e o nome) cria o envelope a partir do modelo; quem só visualiza não usa.
        $this->post(route('templates.use', $mine))->assertRedirect()->assertSessionHas('success');
        $this->assertSame(1, $mine->fresh()->template_use_count);
        $this->actingAs($viewer)->post(route('templates.use', $mine))->assertForbidden();

        $this->actingAs($sender)->post(route('templates.duplicate', $mine))->assertRedirect()->assertSessionHas('success', 'Modelo duplicado.');
        $this->delete(route('templates.destroy', $mine))->assertSessionHas('success', 'Modelo excluído.')
            ->assertSessionHas('undo', fn (array $undo) => $undo['url'] === route('templates.restore', $mine->id));
        $this->assertSame(['Contrato do remetente'], $names(['view' => 'deleted']));
        $this->post(route('templates.restore', $mine->id))->assertSessionHas('success', 'Modelo restaurado.');
        $this->assertSame([], $names(['view' => 'deleted']));
    }
}
