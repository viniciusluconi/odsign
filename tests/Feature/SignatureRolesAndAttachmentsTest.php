<?php

namespace Tests\Feature;

use App\Models\ApiToken;
use App\Models\AuditEvent;
use App\Models\Envelope;
use App\Models\Feature;
use App\Models\Recipient;
use App\Models\RecipientAttachment;
use App\Models\User;
use App\Services\FeatureManager;
use App\Services\Pdf\OdsFpdi;
use App\Services\Pdf\PdfService;
use App\Services\SignerAttachments;
use App\Services\Storage\DocumentStorage;
use App\Support\ImageMetadata;
use App\Support\Trail;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Crypt;
use Symfony\Component\Process\Process;
use Tests\TestCase;

/**
 * Papel na assinatura ("assinar como" parte, testemunha, fiador; ações Aprovar, Homologar e Acusar recebimento), rubrica
 * de todas as páginas (um clique antes de assinar, primeiro nome na margem de cada página) e documentos pedidos a quem assina
 * (enviados antes de assinar, cifrados, abertos só por quem gerencia o envelope). docs/estrategia-concorrencia.md, 1.1,
 * 1.2 e 1.5.
 */
class SignatureRolesAndAttachmentsTest extends TestCase
{
    protected function draft(User $sender): Envelope
    {
        $response = $this->actingAs($sender)->post(route('envelopes.store'))->assertRedirect();
        $env = Envelope::findOrFail(basename(dirname(parse_url($response->headers->get('Location'), PHP_URL_PATH))));
        $this->postJson(route('documents.store', $env), ['files' => [$this->fixturePdf()]])->assertOk();

        return $env;
    }

    protected function signer(array $extra = []): array
    {
        return array_replace(['type' => 'signer', 'name' => 'Maria Teste', 'email' => 'maria@teste.test', 'routing_order' => 1, 'channel' => 'email', 'auth_method' => 'link', 'require_tax_id' => false], $extra);
    }

    /** Envia pela tela Preparar e devolve o link pessoal de cada destinatário, na ordem. */
    protected function send(Envelope $env, array $recipients): array
    {
        $this->put(route('envelopes.update', $env), ['subject' => 'Contrato de locação', 'recipients' => $recipients, 'send' => true])->assertSessionHasNoErrors();
        $tokens = $env->recipients()->orderBy('id')->get()->map(fn (Recipient $r) => $r->issueToken())->all();
        auth()->logout();

        return $tokens;
    }

    public function test_roles_are_cleaned_witness_requires_the_cpf_and_the_trail_says_how_each_one_signed(): void
    {
        $sender = User::factory()->create();
        $env = $this->draft($sender);
        $this->put(route('envelopes.update', $env), ['subject' => 'Papéis', 'recipients' => [
            $this->signer(['sign_as' => ['party', 'surety']]),
            $this->signer(['name' => 'Testemunha Um', 'email' => 't1@teste.test', 'sign_as' => ['witness'], 'require_tax_id' => false]),
            $this->signer(['name' => 'Gestora', 'email' => 'g@teste.test', 'sign_as' => ['party', 'approve']]),
            $this->signer(['name' => 'Síndico', 'email' => 's@teste.test', 'sign_as' => ['other'], 'sign_as_label' => 'Síndico do condomínio']),
            $this->signer(['name' => 'Sem texto', 'email' => 'x@teste.test', 'sign_as' => ['other']]),
            ['type' => 'cc', 'name' => 'Cópia', 'email' => 'c@teste.test', 'routing_order' => 1, 'channel' => 'email', 'sign_as' => ['party']],
        ]])->assertSessionHasNoErrors();
        $rs = $env->recipients()->orderBy('id')->get();
        $this->assertSame([['party', 'surety'], ['witness'], ['approve'], ['other'], [], []], $rs->map(fn (Recipient $r) => $r->signAs())->all(), 'ação sozinha; "Outro" só com o texto; cópia sem papel');
        $this->assertSame(['Parte e fiador', 'Testemunha', 'Aprovar', 'Síndico do condomínio', null, null], $rs->map(fn (Recipient $r) => $r->signAsLabel())->all());
        $this->assertTrue($rs[1]->require_tax_id && $rs[1]->requiresTaxId(), 'testemunha sempre informa o CPF');
        $this->assertSame('Aprovar', $rs[2]->actionLabel());
        $this->get(route('envelopes.show', $env))->assertInertia(fn ($p) => $p->where('envelope.recipients.0.sign_as_text', 'Parte e fiador')->where('envelope.recipients.0.sign_as', ['party', 'surety']));
    }

