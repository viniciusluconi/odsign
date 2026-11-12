<?php

namespace Tests\Feature;

use App\Models\ApiToken;
use App\Models\AuditEvent;
use App\Models\Envelope;
use App\Models\IdentityDocument;
use App\Models\Integration;
use App\Models\User;
use App\Services\IntegrationConfigurator;
use App\Services\Storage\DocumentStorage;
use App\Services\Storage\DocumentStorageException;
use App\Services\Storage\StorageError;
use App\Services\SystemInfo;
use App\Support\Branding;
use App\Support\Trail;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Filesystem\FilesystemManager;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use League\Flysystem\FilesystemOperator;
use League\Flysystem\UnableToWriteFile;
use Tests\TestCase;

/** Armazenamento de documentos (S3/compatíveis): sempre com Storage::fake, nunca um bucket real. */
class S3StorageTest extends TestCase
{
    /** 1x1 PNG transparente */
    protected const PNG = 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==';

    /** Corpo típico de erro do S3 (traz a access key) dentro da mensagem do Flysystem/AWS SDK. */
    public const AWS_ERROR = 'Unable to write file at location: odsign-teste/x.txt. Error executing "PutObject" on "https://docs.s3.amazonaws.com/odsign-teste/x.txt"; AWS HTTP error: Client error: `PUT https://docs.s3.amazonaws.com/odsign-teste/x.txt` resulted in a `403 Forbidden` response:'
        ."\n".'<?xml version="1.0" encoding="UTF-8"?><Error><Code>InvalidAccessKeyId</Code><Message>The AWS Access Key Id you provided does not exist in our records.</Message><AWSAccessKeyId>AKIAEXEMPLO123456789</AWSAccessKeyId></Error>';

    protected function sentEnvelope(User $sender, ?string $accessCode = null): Envelope
    {
        $this->actingAs($sender)->post(route('envelopes.store'))->assertRedirect();
        $env = Envelope::latest()->first();
        $this->postJson(route('documents.store', $env), ['files' => [$this->fixturePdf()]])->assertOk();
        $this->put(route('envelopes.update', $env), [
            'subject' => 'Contrato S3',
            'message' => 'Assine, por favor.',
            'signing_order_enabled' => false,
            'recipients' => [['type' => 'signer', 'name' => 'Ana Signatária', 'email' => 'ana@teste.test', 'routing_order' => 1]],
        ])->assertSessionHasNoErrors();
        $env->refresh()->load(['documents', 'recipients']);
        $this->putJson(route('envelopes.fields', $env), ['fields' => [
            ['document_id' => $env->documents[0]->id, 'recipient_id' => $env->recipients[0]->id, 'type' => 'signature', 'page' => 1, 'x' => 72, 'y' => 560, 'width' => 140, 'height' => 44],
        ]])->assertOk()->assertJsonPath('send_errors', []);
        $this->post(route('envelopes.send', $env))->assertRedirect();
        if ($accessCode) {
            $env->recipients[0]->update(['access_code' => bcrypt($accessCode)]);
        }

        return $env->fresh(['documents', 'recipients']);
    }

    /** Signatário assina pelo link; devolve o token usado. */
    protected function sign(Envelope $env): string
    {
        auth()->logout();
        $t = $env->recipients[0]->fresh()->issueToken();
        $this->post(route('signing.consent', $t));
        $this->postJson(route('signing.adopt', $t), ['type' => 'draw', 'full_name' => 'Ana Signatária', 'initials' => 'AS', 'signature' => self::PNG, 'initials_image' => self::PNG])->assertOk();
        $this->post(route('signing.finish', $t))->assertRedirect(route('signing.show', $t));

        return $t;
    }

    /**
     * Troca o disco por um que recusa gravações (e leituras, em $failGet) nos caminhos que casam com as regex, como o S3
     * com `throw => false` (false/null em silêncio). Devolve o disco original.
     */
    protected function failingDisk(string $name, array $failPut, array $failGet = []): Filesystem
    {
        $real = Storage::disk($name);
        $disk = new class($real->getDriver(), $real->getAdapter(), $real->getConfig()) extends FilesystemAdapter
        {
            public array $failPut = [];

            public array $failGet = [];

            public function put($path, $contents, $options = [])
            {
                foreach ($this->failPut as $pattern) {
                    if (preg_match($pattern, $path)) {
                        return false;
                    }
                }

                return parent::put($path, $contents, $options);
            }

            public function get($path)
            {
                foreach ($this->failGet as $pattern) {
                    if (preg_match($pattern, $path)) {
                        return null;
                    }
                }

                return parent::get($path);
            }
        };
        $disk->failPut = $failPut;
        $disk->failGet = $failGet;
        Storage::set($name, $disk);

        return $real;
    }

