<?php

namespace Tests\Feature;

use App\Models\ApiToken;
use App\Models\Envelope;
use App\Models\FeatureOverride;
use App\Models\User;
use App\Services\EnvelopeService;
use App\Services\FeatureManager;
use App\Support\Tenant;
use Database\Seeders\LaunchTemplateSeeder;
use Tests\TestCase;

/** Modelos na API v1 (roadmap v3, P0.1): listar, detalhar e criar envelope a partir de um modelo. */
class TemplateApiTest extends TestCase
{
    protected function template(User $user, string $name, array $roles = ['Contratante', 'Contratada']): Envelope
    {
        // Fora de uma requisição não há tenant (SetTenant): account_id é protegido e vem dele, como no BulkSendTest.
        Tenant::set($user->account_id);
        try {
            return $this->buildTemplate($user, $name, $roles);
        } finally {
            Tenant::clear();
        }
    }

    protected function buildTemplate(User $user, string $name, array $roles): Envelope
    {
        $service = app(EnvelopeService::class);
        $tpl = $service->createDraft($user, template: true);
        $service->addDocument($tpl, $this->fixturePdf());
        $tpl->update(['template_name' => $name, 'subject' => $name, 'template_description' => 'Modelo de teste.']);
        $service->syncRecipients($tpl, array_map(fn ($role, $i) => ['type' => 'signer', 'role_name' => $role, 'routing_order' => $i + 1], $roles, array_keys($roles)), true);
        $doc = $tpl->documents()->first();
        $first = $tpl->recipients()->first();
        $service->syncFields($tpl, [
            ['document_id' => $doc->id, 'recipient_id' => $first->id, 'type' => 'name', 'page' => $doc->pages, 'x' => 72, 'y' => 600, 'width' => 150, 'height' => 16, 'required' => false],
            ['document_id' => $doc->id, 'recipient_id' => $first->id, 'type' => 'text', 'page' => 1, 'x' => 380, 'y' => 96, 'width' => 140, 'height' => 18, 'label' => 'Cidade'],
        ]);

        return $tpl->fresh();
    }

    protected function api(User $user): static
    {
        [, $token] = ApiToken::issue($user, 'ERP');

        return $this->withToken($token)->withHeader('Accept', 'application/json');
    }

    public function test_lists_only_the_account_templates(): void
    {
        $admin = User::factory()->create();
        $mine = $this->template($admin, 'Contrato de honorários');
        $this->template($admin, 'Procuração');
        $other = $this->template(User::factory()->create(), 'Modelo de outra conta');

        $res = $this->api($admin)->getJson('/api/v1/templates')->assertOk();
        $names = collect($res->json('data'))->pluck('name')->sort()->values()->all();
        $this->assertSame(['Contrato de honorários', 'Procuração'], $names);
        $this->assertNotContains('Modelo de outra conta', $names);
        $this->assertSame(['Contratante', 'Contratada'], collect($res->json('data'))->firstWhere('id', $mine->id)['roles']);
        $this->assertSame(2, $res->json('meta.total'));

        // Quem só visualiza também lista: os modelos são da conta, não do remetente.
        $viewer = User::factory()->role('viewer')->create(['account_id' => $admin->account_id]);
        $this->api($viewer)->getJson('/api/v1/templates')->assertOk()->assertJsonCount(2, 'data');
    }

    public function test_shows_one_template(): void
    {
        $admin = User::factory()->create();
        $tpl = $this->template($admin, 'Contrato de honorários');

        $this->api($admin)->getJson("/api/v1/templates/{$tpl->id}")
            ->assertOk()
            ->assertJsonPath('data.id', $tpl->id)
            ->assertJsonPath('data.is_template', true)
            ->assertJsonPath('data.template_name', 'Contrato de honorários')
            ->assertJsonPath('data.roles', ['Contratante', 'Contratada'])
            ->assertJsonCount(1, 'data.documents')
            ->assertJsonCount(2, 'data.recipients');
    }

    public function test_other_account_template_and_non_template_envelope_are_not_found(): void
    {
        $admin = User::factory()->create();
        $other = $this->template(User::factory()->create(), 'Modelo de outra conta');
        Tenant::set($admin->account_id);
        $envelope = app(EnvelopeService::class)->createDraft($admin);
        Tenant::clear();

        $this->api($admin)->getJson("/api/v1/templates/{$other->id}")->assertNotFound()->assertJsonPath('message', 'Modelo não encontrado.');
        $this->api($admin)->getJson("/api/v1/templates/{$envelope->id}")->assertNotFound()->assertJsonPath('message', 'Modelo não encontrado.');
    }

    public function test_creates_envelope_from_template_with_recipients_and_variables(): void
    {
        $admin = User::factory()->create();
        $tpl = $this->template($admin, 'Contrato de honorários');

        $res = $this->api($admin)->postJson("/api/v1/templates/{$tpl->id}/envelopes", [
            'subject' => 'Contrato — Maria e João',
            'recipients' => [
                ['role_name' => 'Contratante', 'name' => 'Maria', 'email' => 'maria@teste.test', 'auth_method' => 'link'],
                ['role_name' => 'Contratada', 'name' => 'João', 'email' => 'joao@teste.test', 'auth_method' => 'link'],
            ],
            'variables' => ['cidade' => 'São Paulo', 'nome' => 'Maria'],
        ])->assertCreated();

        $id = $res->json('data.id');
        $this->assertNotSame($tpl->id, $id);
        $this->assertFalse($res->json('data.is_template'));
        $this->assertSame('created', $res->json('data.status'));
        $this->assertSame('Contrato — Maria e João', $res->json('data.subject'));
        $this->assertSame(['Maria', 'João'], collect($res->json('data.recipients'))->pluck('name')->all());
        $this->assertSame(['Contratante', 'Contratada'], collect($res->json('data.recipients'))->pluck('role_name')->all());
        $this->assertSame(1, $tpl->fresh()->template_use_count);

        // A variável preencheu os campos em branco do modelo (rótulo "Cidade" e tipo `name`).
        $envelope = Envelope::query()->findOrFail($id);
        $city = $envelope->fields()->where('label', 'Cidade')->first();
        $this->assertSame('São Paulo', $city->default_value);
        $name = $envelope->fields()->where('type', 'name')->first();
        $this->assertSame('Maria', $name->default_value);

        $this->assertDatabaseHas('envelopes', ['id' => $id, 'is_template' => false, 'account_id' => $admin->account_id]);
    }

