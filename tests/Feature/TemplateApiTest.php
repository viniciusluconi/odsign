<?php

namespace Tests\Feature;

use App\Models\ApiToken;
use App\Models\Envelope;
use App\Models\FeatureOverride;
use App\Models\User;
use App\Services\EnvelopeService;
use App\Services\FeatureManager;
use App\Services\Storage\DocumentStorage;
use App\Support\Tenant;
use Database\Seeders\LaunchTemplateSeeder;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\ComparesPdfPages;
use Tests\Concerns\SendsEnvelopes;
use Tests\TestCase;

/** Modelos na API v1 (roadmap v3, P0.1): listar, detalhar e criar envelope a partir de um modelo. */
class TemplateApiTest extends TestCase
{
    use ComparesPdfPages, SendsEnvelopes;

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

    /** Modelo com os destinatários dados (formato de syncRecipients) e, para o primeiro, os campos dados. */
    protected function templateWith(User $user, array $recipients, array $fields = []): Envelope
    {
        Tenant::set($user->account_id);
        try {
            $service = app(EnvelopeService::class);
            $tpl = $service->createDraft($user, template: true);
            $service->addDocument($tpl, $this->fixturePdf());
            $tpl->update(['template_name' => 'Contrato', 'subject' => 'Contrato']);
            $service->syncRecipients($tpl, array_map(fn ($r) => $r + ['type' => 'signer', 'auth_method' => 'link'], $recipients), false);
            $base = ['document_id' => $tpl->documents()->first()->id, 'recipient_id' => $tpl->recipients()->first()->id, 'page' => 1, 'x' => 72, 'width' => 150, 'height' => 20];
            $service->syncFields($tpl, array_map(fn ($f, $i) => $f + $base + ['y' => 300 + 40 * $i], $fields, array_keys($fields)));

            return $tpl->fresh();
        } finally {
            Tenant::clear();
        }
    }

    /** @return array<string, array{0: array<string, mixed>, 1: array{0: ?string, 1: ?string, 2: string}}> o pedido e o e-mail, o celular e a forma de envio que ficam */
    public static function contacts(): array
    {
        return [
            'outra pessoa, só com o e-mail' => [['email' => 'maria@teste.test'], ['maria@teste.test', null, 'email']],
            'outra pessoa, com o celular: a forma de envio do modelo' => [['email' => 'maria@teste.test', 'phone' => '11912345678'], ['maria@teste.test', '5511912345678', 'whatsapp']],
            'outra pessoa, só pelo celular' => [['phone' => '11912345678', 'channel' => 'whatsapp'], [null, '5511912345678', 'whatsapp']],
            'a mesma pessoa, pelo e-mail: o contato do modelo continua' => [['email' => 'ANTIGA@teste.test'], ['antiga@teste.test', '5511987654321', 'whatsapp']],
            'a forma de envio do pedido vale' => [['email' => 'antiga@teste.test', 'channel' => 'email'], ['antiga@teste.test', '5511987654321', 'email']],
        ];
    }

    /**
     * @param  array<string, mixed>  $item
     * @param  array{0: ?string, 1: ?string, 2: string}  $contact
     */
    #[DataProvider('contacts')]
    public function test_the_contact_is_the_one_of_the_request(array $item, array $contact): void
    {
        $this->whatsappReady();
        $admin = User::factory()->create();
        $tpl = $this->templateWith($admin, [['role_name' => 'Cliente', 'name' => 'Pessoa Antiga', 'email' => 'antiga@teste.test', 'phone' => '11987654321', 'channel' => 'whatsapp']]);

        $res = $this->api($admin)->postJson("/api/v1/templates/{$tpl->id}/envelopes", ['send' => true, 'recipients' => [$item + ['role_name' => 'Cliente', 'name' => 'Maria Nova']]])->assertCreated();

        $this->assertSame($contact, [$res->json('data.recipients.0.email'), $res->json('data.recipients.0.phone'), $res->json('data.recipients.0.channel')]);
        $this->assertCount($contact[2] === 'whatsapp' ? 1 : 0, $this->whatsappTexts(), 'sem o celular da pessoa, nada sai pelo WhatsApp');
        $this->assertCount($contact[0] === 'antiga@teste.test' ? 1 : 0, $this->mailsTo('antiga@teste.test'), 'quem estava no modelo só recebe se for a própria pessoa');
    }