    public function test_signing_as_party_and_surety_and_approving_show_on_the_page_and_in_the_trail(): void
    {
        $sender = User::factory()->create();
        $env = $this->draft($sender);
        [$a, $b] = $this->send($env, [
            $this->signer(['sign_as' => ['party', 'surety']]),
            $this->signer(['name' => 'Diretora', 'email' => 'd@teste.test', 'sign_as' => ['approve']]),
        ]);

        $this->get(route('signing.show', $a))->assertInertia(fn ($p) => $p->where('signAs.label', 'Parte e fiador')->where('signAs.action', 'Assinar'));
        $this->get(route('signing.show', $b))->assertInertia(fn ($p) => $p->where('signAs.kind', 'approve')->where('signAs.action', 'Aprovar'));
        foreach ([$a, $b] as $t) {
            $this->post(route('signing.consent', $t));
            $this->post(route('signing.finish', $t))->assertSessionHasNoErrors();
        }
        $signed = AuditEvent::where('envelope_id', $env->id)->where('action', 'signed')->orderBy('id')->pluck('description')->all();
        $this->assertSame(['Maria Teste assinou como parte e fiador o envelope (link pessoal)', 'Diretora aprovou o envelope (link pessoal)'], $signed);
        $env->refresh()->load('recipients');
        $this->assertSame('completed', $env->status);
        [$ra, $rb] = $env->recipients->sortBy('id')->values()->all();
        $this->assertSame(['Parte e fiador', null], [Trail::signedAs($ra), Trail::roleLine($ra)]);
        $this->assertNull(Trail::signedAs($rb), 'ação não é papel de quem assina');
        $this->assertSame('Aprovou o documento', Trail::roleLine($rb));
        $this->assertSame('Aprovado eletronicamente', Trail::sealLabel($rb));
        // O convite por e-mail já dizia o papel e o verbo.
        $this->assertSame('Assinado eletronicamente', Trail::sealLabel($ra));
    }

