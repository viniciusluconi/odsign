<?php

namespace Tests\Feature;

use App\Models\Envelope;
use App\Models\EnvelopeBatch;
use App\Models\FeatureOverride;
use App\Models\Plan;
use App\Models\User;
use App\Models\UserNotification;
use App\Services\FeatureManager;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

/**
 * Envio em massa por planilha a partir de um modelo (docs/estrategia-concorrencia.md, 1.4): planilha de exemplo com as
 * funções do modelo, conferência linha a linha (CSV do Excel em português, com acentos e ponto e vírgula), um envelope
 * por linha válida pela fila, função fixa do modelo em todas as linhas, limite do plano, aviso no sino e anulação.
 */
class BulkSendTest extends TestCase
{
    /** Modelo com a função variável "Cliente" e a fixa "Empresa" (já preenchida no modelo). */
    protected function template(User $sender): Envelope
    {
        $this->actingAs($sender)->post(route('templates.store'))->assertRedirect();
        $tpl = Envelope::templates()->latest()->first();
        $this->postJson(route('documents.store', $tpl), ['files' => [$this->fixturePdf()]])->assertOk();
        $this->put(route('envelopes.update', $tpl), ['template_name' => 'Prestação de serviços', 'subject' => 'Contrato de prestação de serviços', 'recipients' => [
            ['type' => 'signer', 'role_name' => 'Cliente', 'name' => null, 'email' => null, 'routing_order' => 1, 'channel' => 'email', 'auth_method' => 'link', 'require_tax_id' => false, 'sign_as' => ['contractor']],
            ['type' => 'signer', 'role_name' => 'Empresa', 'name' => 'ACME Ltda', 'email' => 'contratos@acme.test', 'routing_order' => 1, 'channel' => 'email', 'auth_method' => 'link', 'require_tax_id' => false, 'sign_as' => ['contractee']],
        ], 'close' => true])->assertSessionHasNoErrors();

        return $tpl->fresh();
    }

    protected function csv(string $text): UploadedFile
    {
        // Como o Excel em português salva: Windows-1252 e ponto e vírgula.
        return UploadedFile::fake()->createWithContent('clientes.csv', (string) mb_convert_encoding($text, 'Windows-1252', 'UTF-8'));
    }

    public function test_new_bulk_send_offers_the_account_templates_that_have_documents(): void
    {
        $sender = User::factory()->create();
        $tpl = $this->template($sender);
        $this->post(route('templates.store'))->assertRedirect(); // sem documento: não serve para o envio em massa
        $colleague = User::factory()->role('sender')->create(['account_id' => $sender->account_id]);
        $other = User::factory()->create();

        // Novo envio em massa: a janela lista os modelos da conta com documento (também os de outra pessoa da conta).
        $this->actingAs($colleague)->get(route('batches.index'))->assertOk()->assertInertia(fn ($p) => $p->component('Batches/Index')
            ->where('templates', [['id' => $tpl->id, 'name' => 'Prestação de serviços']]));
        $this->actingAs($other)->get(route('batches.index'))->assertInertia(fn ($p) => $p->where('templates', []));
        $tpl->delete();
        $this->actingAs($sender)->get(route('batches.index'))->assertInertia(fn ($p) => $p->where('templates', []));
    }

    public function test_sample_sheet_has_the_columns_of_each_template_role(): void
    {
        $sender = User::factory()->create();
        $tpl = $this->template($sender);
        $csv = $this->get(route('batches.sample', $tpl))->assertOk()->streamedContent();
        $this->assertStringStartsWith("\xEF\xBB\xBF", $csv);
        $this->assertSame('"Cliente - Nome";"Cliente - E-mail";"Cliente - Celular";"Empresa - Nome";"Empresa - E-mail";"Empresa - Celular";"Assunto (opcional)";"Mensagem (opcional)"', trim(substr($csv, 3)));
        $this->get(route('batches.create', $tpl))->assertInertia(fn ($p) => $p->component('Batches/Create')->where('roles.0.fixed', false)->where('roles.1.fixed', true)->where('roles.1.name', 'ACME Ltda'));
    }