    /** Envelope enviado pela tela Preparar com forma de autenticação (assinatura na trilha, sem campos). */
    protected function sentWithAuth(User $sender, string $method = 'signature'): Envelope
    {
        $this->actingAs($sender)->post(route('envelopes.store'))->assertRedirect();
        $env = Envelope::latest()->first();
        $this->postJson(route('documents.store', $env), ['files' => [$this->fixturePdf()]])->assertOk();
        $this->put(route('envelopes.update', $env), [
            'subject' => 'Contrato S3',
            'recipients' => [['type' => 'signer', 'name' => 'Ana Signatária', 'email' => 'ana@teste.test', 'routing_order' => 1, 'channel' => 'email', 'auth_method' => $method]],
            'send' => true,
        ])->assertSessionHasNoErrors();

        return $env->fresh(['documents', 'recipients']);
    }

    /** Foto (JPEG) do documento pessoal gravada cifrada, como o IdDocumentService guarda. */
    protected function identityPhoto(Envelope $env, string $side, ?string $stored = null): IdentityDocument
    {
        $r = $env->recipients[0];
        $img = imagecreatetruecolor(40, 25);
        ob_start();
        imagejpeg($img);
        $jpeg = (string) ob_get_clean();
        $path = "envelopes/{$env->account_id}/{$env->id}/identity/{$r->id}-{$side}-teste.jpg.enc";
        Storage::disk('local')->put($path, $stored ?? Crypt::encryptString($jpeg));

        return IdentityDocument::create([
            'envelope_id' => $env->id, 'recipient_id' => $r->id, 'side' => $side, 'document_type' => 'cnh', 'path' => $path,
            'sha256' => hash('sha256', $jpeg), 'width' => 40, 'height' => 25, 'bytes' => strlen($jpeg),
        ]);
    }

    /** Arquivos temporários criados pelo armazenamento/PDF em /tmp. */
    protected function tempFiles(): array
    {
        $files = [];
        foreach (['ods', 'odn', 'odi', 'odm'] as $prefix) {
            $files = array_merge($files, glob(sys_get_temp_dir().'/'.$prefix.'*') ?: []);
        }

        return $files;
    }

    public function test_document_storage_uses_configured_disk_and_cleans_temp_files(): void
    {
        Storage::fake('s3');
        config(['filesystems.documents' => 's3']);
        $storage = app(DocumentStorage::class);

        $this->assertSame('envelopes/1/x/doc.pdf', $storage->put('envelopes/1/x/doc.pdf', '%PDF-teste'));
        Storage::disk('s3')->assertExists('envelopes/1/x/doc.pdf');
        Storage::disk('local')->assertMissing('envelopes/1/x/doc.pdf');
        $this->assertSame('%PDF-teste', $storage->get('envelopes/1/x/doc.pdf'));

        $before = $this->tempFiles();
        $tmp = $storage->toTemp('envelopes/1/x/doc.pdf');
        $this->assertStringEndsWith('.pdf', $tmp);
        $this->assertSame('%PDF-teste', file_get_contents($tmp));
        $this->assertFileDoesNotExist(substr($tmp, 0, -4), 'tempnam() não pode deixar o arquivo sem sufixo para trás');
        unlink($tmp);
        $this->assertSame($before, $this->tempFiles());

        $this->assertTrue($storage->delete('envelopes/1/x/doc.pdf'));
        Storage::disk('s3')->assertMissing('envelopes/1/x/doc.pdf');
    }

    public function test_storage_failures_raise_clear_error_without_credentials(): void
    {
        config(['filesystems.disks.s3.key' => 'AKIAEXEMPLO123456789', 'filesystems.disks.s3.secret' => 'segredo-s3-xyz']);
        Log::spy();
        $storage = app(DocumentStorage::class);

        // Disco que recusa a gravação em silêncio (S3 com throw => false): nada de caminho "gravado" que não existe.
        $real = $this->failingDisk('local', ['/recusado/']);
        try {
            $storage->put('envelopes/1/recusado.pdf', 'x');
            $this->fail('Gravação recusada deveria lançar exceção.');
        } catch (DocumentStorageException $e) {
            $this->assertSame(503, $e->getStatusCode());
            $this->assertStringContainsString('Não foi possível gravar o documento', $e->getMessage());
        }
        Storage::set('local', $real);

        // Arquivo ausente: erro claro, não um PDF vazio.
        try {
            $storage->get('envelopes/1/inexistente.pdf');
            $this->fail('Leitura de arquivo ausente deveria lançar exceção.');
        } catch (DocumentStorageException $e) {
            $this->assertStringContainsString('Não foi possível ler o documento', $e->getMessage());
        }

        // Exceção do driver (mensagem do AWS SDK com a access key) vai para o log traduzida e mascarada.
        Storage::set('local', new class($real->getDriver(), $real->getAdapter()) extends FilesystemAdapter
        {
            public function put($path, $contents, $options = [])
            {
                throw new UnableToWriteFile(S3StorageTest::AWS_ERROR);
            }
        });
        try {
            $storage->put('envelopes/1/qualquer.pdf', 'x');
            $this->fail('Erro do driver deveria lançar exceção.');
        } catch (DocumentStorageException $e) {
            $this->assertStringNotContainsString('AKIA', $e->getMessage());
        }

        Log::shouldHaveReceived('error')->withArgs(fn ($msg, $ctx) => ($ctx['reason'] ?? '') === StorageError::CODES['InvalidAccessKeyId'])->once();
        Log::shouldHaveReceived('error')->times(3);
        Log::shouldNotHaveReceived('error', [\Mockery::any(), \Mockery::on(fn ($ctx) => str_contains((string) json_encode($ctx), 'AKIA') || str_contains((string) json_encode($ctx), 'segredo-s3-xyz'))]);
    }