    public function test_unknown_role_is_rejected(): void
    {
        $admin = User::factory()->create();
        $tpl = $this->template($admin, 'Contrato de honorários');

        $this->api($admin)->postJson("/api/v1/templates/{$tpl->id}/envelopes", [
            'recipients' => [['role_name' => 'Inexistente', 'name' => 'Maria', 'email' => 'maria@teste.test']],
        ])->assertStatus(422)->assertJsonValidationErrors('recipients.0.role_name');
    }

    public function test_unknown_role_creates_no_envelope_and_does_not_count_use(): void
    {
        $admin = User::factory()->create();
        $tpl = $this->template($admin, 'Contrato de honorários');

        $this->api($admin)->postJson("/api/v1/templates/{$tpl->id}/envelopes", [
            'recipients' => [['role_name' => 'Inexistente', 'name' => 'Maria', 'email' => 'maria@teste.test']],
        ])->assertStatus(422)->assertJsonValidationErrors('recipients.0.role_name');

        // B2: o 422 não pode deixar rascunho órfão nem inflar o contador de usos.
        $this->assertSame(0, Envelope::query()->where('account_id', $admin->account_id)->where('is_template', false)->count());
        $this->assertSame(0, $tpl->fresh()->template_use_count);
    }

    public function test_duplicated_role_is_rejected_without_creating_envelope(): void
    {
        $admin = User::factory()->create();
        $tpl = $this->template($admin, 'Contrato de honorários');

        $this->api($admin)->postJson("/api/v1/templates/{$tpl->id}/envelopes", [
            'recipients' => [
                ['role_name' => 'Contratante', 'name' => 'Maria', 'email' => 'maria@teste.test'],
                ['role_name' => 'Contratante', 'name' => 'Outra', 'email' => 'outra@teste.test'],
            ],
        ])->assertStatus(422)->assertJsonValidationErrors('recipients.1.role_name');

        $this->assertSame(0, Envelope::query()->where('account_id', $admin->account_id)->where('is_template', false)->count());
        $this->assertSame(0, $tpl->fresh()->template_use_count);
    }

    public function test_whatsapp_recipient_without_phone_is_rejected(): void
    {
        $admin = User::factory()->create();
        $tpl = $this->template($admin, 'Contrato de honorários');

        $this->api($admin)->postJson("/api/v1/templates/{$tpl->id}/envelopes", [
            'recipients' => [['role_name' => 'Contratante', 'name' => 'Maria', 'channel' => 'whatsapp']],
        ])->assertStatus(422)->assertJsonValidationErrors('recipients.0.phone');

        $this->assertSame(0, Envelope::query()->where('account_id', $admin->account_id)->where('is_template', false)->count());

        // Controle positivo: com o celular, o envelope nasce pelo WhatsApp.
        $this->api($admin)->postJson("/api/v1/templates/{$tpl->id}/envelopes", [
            'recipients' => [['role_name' => 'Contratante', 'name' => 'Maria', 'channel' => 'whatsapp', 'phone' => '11987654321']],
        ])->assertCreated()->assertJsonPath('data.recipients.0.channel', 'whatsapp');
    }

    public function test_email_recipient_without_email_is_rejected(): void
    {
        $admin = User::factory()->create();
        $tpl = $this->template($admin, 'Contrato de honorários');

        $this->api($admin)->postJson("/api/v1/templates/{$tpl->id}/envelopes", [
            'recipients' => [['role_name' => 'Contratante', 'name' => 'Maria']],
        ])->assertStatus(422)->assertJsonValidationErrors('recipients.0.email');

        $this->assertSame(0, Envelope::query()->where('account_id', $admin->account_id)->where('is_template', false)->count());
    }

    public function test_templates_are_blocked_without_the_plan_feature(): void
    {
        $admin = User::factory()->create();
        $tpl = $this->template($admin, 'Contrato de honorários');
        FeatureOverride::create(['feature_key' => 'templates', 'scope' => 'account', 'scope_id' => $admin->account_id, 'enabled' => false]);
        app(FeatureManager::class)->flush();

        $this->api($admin)->getJson('/api/v1/templates')->assertForbidden()->assertJsonPath('message', 'Modelos não estão incluídos no plano da conta.');
        $this->api($admin)->getJson("/api/v1/templates/{$tpl->id}")->assertForbidden();
        $this->api($admin)->postJson("/api/v1/templates/{$tpl->id}/envelopes", [])->assertForbidden();
    }

    public function test_launch_seeder_creates_the_templates_per_account_without_duplicating(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $this->seed(LaunchTemplateSeeder::class);
        $this->seed(LaunchTemplateSeeder::class);
        $names = Envelope::templates()->where('account_id', $admin->account_id)->orderBy('template_name')->pluck('template_name')->all();
        $this->assertSame(['Contrato de honorários', 'Procuração', 'Substabelecimento'], $names, 'na conta certa, sem repetir');
        $this->assertNull(Tenant::id(), 'o tenant não fica preso depois do comando');
    }
}
