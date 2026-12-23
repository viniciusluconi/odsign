<?php

namespace Tests\Feature;

use App\Models\ApiToken;
use App\Models\Contact;
use App\Models\Envelope;
use App\Models\Folder;
use App\Models\User;
use App\Models\UserDevice;
use App\Services\Auth\Totp;
use App\Services\EnvelopeService;
use App\Support\Tenant;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/**
 * O menu e as Configurações do site no app do celular (16/12/2026): perfil, troca do e-mail e da senha, verificação em
 * duas etapas, pastas, modelos (Usar modelo), contatos, relatórios, o Aceite via WhatsApp e o que a gaveta mostra.
 */
class MobileAppSettingsTest extends TestCase
{
    protected function device(User $user): string
    {
        [$token, $plain] = ApiToken::issue($user, 'App do celular (Android)', 'device');
        UserDevice::create(['user_id' => $user->id, 'api_token_id' => $token->id, 'name' => 'Pixel', 'platform' => 'android']);

        return $plain;
    }

    protected function as(string $token): static
    {
        return $this->withHeaders(['Authorization' => "Bearer {$token}", 'Accept' => 'application/json']);
    }

    public function test_me_lists_the_drawer_items_and_the_plan_link_for_admins(): void
    {
        $admin = User::factory()->create();
        $sender = User::factory()->role('sender')->create(['account_id' => $admin->account_id]);

        $me = $this->as($this->device($admin))->getJson('/api/app/me')->assertOk()->json('data');
        $this->assertSame(route('settings.plan'), $me['links']['plan']);
        foreach (['templates', 'contacts', 'reports', 'folders', 'whatsapp_signing'] as $key) {
            $this->assertArrayHasKey('available', $me['features'][$key]);
            $this->assertArrayHasKey('locked', $me['features'][$key]);
        }
        $this->assertTrue($me['features']['templates']['available']);
        $this->assertFalse($me['features']['whatsapp_signing']['available'], 'desligado até o dono ligar');

        $this->assertArrayNotHasKey('plan', $this->as($this->device($sender))->getJson('/api/app/me')->json('data.links'), 'Plano e cobrança só para o administrador');
    }

    public function test_profile_name_email_change_and_password(): void
    {
        Mail::fake();
        $user = User::factory()->create(['name' => 'Carla Dias', 'email' => 'carla@empresa.test', 'password' => 'segredo1']);
        User::factory()->create(['email' => 'ocupado@empresa.test']);
        $token = $this->device($user);

        $this->as($token)->getJson('/api/app/profile')->assertOk()->assertJsonPath('data.name', 'Carla Dias')->assertJsonPath('data.two_factor.enabled', false);
        $this->as($token)->putJson('/api/app/profile', ['name' => ' Carla Souza Dias '])->assertOk()->assertJsonPath('data.name', 'Carla Souza Dias');

        $this->as($token)->postJson('/api/app/profile/email', ['email' => 'nova@empresa.test', 'current_password' => 'errada'])->assertStatus(422)->assertJsonValidationErrors(['current_password']);
        $this->as($token)->postJson('/api/app/profile/email', ['email' => 'ocupado@empresa.test', 'current_password' => 'segredo1'])->assertStatus(422)->assertJsonValidationErrors(['email']);
        $this->as($token)->postJson('/api/app/profile/email', ['email' => 'Nova@Empresa.test', 'current_password' => 'segredo1'])->assertOk()
            ->assertJsonPath('data.email_change', 'nova@empresa.test');
        $this->as($token)->postJson('/api/app/profile/email/confirm', ['code' => '000000'])->assertStatus(422)->assertJsonValidationErrors(['code']);
        $this->as($token)->deleteJson('/api/app/profile/email')->assertOk()->assertJsonPath('data.email_change', null);
        $this->assertSame('carla@empresa.test', $user->fresh()->email);

        $this->as($token)->putJson('/api/app/profile/password', ['current_password' => 'errada', 'password' => 'nova-senha', 'password_confirmation' => 'nova-senha'])
            ->assertStatus(422)->assertJsonValidationErrors(['current_password']);
        $this->as($token)->putJson('/api/app/profile/password', ['current_password' => 'segredo1', 'password' => 'nova-senha', 'password_confirmation' => 'outra'])
            ->assertStatus(422)->assertJsonValidationErrors(['password']);
        $this->as($token)->putJson('/api/app/profile/password', ['current_password' => 'segredo1', 'password' => 'nova-senha', 'password_confirmation' => 'nova-senha'])
            ->assertOk()->assertJsonPath('message', 'Senha alterada. Os outros navegadores e aparelhos precisam entrar de novo.');
        $this->assertTrue(Hash::check('nova-senha', $user->fresh()->password));
        $this->as($token)->postJson('/api/app/profile/password/link')->assertOk();
    }