    public function test_storage_error_messages_are_clear_and_masked(): void
    {
        $this->assertSame(StorageError::CODES['InvalidAccessKeyId'], StorageError::describe(new UnableToWriteFile(self::AWS_ERROR)));
        $this->assertSame(StorageError::CODES['NoSuchBucket'], StorageError::describe(new \RuntimeException('x', 0, new \RuntimeException('Error: NoSuchBucket (client): The specified bucket does not exist'))));
        $this->assertSame(StorageError::CODES['SignatureDoesNotMatch'], StorageError::describe(new \RuntimeException('SignatureDoesNotMatch')));
        $this->assertStringContainsString('Sem conexão', StorageError::describe(new \RuntimeException('cURL error 6: Could not resolve host: minio.local')));

        $other = StorageError::describe(new \RuntimeException('Falha estranha com segredo-xyz-123 e AKIAOUTRA12345678901 - <?xml version="1.0"?><Error><StringToSign>abc</StringToSign></Error>'), ['segredo-xyz-123']);
        $this->assertStringContainsString('Falha estranha', $other);
        $this->assertStringNotContainsString('segredo-xyz-123', $other);
        $this->assertStringNotContainsString('AKIAOUTRA', $other);
        $this->assertStringNotContainsString('StringToSign', $other);
    }

    public function test_configurator_applies_s3_only_with_bucket_and_path_style_for_compatibles(): void
    {
        $i = Integration::create(['type' => 's3', 'active' => true, 'credentials' => ['key' => 'AKIAEXEMPLO', 'secret' => 'segredo', 'region' => '', 'bucket' => '']]);
        app(IntegrationConfigurator::class)->apply();
        $this->assertSame('local', config('filesystems.documents'), 'sem bucket não troca o disco de documentos');

        $i->update(['credentials' => ['key' => 'AKIAEXEMPLO', 'secret' => 'segredo', 'region' => '', 'bucket' => 'docs', 'endpoint' => 'https://minio.local:9000']]);
        app(IntegrationConfigurator::class)->apply();
        $this->assertSame('s3', config('filesystems.documents'));
        $this->assertSame('docs', config('filesystems.disks.s3.bucket'));
        $this->assertSame('us-east-1', config('filesystems.disks.s3.region'));
        $this->assertSame('https://minio.local:9000', config('filesystems.disks.s3.endpoint'));
        $this->assertTrue(config('filesystems.disks.s3.use_path_style_endpoint'));

        $i->update(['credentials' => ['key' => 'AKIAEXEMPLO', 'secret' => 'segredo', 'region' => 'sa-east-1', 'bucket' => 'docs', 'endpoint' => '']]);
        app(IntegrationConfigurator::class)->apply();
        $this->assertSame('sa-east-1', config('filesystems.disks.s3.region'));
        $this->assertNull(config('filesystems.disks.s3.endpoint'));
        $this->assertFalse(config('filesystems.disks.s3.use_path_style_endpoint'));
    }

    public function test_with_s3_active_every_document_goes_through_s3_and_temp_files_are_removed(): void
    {
        Storage::fake('s3');
        Integration::create(['type' => 's3', 'active' => true, 'credentials' => ['key' => 'AKIAEXEMPLO', 'secret' => 'segredo', 'bucket' => 'docs']]);
        app(IntegrationConfigurator::class)->apply();
        $before = $this->tempFiles();

        $sender = User::factory()->create();
        $env = $this->sentEnvelope($sender);
        $this->sign($env);
        $env->refresh()->load('documents', 'recipients');
        $token = $env->recipients[0]->issueToken(); // a conclusão emite um novo link (o do e-mail)

        $this->assertSame('completed', $env->status);
        $paths = [$env->final_document_path, $env->certificate_path, $env->documents[0]->pdf_path, $env->documents[0]->original_path, $env->recipients[0]->signature_path];
        foreach ($paths as $p) {
            Storage::disk('s3')->assertExists($p);
            $this->assertStringStartsWith("envelopes/{$env->account_id}/{$env->id}/", $p);
        }
        $this->assertSame([], Storage::disk('local')->allFiles(), 'nada gravado no disco local');
        $this->assertSame($env->final_sha256, hash('sha256', Storage::disk('s3')->get($env->final_document_path)));

        $this->get(route('signing.download', [$token, 'final']))->assertOk()->assertHeader('content-type', 'application/pdf');
        $this->actingAs($sender)->get(route('envelopes.download', [$env, 'combined']))->assertOk();
        $this->get(route('envelopes.download', [$env, 'original']))->assertOk();
        $this->get(route('documents.show', [$env, $env->documents[0]]))->assertOk();
        $this->assertSame($before, $this->tempFiles(), 'arquivos temporários (toTemp/merge) apagados depois do uso');
    }