    public function test_initials_are_confirmed_with_the_signature_and_drawn_on_every_page(): void
    {
        $spy = new class(app(DocumentStorage::class)) extends PdfService
        {
            public array $pages = [];

            protected function initials(OdsFpdi $pdf, Collection $people, array $slots, string $tz): void
            {
                $this->pages[] = $people->map(fn (Recipient $r) => $r->initialsText())->all();
                parent::initials($pdf, $people, $slots, $tz);
            }
        };
        $this->app->instance(PdfService::class, $spy);

        $sender = User::factory()->create();
        $env = $this->draft($sender);
        $this->postJson(route('documents.store', $env), ['files' => [$this->fixturePdf('anexo.pdf')]])->assertOk();
        [$t] = $this->send($env, [$this->signer(['name' => 'Maria da Silva Souza', 'initials' => true])]);
        $pages = (int) $env->fresh()->documents->sum('pages');

        $this->get(route('signing.show', $t))->assertInertia(fn ($p) => $p->where('initials.text', 'Maria')->has('initials.fit.size')->where('initials.pages', $pages)->where('initials.done', false));
        // A rubrica não é um passo à parte: vai na mesma confirmação da assinatura, depois do termo de uso.
        $this->post(route('signing.finish', $t), ['initials' => true])->assertSessionHasErrors('consent');
        $this->post(route('signing.consent', $t));
        $this->post(route('signing.finish', $t))->assertSessionHasErrors(['initials' => 'Confirme a rubrica das páginas para assinar.']);
        $this->assertSame(0, AuditEvent::where('envelope_id', $env->id)->where('action', 'initialed')->count(), 'sem a assinatura, nada de rubrica');
        // O relógio anda a cada leitura, como quando o segundo vira no meio da assinatura: a rubrica e a assinatura têm a mesma hora.
        $clock = Carbon::now();
        Carbon::setTestNow(function () use (&$clock) {
            return $clock = $clock->copy()->addSecond();
        });
        $this->post(route('signing.finish', $t), ['initials' => true])->assertSessionHasNoErrors();
        Carbon::setTestNow();
        $this->assertSame(['initialed', 'signed'], AuditEvent::where('envelope_id', $env->id)->whereIn('action', ['initialed', 'signed'])->orderBy('id')->pluck('action')->all());
        $this->assertStringContainsString("rubricou as {$pages} páginas do documento (rubrica: Maria)", AuditEvent::where('action', 'initialed')->value('description'));

        $env->refresh()->load(['recipients', 'documents']);
        $this->assertSame('completed', $env->status);
        $this->assertCount($pages, $spy->pages, 'uma rubrica em cada página dos documentos (a trilha não leva)');
        $this->assertSame(['Maria'], $spy->pages[0]);
        $this->assertTrue($env->recipients->first()->signed_at->equalTo($env->recipients->first()->initialed_at));
        $this->assertSame("Rubricou as {$pages} páginas", Trail::initialsLine($env->recipients->first(), $env, 'America/Sao_Paulo'));
    }

    public function test_requested_documents_are_sent_before_signing_without_photo_metadata_and_only_managers_open_them(): void
    {
        $sender = User::factory()->create();
        $env = $this->draft($sender);
        [$t] = $this->send($env, [$this->signer(['attachment_requests' => [
            ['name' => 'Comprovante de residência', 'help' => 'Conta de luz dos últimos 3 meses', 'required' => true],
            ['name' => 'Certidão de casamento', 'required' => false],
            ['name' => '   '],
        ]])]);
        $r = $env->recipients()->first();
        $requests = SignerAttachments::requests($r);
        $this->assertCount(2, $requests, 'nome vazio não entra');
        $this->assertMatchesRegularExpression('/^[a-z0-9]{8}$/', $requests[0]['id']);

        $this->get(route('signing.show', $t))->assertInertia(fn ($p) => $p->where('attachments.0.name', 'Comprovante de residência')->where('attachments.0.files', [])->where('attachments.1.required', false));
        $photo = $this->jpegWithExif();
        $this->postJson(route('signing.attachments.store', $t), ['request_id' => $requests[0]['id'], 'file' => $photo])->assertStatus(422)->assertJsonValidationErrors('consent');
        $this->post(route('signing.consent', $t));
        $this->post(route('signing.finish', $t))->assertSessionHasErrors(['attachments' => 'Envie o documento pedido: Comprovante de residência.']);
        $this->postJson(route('signing.attachments.store', $t), ['request_id' => 'naoexiste', 'file' => $this->jpegWithExif()])->assertStatus(422)->assertJsonPath('errors.file.0', 'Este documento não foi pedido.');
        $this->postJson(route('signing.attachments.store', $t), ['request_id' => $requests[0]['id'], 'file' => UploadedFile::fake()->createWithContent('nota.txt', 'texto')])->assertStatus(422)->assertJsonValidationErrors('file');

        $res = $this->postJson(route('signing.attachments.store', $t), ['request_id' => $requests[0]['id'], 'file' => $photo])->assertOk();
        $this->assertSame('foto conta.jpg', $res->json('attachments.0.files.0.name'));
        $file = RecipientAttachment::first();
        $stored = Crypt::decryptString(app(DocumentStorage::class)->get($file->path));
        $this->assertStringNotContainsString('GPS-TESTE', $stored, 'a localização da foto não fica guardada');
        $this->assertStringContainsString("Exif\0\0MM", $stored, 'fica só a orientação, num EXIF mínimo');
        $this->assertSame(hash('sha256', $stored), $file->sha256);
        // Retirar e mandar de novo.
        $this->deleteJson(route('signing.attachments.destroy', [$t, $file->id]))->assertOk()->assertJsonPath('attachments.0.files', []);
        $this->assertSame(1, AuditEvent::where('action', 'attachment_removed')->count());
        $this->postJson(route('signing.attachments.store', $t), ['request_id' => $requests[0]['id'], 'file' => $this->jpegWithExif()])->assertOk();
        $this->post(route('signing.finish', $t))->assertSessionHasNoErrors();
        $env->refresh();
        $this->assertSame('completed', $env->status);
        $this->assertSame('Comprovante de residência (1 arquivo)', Trail::attachmentsLine($env->recipients()->first()));

        // Só quem gerencia o envelope abre, e cada abertura vai para a trilha.
        $file = RecipientAttachment::latest('id')->first();
        $this->actingAs($sender)->get(route('envelopes.show', $env))->assertInertia(fn ($p) => $p->where('envelope.recipients.0.attachments.0.request', 'Comprovante de residência'));
        $this->get(route('envelopes.attachments.show', [$env, $file]))->assertOk()->assertHeader('Content-Type', 'image/jpeg');
        $this->assertStringContainsString('abriu o documento “Comprovante de residência”', AuditEvent::where('action', 'attachment_viewed')->value('description'));
        $other = User::factory()->create(['account_id' => $sender->account_id, 'role' => 'sender']);
        $this->actingAs($other)->get(route('envelopes.attachments.show', [$env, $file]))->assertForbidden();
    }