    public function test_two_factor_with_the_authenticator_app(): void
    {
        $user = User::factory()->create(['email' => 'carla@empresa.test']);
        $token = $this->device($user);

        $setup = $this->as($token)->postJson('/api/app/two-factor/totp')->assertOk()->json('data.setup');
        $this->assertSame('totp', $setup['method']);
        $this->assertStringStartsWith('otpauth://totp/', $setup['uri']);
        $this->assertArrayNotHasKey('qr', $setup);
        $secret = str_replace(' ', '', $setup['secret']);

        // A ativação fica na sessão do aparelho entre as chamadas.
        $this->as($token)->postJson('/api/app/two-factor/confirm', ['code' => '000000'])->assertStatus(422)->assertJsonValidationErrors(['code']);
        $codes = $this->as($token)->postJson('/api/app/two-factor/confirm', ['code' => Totp::code($secret)])->assertOk()
            ->assertJsonPath('data.two_factor.enabled', true)->assertJsonPath('data.two_factor.method', 'totp')->json('data.recovery_codes');
        $this->assertCount(8, $codes);

        // Trocar a forma, gerar códigos e desativar pedem um código válido.
        $this->as($token)->postJson('/api/app/two-factor/totp')->assertStatus(422)->assertJsonValidationErrors(['code']);
        $this->as($token)->postJson('/api/app/two-factor/recovery-codes', ['code' => $codes[0]])->assertOk()->assertJsonCount(8, 'data.recovery_codes');
        $this->as($token)->deleteJson('/api/app/two-factor', ['code' => 'errado'])->assertStatus(422);
        // O código do intervalo seguinte (o da ativação não vale de novo).
        $this->as($token)->deleteJson('/api/app/two-factor', ['code' => Totp::code($secret, time() + 30)])->assertOk()->assertJsonPath('data.two_factor.enabled', false);
        $this->assertNull($user->fresh()->two_factor_confirmed_at);
    }

    /** Modelo só com o documento, sem papéis: quem recebe é dito ao usar, como em Preparar no site. */
    public function test_a_template_without_roles_takes_the_people_of_the_request(): void
    {
        $user = User::factory()->create();
        $token = $this->device($user);
        $service = app(EnvelopeService::class);
        Tenant::set($user->account_id);
        $tpl = $service->createDraft($user, template: true);
        $tpl->update(['template_name' => 'Recibo', 'subject' => 'Recibo']);
        $service->addDocument($tpl, $this->fixturePdf());
        $url = "/api/app/templates/{$tpl->id}/use";

        $this->as($token)->postJson($url, ['recipients' => []])->assertStatus(422)->assertJsonValidationErrors(['recipients']);
        $this->as($token)->postJson($url, ['recipients' => array_fill(0, 51, ['name' => 'Ana', 'email' => 'ana@teste.test'])])->assertStatus(422)->assertJsonValidationErrors(['recipients']);
        $sent = $this->as($token)->postJson($url, ['recipients' => [['name' => 'Ana', 'email' => 'Ana@Teste.test'], ['name' => 'Bruno', 'email' => 'bruno@teste.test']]])->assertCreated()->json('data');
        $this->assertSame('sent', $sent['status']);
        $this->assertSame([['Ana', 'ana@teste.test', 'signer'], ['Bruno', 'bruno@teste.test', 'signer']],
            Envelope::findOrFail($sent['id'])->recipients()->orderBy('id')->get()->map(fn ($r) => [$r->name, $r->email, $r->type])->all());
        $this->assertSame(0, $tpl->recipients()->count(), 'o modelo continua sem papéis');
    }