    public function test_failure_writing_final_pdf_keeps_envelope_consistent_and_completion_is_retried(): void
    {
        $sender = User::factory()->create();
        $env = $this->sentEnvelope($sender);
        $real = $this->failingDisk('local', ['/final-[0-9a-f]{16}\.pdf$/']);

        $this->sign($env);
        $env->refresh();
        $this->assertSame('signed', $env->recipients[0]->fresh()->status, 'a assinatura fica registrada');
        $this->assertNotSame('completed', $env->status);
        $this->assertNull($env->final_document_path);
        $this->assertNull($env->certificate_path);
        $this->assertFalse(AuditEvent::where('envelope_id', $env->id)->where('action', 'completed')->exists());

        Storage::set('local', $real);
        $this->artisan('envelopes:process-schedules')->assertSuccessful();
        $env->refresh();
        $this->assertSame('completed', $env->status);
        Storage::disk('local')->assertExists([$env->final_document_path, $env->certificate_path]);
    }

    public function test_failure_writing_certificate_rolls_back_completion(): void
    {
        $sender = User::factory()->create();
        $env = $this->sentEnvelope($sender);
        $real = $this->failingDisk('local', ['/certificate\.pdf$/']);

        $this->sign($env);
        $env->refresh();
        $this->assertNotSame('completed', $env->status, 'sem certificado o envelope não é dado como concluído');
        $this->assertNull($env->final_document_path);
        $this->assertNull($env->certificate_path);
        $this->assertSame('signed', $env->recipients[0]->fresh()->status);
        $this->assertFalse(AuditEvent::where('envelope_id', $env->id)->where('action', 'completed')->exists());

        Storage::set('local', $real);
        $this->artisan('envelopes:process-schedules')->assertSuccessful();
        $env->refresh();
        $this->assertSame('completed', $env->status);
        $this->assertSame('completed', $env->recipients[0]->fresh()->status);
        $this->assertSame(1, AuditEvent::where('envelope_id', $env->id)->where('action', 'completed')->count());
    }

    public function test_upload_failure_shows_clear_error_and_creates_no_document(): void
    {
        $sender = User::factory()->create();
        $this->actingAs($sender)->post(route('envelopes.store'));
        $env = Envelope::latest()->first();
        // O original grava; o PDF convertido (`{base}.pdf`) é recusado.
        $this->failingDisk('local', ['/\/[A-Za-z0-9]{12}\.pdf$/']);

        $this->postJson(route('documents.store', $env), ['files' => [$this->fixturePdf()]])
            ->assertStatus(422)->assertJsonPath('errors.files.0', fn ($m) => str_contains($m, 'Não foi possível gravar o documento'));
        $this->assertSame(0, $env->documents()->count());
        $this->assertSame([], Storage::disk('local')->allFiles(), 'o original gravado antes da falha é removido');
    }

    public function test_downloads_and_document_view_require_access_to_the_envelope(): void
    {
        $owner = User::factory()->create();
        $env = $this->sentEnvelope($owner);
        $this->sign($env);
        $env->refresh()->load('documents');
        $doc = $env->documents[0];
        $this->assertSame('completed', $env->status);

        // Colega da mesma conta com papel "remetente" não vê envelopes de outros: o id na URL não basta.
        $colleague = User::factory()->role('sender')->create(['account_id' => $owner->account_id]);
        $this->actingAs($colleague);
        foreach (['final', 'certificate', 'combined', 'original'] as $kind) {
            $this->get(route('envelopes.download', [$env, $kind]))->assertForbidden();
        }
        $this->get(route('documents.show', [$env, $doc]))->assertForbidden();
        $this->get(route('envelopes.show', $env))->assertForbidden();
        $this->post(route('envelopes.duplicate', $env))->assertForbidden();
        $this->assertSame(1, Envelope::withoutGlobalScopes()->count(), 'nenhuma cópia criada');

        // Visualizador da conta e o próprio destinatário (usuário da conta) têm acesso.
        $viewer = User::factory()->role('viewer')->create(['account_id' => $owner->account_id]);
        $this->actingAs($viewer)->get(route('envelopes.download', [$env, 'final']))->assertOk();
        $signer = User::factory()->role('sender')->create(['account_id' => $owner->account_id, 'email' => 'ana@teste.test']);
        $this->actingAs($signer)->get(route('envelopes.download', [$env, 'certificate']))->assertOk();
        $this->get(route('documents.show', [$env, $doc]))->assertOk();

        // Outra conta: não encontra o envelope; documento de outro envelope pelo id do próprio envelope também não.
        $stranger = User::factory()->create();
        $this->actingAs($stranger)->get(route('envelopes.download', [$env, 'final']))->assertNotFound();
        $this->get(route('documents.show', [$env, $doc]))->assertNotFound();
        $this->post(route('envelopes.store'));
        $own = Envelope::withoutGlobalScopes()->where('account_id', $stranger->account_id)->first();
        $this->assertNotNull($own);
        $this->get(route('documents.show', [$own, $doc]))->assertNotFound();
    }

