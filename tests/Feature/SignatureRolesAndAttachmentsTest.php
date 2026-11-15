<?php

namespace Tests\Feature;

use App\Models\AuditEvent;
use App\Models\Envelope;
use App\Models\Recipient;
use App\Models\RecipientAttachment;
use App\Models\User;
use App\Services\Pdf\OdsFpdi;
use App\Services\Pdf\PdfService;
use App\Services\SignerAttachments;
use App\Services\Storage\DocumentStorage;
use App\Support\ImageMetadata;
use App\Support\Trail;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Crypt;
use Tests\TestCase;

/**
 * Papel na assinatura ("assinar como" parte, testemunha, fiador; ações Aprovar, Homologar e Acusar recebimento), rubrica
 * de todas as páginas (um clique antes de assinar, iniciais na margem de cada página) e documentos pedidos a quem assina
 * (enviados antes de assinar, cifrados, abertos só por quem gerencia o envelope). docs/estrategia-concorrencia.md, 1.1,
 * 1.2 e 1.5.
 */
class SignatureRolesAndAttachmentsTest extends TestCase
{
    protected function draft(User $sender): Envelope
    {
        $this->actingAs($sender)->post(route('envelopes.store'))->assertRedirect();
        $env = Envelope::latest()->first();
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
        $this->assertSame(['Maria Teste assinou o envelope como parte e fiador (link pessoal)', 'Diretora aprovou o envelope (link pessoal)'], $signed);
        $env->refresh()->load('recipients');
        $this->assertSame('completed', $env->status);
        [$ra, $rb] = $env->recipients->sortBy('id')->values()->all();
        $this->assertSame('Assinou como parte e fiador', Trail::roleLine($ra));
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

            protected function initials(OdsFpdi $pdf, Collection $people, float $pageWidth, float $pageHeight, float $stampRight, string $tz): void
            {
                $this->pages[] = $people->map(fn (Recipient $r) => $r->initialsText())->all();
                parent::initials($pdf, $people, $pageWidth, $pageHeight, $stampRight, $tz);
            }
        };
        $this->app->instance(PdfService::class, $spy);

        $sender = User::factory()->create();
        $env = $this->draft($sender);
        $this->postJson(route('documents.store', $env), ['files' => [$this->fixturePdf('anexo.pdf')]])->assertOk();
        [$t] = $this->send($env, [$this->signer(['name' => 'Maria da Silva Souza', 'initials' => true])]);
        $pages = (int) $env->fresh()->documents->sum('pages');

        $this->get(route('signing.show', $t))->assertInertia(fn ($p) => $p->where('initials.text', 'MSS')->where('initials.pages', $pages)->where('initials.done', false));
        // A rubrica não é um passo à parte: vai na mesma confirmação da assinatura, depois do termo de uso.
        $this->post(route('signing.finish', $t), ['initials' => true])->assertSessionHasErrors('consent');
        $this->post(route('signing.consent', $t));
        $this->post(route('signing.finish', $t))->assertSessionHasErrors(['initials' => 'Confirme a rubrica das páginas para assinar.']);
        $this->assertSame(0, AuditEvent::where('envelope_id', $env->id)->where('action', 'initialed')->count(), 'sem a assinatura, nada de rubrica');
        $this->post(route('signing.finish', $t), ['initials' => true])->assertSessionHasNoErrors();
        $this->assertSame(['initialed', 'signed'], AuditEvent::where('envelope_id', $env->id)->whereIn('action', ['initialed', 'signed'])->orderBy('id')->pluck('action')->all());
        $this->assertStringContainsString("rubricou as {$pages} páginas do documento (iniciais MSS)", AuditEvent::where('action', 'initialed')->value('description'));

        $env->refresh()->load(['recipients', 'documents']);
        $this->assertSame('completed', $env->status);
        $this->assertCount($pages, $spy->pages, 'uma rubrica em cada página dos documentos (a trilha não leva)');
        $this->assertSame(['MSS'], $spy->pages[0]);
        $this->assertStringStartsWith("Rubricou as {$pages} páginas (iniciais MSS) em ", Trail::initialsLine($env->recipients->first(), $env, 'America/Sao_Paulo'));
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