    public function test_using_a_template_keeps_each_person_in_the_role_the_app_showed(): void
    {
        $user = User::factory()->create();
        $token = $this->device($user);
        $service = app(EnvelopeService::class);
        Tenant::set($user->account_id);
        $tpl = $service->createDraft($user, template: true);
        $tpl->update(['template_name' => 'Locação', 'subject' => 'Locação']);
        $service->addDocument($tpl, $this->fixturePdf());
        $role = fn (string $name, int $order, ?int $id = null) => ['id' => $id, 'type' => 'signer', 'role_name' => $name, 'routing_order' => $order, 'channel' => 'email', 'auth_method' => 'link'];
        $service->syncRecipients($tpl, [$role('Contratante', 1), $role('Contratada', 1)], false);
        $url = "/api/app/templates/{$tpl->id}";
        $this->as($token)->getJson($url)->assertOk()->assertJsonPath('data.signing_order', false);
        $ids = $tpl->recipients()->pluck('id', 'role_name');

        // Um colega liga a ordem de assinatura, com a Contratada primeiro, depois de o app abrir o modelo.
        $service->syncRecipients($tpl, [$role('Contratada', 1, $ids['Contratada']), $role('Contratante', 2, $ids['Contratante'])], true);
        $this->as($token)->getJson($url)->assertOk()->assertJsonPath('data.signing_order', true)->assertJsonPath('data.recipients.0.role', 'Contratada');
        $people = [['id' => $ids['Contratante'], 'name' => 'Ana', 'email' => 'ana@teste.test'], ['id' => $ids['Contratada'], 'name' => 'Bruno', 'email' => 'bruno@teste.test']];
        $sent = $this->as($token)->postJson("{$url}/use", ['recipients' => $people])->assertCreated()->json('data.id');
        $this->assertEquals(['Contratante' => 'Ana', 'Contratada' => 'Bruno'], Envelope::findOrFail($sent)->recipients()->pluck('name', 'role_name')->all());

        // As versões publicadas do app não mandam o id: vale a ordem do modelo.
        $byOrder = $this->as($token)->postJson("{$url}/use", ['recipients' => array_map(fn ($p) => Arr::except($p, 'id'), $people)])->assertCreated()->json('data.id');
        $this->assertEquals(['Contratada' => 'Ana', 'Contratante' => 'Bruno'], Envelope::findOrFail($byOrder)->recipients()->pluck('name', 'role_name')->all());

        // Um papel trocado por outro: a pessoa de antes não serve, e nada é criado.
        $service->syncRecipients($tpl, [$role('Contratada', 1, $ids['Contratada']), $role('Fiador', 2)], true);
        $before = Envelope::count();
        $this->as($token)->postJson("{$url}/use", ['recipients' => $people])->assertStatus(422)->assertJsonPath('errors.recipients.0', fn (string $m) => str_starts_with($m, 'O modelo mudou depois que você o abriu.'));
        $this->assertSame($before, Envelope::count());
    }