    public function test_signer_download_respects_access_code_and_missing_certificate(): void
    {
        $sender = User::factory()->create();
        $env = $this->sentEnvelope($sender, accessCode: '4321');
        auth()->logout();
        $t = $env->recipients[0]->fresh()->issueToken();
        $this->post(route('signing.code', $t), ['code' => '4321']);
        $this->post(route('signing.consent', $t));
        $this->postJson(route('signing.adopt', $t), ['type' => 'draw', 'full_name' => 'Ana Signatária', 'initials' => 'AS', 'signature' => self::PNG])->assertOk();
        $this->post(route('signing.finish', $t));
        $this->assertSame('completed', $env->fresh()->status);
        $t = $env->recipients[0]->fresh()->issueToken(); // link do e-mail de conclusão
        $this->get(route('signing.download', [$t, 'final']))->assertOk();

        // Nova sessão só com o link: precisa do código.
        $this->flushSession();
        $this->get(route('signing.download', [$t, 'final']))->assertForbidden();
        $this->get(route('signing.download', [$t, 'certificate']))->assertForbidden();
        $this->post(route('signing.code', $t), ['code' => '4321']);
        $this->get(route('signing.download', [$t, 'certificate']))->assertOk();

        // Envelope antigo sem certificado: 404 em vez de erro 500.
        $env->refresh()->forceFill(['certificate_path' => null])->save();
        $this->get(route('signing.download', [$t, 'certificate']))->assertNotFound();
        $this->actingAs($sender)->get(route('envelopes.download', [$env, 'certificate']))->assertNotFound();
        $this->get(route('envelopes.download', [$env, 'final']))->assertOk();
    }

    public function test_soft_delete_keeps_files_and_definitive_document_removal_deletes_them(): void
    {
        $sender = User::factory()->create();
        $env = $this->sentEnvelope($sender);
        $this->sign($env);
        $env->refresh()->load('documents');
        $files = [$env->final_document_path, $env->certificate_path, $env->documents[0]->pdf_path, $env->documents[0]->original_path];

        $this->actingAs($sender)->delete(route('envelopes.destroy', $env))->assertSessionHas('undo');
        Storage::disk('local')->assertExists($files);
        // Na lixeira, a tela do envelope eliminado continua mostrando e baixando (antes: links que davam 404).
        $this->get(route('envelopes.show', $env))->assertOk();
        $this->get(route('envelopes.download', [$env, 'signed']))->assertOk()->assertHeader('content-type', 'application/pdf');
        $this->get(route('envelopes.download', [$env, 'package']))->assertOk();
        $this->get(route('documents.show', [$env, $env->documents[0]]))->assertOk();
        // ...com a mesma regra de acesso: colega com papel "remetente" não baixa; outra conta não encontra.
        $this->actingAs(User::factory()->role('sender')->create(['account_id' => $sender->account_id]))
            ->get(route('envelopes.download', [$env, 'signed']))->assertForbidden();
        $this->actingAs(User::factory()->create())->get(route('envelopes.download', [$env, 'signed']))->assertNotFound();
        $this->get(route('documents.show', [$env, $env->documents[0]]))->assertNotFound();
        $this->actingAs($sender);
        $this->post(route('envelopes.restore', $env->id))->assertSessionHas('success');
        $this->get(route('envelopes.download', [$env, 'final']))->assertOk();

        // Remoção de documento no rascunho é definitiva: apaga PDF e original.
        $this->post(route('envelopes.store'));
        $draft = Envelope::withoutGlobalScopes()->where('status', 'created')->first();
        $this->postJson(route('documents.store', $draft), ['files' => [$this->fixturePdf()]])->assertOk();
        $doc = $draft->documents()->first();
        $this->deleteJson(route('documents.destroy', [$draft, $doc]))->assertNoContent();
        Storage::disk('local')->assertMissing([$doc->pdf_path, $doc->original_path]);
        $this->assertNull($doc->fresh());
        Storage::disk('local')->assertExists($files);
    }

    public function test_logo_storage_failure_keeps_current_logo_and_shows_error(): void
    {
        $this->actingAs(User::factory()->superadmin()->create());
        $base = ['app_name' => 'Minha Marca', 'mail_from_address' => null, 'mail_from_name' => null];
        $png = fn () => UploadedFile::fake()->createWithContent('logo.png', base64_decode(substr(self::PNG, 22)));
        $this->post(route('superadmin.system.settings'), $base + ['logo' => $png()])->assertSessionHas('success');
        $old = Branding::logoPath();

        $real = $this->failingDisk('local', ['/^branding\//', '/logo/']);
        $this->post(route('superadmin.system.settings'), $base + ['logo' => $png()])->assertSessionHasErrors('logo');
        Storage::set('local', $real);

        $this->assertSame($old, Branding::logoPath(), 'o logotipo atual continua valendo');
        Storage::disk('local')->assertExists($old);
        $this->get(Branding::logoUrl())->assertOk();
    }

