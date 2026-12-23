<?php

namespace Tests\Feature;

use App\Jobs\VoidEnvelopeBatch;
use App\Models\Contact;
use App\Models\Envelope;
use App\Models\EnvelopeBatch;
use App\Models\FeatureOverride;
use App\Models\Plan;
use App\Models\Recipient;
use App\Models\User;
use App\Models\UserNotification;
use App\Services\BulkSend;
use App\Services\EnvelopeService;
use App\Services\FeatureManager;
use App\Support\Tenant;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Queue;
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
        $tpl = Envelope::templates()->latest()->latest('id')->first();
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
        $this->actingAs($colleague)->get(route('batches.index'))->assertOk()->assertInertia(fn ($p) => $p->component('Batches/Index')->where('canCreate', true));
        $this->getJson(route('batches.templates'))->assertExactJson(['items' => [['id' => $tpl->id, 'name' => 'Prestação de serviços']], 'more' => false]);
        $this->actingAs($other)->getJson(route('batches.templates'))->assertExactJson(['items' => [], 'more' => false]);
        $tpl->delete();
        $this->actingAs($sender)->getJson(route('batches.templates'))->assertExactJson(['items' => [], 'more' => false]);
    }

    /** A janela pede os modelos ao abrir, uma parte por vez: com milhares, a página de envios em massa não os leva. */
    public function test_the_templates_window_searches_among_many(): void
    {
        $sender = User::factory()->create();
        $tpl = $this->template($sender);
        foreach (range(1, 30) as $i) {
            $copy = $tpl->replicate(['id'])->forceFill(['template_name' => sprintf('Contrato %02d', $i)]);
            $copy->save();
            $tpl->documents()->first()->replicate()->forceFill(['envelope_id' => $copy->id])->save();
        }
        $all = $this->actingAs($sender)->getJson(route('batches.templates'))->assertOk()->json();
        $this->assertSame([25, 'Contrato 01', true], [count($all['items']), $all['items'][0]['name'], $all['more']]);
        // Como em Contatos: sem acento e com as palavras em qualquer ordem.
        $this->assertSame([['Prestação de serviços'], false], [array_column(($found = $this->getJson(route('batches.templates', ['q' => 'servicos prestacao']))->json())['items'], 'name'), $found['more']]);
        $this->actingAs(User::factory()->role('viewer')->create(['account_id' => $sender->account_id]))->getJson(route('batches.templates'))->assertForbidden();
    }

    public function test_a_big_batch_shows_its_rows_in_pages(): void
    {
        $sender = User::factory()->create();
        $batch = EnvelopeBatch::withoutGlobalScopes()->forceCreate(['account_id' => $sender->account_id, 'user_id' => $sender->id, 'name' => 'Contratos', 'status' => 'processing', 'total' => 60, 'sent' => 20, 'failed' => 10]);
        $envelope = Envelope::withoutGlobalScopes()->forceCreate(['account_id' => $sender->account_id, 'sender_id' => $sender->id, 'subject' => 'Contrato', 'status' => 'sent', 'batch_id' => $batch->id]);
        foreach (range(1, 60) as $i) {
            $batch->rows()->create(['line' => $i + 1, 'data' => ['people' => []], 'status' => match (true) {
                $i <= 20 => 'sent', $i <= 30 => 'failed', $i <= 35 => 'canceled', default => 'pending'
            }, 'envelope_id' => $i === 1 ? $envelope->id : null]);
        }
        $page = fn (array $query = []) => $this->actingAs($sender)->get(route('batches.show', [$batch] + $query))->assertOk()->viewData('page')['props'];

        $first = $page();
        $this->assertSame([25, 2, 60, 'all'], [count($first['rows']['data']), $first['rows']['data'][0]['line'], $first['rows']['meta']['total'], $first['filter']]);
        // Os números são do envio inteiro, e não da página à vista.
        $this->assertSame([25, 5, 1, 0], [$first['batch']['pending'], $first['batch']['canceled'], $first['batch']['in_progress'], $first['batch']['completed']]);
        $failed = $page(['linhas' => 'nao-enviadas']);
        $this->assertSame([15, 22, 'failed'], [$failed['rows']['meta']['total'], $failed['rows']['data'][0]['line'], $failed['filter']]);
        $this->assertSame([10, 52], [count($page(['page' => 3])['rows']['data']), $page(['page' => 3])['rows']['data'][0]['line']]);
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
        $this->get(route('batches.show', $batch))->assertInertia(fn ($p) => $p->where('batch.sent', 2)->where('batch.in_progress', 2)->has('rows.data', 2));
        $this->get(route('envelopes.index', ['lote' => $batch->id, 'date' => 'all']))->assertInertia(fn ($p) => $p->where('envelopes.meta.total', 2)->where('batch', $batch->name));
        $report = $this->get(route('batches.report', $batch))->assertOk()->streamedContent();
        $this->assertStringContainsString('João Ávila', $report);

        // Anular o lote: os envelopes em curso são anulados, com o motivo.
        $this->post(route('batches.void', $batch), ['reason' => 'Planilha errada'])->assertRedirect();
        $this->assertSame(['voided', 'voided'], Envelope::where('batch_id', $batch->id)->pluck('status')->all());
    }

    public function test_add_to_contacts_of_the_batch_decides_whatever_the_template_had(): void
    {
        $sender = User::factory()->create();
        $tpl = $this->template($sender);
        // A ligação e a opção do modelo (vindas de uma cópia) não decidem: quem decide é a opção do lote.
        $maria = Contact::create(['account_id' => $sender->account_id, 'user_id' => $sender->id, 'name' => 'Maria Antiga', 'email' => 'maria@antiga.test']);
        $tpl->recipients()->where('role_name', 'Cliente')->update(['save_contact' => false, 'contact_id' => $maria->id]);
        $send = function (bool $save) use ($tpl) {
            $res = $this->post(route('batches.preview', $tpl), ['file' => $this->csv("Cliente - Nome;Cliente - E-mail\nJoão Ávila;joao@teste.test\nPedro;pedro@teste.test\n")], ['Accept' => 'application/json'])->assertOk();
            $this->post(route('batches.store', $tpl), ['token' => $res->json('token'), 'save_contacts' => $save])->assertRedirect();
        };

        $send(false);
        $this->assertSame(['Maria Antiga'], Contact::pluck('name')->all(), 'sem a opção, ninguém entra');

        $send(true);
        $this->assertEqualsCanonicalizing(['Maria Antiga', 'João Ávila', 'Pedro', 'ACME Ltda'], Contact::pluck('name')->all(), 'cada pessoa uma vez, sem duplicar a função fixa');
        $this->assertSame('maria@antiga.test', $maria->fresh()->email);
        $joao = Contact::firstWhere('email', 'joao@teste.test');
        $this->assertSame($joao->id, Recipient::where('email', 'joao@teste.test')->latest('id')->value('contact_id'), 'ligado ao próprio contato, não ao do modelo');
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

    public function test_a_user_without_an_account_reaches_no_batch(): void
    {
        $owner = User::factory()->create();
        Tenant::set($owner->account_id);
        $batch = EnvelopeBatch::create(['user_id' => $owner->id, 'name' => 'Lote da conta', 'status' => 'processing', 'total' => 1]);
        $batch->rows()->create(['line' => 2, 'status' => 'pending', 'data' => ['people' => [['index' => 0, 'role' => 'Cliente', 'name' => 'Ana', 'email' => 'ana@teste.test', 'phone' => null, 'channel' => 'email']]]]);
        Tenant::clear();
        // Sem conta (Superadmin da plataforma) não há tenant: sem a barreira, a lista e o detalhe mostrariam os lotes de
        // todas as contas, e cancelar e anular valeriam para eles.
        $this->actingAs(User::factory()->superadmin()->create(['account_id' => null]));

        $this->get(route('batches.index'))->assertForbidden();
        $this->get(route('batches.show', $batch))->assertForbidden();
        $this->get(route('batches.report', $batch))->assertForbidden();
        $this->post(route('batches.cancel', $batch))->assertForbidden();
        $this->post(route('batches.void', $batch), ['reason' => 'Teste'])->assertForbidden();
        $this->assertSame('processing', $batch->fresh()->status);
        $this->assertSame(['pending'], $batch->rows()->pluck('status')->all());
    }

    public function test_one_check_starts_one_batch_only(): void
    {
        $sender = User::factory()->create();
        $tpl = $this->template($sender);
        $res = $this->post(route('batches.preview', $tpl), ['file' => $this->csv("Nome;E-mail\nAna;ana@teste.test\n")], ['Accept' => 'application/json'])->assertOk();
        $token = $res->json('token');

        // Outro pedido com o mesmo token ainda iniciando o envio (clique duplo, outra aba): este não cria outro lote.
        $claim = Cache::lock("bulk-send-claim:{$token}", 120);
        $this->assertTrue($claim->get());
        $this->post(route('batches.store', $tpl), ['token' => $token])->assertSessionHasErrors(['token' => 'Este envio em massa já está sendo iniciado. Confira em Envios em massa.']);
        $this->assertSame(0, EnvelopeBatch::count());
        $claim->release();

        $this->post(route('batches.store', $tpl), ['token' => $token])->assertRedirect();
        $this->post(route('batches.store', $tpl), ['token' => $token])->assertSessionHasErrors(['token' => 'A conferência da planilha expirou. Envie a planilha de novo.']);
        $this->assertSame(1, EnvelopeBatch::count());
        $this->assertSame(1, Envelope::envelopes()->count());
    }

    public function test_sender_moved_to_another_account_does_not_take_the_batch_along(): void
    {
        $sender = User::factory()->create();
        $tpl = $this->template($sender);
        $res = $this->post(route('batches.preview', $tpl), ['file' => $this->csv("Nome;E-mail\nAna;ana@teste.test\nBia;bia@teste.test\n")], ['Accept' => 'application/json'])->assertOk();
        Queue::fake();
        $this->post(route('batches.store', $tpl), ['token' => $res->json('token')])->assertRedirect();
        $batch = EnvelopeBatch::firstOrFail();

        // O Superadmin move a pessoa para outra conta antes de a fila enviar.
        $other = User::factory()->create();
        $sender->forceFill(['account_id' => $other->account_id])->save();
        $this->assertFalse(app(BulkSend::class)->process($batch->id));

        Tenant::clear();
        $this->assertSame(0, Envelope::withoutGlobalScopes()->where('is_template', false)->count(), 'nenhum envelope em conta nenhuma');
        $batch->refresh();
        $this->assertSame(['done', 0, 2], [$batch->status, $batch->sent, $batch->failed]);
        $this->assertSame(['Quem iniciou o envio não está mais ativo na conta ou não pode mais enviar envelopes.'], $batch->rows()->pluck('error')->unique()->values()->all());
    }

    public function test_fixed_role_with_another_email_does_not_keep_the_template_phone(): void
    {
        $sender = User::factory()->create();
        $tpl = $this->template($sender);
        $tpl->recipients()->where('role_name', 'Empresa')->update(['phone' => '5511912345678']);
        $res = $this->post(route('batches.preview', $tpl), ['file' => $this->csv(
            "Cliente - Nome;Cliente - E-mail;Empresa - Nome;Empresa - E-mail\n".
            "João;joao@teste.test;;\n".
            "Pedro;pedro@teste.test;Outra Empresa;contato@outra.test\n"
        )], ['Accept' => 'application/json'])->assertOk();
        $this->assertSame(2, $res->json('valid'));
        $this->post(route('batches.store', $tpl), ['token' => $res->json('token')])->assertRedirect();

        $company = fn (string $client) => Recipient::where('role_name', 'Empresa')
            ->whereIn('envelope_id', Recipient::where('email', $client)->pluck('envelope_id'))->firstOrFail();
        $this->assertSame(['contratos@acme.test', '5511912345678'], [$company('joao@teste.test')->email, $company('joao@teste.test')->phone], 'célula vazia mantém o do modelo');
        $this->assertSame(['Outra Empresa', 'contato@outra.test', null], [$company('pedro@teste.test')->name, $company('pedro@teste.test')->email, $company('pedro@teste.test')->phone], 'a outra pessoa não leva o celular da do modelo');
    }

    public function test_blank_lines_do_not_cut_the_sheet_and_the_row_limit_is_kept(): void
    {
        $sender = User::factory()->create();
        $tpl = $this->template($sender);
        // Linhas só com separadores (o Excel salva assim as linhas apagadas) não contam para o limite nem cortam o resto.
        $res = $this->post(route('batches.preview', $tpl), ['file' => $this->csv("Nome;E-mail\n".str_repeat(";\n", EnvelopeBatch::MAX_ROWS + 60)."Ana;ana@teste.test\nBia;bia@teste.test\n")], ['Accept' => 'application/json'])->assertOk();
        $this->assertSame(2, $res->json('valid'));

        $many = "Nome;E-mail\n".implode('', array_map(fn ($i) => "Pessoa {$i};p{$i}@teste.test\n", range(1, EnvelopeBatch::MAX_ROWS + 1)));
        $this->post(route('batches.preview', $tpl), ['file' => $this->csv($many)], ['Accept' => 'application/json'])
            ->assertStatus(422)->assertJsonPath('errors.file.0', 'A planilha tem mais de 500 linhas preenchidas; o limite é de 500 por envio. Divida em mais de um envio.');
    }

    public function test_template_without_document_is_refused_in_the_check(): void
    {
        $sender = User::factory()->create();
        $this->actingAs($sender)->post(route('templates.store'))->assertRedirect();
        $tpl = Envelope::templates()->latest()->latest('id')->first();
        $this->post(route('batches.preview', $tpl), ['file' => $this->csv("Nome;E-mail\nAna;ana@teste.test\n")], ['Accept' => 'application/json'])
            ->assertStatus(422)->assertJsonPath('errors.file.0', 'Este modelo não tem documento. Edite o modelo e adicione o documento antes de enviar em massa.');
    }

    public function test_void_waits_for_the_block_being_sent(): void
    {
        $sender = User::factory()->create();
        $tpl = $this->template($sender);
        $res = $this->post(route('batches.preview', $tpl), ['file' => $this->csv("Nome;E-mail\nAna;ana@teste.test\n")], ['Accept' => 'application/json'])->assertOk();
        $this->post(route('batches.store', $tpl), ['token' => $res->json('token')])->assertRedirect();
        $batch = EnvelopeBatch::firstOrFail();

        // Um bloco ainda saindo (a trava do envio): a anulação volta para a fila e anula depois, também o que saiu agora.
        Queue::fake();
        $lock = Cache::lock("envelope-batch:{$batch->id}", 180);
        $this->assertTrue($lock->get());
        (new VoidEnvelopeBatch($batch->id, $sender->id, 'Planilha errada'))->handle(app(EnvelopeService::class));
        Queue::assertPushed(VoidEnvelopeBatch::class, 1);
        $this->assertSame(['sent'], Envelope::where('batch_id', $batch->id)->pluck('status')->all());

        $lock->release();
        (new VoidEnvelopeBatch($batch->id, $sender->id, 'Planilha errada'))->handle(app(EnvelopeService::class));
        $this->assertSame(['voided'], Envelope::where('batch_id', $batch->id)->pluck('status')->all());
        $this->assertSame($sender->id, auth()->id(), 'quem estava logado volta depois do job');
    }
}