    public function test_folders_templates_contacts_and_reports(): void
    {
        $user = User::factory()->create();
        $token = $this->device($user);
        $service = app(EnvelopeService::class);
        Tenant::set($user->account_id);

        // Pastas: a lista e os envelopes de uma pasta pelo filtro f{id}.
        $folder = Folder::create(['account_id' => $user->account_id, 'user_id' => $user->id, 'name' => 'Clientes']);
        $inFolder = $service->createDraft($user);
        $inFolder->update(['subject' => 'Na pasta', 'folder_id' => $folder->id]);
        $service->createDraft($user)->update(['subject' => 'Fora da pasta']);
        $this->as($token)->getJson('/api/app/folders')->assertOk()->assertJsonPath('data.0.key', 'f'.$folder->id)->assertJsonPath('data.0.name', 'Clientes');
        $this->as($token)->getJson('/api/app/envelopes?filter=f'.$folder->id)->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.subject', 'Na pasta');
        $this->as($token)->getJson('/api/app/envelopes?filter=pasta')->assertStatus(422);

        // Modelos: a lista, os papéis e Usar modelo, que envia o envelope do modelo com cada papel preenchido.
        $tpl = $service->createDraft($user, template: true);
        $tpl->update(['template_name' => 'Contrato padrão', 'subject' => 'Contrato padrão']);
        $service->addDocument($tpl, $this->fixturePdf());
        $service->syncRecipients($tpl, [['type' => 'signer', 'role_name' => 'Cliente', 'name' => null, 'email' => null, 'routing_order' => 1, 'auth_method' => 'link']], false);
        $this->as($token)->getJson('/api/app/templates')->assertOk()->assertJsonPath('data.0.name', 'Contrato padrão')->assertJsonPath('data.0.roles.0', 'Cliente');
        $this->as($token)->getJson("/api/app/templates/{$tpl->id}")->assertOk()->assertJsonPath('data.recipients.0.role', 'Cliente');
        $this->as($token)->getJson("/api/app/templates/{$inFolder->id}")->assertNotFound();
        $this->as($token)->postJson("/api/app/templates/{$tpl->id}/use", ['recipients' => [['name' => 'Ana Souza', 'channel' => 'email']]])
            ->assertStatus(422)->assertJsonValidationErrors(['recipients.0.email']);
        $sent = $this->as($token)->postJson("/api/app/templates/{$tpl->id}/use", ['recipients' => [['name' => 'Ana Souza', 'email' => 'ana@cliente.test', 'channel' => 'email']]])
            ->assertCreated()->json('data');
        $this->assertSame('sent', $sent['status']);
        $this->assertSame('Ana Souza', $sent['recipients'][0]['name']);
        $this->assertSame(1, $tpl->fresh()->template_use_count);

        // Contatos: adicionar, buscar, editar e excluir (de vez).
        $id = $this->as($token)->postJson('/api/app/contacts', ['name' => 'Bruno Lima', 'email' => 'Bruno@Cliente.test', 'phone' => '(11) 98765-4321'])->assertCreated()->json('data.id');
        $this->as($token)->postJson('/api/app/contacts', ['name' => ''])->assertStatus(422)->assertJsonValidationErrors(['name']);
        $this->as($token)->getJson('/api/app/contacts?q=bruno')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.email', 'bruno@cliente.test');
        // As sugestões do nome em Preparar: antes, quem começa com o texto; sem o suggest (os apps publicados), por nome.
        $other = $this->as($token)->postJson('/api/app/contacts', ['name' => 'Adriana Bruno'])->assertCreated()->json('data.id');
        $this->assertSame(['Bruno Lima', 'Adriana Bruno'], $this->as($token)->getJson('/api/app/contacts?q=bru&suggest=1')->assertOk()->json('data.*.name'));
        $this->assertSame(['Adriana Bruno', 'Bruno Lima'], $this->as($token)->getJson('/api/app/contacts?q=bru')->assertOk()->json('data.*.name'));
        $this->as($token)->putJson("/api/app/contacts/{$id}", ['name' => 'Bruno Lima Souza', 'email' => 'bruno@cliente.test'])->assertOk()->assertJsonPath('data.name', 'Bruno Lima Souza');
        $this->as($token)->deleteJson("/api/app/contacts/{$id}")->assertOk();
        $this->as($token)->deleteJson("/api/app/contacts/{$other}")->assertOk();
        $this->assertSame(0, Contact::count());

        // Relatórios: os números do período.
        $report = $this->as($token)->getJson('/api/app/reports?days=7')->assertOk()->json('data');
        $this->assertSame(7, $report['days']);
        $this->assertSame(1, $report['totals']['sent']);
        $this->assertCount(7, $report['series']);
        $this->assertSame(30, $this->as($token)->getJson('/api/app/reports?days=12')->json('data.days'));
    }

    public function test_whatsapp_mode_needs_the_feature(): void
    {
        $user = User::factory()->create();
        $this->as($this->device($user))->post('/api/app/envelopes', [
            'subject' => 'Aceite',
            'mode' => 'whatsapp',
            'files' => [$this->fixturePdf()],
            'recipients' => [['name' => 'Ana', 'phone' => '11987654321', 'channel' => 'whatsapp', 'auth_methods' => ['whatsapp_sign']]],
        ])->assertStatus(422)->assertJsonValidationErrors(['mode']);
        $this->assertSame(0, Envelope::withoutGlobalScopes()->count());
    }
}