    public function test_reorder_requires_permission_to_manage(): void
    {
        $owner = User::factory()->create();
        $this->actingAs($owner)->post(route('envelopes.store'));
        $env = Envelope::latest()->first();
        $colleague = User::factory()->role('sender')->create(['account_id' => $owner->account_id]);

        $this->actingAs($colleague)->putJson(route('documents.reorder', $env), ['ids' => []])->assertForbidden();
    }

    public function test_panel_connection_test_writes_reads_and_deletes_with_clear_masked_errors(): void
    {
        $this->actingAs(User::factory()->superadmin()->create());
        Integration::create(['type' => 's3', 'active' => false, 'credentials' => ['key' => 'AKIAEXEMPLO123456789', 'secret' => 'segredo-s3-xyz', 'bucket' => '']]);

        // Fábrica de discos controlada: nunca constrói um cliente S3 real.
        $fake = Storage::fake('s3teste');
        $manager = new class($this->app) extends FilesystemManager
        {
            public ?Filesystem $disk = null;

            public array $config = [];

            public function build($config)
            {
                $this->config = $config;

                return $this->disk;
            }
        };
        $manager->disk = $fake;
        $this->app->instance('filesystem', $manager);
        Storage::clearResolvedInstance('filesystem');

        $this->post(route('superadmin.integrations.test', 's3'))->assertSessionHas('error', 'Falha: Informe o bucket antes de testar.');
        $this->assertSame([], $manager->config);

        Integration::where('type', 's3')->first()->update(['credentials' => ['key' => 'AKIAEXEMPLO123456789', 'secret' => 'segredo-s3-xyz', 'bucket' => 'docs', 'endpoint' => 'https://conta.r2.cloudflarestorage.com']]);
        $this->post(route('superadmin.integrations.test', 's3'))->assertSessionHas('success', 'Gravação, leitura e exclusão no bucket docs funcionando.');
        $this->assertTrue($manager->config['use_path_style_endpoint']);
        $this->assertSame('us-east-1', $manager->config['region']);
        $this->assertTrue($manager->config['throw']);
        $this->assertSame([], $fake->allFiles(), 'o arquivo de teste é apagado');
        $this->assertTrue(Integration::where('type', 's3')->value('last_test_ok'));

        // Credencial errada: mensagem clara, sem access key, secret nem XML.
        $manager->disk = new class($fake->getDriver(), $fake->getAdapter()) extends FilesystemAdapter
        {
            public function put($path, $contents, $options = [])
            {
                throw new UnableToWriteFile(S3StorageTest::AWS_ERROR);
            }
        };
        $this->post(route('superadmin.integrations.test', 's3'))->assertSessionHas('error', 'Falha: '.StorageError::CODES['InvalidAccessKeyId']);
        $i = Integration::where('type', 's3')->first();
        $this->assertFalse($i->last_test_ok);
        $this->assertSame(StorageError::CODES['InvalidAccessKeyId'], $i->last_error);
        $this->assertStringNotContainsString('AKIA', (string) $i->last_error);
        $this->assertStringNotContainsString('segredo-s3-xyz', (string) $i->last_error);
    }

    public function test_integrations_page_opens_and_seal_sample_is_404_when_storage_is_unreachable(): void
    {
        config(['filesystems.disks.s3.key' => 'AKIAEXEMPLO123456789']);
        Log::spy();
        $this->actingAs(User::factory()->superadmin()->create());
        // `exists` do S3 lança exceção mesmo com `throw => false` (credencial errada, bucket inexistente, sem conexão).
        $real = Storage::disk('local');
        Storage::set('local', new class($real->getDriver(), $real->getAdapter()) extends FilesystemAdapter
        {
            public function exists($path)
            {
                throw new \RuntimeException(S3StorageTest::AWS_ERROR);
            }
        });

        // É nesta tela que se corrigem as credenciais: ela não pode cair com erro 500.
        $this->get(route('superadmin.integrations.index', ['tab' => 's3']))->assertOk()->assertInertia(fn ($p) => $p->where('seal.has_sample', false));
        $this->get(route('superadmin.integrations.seal.sample'))->assertNotFound();
        $this->assertFalse(app(DocumentStorage::class)->exists('seal-tests/teste-selo.pdf'));
        Log::shouldHaveReceived('warning')->withArgs(fn ($msg, $ctx) => ($ctx['reason'] ?? '') === StorageError::CODES['InvalidAccessKeyId'])->atLeast()->once();
        Log::shouldNotHaveReceived('warning', [\Mockery::any(), \Mockery::on(fn ($ctx) => str_contains((string) json_encode($ctx), 'AKIA'))]);
    }