    public function test_a_code_by_phone_needs_the_phone_of_who_was_sent_in_the_request(): void
    {
        $this->whatsappReady();
        $admin = User::factory()->create();
        $tpl = $this->templateWith($admin, [['role_name' => 'Cliente', 'name' => 'Pessoa Antiga', 'email' => 'antiga@teste.test', 'phone' => '11987654321', 'channel' => 'email', 'auth_method' => 'whatsapp']]);

        $this->api($admin)->postJson("/api/v1/templates/{$tpl->id}/envelopes", ['send' => true, 'recipients' => [['role_name' => 'Cliente', 'name' => 'Maria Nova', 'email' => 'maria@teste.test']]])
            ->assertStatus(422)->assertJsonPath('errors.envelope.0', 'Informe o celular de Maria Nova para o código de assinatura.');
    }

    public function test_roles_with_the_same_name_are_filled_in_the_order_of_the_template(): void
    {
        $admin = User::factory()->create();
        $tpl = $this->templateWith($admin, [['role_name' => 'Contratante'], ['role_name' => 'Testemunha', 'sign_as' => ['witness']], ['role_name' => 'Testemunha', 'sign_as' => ['witness']]], [['type' => 'text', 'label' => 'Cidade']]);
        $person = fn (string $role, string $name) => ['role_name' => $role, 'name' => $name, 'email' => strtolower($name).'@teste.test'];
        $url = "/api/v1/templates/{$tpl->id}/envelopes";
        $people = fn ($res) => collect($res->json('data.recipients'))->map(fn ($r) => "{$r['role_name']}: {$r['name']}")->all();
        $api = $this->api($admin);
        $this->assertSame(['Contratante', 'Testemunha', 'Testemunha'], $api->getJson("/api/v1/templates/{$tpl->id}")->json('data.roles'));

        $this->assertSame(['Contratante: Ana', 'Testemunha: Tereza', 'Testemunha: Tomas'], $people($api->postJson($url, ['recipients' => [$person('Testemunha', 'Tereza'), $person('Contratante', 'Ana'), $person('testemunha', 'Tomas')]])->assertCreated()));
        // Com uma testemunha só no pedido, a outra continua no envelope, para completar.
        $this->assertSame(['Contratante: Ana', 'Testemunha: Tereza', 'Testemunha: '], $people($api->postJson($url, ['recipients' => [$person('Contratante', 'Ana'), $person('Testemunha', 'Tereza')]])->assertCreated()));
        $api->postJson($url, ['recipients' => [$person('Testemunha', 'Tereza'), $person('Testemunha', 'Tomas'), $person('Testemunha', 'Tito')]])
            ->assertStatus(422)->assertJsonValidationErrors('recipients.2.role_name');
    }

    public function test_a_role_without_a_name_is_accepted_as_the_list_shows_it(): void
    {
        $admin = User::factory()->create();
        $tpl = $this->templateWith($admin, [['name' => 'Empresa Modelo', 'email' => 'empresa@teste.test']]);
        $role = $this->api($admin)->getJson('/api/v1/templates')->json('data.0.roles.0');

        $this->assertSame([$role], $this->api($admin)->getJson("/api/v1/templates/{$tpl->id}")->json('data.roles'));
        $this->api($admin)->postJson("/api/v1/templates/{$tpl->id}/envelopes", ['recipients' => [['role_name' => $role, 'name' => 'Outra Empresa', 'email' => 'outra@teste.test']]])
            ->assertCreated()->assertJsonPath('data.recipients.0.name', 'Outra Empresa');
    }