    public function test_a_requested_pdf_must_open_without_a_password_and_may_have_something_before_the_header(): void
    {
        $env = $this->draft(User::factory()->create());
        [$t] = $this->send($env, [$this->signer(['attachment_requests' => [['name' => 'Extrato bancário']]])]);
        $id = SignerAttachments::requests($env->recipients()->first())[0]['id'];
        $this->post(route('signing.consent', $t));
        $plain = base_path('tests/Fixtures/contrato-teste.pdf');
        $locked = function (string $password) use ($plain): string {
            $out = tempnam(sys_get_temp_dir(), 'odp').'.pdf'; // o qpdf de alguns sistemas só abre arquivo com esse final
            (new Process(['qpdf', '--encrypt', $password, 'dono', '256', '--print=none', '--', $plain, $out]))->mustRun();

            return tap((string) file_get_contents($out), fn () => unlink($out));
        };
        $send = fn (string $bytes) => $this->postJson(route('signing.attachments.store', $t), ['request_id' => $id, 'file' => UploadedFile::fake()->createWithContent('extrato.pdf', $bytes)]);

        $send($locked('segredo'))->assertStatus(422)->assertJsonPath('errors.file.0', 'Este PDF pede senha para abrir. Envie uma cópia sem senha ou uma foto do documento.');
        $this->assertSame(0, RecipientAttachment::count());

        // Abre sem senha, só não deixa imprimir: serve. E o que vem antes do cabeçalho não atrapalha os leitores.
        $pdf = (string) file_get_contents($plain);
        foreach ([$locked(''), "\xEF\xBB\xBF".$pdf, "\r\n".$pdf, str_repeat(' ', 900).$pdf] as $i => $bytes) {
            $send($bytes)->assertOk()->assertJsonPath("attachments.0.files.{$i}.sha256", hash('sha256', $bytes));
        }
    }

