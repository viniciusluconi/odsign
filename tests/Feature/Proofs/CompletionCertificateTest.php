<?php

namespace Tests\Feature\Proofs;

use App\Jobs\IssueTimestamp;
use App\Models\ApiToken;
use App\Models\Envelope;
use App\Models\EnvelopeCertificate;
use App\Models\EnvelopeProof;
use App\Models\SealCertificate;
use App\Models\User;
use App\Services\Erasure;
use App\Services\Pdf\PdfService;
use App\Services\Proofs\CompletionCertificate;
use App\Services\Proofs\ProofException;
use App\Services\Proofs\ProofManager;
use App\Services\Proofs\TimestampService;
use App\Services\Storage\DocumentStorage;
use Illuminate\Http\UploadedFile;
use Illuminate\Routing\Middleware\ThrottleRequests;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\ComparesPdfPages;
use Tests\TestCase;

/**
 * Comprovante de conclusão (22/12/2026): todo arquivo entregue é reconhecido na verificação pública, com ou sem o selo, e o que está
 * publicado diz a situação de verdade do carimbo e do selo.
 */
class CompletionCertificateTest extends TestCase
{
    use ComparesPdfPages, InteractsWithProofs;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpProofs();
        $this->withoutMiddleware(ThrottleRequests::class);
    }

    protected function download(Envelope $env, string $kind): string
    {
        return $this->actingAs($env->sender)->get(route('envelopes.download', [$env, $kind]))->assertOk()->getContent();
    }

    /** @return array<string, string> arquivos do pacote */
    protected function package(string $zip): array
    {
        $file = tempnam(sys_get_temp_dir(), 'zip');
        file_put_contents($file, $zip);
        $archive = new \ZipArchive;
        $this->assertTrue($archive->open($file));
        $out = [];
        for ($i = 0; $i < $archive->numFiles; $i++) {
            $out[$archive->getNameIndex($i)] = (string) $archive->getFromIndex($i);
        }
        $archive->close();
        unlink($file);

        return $out;
    }

    /** @return array{valid: bool, match: string|null, sealed?: bool} resposta da verificação pública ao arquivo */
    protected function check(string $pdf): array
    {
        return $this->post(route('verify.check'), ['file' => UploadedFile::fake()->createWithContent('arquivo.pdf', $pdf)])->assertOk()->viewData('page')['props']['result'];
    }

    #[DataProvider('integrations')]
    public function test_every_file_handed_over_is_recognized(bool $timestamp, bool $seal): void
    {
        $this->enableProofIntegrations($timestamp, $seal);
        $env = $this->completedEnvelope(User::factory()->create());
        $files = [];
        foreach (['signed', 'certificate', 'package'] as $kind) {
            $files["tela: {$kind}"] = $this->download($env, $kind);
        }
        auth()->logout();
        $t = $env->recipients->first()->fresh()->issueToken();
        $files['link: exibido'] = $this->get(route('signing.final', $t))->assertOk()->getContent();
        $files['link: comprovante'] = $this->get(route('signing.download', [$t, 'certificate']))->assertOk()->getContent();
        [, $api] = ApiToken::issue($env->sender, 'teste');
        $files['API: comprovante'] = $this->withToken($api)->get("/api/v1/envelopes/{$env->id}/documents/certificate")->assertOk()->getContent();
        app('auth')->forgetGuards();
        [, $device] = ApiToken::issue($env->sender, 'App', 'device');
        $files['app: pacote'] = $this->withToken($device)->get("/api/app/envelopes/{$env->id}/files/package")->assertOk()->getContent();
        app('auth')->forgetGuards();
        $this->flushHeaders();

        foreach ($files as $path => $bytes) {
            $pdfs = str_starts_with($bytes, 'PK') ? array_filter($this->package($bytes), fn ($name) => str_ends_with($name, '.pdf') && ! str_contains($name, '-original'), ARRAY_FILTER_USE_KEY) : [$bytes];
            foreach ($pdfs as $name => $pdf) {
                $result = $this->check($pdf);
                $this->assertTrue($result['valid'], "{$path} {$name}");
                if ($result['match'] === 'certificate') {
                    $this->assertSame($seal, $result['sealed'], "{$path} {$name}");
                }
            }
        }
        // Também só pelo hash, e nunca depois de o envelope ser excluído.
        $sha = hash('sha256', $files['tela: certificate']);
        $this->get(route('verify.show', $sha))->assertInertia(fn ($p) => $p->where('result.match', 'certificate')->where('result.envelope_id', strtoupper($env->id)));
        app(Erasure::class)->envelope($env->fresh());
        $this->assertFalse($this->get(route('verify.show', $sha))->viewData('page')['props']['result']['valid']);
        $this->assertSame(0, EnvelopeCertificate::count());
    }

    /** @return array<string, array{0: bool, 1: bool}> */
    public static function integrations(): array
    {
        return ['sem provas' => [false, false], 'só o carimbo' => [true, false], 'carimbo e selo' => [true, true]];
    }

    public function test_without_a_seal_the_certificate_follows_the_timestamp(): void
    {
        $this->requireGhostscript();
        $this->enableProofIntegrations(freetsa: true, seal: false);
        $this->tsaDown = true;
        $env = $this->completedEnvelope(User::factory()->create());
        $before = $this->download($env, 'certificate');
        $this->assertStringContainsString('Pendente: solicitado e ainda não emitido', $this->words($before));

        $this->tsaDown = false;
        IssueTimestamp::dispatchSync($env->proof('timestamp')->id);
        $files = $this->package($this->download($env, 'package'));
        $after = $files['contrato-de-teste-das-provas-comprovante.pdf'];
        $this->assertStringNotContainsString('Pendente', $this->words($after));
        $this->assertStringContainsString('Emitido em '.$env->fresh()->proof('timestamp')->issued_at->format('d/m/Y H:i:s').' UTC', $this->words($after));
        $this->assertStringContainsString('Emitido em', $files['LEIA-ME.txt']);
        $this->assertTrue($this->check($before)['valid'], 'o comprovante de antes continua reconhecido');
        $this->assertTrue($this->check($after)['valid']);
        $this->assertSame($env->final_sha256, $env->fresh()->final_sha256);
    }

    /** O armazenamento cai entre o carimbo e o comprovante: a rotina refaz o comprovante, sem pedir outro carimbo. */
    public function test_a_certificate_that_could_not_be_updated_is_tried_again(): void
    {
        $this->requireGhostscript();
        $this->enableProofIntegrations(freetsa: true, seal: false);
        $this->tsaDown = true;
        $env = $this->completedEnvelope(User::factory()->create());
        $this->tsaDown = false;
        $down = true;
        $this->app->bind(CompletionCertificate::class, function ($app) use (&$down) {
            return new class($down, $app->make(PdfService::class), $app->make(DocumentStorage::class)) extends CompletionCertificate
            {
                public function __construct(protected bool $down, PdfService $pdf, DocumentStorage $storage)
                {
                    parent::__construct($pdf, $storage);
                }

                public function write(Envelope $envelope): string
                {
                    return $this->down ? throw new \RuntimeException('Armazenamento fora do ar.') : parent::write($envelope);
                }
            };
        });
        IssueTimestamp::dispatchSync($env->proof('timestamp')->id);
        $issued = $env->fresh()->proof('timestamp');
        $this->assertSame('issued', $issued->status);
        $this->assertStringContainsString('Pendente', $this->words($this->download($env, 'certificate')));
        $this->artisan('proofs:sweep');
        $this->travel(11)->minutes();
        $this->artisan('proofs:sweep');
        $this->assertStringContainsString('Pendente', $this->words($this->download($env, 'certificate')), 'ainda fora do ar');

        $down = false;
        $this->travel(11)->minutes();
        $this->artisan('proofs:sweep');
        $words = $this->words($this->download($env->fresh(), 'certificate'));
        $this->assertStringNotContainsString('Pendente', $words);
        $this->assertStringContainsString('Emitido em '.$issued->issued_at->format('d/m/Y H:i:s').' UTC', $words);
        $this->assertSame([$issued->path, null], [$env->fresh()->proof('timestamp')->path, $env->fresh()->proof('timestamp')->next_attempt_at]);
        $this->assertSame(0, app(ProofManager::class)->sweep());
    }

    public function test_a_proof_that_fails_for_good_is_told_in_the_certificate(): void
    {
        $this->requireGhostscript();
        config(['proofs.freetsa.tries' => 1]);
        $this->enableProofIntegrations();
        SealCertificate::current()->forceFill(['not_after' => now()->subDay()])->save();
        $this->tsaDown = true;
        $env = $this->completedEnvelope(User::factory()->create());
        $this->assertSame(['failed', 'failed'], [$env->proof('timestamp')->status, $env->proof('seal')->status]);
        $words = $this->words($this->download($env, 'certificate'));
        $this->assertStringContainsString('Não emitido até a geração deste comprovante', $words);
        $this->assertStringContainsString('Não aplicado a este comprovante', $words);
        $this->assertStringNotContainsString('Pendente', $words);
        // O motivo técnico é da equipe: quem recebe o documento não tem o que fazer com ele.
        foreach ([$words, $this->package($this->download($env, 'package'))['LEIA-ME.txt']] as $text) {
            $this->assertDoesNotMatchRegularExpression('/Superadmin|tentativa|FreeTSA indispon|expirou/i', $text);
        }
    }

    /** O selado nunca é regravado: o carimbo que chega depois aparece na verificação e na tela. */
    public function test_the_sealed_certificate_does_not_change_when_the_timestamp_comes_later(): void
    {
        $this->enableProofIntegrations();
        $this->tsaDown = true;
        $env = $this->completedEnvelope(User::factory()->create());
        $sealed = $this->download($env, 'certificate');
        $this->tsaDown = false;
        IssueTimestamp::dispatchSync($env->proof('timestamp')->id);
        $this->assertSame('issued', $env->fresh()->proof('timestamp')->status);
        $this->assertSame($sealed, $this->download($env, 'certificate'));
    }

    /** Envelopes concluídos antes: o comprovante fica como foi entregue e passa a ser reconhecido. */
    public function test_certificates_from_before_are_registered_and_never_made_again(): void
    {
        $this->enableProofIntegrations(freetsa: true, seal: false);
        $this->tsaDown = true;
        $env = $this->completedEnvelope(User::factory()->create());
        $storage = app(DocumentStorage::class);
        $bytes = $storage->get($env->certificate_path);
        $old = "envelopes/{$env->account_id}/{$env->id}/certificate.pdf";
        $env->forceFill(['certificate_path' => $storage->put($old, $bytes)])->save();
        $lost = $this->completedEnvelope(User::factory()->create());
        $storage->delete($lost->certificate_path);
        $this->assertFalse($this->check($bytes)['valid']);

        $migration = require database_path('migrations/2026_12_23_400001_create_envelope_certificates_table.php');
        $migration->up();
        $migration->up();
        $this->assertTrue($this->check($bytes)['valid']);
        $this->assertSame([hash('sha256', $bytes)], EnvelopeCertificate::pluck('sha256')->all());

        $this->tsaDown = false;
        IssueTimestamp::dispatchSync($env->proof('timestamp')->id);
        $this->assertSame('issued', $env->fresh()->proof('timestamp')->status);
        $this->assertSame([$old, $bytes], [$env->fresh()->certificate_path, $storage->get($old)]);
    }

    /** O motivo do fim das tentativas cabe na coluna: sem isso, o PostgreSQL recusava a gravação e a prova ficava pendente. */
    public function test_a_long_reason_still_marks_the_proof_as_failed(): void
    {
        config(['proofs.freetsa.tries' => 1]);
        $this->enableProofIntegrations(freetsa: true, seal: false);
        $this->mock(TimestampService::class)->shouldReceive('issue')->andThrow(ProofException::transient(str_repeat('motivo ', 200)));
        $env = $this->completedEnvelope(User::factory()->create());
        $proof = EnvelopeProof::withoutGlobalScopes()->where('envelope_id', $env->id)->sole();
        $this->assertSame('failed', $proof->status);
        $this->assertLessThanOrEqual(500, mb_strlen($proof->last_error));
        $this->assertStringStartsWith('Sem sucesso após 1 tentativas. Último motivo: motivo', $proof->last_error);
    }
}