    public function test_each_valid_line_becomes_an_envelope_with_the_fixed_role_and_the_sender_is_told_in_the_bell(): void
    {
        $sender = User::factory()->create();
        $tpl = $this->template($sender);
        $res = $this->post(route('batches.preview', $tpl), ['file' => $this->csv(
            "Cliente - Nome;Cliente - E-mail;Cliente - Celular;Empresa - Nome;Assunto (opcional)\n".
            "João Ávila;joao@teste.test;;;\n".
            "Maria;maria@invalido;;;\n".
            ";sem.nome@teste.test;;;\n".
            ";;;;\n".
            "Pedro;PEDRO@teste.test;;;Contrato do Pedro\n"
        )], ['Accept' => 'application/json'])->assertOk();
        $this->assertSame([2, 2], [$res->json('valid'), $res->json('invalid')]);
        $this->assertSame([2, 3, 4, 6], array_column($res->json('rows'), 'line'), 'a linha em branco não conta');
        $this->assertSame('João Ávila', $res->json('rows.0.people.0.name'), 'Windows-1252 lido com os acentos');
        $this->assertSame('ACME Ltda', $res->json('rows.0.people.1.name'), 'função fixa vem do modelo');
        $this->assertSame(['Cliente: e-mail inválido (maria@invalido).', 'Cliente: informe o e-mail ou o celular.'], $res->json('rows.1.errors'));
        $this->assertSame(['Cliente: informe o nome.'], $res->json('rows.2.errors'));
        $this->assertSame(0, Envelope::envelopes()->count(), 'a conferência não envia nada');

        $this->post(route('batches.store', $tpl), ['token' => $res->json('token'), 'save_contacts' => true])->assertRedirect();
        $batch = EnvelopeBatch::first();
        $this->assertSame(['done', 2, 2, 0], [$batch->status, $batch->total, $batch->sent, $batch->failed]);
        $envelopes = Envelope::envelopes()->where('batch_id', $batch->id)->with('recipients')->orderBy('created_at')->get();
        $this->assertCount(2, $envelopes);
        $this->assertSame(['sent', 'sent'], $envelopes->pluck('status')->all());
        $this->assertEqualsCanonicalizing(['Contrato de prestação de serviços', 'Contrato do Pedro'], $envelopes->pluck('subject')->all());
        $joao = $envelopes->first(fn (Envelope $e) => $e->recipients->contains('email', 'joao@teste.test'));
        $this->assertSame(['João Ávila', 'ACME Ltda'], $joao->recipients->pluck('name')->all());
        $this->assertSame([['contractor'], ['contractee']], $joao->recipients->map->signAs()->all(), 'os papéis do modelo seguem');
        $this->assertTrue($envelopes->every(fn (Envelope $e) => $e->recipients->every(fn ($r) => $r->status === 'sent')));
        $this->assertSame(2, $tpl->fresh()->template_use_count);
        $this->assertTrue(UserNotification::where('user_id', $sender->id)->where('type', 'envelope.batch_done')->exists());

        $this->assertSame($sender->id, auth()->id(), 'quem enviou continua logado depois da fila síncrona');
        $this->get(route('batches.show', $batch))->assertInertia(fn ($p) => $p->where('batch.sent', 2)->where('batch.in_progress', 2)->has('rows', 2));
        $this->get(route('envelopes.index', ['lote' => $batch->id, 'date' => 'all']))->assertInertia(fn ($p) => $p->where('envelopes.meta.total', 2)->where('batch', $batch->name));
        $report = $this->get(route('batches.report', $batch))->assertOk()->streamedContent();
        $this->assertStringContainsString('João Ávila', $report);

        // Anular o lote: os envelopes em curso são anulados, com o motivo.
        $this->post(route('batches.void', $batch), ['reason' => 'Planilha errada'])->assertRedirect();
        $this->assertSame(['voided', 'voided'], Envelope::where('batch_id', $batch->id)->pluck('status')->all());
    }

    public function test_the_monthly_limit_is_checked_before_sending(): void
    {
        $plan = Plan::factory()->create(['max_envelopes_month' => 1]);
        $sender = User::factory()->create();
        $sender->account->update(['plan_id' => $plan->id]);
        $tpl = $this->template($sender);
        $res = $this->post(route('batches.preview', $tpl), ['file' => $this->csv("Nome;E-mail\nAna;ana@teste.test\nBia;bia@teste.test\n")], ['Accept' => 'application/json'])->assertOk();
        $this->assertSame(2, $res->json('valid'), 'com uma só função a preencher, "Nome" e "E-mail" bastam');
        $this->assertSame(1, $res->json('remaining'));
        $this->post(route('batches.store', $tpl), ['token' => $res->json('token')])->assertSessionHasErrors(['token' => 'Seu plano permite mais 1 envelope neste mês, e a planilha tem 2 linhas válidas. Envie menos linhas ou mude de plano.']);
        $this->assertSame(0, EnvelopeBatch::count());
    }

    public function test_sheet_without_the_role_columns_is_refused_and_the_feature_can_be_turned_off(): void
    {
        $sender = User::factory()->create();
        $tpl = $this->template($sender);
        $this->post(route('batches.preview', $tpl), ['file' => $this->csv("Empresa - Nome;Outra coluna\nX;Y\n")], ['Accept' => 'application/json'])
            ->assertStatus(422)->assertJsonPath('errors.file.0', 'A planilha não tem as colunas de Cliente (Nome e E-mail ou Celular). Baixe a planilha de exemplo deste modelo.');

        FeatureOverride::create(['scope' => 'account', 'scope_id' => $sender->account_id, 'feature_key' => 'bulk_send', 'enabled' => false]);
        app(FeatureManager::class)->flush();
        $this->get(route('batches.create', $tpl))->assertForbidden();
    }
}