    public function test_requested_documents_stay_with_their_envelope_signer_and_account(): void
    {
        $sender = User::factory()->create();
        $env = $this->draft($sender);
        [$a, $b] = $this->send($env, [
            $this->signer(['attachment_requests' => [['name' => 'RG ou CNH (frente e verso)']]]),
            $this->signer(['name' => 'João Teste', 'email' => 'joao@teste.test', 'attachment_requests' => [['name' => 'Procuração', 'required' => false]]]),
        ]);
        [$ra, $rb] = $env->recipients()->orderBy('id')->get()->all();
        $idA = SignerAttachments::requests($ra)[0]['id'];
        $idB = SignerAttachments::requests($rb)[0]['id'];

        $this->post(route('signing.consent', $a));
        // Até 5 arquivos por documento pedido; o sexto é recusado.
        foreach (range(1, RecipientAttachment::MAX_FILES) as $i) {
            $this->postJson(route('signing.attachments.store', $a), ['request_id' => $idA, 'file' => UploadedFile::fake()->createWithContent("página {$i}.pdf", "%PDF-1.4\n%teste {$i}")])->assertOk();
        }
        $this->postJson(route('signing.attachments.store', $a), ['request_id' => $idA, 'file' => UploadedFile::fake()->createWithContent('a mais.pdf', "%PDF-1.4\n%a mais")])
            ->assertStatus(422)->assertJsonPath('errors.file.0', 'Envie no máximo 5 arquivos para cada documento.');
        // O pedido de outra pessoa não vale pelo link desta, e um arquivo que diz ser PDF sem ser também não.
        $this->postJson(route('signing.attachments.store', $a), ['request_id' => $idB, 'file' => UploadedFile::fake()->createWithContent('p.pdf', "%PDF-1.4\n%x")])
            ->assertStatus(422)->assertJsonPath('errors.file.0', 'Este documento não foi pedido.');
        $this->assertSame(RecipientAttachment::MAX_FILES, RecipientAttachment::where('recipient_id', $ra->id)->count());

        // Quem assina só retira os próprios arquivos.
        $mine = RecipientAttachment::where('recipient_id', $ra->id)->first();
        $this->post(route('signing.consent', $b));
        $this->deleteJson(route('signing.attachments.destroy', [$b, $mine->id]))->assertNotFound();
        $this->post(route('signing.finish', $a))->assertSessionHasNoErrors();
        // Depois de assinar, nada muda.
        $this->deleteJson(route('signing.attachments.destroy', [$a, $mine->id]))->assertStatus(422)->assertJsonValidationErrors('envelope');
        $this->postJson(route('signing.attachments.store', $a), ['request_id' => $idA, 'file' => UploadedFile::fake()->createWithContent('p.pdf', "%PDF-1.4\n%x")])->assertStatus(422);
        $this->assertSame(RecipientAttachment::MAX_FILES, RecipientAttachment::where('recipient_id', $ra->id)->count());

        // O remetente abre o arquivo pelo envelope dele, com o nome em UTF-8 (e um nome só em ASCII de reserva).
        $this->actingAs($sender)->get(route('envelopes.attachments.show', [$env, $mine]).'?baixar=1')->assertOk()
            ->assertHeader('Content-Type', 'application/pdf')
            ->assertHeader('Content-Disposition', "attachment; filename=\"pagina 1.pdf\"; filename*=utf-8''p%C3%A1gina%201.pdf");
        $this->assertStringContainsString('baixou o documento “RG ou CNH (frente e verso)” (página 1.pdf) enviado por Maria Teste', AuditEvent::where('action', 'attachment_viewed')->value('description'));
        // Arquivo de outro envelope pelo endereço deste: não existe aqui.
        $other = $this->draft($sender);
        $this->get(route('envelopes.attachments.show', [$other, $mine]))->assertNotFound();
        // No "acessar como" do Superadmin, nunca (a abertura entraria no histórico em nome de quem foi acessado).
        $admin = User::factory()->superadmin()->create();
        $this->withSession(['impersonator_id' => $admin->id]);
        $this->get(route('envelopes.attachments.show', [$env, $mine]))->assertForbidden();
        $this->get(route('envelopes.show', $env))->assertInertia(fn ($p) => $p->where('envelope.recipients.0.attachments', []));
        $this->assertSame(1, AuditEvent::where('action', 'attachment_viewed')->count());
        session()->forget('impersonator_id');
        $this->get(route('envelopes.show', $env))->assertInertia(fn ($p) => $p->count('envelope.recipients.0.attachments', RecipientAttachment::MAX_FILES));

        // Outra conta: o envelope nem existe para ela.
        $stranger = User::factory()->create();
        $this->assertNotSame($sender->account_id, $stranger->account_id);
        $this->actingAs($stranger)->get(route('envelopes.attachments.show', [$env, $mine]))->assertNotFound();
        $this->assertSame(1, AuditEvent::where('action', 'attachment_viewed')->count());
    }

