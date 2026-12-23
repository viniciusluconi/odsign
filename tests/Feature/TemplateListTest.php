<?php

namespace Tests\Feature;

use App\Models\Envelope;
use App\Models\FeatureOverride;
use App\Models\User;
use App\Services\FeatureManager;
use Tests\Concerns\TestPlans;
use Tests\TestCase;

/**
 * Lista de modelos: as visões Todos · Meus (?view=, em pílulas no topo da página), Usar como ação principal (só quem
 * envia), Duplicar e Excluir (de vez).
 */
class TemplateListTest extends TestCase
{
    use TestPlans;

    protected function template(User $user, string $name, bool $document = true): Envelope
    {
        $this->actingAs($user)->post(route('templates.store'))->assertRedirect();
        $tpl = Envelope::templates()->where('sender_id', $user->id)->latest()->latest('id')->first();
        $tpl->update(['template_name' => $name, 'subject' => $name]);
        if ($document) {
            $this->postJson(route('documents.store', $tpl), ['files' => [$this->fixturePdf()]])->assertOk();
        }

        return $tpl->fresh();
    }

    public function test_views_use_duplicate_and_delete(): void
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

        // Usar (o botão principal e o nome) cria o envelope a partir do modelo; quem só visualiza não usa.
        $this->post(route('templates.use', $mine))->assertRedirect()->assertSessionHas('success');
        $this->assertSame(1, $mine->fresh()->template_use_count);
        $this->actingAs($viewer)->post(route('templates.use', $mine))->assertForbidden();

        $this->actingAs($sender)->post(route('templates.duplicate', $mine))->assertRedirect()->assertSessionHas('success', 'Modelo duplicado.');
        $this->delete(route('templates.destroy', $mine))->assertSessionHas('success', 'Modelo excluído.')->assertSessionMissing('undo');
        $this->assertModelMissing($mine);
        $this->assertSame(['Contrato do remetente (cópia)', 'Termo do administrador'], $names([]));
    }

    public function test_a_template_left_from_a_bigger_plan_is_not_used_by_any_route(): void
    {
        $plans = $this->testPlans();
        FeatureOverride::create(['feature_key' => 'templates', 'scope' => 'plan', 'scope_id' => $plans['Starter']->id, 'enabled' => false]);
        $admin = User::factory()->create();
        $admin->account->update(['plan_id' => $plans['Team']->id]);
        $this->actingAs($admin = $admin->fresh())->post(route('envelopes.store'))->assertRedirect();
        $envelope = Envelope::where('is_template', false)->sole();
        $template = $this->template($admin, 'Contrato');

        $admin->account->update(['plan_id' => $plans['Starter']->id]);
        app(FeatureManager::class)->flush();
        $this->actingAs($admin = $admin->fresh());
        foreach (['envelopes.duplicate', 'envelopes.save-template', 'templates.use', 'templates.duplicate'] as $route) {
            $this->postJson(route($route, $template))->assertForbidden();
        }
        $this->postJson(route('envelopes.duplicate', $template))->assertJsonPath('message', 'Modelos fazem parte do plano Team. Veja em Configurações › Plano e cobrança.');
        $this->assertSame(2, Envelope::count(), 'nenhuma cópia');
        $this->post(route('envelopes.duplicate', $envelope))->assertRedirect()->assertSessionHas('success', 'Cópia criada como rascunho.');
    }
}