    public function test_completion_retry_failing_for_one_envelope_does_not_stop_the_others(): void
    {
        Exceptions::fake();
        $sender = User::factory()->create();
        $broken = $this->sentEnvelope($sender);
        $this->travel(1)->minutes(); // o helper pega o envelope mais recente
        $ok = $this->sentEnvelope($sender);
        $this->assertNotSame($broken->id, $ok->id);
        // Os dois já assinados por todos, sem conclusão (como depois de uma falha do armazenamento na hora de assinar).
        foreach ([$broken, $ok] as $env) {
            $env->recipients[0]->update(['status' => 'signed', 'signed_at' => now()]);
        }
        // Um deles com um PDF que o FPDI não importa: falha que não é do armazenamento.
        Storage::disk('local')->put($broken->documents[0]->pdf_path, 'isto não é um PDF');

        $this->artisan('envelopes:process-schedules')->assertSuccessful();
        $this->assertSame('completed', $ok->fresh()->status, 'o envelope seguinte é concluído');
        $this->assertNotSame('completed', $broken->fresh()->status);
        $this->assertNull($broken->fresh()->final_document_path);
        Exceptions::assertReportedCount(1); // a falha do envelope com problema fica no log
    }

    public function test_signature_image_read_failure_never_produces_a_final_document_without_it(): void
    {
        $sender = User::factory()->create();
        $env = $this->sentWithAuth($sender, 'signature');
        $this->assertSame('sent', $env->status);
        // O PDF do documento é lido; a imagem da assinatura desenhada (só na trilha, sem campos) não.
        $real = $this->failingDisk('local', [], ['/\/signatures\/.+-signature\.png$/']);

        $t = $this->sign($env);
        $env->refresh();
        $this->assertNotSame('completed', $env->status, 'sem a imagem da assinatura o documento assinado não é gerado');
        $this->assertNull($env->final_document_path);
        $this->assertNull($env->final_sha256);
        $this->assertSame('signed', $env->recipients[0]->fresh()->status, 'a assinatura fica registrada');
        $this->assertSame([], array_values(array_filter(Storage::disk('local')->allFiles(), fn ($f) => str_contains($f, '/final-'))), 'nenhum PDF final gravado');
        $this->get(route('signing.show', $t))->assertInertia(fn ($p) => $p->where('state', 'finalizing'));
        try {
            view('pdf.certificate', ['envelope' => $env->fresh(), 'mode' => 'trail', 'completedAt' => now()])->render();
            $this->fail('A trilha não pode sair sem a imagem da assinatura.');
        } catch (DocumentStorageException $e) {
            $this->assertSame(503, $e->getStatusCode());
        }

        // Armazenamento de volta: o comando de hora em hora conclui, agora com a assinatura desenhada na trilha.
        Storage::set('local', $real);
        $this->artisan('envelopes:process-schedules')->assertSuccessful();
        $env->refresh();
        $this->assertSame('completed', $env->status);
        Storage::disk('local')->assertExists($env->final_document_path);
        $html = view('pdf.certificate', ['envelope' => $env->fresh(), 'mode' => 'trail', 'completedAt' => $env->completed_at])->render();
        $this->assertStringContainsString('Assinatura manuscrita desenhada na tela', $html);
        $this->assertStringNotContainsString('com link pessoal e aceite do termo', $html);
    }

    public function test_trail_photo_stops_on_storage_failure_but_skips_an_undecryptable_file(): void
    {
        $env = $this->sentWithAuth(User::factory()->create());
        $front = $this->identityPhoto($env, 'front');
        $this->assertStringStartsWith('data:image/jpeg;base64,', (string) Trail::photo($front));

        // Arquivo que não decifra (APP_KEY trocada): só a imagem fica de fora.
        $back = $this->identityPhoto($env, 'back', 'conteudo-nao-cifrado');
        $this->assertNull(Trail::photo($back));

        // Armazenamento fora do ar: a falha segue adiante (a trilha não sai sem a foto; a conclusão é refeita depois).
        $this->failingDisk('local', [], ['/identity\//']);
        $this->expectException(DocumentStorageException::class);
        Trail::photo($front);
    }

    public function test_identity_photo_view_is_audited_only_after_it_is_read(): void
    {
        $sender = User::factory()->create();
        $env = $this->sentWithAuth($sender);
        $photo = $this->identityPhoto($env, 'front');
        $viewed = fn () => AuditEvent::where('envelope_id', $env->id)->where('action', 'identity_document_viewed')->count();

        $real = $this->failingDisk('local', [], ['/identity\//']);
        $this->actingAs($sender)->get(route('envelopes.identity', [$env, $photo]))->assertStatus(503);
        $this->assertSame(0, $viewed(), 'a trilha não registra uma visualização que não houve');

        Storage::set('local', $real);
        $this->get(route('envelopes.identity', [$env, $photo]))->assertOk()->assertHeader('Content-Type', 'image/jpeg');
        $this->assertSame(1, $viewed());

        // Envelope na lixeira: as fotos continuam acessíveis a quem gerencia (e cada visualização segue na trilha).
        $env->delete();
        $this->get(route('envelopes.identity', [$env, $photo]))->assertOk();
        $this->assertSame(2, $viewed());
    }