    public function test_correction_drops_files_of_renamed_or_removed_requests_and_logs_the_change(): void
    {
        $sender = User::factory()->create();
        $env = $this->draft($sender);
        [$t] = $this->send($env, [$this->signer(['attachment_requests' => [['name' => 'RG'], ['name' => 'Comprovante de residência'], ['name' => 'CPF']]])]);
        $r = $env->recipients()->first();
        $requests = SignerAttachments::requests($r);
        $this->post(route('signing.consent', $t));
        foreach ($requests as $req) {
            $this->postJson(route('signing.attachments.store', $t), ['request_id' => $req['id'], 'file' => UploadedFile::fake()->createWithContent("{$req['name']}.pdf", "%PDF-1.4\n%{$req['name']}")])->assertOk();
        }
        $paths = RecipientAttachment::orderBy('id')->pluck('path', 'request_id');

        // Correção: o RG fica como está, o comprovante vira outro documento (renomeado) e o CPF passa a ser opcional.
        $this->actingAs($sender)->post(route('envelopes.correct', $env))->assertRedirect();
        $this->put(route('envelopes.update', $env), ['recipients' => [$this->signer(['id' => $r->id, 'attachment_requests' => [
            ['id' => $requests[0]['id'], 'name' => 'RG', 'required' => true],
            ['id' => $requests[1]['id'], 'name' => 'Conta de luz', 'required' => true],
            ['id' => $requests[2]['id'], 'name' => 'cpf', 'required' => false],
        ]])]])->assertSessionHasNoErrors();

        $this->assertSame([$requests[0]['id'], $requests[2]['id']], RecipientAttachment::orderBy('id')->pluck('request_id')->all(), 'o arquivo do pedido renomeado sai; mudar só maiúsculas ou o obrigatório, não');
        $this->assertFalse(app(DocumentStorage::class)->exists($paths[$requests[1]['id']]), 'o arquivo cifrado também sai do disco');
        $this->assertSame(['Conta de luz'], app(SignerAttachments::class)->missing($r->fresh()));
        $this->assertStringContainsString('documentos pedidos: RG, Conta de luz, cpf (opcional)', AuditEvent::where('action', 'recipient_corrected')->value('description'));

        // Só o obrigatório muda: também vai para o histórico.
        $this->put(route('envelopes.update', $env), ['recipients' => [$this->signer(['id' => $r->id, 'attachment_requests' => [
            ['id' => $requests[0]['id'], 'name' => 'RG', 'required' => false],
            ['id' => $requests[1]['id'], 'name' => 'Conta de luz', 'required' => true],
            ['id' => $requests[2]['id'], 'name' => 'cpf', 'required' => false],
        ]])]])->assertSessionHasNoErrors();
        $this->assertStringContainsString('documentos pedidos: RG (opcional), Conta de luz, cpf (opcional)', AuditEvent::where('action', 'recipient_corrected')->latest('id')->value('description'));
        $this->assertSame(2, RecipientAttachment::count());
    }

