<?php

namespace Tests\Feature;

use App\Models\Contact;
use App\Models\Envelope;
use App\Models\Feature;
use App\Models\User;
use App\Services\FeatureManager;
use Tests\TestCase;

class GlobalSearchTest extends TestCase
{
    protected function envelope(User $u, string $subject, bool $template = false): Envelope
    {
        $before = Envelope::withoutGlobalScopes()->pluck('id');
        $this->actingAs($u)->post(route($template ? 'templates.store' : 'envelopes.store'))->assertRedirect();
        $e = Envelope::withoutGlobalScopes()->whereNotIn('id', $before)->sole();
        $e->forceFill($template ? ['template_name' => $subject] : ['subject' => $subject])->save();

        return $e;
    }

    public function test_finds_envelopes_of_any_status_templates_and_contacts(): void
    {
        $u = User::factory()->create();
        $draft = $this->envelope($u, 'Contrato Alfa rascunho');
        $sent = $this->envelope($u, 'Contrato Alfa enviado');
        $sent->forceFill(['status' => 'sent'])->save();
        $tpl = $this->envelope($u, 'Modelo Alfa', template: true);
        $this->actingAs($u)->post(route('contacts.store'), ['name' => 'Ana Alfa', 'email' => 'ana@alfa.test'])->assertSessionHasNoErrors();

        $res = $this->getJson(route('search', ['q' => 'alfa']))->assertOk();
        $this->assertEqualsCanonicalizing([$draft->id, $sent->id], collect($res->json('envelopes'))->pluck('id')->all());
        $res->assertJsonPath('templates.0.id', $tpl->id)
            ->assertJsonPath('templates.0.url', route('envelopes.prepare', $tpl))
            ->assertJsonPath('contacts.0.title', 'Ana Alfa')
            ->assertJsonFragment(['status' => 'created', 'status_label' => $draft->statusLabel()]);

        $this->getJson(route('search', ['q' => 'a']))->assertExactJson(['envelopes' => [], 'templates' => [], 'contacts' => []]);
        // Curingas do LIKE são tratados como texto.
        $this->getJson(route('search', ['q' => '%%']))->assertJsonCount(0, 'envelopes');
    }

    public function test_respects_tenant_and_envelope_visibility(): void
    {
        $admin = User::factory()->create();
        $this->envelope($admin, 'Proposta Beta');
        $sender = User::factory()->role('sender')->create(['account_id' => $admin->account_id]);
        $other = User::factory()->create();

        $this->actingAs($sender)->getJson(route('search', ['q' => 'beta']))->assertJsonCount(0, 'envelopes');
        $this->actingAs($other)->getJson(route('search', ['q' => 'beta']))->assertJsonCount(0, 'envelopes');
        $this->actingAs($admin)->getJson(route('search', ['q' => 'beta']))->assertJsonCount(1, 'envelopes');
    }

    public function test_hides_disabled_features(): void
    {
        $u = User::factory()->create();
        $this->envelope($u, 'Modelo Gama', template: true);
        Contact::withoutGlobalScopes()->create(['account_id' => $u->account_id, 'user_id' => $u->id, 'name' => 'Gama', 'email' => 'gama@teste.test']);
        Feature::whereIn('key', ['templates', 'contacts'])->update(['default_enabled' => false]);
        app(FeatureManager::class)->flush();

        $this->actingAs($u)->getJson(route('search', ['q' => 'gama']))->assertJsonCount(0, 'templates')->assertJsonCount(0, 'contacts');
    }

    public function test_requires_login(): void
    {
        $this->getJson(route('search', ['q' => 'teste']))->assertUnauthorized();
    }
}