    public function test_variables_reach_the_signer_and_the_signed_document(): void
    {
        $this->requireGhostscript();
        $admin = User::factory()->create();
        $tpl = $this->templateWith($admin, [['role_name' => 'Cliente'], ['role_name' => 'Testemunha'], ['role_name' => 'Testemunha']], [
            ['type' => 'text', 'label' => 'Cidade'], ['type' => 'number', 'label' => null], ['type' => 'text', 'label' => 'CPF', 'required' => false],
            ['type' => 'signature', 'label' => 'Nome', 'required' => false],
        ]);
        $witness = $tpl->recipients()->get()[2];
        Tenant::set($admin->account_id);
        $tpl->fields()->create(['document_id' => $tpl->documents()->first()->id, 'recipient_id' => $witness->id, 'type' => 'text', 'label' => 'CPF', 'page' => 1, 'x' => 330, 'y' => 380, 'width' => 150, 'height' => 20]);
        Tenant::clear();

        $id = $this->api($admin)->postJson("/api/v1/templates/{$tpl->id}/envelopes", ['send' => true, 'variables' => ['cidade' => 'Sorocaba', 'valor' => '1500', 'nome' => 'Ana'], 'recipients' => [
            ['role_name' => 'Cliente', 'name' => 'Ana', 'email' => 'ana@teste.test'],
            ['role_name' => 'Testemunha', 'name' => 'Tereza', 'email' => 'tereza@teste.test', 'variables' => ['cpf' => '111.111.111-11']],
            ['role_name' => 'Testemunha', 'name' => 'Tomas', 'email' => 'tomas@teste.test', 'variables' => ['cpf' => '529.982.247-25']],
        ]])->assertCreated()->json('data.id');
        $this->app['auth']->forgetGuards();
        $this->flushHeaders();
        Tenant::clear();

        $envelope = Envelope::withoutGlobalScopes()->findOrFail($id);
        $shown = collect($this->get(route('signing.show', $this->tokenFrom($this->mailsTo('ana@teste.test')->first())))->viewData('page')['props']['fields']);
        $this->assertSame(['Cidade' => 'Sorocaba', '' => '1500', 'CPF' => null, 'Nome' => null], $shown->pluck('value', 'label')->all(), 'a assinatura nunca é preenchida por variável');
        foreach (['ana', 'tereza', 'tomas'] as $name) {
            $this->signAs($this->tokenFrom($this->mailsTo("{$name}@teste.test")->first()));
        }
        $page = $this->words(app(DocumentStorage::class)->get($envelope->fresh()->final_document_path), 1);
        $this->assertStringContainsString('Sorocaba', $page);
        $this->assertStringContainsString('1500', $page);
        $this->assertStringContainsString('529.982.247-25', $page, 'a variável de cada testemunha fica com ela');
        $this->assertStringNotContainsString('111.111.111-11', $page);
    }

    public function test_completing_the_person_in_the_app_keeps_the_variables_of_the_request(): void
    {
        $admin = User::factory()->create();
        $tpl = $this->templateWith($admin, [['role_name' => 'Cliente']], [['type' => 'text', 'label' => 'Cidade'], ['type' => 'number', 'label' => 'Total'], ['type' => 'text', 'label' => 'Nome'], ['type' => 'text', 'label' => 'Profissão']]);
        $id = $this->api($admin)->postJson("/api/v1/templates/{$tpl->id}/envelopes", ['variables' => ['cidade' => 'Sorocaba', 'valor' => '1500', 'nome' => 'Ana Suoza']])->assertCreated()->json('data.id');
        $this->flushHeaders();
        $this->actingAs($admin);
        $envelope = Envelope::findOrFail($id);
        $recipient = $envelope->recipients()->first();

        $values = fn () => $envelope->fields()->orderBy('id')->pluck('value', 'label')->all();

        $this->put(route('envelopes.update', $envelope), ['recipients' => $this->screenPayload($envelope, [$recipient->id => ['name' => 'Ana Suoza', 'email' => 'ana@teste.test']])])->assertSessionHasNoErrors();
        $this->assertSame(['Cidade' => 'Sorocaba', 'Total' => '1500', 'Nome' => 'Ana Suoza', 'Profissão' => null], $values());

        // A correção do nome, ou outra pessoa no lugar: o que é do contrato fica; o que é da pessoa, ou que ela digitou, sai.
        foreach (['Ana Souza' => 'ana@teste.test', 'Bruno Lima' => 'bruno@teste.test'] as $name => $email) {
            $envelope->fields()->where('label', 'Cidade')->update(['value' => 'Itu', 'filled_at' => now()]);
            $envelope->fields()->where('label', 'Profissão')->update(['value' => 'Dentista', 'filled_at' => now()]);
            $envelope->fields()->where('label', 'Nome')->update(['value' => 'Outro nome', 'filled_at' => now()]);
            $this->put(route('envelopes.update', $envelope), ['recipients' => $this->screenPayload($envelope, [$recipient->id => ['name' => $name, 'email' => $email]])])->assertSessionHasNoErrors();
            $this->assertSame(['Cidade' => 'Sorocaba', 'Total' => '1500', 'Nome' => null, 'Profissão' => null], $values(), $name);
        }
    }

    public function test_the_copy_of_a_dropdown_keeps_its_options(): void
    {
        $admin = User::factory()->create();
        $tpl = $this->templateWith($admin, [['role_name' => 'Cliente']], [['type' => 'dropdown', 'label' => 'Plano', 'options' => ['Mensal', 'Anual']]]);

        $this->api($admin)->postJson("/api/v1/templates/{$tpl->id}/envelopes")->assertCreated()->assertJsonPath('data.fields.0.options', ['Mensal', 'Anual']);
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