    public function test_s3_credentials_are_validated_and_activation_requires_a_bucket(): void
    {
        Storage::fake('s3');
        $this->actingAs(User::factory()->superadmin()->create());
        $save = fn (array $credentials, bool $active = false) => $this->put(route('superadmin.integrations.update', 's3'), ['active' => $active, 'credentials' => $credentials]);

        // Valores que impediriam o cliente S3 de funcionar (todos os documentos inacessíveis com a integração ativa).
        $save(['bucket' => 'docs', 'endpoint' => 'minio.local:9000'])->assertSessionHasErrors(['credentials.endpoint' => 'Informe o endereço completo, com https:// (ex.: https://s3.wasabisys.com).']);
        $save(['bucket' => 's3://docs/pasta'])->assertSessionHasErrors('credentials.bucket');
        $save(['bucket' => 'docs', 'region' => 'São Paulo'])->assertSessionHasErrors('credentials.region');
        $this->assertNull(Integration::where('type', 's3')->first(), 'nada salvo com credenciais inválidas');

        // Sem bucket a integração não troca o disco: ativar assim ficaria "ativa" sem efeito.
        $save(['key' => 'AKIAEXEMPLO', 'secret' => 'segredo', 'bucket' => ''], true)
            ->assertSessionHasErrors(['credentials.bucket' => 'Informe o bucket antes de ativar o armazenamento S3.'])->assertSessionHas('error');
        $this->assertFalse((bool) Integration::where('type', 's3')->value('active'));

        // Compatível (Cloudflare R2): região "auto" e endpoint completo.
        $save(['key' => 'AKIAEXEMPLO', 'secret' => 'segredo', 'bucket' => 'odsign-docs.2026', 'region' => 'auto', 'endpoint' => 'https://conta.r2.cloudflarestorage.com'], true)
            ->assertSessionHasNoErrors()->assertSessionHas('success');
        $i = Integration::where('type', 's3')->first();
        $this->assertTrue($i->active);
        $this->assertSame('odsign-docs.2026', $i->credential('bucket'));
        $this->assertSame('s3', config('filesystems.documents'));
    }

    public function test_dashboard_storage_health_shows_a_clear_masked_reason_and_leaves_no_file(): void
    {
        config(['filesystems.disks.s3.key' => 'AKIAEXEMPLO123456789']);
        $ok = app(SystemInfo::class)->health()['storage'];
        $this->assertTrue($ok['ok']);
        $this->assertSame('local', $ok['disk']);
        Storage::disk('local')->assertMissing('health.txt');

        // Disco recusando a gravação (credencial errada): o motivo aparece traduzido, sem access key nem XML.
        $real = Storage::disk('local');
        $driver = \Mockery::mock(FilesystemOperator::class);
        $driver->shouldReceive('write')->andThrow(new UnableToWriteFile(self::AWS_ERROR));
        Storage::set('local', new FilesystemAdapter($driver, $real->getAdapter()));
        $failed = app(SystemInfo::class)->health()['storage'];
        $this->assertFalse($failed['ok']);
        $this->assertSame(StorageError::CODES['InvalidAccessKeyId'], $failed['error']);
        $this->assertStringNotContainsString('AKIA', (string) json_encode($failed));
    }

    public function test_api_storage_failure_leaves_no_half_created_draft(): void
    {
        $user = User::factory()->create();
        [, $plain] = ApiToken::issue($user, 'teste');
        // O primeiro documento grava; o PDF do segundo é recusado pelo disco (S3 com `throw => false`).
        $real = Storage::disk('local');
        $disk = new class($real->getDriver(), $real->getAdapter(), $real->getConfig()) extends FilesystemAdapter
        {
            public int $pdfs = 0;

            public function put($path, $contents, $options = [])
            {
                if (preg_match('/\/[A-Za-z0-9]{12}\.pdf$/', $path) && ++$this->pdfs === 2) {
                    return false;
                }

                return parent::put($path, $contents, $options);
            }
        };
        Storage::set('local', $disk);

        $this->withHeader('Authorization', "Bearer {$plain}")->post('/api/v1/envelopes', [
            'subject' => 'Via API',
            'files' => [$this->fixturePdf('a.pdf'), $this->fixturePdf('b.pdf')],
            'recipients' => [['name' => 'Cliente', 'email' => 'cliente@teste.test']],
            'fields' => [['recipient_index' => 0, 'type' => 'signature', 'page' => 1, 'x' => 72, 'y' => 600]],
            'send' => true,
        ], ['Accept' => 'application/json'])->assertStatus(503)->assertJsonPath('message', fn ($m) => str_contains($m, 'Não foi possível gravar o documento'));

        // O cliente não recebeu o id: nada fica nos Rascunhos (nem na lixeira) nem no disco.
        $this->assertSame(0, Envelope::withoutGlobalScopes()->withTrashed()->count());
        $this->assertSame([], Storage::disk('local')->allFiles());
    }
}