    public function test_without_the_feature_prepare_keeps_or_removes_requests_but_never_adds_one(): void
    {
        $sender = User::factory()->create();
        $env = $this->draft($sender);
        // Pedido que veio de um modelo ou de antes de mudar de plano.
        $this->put(route('envelopes.update', $env), ['recipients' => [$this->signer(['attachment_requests' => [['name' => 'RG'], ['name' => 'CPF']]])]])->assertSessionHasNoErrors();
        $r = $env->recipients()->first();
        $requests = SignerAttachments::requests($r);

        Feature::where('key', 'signer_attachments')->update(['default_enabled' => false]);
        app(FeatureManager::class)->flush();
        $this->get(route('envelopes.prepare', $env))->assertInertia(fn ($p) => $p->where('attachmentsEnabled', false)->where('envelope.recipients.0.attachment_requests.0.name', 'RG'));

        // Pedido novo e pedido mudado não entram; tirar um entra.
        $this->put(route('envelopes.update', $env), ['recipients' => [$this->signer(['id' => $r->id, 'attachment_requests' => [
            ['id' => $requests[0]['id'], 'name' => 'Outro nome', 'required' => false],
            ['name' => 'Comprovante de renda'],
            ['id' => 'abcdefgh', 'name' => 'Inventado'],
        ]])]])->assertSessionHasNoErrors();
        $this->assertSame([['id' => $requests[0]['id'], 'name' => 'RG', 'help' => null, 'required' => true]], SignerAttachments::requests($r->fresh()));
        // Tirar o último também (Preparar manda a lista vazia).
        $this->put(route('envelopes.update', $env), ['recipients' => [$this->signer(['id' => $r->id, 'attachment_requests' => []])]])->assertSessionHasNoErrors();
        $this->assertNull($r->fresh()->attachment_requests);
        // Quem entra agora também não recebe pedido.
        $this->put(route('envelopes.update', $env), ['recipients' => [
            $this->signer(['id' => $r->id, 'attachment_requests' => []]),
            $this->signer(['name' => 'Novo', 'email' => 'novo@teste.test', 'attachment_requests' => [['name' => 'RG']]]),
        ]])->assertSessionHasNoErrors();
        $this->assertSame([null, null], $env->recipients()->orderBy('id')->pluck('attachment_requests')->all());
    }

    public function test_api_requests_documents_with_the_documented_default_and_only_with_the_feature(): void
    {
        $user = User::factory()->create();
        [, $token] = ApiToken::issue($user, 'teste');
        $headers = ['Authorization' => "Bearer {$token}", 'Accept' => 'application/json'];
        $payload = fn () => ['subject' => 'Com documentos', 'files' => [$this->fixturePdf()], 'recipients' => [
            ['name' => 'Ana', 'email' => 'ana@teste.test', 'auth_method' => 'link', 'attachment_requests' => [
                ['name' => 'RG', 'help' => 'Frente e verso'],
                ['name' => 'Comprovante de renda', 'required' => 0],
                // `required=` vazio no multipart chega nulo: vale o padrão documentado (1).
                ['name' => 'CPF', 'required' => ''],
            ]],
            ['name' => 'Bia', 'email' => 'bia@teste.test', 'type' => 'cc', 'attachment_requests' => [['name' => 'RG']]],
        ]];

        $this->post('/api/v1/envelopes', $payload(), $headers)->assertCreated()
            ->assertJsonPath('data.recipients.0.attachment_requests.*.name', ['RG', 'Comprovante de renda', 'CPF'])
            ->assertJsonPath('data.recipients.0.attachment_requests.*.required', [true, false, true])
            ->assertJsonPath('data.recipients.0.attachment_requests.0.help', 'Frente e verso')
            ->assertJsonPath('data.recipients.1.attachment_requests', []);

        // Fora do plano, a API ignora os pedidos (a exigência só existe com a funcionalidade).
        Feature::where('key', 'signer_attachments')->update(['default_enabled' => false]);
        app(FeatureManager::class)->flush();
        $this->post('/api/v1/envelopes', $payload(), $headers)->assertCreated()->assertJsonPath('data.recipients.0.attachment_requests', []);
    }

