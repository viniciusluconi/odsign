<?php

namespace Tests\Feature;

use App\Models\ApiToken;
use App\Models\Envelope;
use App\Models\Feature;
use App\Models\User;
use App\Models\UserDevice;
use App\Services\FeatureManager;
use App\Services\Pdf\DocumentConverter;
use App\Services\Pdf\PdfService;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Process\PendingProcess;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\TestPlans;
use Tests\TestCase;

/**
 * Conversão DOCX → PDF (funcionalidade docx_conversion, docs/modulos/docx-conversion.md): Gotenberg e LibreOffice
 * local, a funcionalidade conferida na tela, na API e no app (pelo conteúdo e pela extensão do nome) e as falhas como
 * erro do arquivo, sem nomes internos e sem rascunho pela metade.
 */
class DocxConversionTest extends TestCase
{
    use TestPlans;

    protected const GOTENBERG = 'http://gotenberg.test';

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.gotenberg.url' => self::GOTENBERG]);
    }

    protected function pdfBytes(): string
    {
        return (string) file_get_contents(base_path('tests/Fixtures/contrato-teste.pdf'));
    }

    protected function docx(string $name = 'Contrato Final.docx'): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($name, "PK\x03\x04 documento do Word");
    }

    protected function disableFeature(): void
    {
        Feature::where('key', 'docx_conversion')->update(['default_enabled' => false]);
        app(FeatureManager::class)->flush();
    }

    protected function draft(User $sender): Envelope
    {
        $this->actingAs($sender)->post(route('envelopes.store'))->assertRedirect();

        return Envelope::latest()->latest('id')->first();
    }

    /** Conversor sem Gotenberg com o LibreOffice local escolhido pelo teste (null = não instalado). */
    protected function localOnly(?string $soffice): void
    {
        config(['services.gotenberg.url' => null]);
        $this->app->instance(DocumentConverter::class, new class(app(PdfService::class), $soffice) extends DocumentConverter
        {
            public function __construct(PdfService $pdf, protected ?string $binary)
            {
                parent::__construct($pdf);
            }

            protected function soffice(): ?string
            {
                return $this->binary;
            }
        });
    }

    public function test_docx_is_converted_by_gotenberg_without_the_typed_file_name(): void
    {
        Http::fake([self::GOTENBERG.'/*' => Http::response($this->pdfBytes(), 200, ['Content-Type' => 'application/pdf'])]);
        $env = $this->draft(User::factory()->create());

        $this->get(route('envelopes.prepare', $env))->assertInertia(fn ($p) => $p->where('docxEnabled', true));
        $this->postJson(route('documents.store', $env), ['files' => [$this->docx()]])
            ->assertOk()->assertJsonPath('documents.0.name', 'Contrato Final.pdf')->assertJsonPath('documents.0.pages', 2);

        Http::assertSent(fn (HttpRequest $r) => $r->url() === self::GOTENBERG.'/forms/libreoffice/convert' && $r->hasFile('files', null, 'documento.docx')
            && collect($r->data())->contains(fn ($part) => $part['name'] === 'exportFormFields' && $part['contents'] === 'false'));
        $doc = $env->documents()->first();
        $this->assertStringEndsWith('-original.docx', $doc->original_path);
        $this->assertSame(hash('sha256', Storage::disk('local')->get($doc->pdf_path)), $doc->sha256);
    }

    public function test_without_the_feature_word_files_and_pdfs_named_as_word_are_refused(): void
    {
        Http::fake();
        $this->disableFeature();
        $env = $this->draft(User::factory()->create());

        $this->get(route('envelopes.prepare', $env))->assertInertia(fn ($p) => $p->where('docxEnabled', false));
        $this->postJson(route('documents.store', $env), ['files' => [$this->docx()]])
            ->assertStatus(422)->assertJsonPath('errors', fn ($e) => str_contains(json_encode($e, JSON_UNESCAPED_UNICODE), 'Formato não suportado. Use: pdf, jpg, jpeg, png.'));
        // Um PDF de verdade chamado ".docx" passaria pelo conteúdo, mas iria ao conversor pela extensão do nome.
        $this->postJson(route('documents.store', $env), ['files' => [$this->fixturePdf('contrato.docx')]])->assertStatus(422);

        Http::assertNothingSent();
        $this->assertSame(0, $env->documents()->count());
    }

    public function test_word_dropped_on_home_is_converted_and_a_failure_opens_the_draft_with_the_error(): void
    {
        $reply = fn () => Http::response($this->pdfBytes(), 200, ['Content-Type' => 'application/pdf']);
        Http::fake(function () use (&$reply) {
            return $reply();
        });
        $sender = User::factory()->create();

        $this->actingAs($sender)->post(route('envelopes.store'), ['files' => [$this->docx()]])->assertRedirect();
        $env = Envelope::latest('id')->first();
        $this->assertSame(['Contrato Final.pdf'], $env->documents()->pluck('name')->all());

        // Conversão que falha no segundo arquivo: antes, a ValidationException passava pelo catch (RuntimeException),
        // voltava ao Início e deixava o rascunho pela metade escondido nos Rascunhos. Agora a pessoa segue para ele, com o
        // nome do arquivo que ficou de fora.
        $calls = 0;
        $reply = function () use (&$calls) {
            return ++$calls === 1 ? Http::response($this->pdfBytes(), 200) : Http::response('erro interno', 500);
        };
        $res = $this->post(route('envelopes.store'), ['files' => [$this->docx('Primeiro.docx'), $this->docx('Segundo.docx')]]);
        $draft = Envelope::latest('id')->first();
        $this->assertNotSame($env->id, $draft->id);
        $res->assertRedirect(route('envelopes.prepare', $draft))->assertSessionHas('error', 'Segundo.docx: '.DocumentConverter::FAILED)->assertSessionHasNoErrors();
        $this->assertSame(['Primeiro.pdf'], $draft->documents()->pluck('name')->all());
    }

    public function test_word_outside_the_plan_says_which_plan_has_it_and_is_not_converted(): void
    {
        $plans = $this->testPlans();
        Http::fake();
        $sender = User::factory()->create();
        $sender->account->update(['plan_id' => $plans['Starter']->id]);
        app(FeatureManager::class)->flush();
        $sender = $sender->fresh();
        $env = $this->draft($sender);

        $this->get(route('envelopes.prepare', $env))->assertInertia(fn ($p) => $p->where('docxEnabled', false));
        $this->postJson(route('documents.store', $env), ['files' => [$this->docx()]])->assertStatus(422)
            ->assertJsonPath('errors', fn ($e) => str_contains($msg = json_encode($e, JSON_UNESCAPED_UNICODE), 'Arquivos do Word fazem parte do plano Team.')
                && str_contains($msg, 'Por enquanto, envie o documento em PDF.'));
        // O mesmo no arquivo solto no Início: nada é criado.
        $before = Envelope::withoutGlobalScopes()->count();
        $this->post(route('envelopes.store'), ['files' => [$this->docx()]])->assertSessionHasErrors('files.0');
        $this->assertSame($before, Envelope::withoutGlobalScopes()->count());
        // Um PDF segue aceito no mesmo plano (a frase do Word não atrapalha os outros formatos).
        $this->postJson(route('documents.store', $env), ['files' => [$this->fixturePdf()]])->assertOk();

        Http::assertNothingSent();
    }

    public function test_only_the_documented_text_formats_are_converted(): void
    {
        Http::fake();
        $env = $this->draft(User::factory()->create());

        $this->assertSame(['doc', 'docx', 'odt', 'rtf', 'txt'], DocumentConverter::OFFICE);
        $this->postJson(route('documents.store', $env), ['files' => [UploadedFile::fake()->createWithContent('planilha.xlsx', "PK\x03\x04")]])->assertStatus(422);
        Http::assertNothingSent();
    }

    public function test_conversion_failures_are_file_errors_without_internal_names(): void
    {
        $env = $this->draft(User::factory()->create());
        $error = fn () => (string) $this->postJson(route('documents.store', $env), ['files' => [$this->docx()]])->assertStatus(422)->json('errors.files.0');
        $reply = fn () => Http::response('erro interno', 500);
        Http::fake(function () use (&$reply) {
            return $reply();
        });

        $this->assertSame(DocumentConverter::FAILED, $error());

        // Resposta "ok" que não é PDF.
        $reply = fn () => Http::response('<html>proxy</html>', 200);
        $this->assertSame(DocumentConverter::FAILED, $error());

        // Gotenberg fora do ar: antes, a exceção de conexão virava erro 500.
        $reply = fn () => throw new ConnectionException('Connection refused');
        $this->assertSame(DocumentConverter::UNAVAILABLE, $error());

        $this->assertStringNotContainsString('Gotenberg', DocumentConverter::FAILED.DocumentConverter::UNAVAILABLE);
        $this->assertSame(0, $env->documents()->count());
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_unreadable_pdf_is_a_file_error_not_a_server_error(): void
    {
        $env = $this->draft(User::factory()->create());

        $this->postJson(route('documents.store', $env), ['files' => [UploadedFile::fake()->createWithContent('quebrado.pdf', 'isto não é um PDF')]])
            ->assertStatus(422)->assertJsonPath('errors.files.0', fn ($m) => str_starts_with($m, 'Não foi possível ler o arquivo quebrado.pdf.'));
        $this->assertSame(0, $env->documents()->count());
    }

    public function test_without_gotenberg_and_libreoffice_the_conversion_is_unavailable(): void
    {
        $this->localOnly(null);
        $env = $this->draft(User::factory()->create());

        $this->postJson(route('documents.store', $env), ['files' => [$this->docx()]])
            ->assertStatus(422)->assertJsonPath('errors.files.0', DocumentConverter::UNAVAILABLE);
    }

    public function test_local_libreoffice_runs_in_its_own_folder_with_a_time_limit_and_leaves_nothing_behind(): void
    {
        $this->localOnly('/usr/bin/soffice');
        $folders = [];
        Process::fake(function (PendingProcess $process) use (&$folders) {
            $folders[] = $process->path;
            copy(base_path('tests/Fixtures/contrato-teste.pdf'), $process->path.'/documento.pdf');

            return Process::result();
        });
        $env = $this->draft(User::factory()->create());

        $this->postJson(route('documents.store', $env), ['files' => [$this->docx()]])->assertOk()->assertJsonPath('documents.0.pages', 2);

        Process::assertRan(fn (PendingProcess $p) => $p->timeout === DocumentConverter::TIMEOUT
            && $p->command[0] === '/usr/bin/soffice'
            && in_array('-env:UserInstallation=file://'.$p->path.'/perfil', $p->command, true)
            && str_contains($p->command[4], '"ExportFormFields":{"type":"boolean","value":"false"}')
            && [$p->environment['http_proxy'], $p->environment['https_proxy'], $p->environment['no_proxy']] === ['http://127.0.0.1:9', 'http://127.0.0.1:9', '']
            && end($p->command) === $p->path.'/documento.docx');
        $this->assertCount(1, $folders);
        $this->assertDirectoryDoesNotExist($folders[0], 'a pasta com a cópia do documento é apagada');

        // Falha da conversão local: mensagem do arquivo e a pasta também some.
        Process::fake(function (PendingProcess $process) use (&$folders) {
            $folders[] = $process->path;

            return Process::result(exitCode: 1);
        });
        $this->postJson(route('documents.store', $env), ['files' => [$this->docx()]])
            ->assertStatus(422)->assertJsonPath('errors.files.0', DocumentConverter::FAILED);
        $this->assertDirectoryDoesNotExist($folders[1]);
    }

    public function test_the_converter_container_has_no_way_out(): void
    {
        $service = fn (string $name, string $file = 'docker-compose.yml') => preg_match('/^  '.$name.':(?: &\w+)?\\n((?:    .*\\n|\\n)+)/m', (string) file_get_contents(base_path($file)), $m) ? $m[1] : '';
        $converter = $service('gotenberg');
        $this->assertStringContainsString("    networks: [conversao]\n", $converter);
        $this->assertStringContainsString('LIBREOFFICE_DENY_PRIVATE_IPS: "true"', $converter);
        $this->assertStringContainsString('LIBREOFFICE_DENY_PUBLIC_IPS: "true"', $converter);
        $this->assertStringNotContainsString('ports:', $converter.$service('gotenberg', 'docker-compose.override.yml'));
        $this->assertStringContainsString("\n  conversao:\n    internal: true\n", (string) file_get_contents(base_path('docker-compose.yml')));
        // Quem converte está nas duas redes; os outros serviços, só na de sempre.
        foreach (['app', 'queue', 'scheduler'] as $name) {
            $this->assertStringContainsString("    networks: [default, conversao]\n", $service($name), $name);
        }
        $this->assertStringContainsString("    <<: *queue\n", $service('queue-fast'), 'a fila rápida herda as redes da outra');
        $this->assertStringNotContainsString('conversao', $service('postgres').$service('waha').$service('waf', 'docker-compose.override.yml'));
    }

    public function test_local_libreoffice_runs_again_once_when_it_only_created_the_profile(): void
    {
        $this->localOnly('/usr/bin/soffice');
        $runs = 0;
        Process::fake(function (PendingProcess $process) use (&$runs) {
            // Perfil novo: o LibreOffice só cria o perfil e pede reinício (81), sem converter.
            if (++$runs === 1) {
                return Process::result(exitCode: 81);
            }
            copy(base_path('tests/Fixtures/contrato-teste.pdf'), $process->path.'/documento.pdf');

            return Process::result();
        });
        $env = $this->draft(User::factory()->create());

        $this->postJson(route('documents.store', $env), ['files' => [$this->docx()]])->assertOk()->assertJsonPath('documents.0.pages', 2);
        $this->assertSame(2, $runs);
    }

    public function test_api_converts_word_only_with_the_feature_and_leaves_no_draft_when_conversion_fails(): void
    {
        $user = User::factory()->create();
        [, $plain] = ApiToken::issue($user, 'teste');
        $headers = ['Authorization' => "Bearer {$plain}", 'Accept' => 'application/json'];
        $payload = fn () => ['subject' => 'Via API', 'files' => [$this->docx('contrato.docx')], 'recipients' => [['name' => 'Ana', 'email' => 'ana@teste.test', 'auth_method' => 'link']]];

        $status = 500;
        Http::fake(function () use (&$status) {
            return $status === 200 ? Http::response($this->pdfBytes(), 200) : Http::response('erro interno', $status);
        });
        $this->post('/api/v1/envelopes', $payload(), $headers)->assertStatus(422)->assertJsonPath('errors.files.0', DocumentConverter::FAILED);
        $this->assertSame(0, Envelope::withoutGlobalScopes()->count(), 'o rascunho pela metade não fica');

        $status = 200;
        $this->post('/api/v1/envelopes', $payload(), $headers)->assertCreated()->assertJsonPath('data.documents.0.name', 'contrato.pdf');
        Http::assertSentCount(2);

        // Sem a funcionalidade no plano, a API recusa como a tela (antes aceitava DOC e DOCX sempre).
        $this->disableFeature();
        $this->post('/api/v1/envelopes', $payload(), $headers)->assertStatus(422)->assertJsonPath('errors', fn ($e) => isset($e['files.0']));
        $this->post('/api/v1/envelopes', ['files' => [$this->fixturePdf('contrato.docx')]] + $payload(), $headers)->assertStatus(422);
        Http::assertSentCount(2);
        $this->assertSame(1, Envelope::withoutGlobalScopes()->count());
    }

    public function test_app_follows_the_feature_by_content_and_by_name(): void
    {
        $user = User::factory()->create();
        [$token, $plain] = ApiToken::issue($user, 'App do celular (iPhone)', 'device');
        UserDevice::create(['user_id' => $user->id, 'api_token_id' => $token->id, 'name' => 'iPhone']);
        $headers = ['Authorization' => "Bearer {$plain}", 'Accept' => 'application/json'];
        $payload = fn (UploadedFile $file) => ['subject' => 'Pelo app', 'files' => [$file], 'recipients' => [['name' => 'Ana', 'email' => 'ana@teste.test']], 'send' => '0'];

        $this->getJson('/api/app/me', $headers)->assertOk()->assertJsonPath('data.capabilities.file_types', ['pdf', 'jpg', 'jpeg', 'png', 'doc', 'docx']);
        Http::fake([self::GOTENBERG.'/*' => Http::response('erro interno', 500)]);
        $this->post('/api/app/envelopes', $payload($this->docx()), $headers)->assertStatus(422)->assertJsonPath('errors.files.0', DocumentConverter::FAILED);
        $this->assertSame(0, Envelope::withoutGlobalScopes()->count());

        $this->disableFeature();
        Http::fake();
        $this->getJson('/api/app/me', $headers)->assertJsonPath('data.capabilities.file_types', ['pdf', 'jpg', 'jpeg', 'png']);
        $this->post('/api/app/envelopes', $payload($this->docx()), $headers)->assertStatus(422)->assertJsonPath('errors', fn ($e) => isset($e['files.0']));
        $this->post('/api/app/envelopes', $payload($this->fixturePdf('contrato.docx')), $headers)->assertStatus(422);
        Http::assertNothingSent();
        $this->assertSame(0, Envelope::withoutGlobalScopes()->count());
    }
}