    public function test_a_copy_keeps_the_requests_but_never_the_files_and_file_names_lose_invisible_characters(): void
    {
        $sender = User::factory()->create();
        $env = $this->draft($sender);
        [$t] = $this->send($env, [$this->signer(['attachment_requests' => [['name' => 'RG', 'help' => 'Frente e verso']]])]);
        $r = $env->recipients()->first();
        $id = SignerAttachments::requests($r)[0]['id'];
        $this->post(route('signing.consent', $t));
        // A inversão da direção do texto (U+202E) faria o nome parecer terminar em outra extensão.
        $this->postJson(route('signing.attachments.store', $t), ['request_id' => $id, 'file' => UploadedFile::fake()->createWithContent("foto\u{202E}fdp.exe.pdf", "%PDF-1.4\n%x")])
            ->assertOk()->assertJsonPath('attachments.0.files.0.name', 'foto fdp.exe.pdf');
        $this->assertSame('contrato assinado.pdf', SignerAttachments::fileName("contrato\u{200B}\u{202E}assinado.pdf", 'pdf'));

        // A cópia leva os pedidos (os mesmos ids); os arquivos de quem assinou o original, nunca.
        $this->actingAs($sender)->post(route('envelopes.duplicate', $env))->assertRedirect();
        $copy = Envelope::whereKeyNot($env->id)->firstOrFail();
        $cr = $copy->recipients()->firstOrFail();
        $this->assertSame(SignerAttachments::requests($r->fresh()), SignerAttachments::requests($cr));
        $this->assertSame(0, $cr->attachments()->count());
        $this->assertSame(1, RecipientAttachment::count());
    }

    public function test_image_metadata_strip_keeps_only_the_orientation_and_drops_png_text(): void
    {
        $file = $this->jpegWithExif();
        $jpeg = (string) file_get_contents($file->getRealPath());
        $clean = ImageMetadata::strip($jpeg, 'image/jpeg');
        $this->assertStringNotContainsString('GPS-TESTE', $clean);
        $this->assertNotFalse(@imagecreatefromstring($clean), 'continua uma imagem válida');
        $this->assertSame(6, (function () use ($clean) {
            $at = strpos($clean, "Exif\0\0MM");

            return unpack('n', substr($clean, $at + 6 + 8 + 2 + 8, 2))[1];
        })(), 'orientação 6 (girada) mantida');

        $im = imagecreatetruecolor(8, 8);
        ob_start();
        imagepng($im);
        $png = (string) ob_get_clean();
        $withText = substr($png, 0, 33).self::pngChunk('tEXt', "Comment\0segredo").substr($png, 33);
        $this->assertStringContainsString('segredo', $withText);
        $this->assertStringNotContainsString('segredo', ImageMetadata::strip($withText, 'image/png'));
        $this->assertNotFalse(@imagecreatefromstring(ImageMetadata::strip($withText, 'image/png')));
    }

    /** JPEG desenhado com GD e um EXIF (orientação 6 e um marcador de "localização") logo depois do início. */
    protected function jpegWithExif(): UploadedFile
    {
        $im = imagecreatetruecolor(40, 30);
        imagefill($im, 0, 0, imagecolorallocate($im, 200, 180, 160));
        ob_start();
        imagejpeg($im, null, 90);
        $jpeg = (string) ob_get_clean();
        $tiff = 'MM'."\x00\x2A".pack('N', 8).pack('n', 1).pack('n', 0x0112).pack('n', 3).pack('N', 1).pack('n', 6)."\x00\x00".pack('N', 0).'GPS-TESTE';
        $data = "Exif\0\0".$tiff;
        $app1 = "\xFF\xE1".pack('n', strlen($data) + 2).$data;

        return UploadedFile::fake()->createWithContent('foto conta.jpg', "\xFF\xD8".$app1.substr($jpeg, 2));
    }

    protected static function pngChunk(string $type, string $data): string
    {
        return pack('N', strlen($data)).$type.$data.pack('N', crc32($type.$data));
    }
}
