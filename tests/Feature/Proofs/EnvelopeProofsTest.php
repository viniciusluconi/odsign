<?php

namespace Tests\Feature\Proofs;

use App\Jobs\AnnounceCompletion;
use App\Jobs\CompleteEnvelope;
use App\Jobs\IssueTimestamp;
use App\Jobs\SealCompletionCertificate;
use App\Models\ApiToken;
use App\Models\Envelope;
use App\Models\EnvelopeProof;
use App\Models\Integration;
use App\Models\SealCertificate;
use App\Models\User;
use App\Services\CompletionService;
use App\Services\Proofs\ProofManager;
use App\Services\Proofs\Seal\PadesVerifier;
use App\Services\Proofs\SealService;
use App\Services\Proofs\Timestamp\DigiCert;
use App\Services\Proofs\Timestamp\FreeTsa;
use App\Services\Proofs\Timestamp\TimestampToken;
use App\Services\Proofs\TimestampService;
use App\Support\Der;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Carimbo do tempo (FreeTSA e a reserva, DigiCert) no contrato final e selo ICP-Brasil no comprovante, de ponta a ponta, com a PKI FICTÍCIA de
 * desenvolvimento (a verificação de produção com um SE-S ou e-CNPJ A1 real depende do upload pelo superadmin).
 */
class EnvelopeProofsTest extends TestCase
{
    use InteractsWithProofs;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpProofs();
    }

    public function test_end_to_end_hash_timestamp_seal_tamper_detection_and_zip(): void
    {
        $this->enableProofIntegrations();
        $sender = User::factory()->create();
        $env = $this->completedEnvelope($sender);

        $this->assertSame('completed', $env->status);
        $ts = $env->proof('timestamp');
        $seal = $env->proof('seal');
        $this->assertSame('issued', $ts->status, (string) $ts->last_error);
        $this->assertSame('issued', $seal->status, (string) $seal->last_error);
        $this->assertSame($env->final_sha256, $ts->subject_sha256);
        $this->assertSame($env->final_sha256, $seal->subject_sha256);
        $this->assertSame($env->final_sha256, $ts->meta('digest'), 'o digest carimbado é o SHA-256 binário do PDF, não um hash do texto hexadecimal');
        $this->assertNotNull($ts->issued_at);
        $this->assertSame($seal->path, $env->certificate_path, 'o comprovante publicado é o selado');

        // 1) PDF baixado = hash do comprovante
        $final = $this->actingAs($sender)->get(route('envelopes.download', [$env, 'final']))->assertOk()->assertHeader('content-type', 'application/pdf')->getContent();
        $this->assertSame($env->final_sha256, hash('sha256', $final));
        $html = view('pdf.certificate', ['envelope' => $env->fresh(), 'seal' => ['subject_name' => 'X', 'cnpj' => '11222333000181', 'issuer_name' => 'Y', 'not_after' => now(), 'development' => true], 'timestamp' => $ts, 'sealProof' => $seal])->render();
        $this->assertStringContainsString($env->final_sha256, $html);
        $this->assertStringContainsString('A FreeTSA atesta que esta versão do documento já existia na data e hora indicadas.', $html);
        $this->assertStringContainsString('Este selo identifica a empresa que emitiu o comprovante e permite verificar sua integridade.', $html);
        $this->assertStringContainsString('Link pessoal enviado por e-mail', $html);
        $this->assertStringNotContainsString('assinatura qualificada', mb_strtolower($html));

        // 2) .tsr valida com o PDF original (OpenSSL, independente do app)
        $tsr = $this->get(route('envelopes.download', [$env, 'timestamp']))->assertOk()->assertHeader('content-type', 'application/timestamp-reply')->getContent();
        $dir = $this->scratchDir();
        file_put_contents("{$dir}/final.pdf", $final);
        file_put_contents("{$dir}/final.tsr", $tsr);
        $ok = $this->openssl(['ts', '-verify', '-data', "{$dir}/final.pdf", '-in', "{$dir}/final.tsr", '-CAfile', $this->pki('root.crt'), '-untrusted', $this->pki('tsa.crt')]);
        $this->assertStringContainsString('Verification: OK', $ok['stdout'], $ok['stderr']);
        // ... e uma alteração de um byte é detectada
        $tampered = $final;
        $tampered[200] = $tampered[200] === 'A' ? 'B' : 'A';
        file_put_contents("{$dir}/tampered.pdf", $tampered);
        $bad = $this->openssl(['ts', '-verify', '-data', "{$dir}/tampered.pdf", '-in', "{$dir}/final.tsr", '-CAfile', $this->pki('root.crt'), '-untrusted', $this->pki('tsa.crt')]);
        $this->assertStringNotContainsString('Verification: OK', $bad['stdout']);

        // 3) Selo valida com a cadeia institucional (fictícia) e alterações são detectadas
        $sealed = $this->get(route('envelopes.download', [$env, 'certificate']))->assertOk()->getContent();
        $this->assertSame($seal->sha256, hash('sha256', $sealed));
        $v = app(PadesVerifier::class)->verify($sealed);
        $this->assertTrue($v['valid'], implode(' ', $v['errors']));
        $this->assertTrue($v['development']);
        $this->assertSame('11222333000181', $v['signer']['cnpj']);
        $this->assertSame('AC Raiz de Desenvolvimento ODSign FICTICIA', end($v['chain_path'])['subject']);
        $cmsOk = $this->opensslCms($sealed, $dir);
        $this->assertSame(0, $cmsOk['code'], 'openssl cms -verify independente: '.$cmsOk['stderr']);
        $changed = $sealed;
        $pos = strpos($changed, 'Comprovante') ?: 300;
        $changed[$pos] = 'X';
        $this->assertFalse(app(PadesVerifier::class)->verify($changed)['integrity']);
        $appended = app(PadesVerifier::class)->verify($sealed."\n1 0 obj\n<< >>\nendobj\n");
        $this->assertFalse($appended['covers_whole_file']);
        $this->assertFalse($appended['valid']);

        // 4) ZIP: o "tudo junto" vira ZIP (extensão e tipo corretos) com os bytes originais
        $env->documents()->firstOrFail()->update(['name' => "Ata d'assembleia ".'$1.pdf']);
        $signedName = "Ata d'assembleia ".'$1-ODSign.pdf';
        $res = $this->get(route('envelopes.download', [$env, 'combined']))->assertOk()->assertHeader('content-type', 'application/zip');
        $this->assertStringContainsString('.zip"', $res->headers->get('content-disposition'));
        file_put_contents("{$dir}/p.zip", $res->getContent());
        $zip = new \ZipArchive;
        $this->assertTrue($zip->open("{$dir}/p.zip"));
        $names = [];
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $names[] = $zip->getNameIndex($i);
        }
        $this->assertContains($signedName, $names);
        $this->assertContains('contrato-de-teste-das-provas-comprovante-selado.pdf', $names);
        $this->assertContains($signedName.'.tsr', $names);
        $this->assertContains('LEIA-ME.txt', $names);
        $this->assertSame($final, $zip->getFromName($signedName));
        $this->assertSame($sealed, $zip->getFromName('contrato-de-teste-das-provas-comprovante-selado.pdf'));
        $this->assertSame($tsr, $zip->getFromName($signedName.'.tsr'));
        $readme = $zip->getFromName('LEIA-ME.txt');
        $this->assertStringContainsString('sha256sum '.escapeshellarg('./'.$signedName), $readme);
        $this->assertStringContainsString('openssl ts -verify -data '.escapeshellarg('./'.$signedName).' -in '.escapeshellarg('./'.$signedName.'.tsr'), $readme);
        $zip->close();

        // Signatário (link) e API com os mesmos arquivos
        auth()->logout();
        $token = $env->recipients->first()->fresh()->issueToken();
        $this->get(route('signing.download', [$token, 'package']))->assertOk()->assertHeader('content-type', 'application/zip');
        $this->assertSame($tsr, $this->get(route('signing.download', [$token, 'timestamp']))->assertOk()->getContent());
        $this->assertSame($final, $this->get(route('signing.download', [$token, 'final']))->assertOk()->getContent());
        [, $apiToken] = ApiToken::issue($sender, 'teste');
        $this->withToken($apiToken)->get('/api/v1/envelopes/'.$env->id.'/documents/package')->assertOk()->assertHeader('content-type', 'application/zip');
        $this->get(route('signing.download', [$token, 'combined']))->assertOk()->assertHeader('content-type', 'application/zip');
        $this->withToken($apiToken)->get('/api/v1/envelopes/'.$env->id.'/documents/combined')->assertOk()->assertHeader('content-type', 'application/zip');
        $this->assertSame($tsr, $this->withToken($apiToken)->get('/api/v1/envelopes/'.$env->id.'/documents/timestamp')->assertOk()->getContent());
        $this->withToken($apiToken)->getJson('/api/v1/envelopes/'.$env->id)->assertOk()->assertJsonPath('data.proofs.timestamp.status', 'issued')->assertJsonPath('data.proofs.seal.status', 'issued');

        // 5) Verificação pública: três respostas separadas
        $this->get(route('verify.show', $env->final_sha256))->assertInertia(fn ($p) => $p->where('result.valid', true)->where('result.match', 'contract')->where('result.timestamp.status', 'issued')->where('result.seal.status', 'issued'));
        $this->post(route('verify.check'), ['file' => UploadedFile::fake()->createWithContent('contrato.pdf', $final)])
            ->assertInertia(fn ($p) => $p->where('result.match', 'contract')->where('result.live.timestamp.ok', true));
        $this->post(route('verify.check'), ['file' => UploadedFile::fake()->createWithContent('comprovante.pdf', $sealed)])
            ->assertInertia(fn ($p) => $p->where('result.match', 'certificate')->where('result.live.seal.ok', true)->where('result.live.seal.development', true));
        $this->post(route('verify.check'), ['file' => UploadedFile::fake()->createWithContent('alterado.pdf', $changed)])
            ->assertInertia(fn ($p) => $p->where('result.valid', false)->where('result.live.seal.ok', false)->where('result.live.seal.integrity', false));
        $this->post(route('verify.check'), ['file' => UploadedFile::fake()->createWithContent('alterado.pdf', $tampered)])
            ->assertInertia(fn ($p) => $p->where('result.valid', false));
    }

    public function test_freetsa_unavailable_keeps_timestamp_pending_seals_anyway_and_preserves_sealed_bytes(): void
    {
        $this->enableProofIntegrations();
        $this->tsaDown = true;
        $env = $this->completedEnvelope();

        $this->assertSame('completed', $env->status, 'a conclusão não depende da FreeTSA');
        $ts = $env->proof('timestamp');
        $this->assertSame('pending', $ts->status);
        $this->assertSame(1, $ts->attempts);
        $this->assertNotNull($ts->next_attempt_at);
        $this->assertStringContainsString('FreeTSA indisponível', $ts->last_error);
        $seal = $env->proof('seal');
        $this->assertSame('issued', $seal->status, 'o selo sai com o carimbo pendente');
        $this->assertSame('pending', $seal->meta('timestamp_status_at_seal'));
        $sealedBytes = Storage::disk('local')->get($seal->path);
        // Sem prova emitida não há .tsr para baixar, mas o ZIP já existe (há selo emitido)
        $this->actingAs($env->sender)->get(route('envelopes.download', [$env, 'timestamp']))->assertNotFound();
        $zip = $this->get(route('envelopes.download', [$env, 'package']))->assertOk()->getContent();
        $this->assertStringNotContainsString('.tsr', $this->zipNames($zip));

        // FreeTSA volta: a retentativa emite com a hora real da emissão e não toca no comprovante selado
        $this->tsaDown = false;
        $this->travel(2)->hours();
        IssueTimestamp::dispatchSync($ts->id);
        $ts->refresh();
        $this->assertSame('issued', $ts->status, (string) $ts->last_error);
        $this->assertSame(2, $ts->attempts);
        $this->assertTrue($ts->issued_at->greaterThanOrEqualTo($env->completed_at->copy()->subSeconds(5)), 'genTime é a hora da emissão, não a da conclusão');
        $this->assertNull($ts->last_error);
        $this->assertSame($sealedBytes, Storage::disk('local')->get($env->fresh()->certificate_path));
        $this->assertSame($seal->sha256, $seal->fresh()->sha256);
    }

    /** Decisão de 23/12/2026: com a FreeTSA desligada, a DigiCert assume; só com as duas desligadas não há carimbo. */
    public function test_digicert_issues_the_timestamp_when_freetsa_is_off(): void
    {
        $this->enableProofIntegrations(seal: false);
        Integration::where('type', 'freetsa')->update(['active' => false]);
        $this->assertNull($this->completedEnvelope()->proof('timestamp'), 'com as duas desligadas');

        Integration::updateOrCreate(['type' => 'digicert'], ['active' => true, 'credentials' => []]);
        $ts = $this->completedEnvelope()->proof('timestamp');
        $this->assertSame(['issued', 'DigiCert', 1], [$ts->status, $ts->meta('authority'), $this->reserveCalls], (string) $ts->last_error);
        Http::assertNotSent(fn ($r) => str_contains($r->url(), 'freetsa'));

        // Fora do ar, a prova espera por ela e sai depois.
        $this->reserveDown = true;
        $late = $this->completedEnvelope()->proof('timestamp');
        $this->assertSame(['pending', 'DigiCert indisponível: respondeu HTTP 503.'], [$late->status, $late->last_error]);
        $this->reserveDown = false;
        IssueTimestamp::dispatchSync($late->id);
        $this->assertSame(['issued', 'DigiCert'], [$late->fresh()->status, $late->fresh()->meta('authority')]);
    }

    public function test_digicert_reserve_issues_the_timestamp_when_freetsa_fails(): void
    {
        $admin = $this->enableProofIntegrations(seal: false);
        $env = $this->completedEnvelope();
        $this->assertSame('FreeTSA', $env->proof('timestamp')->meta('authority'));

        // Desligada (como nasce), a reserva não é chamada; ligada, só entra quando a FreeTSA falha.
        $this->tsaDown = true;
        $pending = $this->completedEnvelope()->proof('timestamp');
        $this->assertSame(['pending', 0], [$pending->status, $this->reserveCalls]);
        Integration::updateOrCreate(['type' => 'digicert'], ['active' => true, 'credentials' => []]);
        $this->tsaDown = false;
        $this->completedEnvelope();
        $this->assertSame(0, $this->reserveCalls);

        $this->tsaDown = true;
        $sender = User::factory()->create();
        $env = $this->completedEnvelope($sender);
        $ts = $env->proof('timestamp');
        $this->assertSame('issued', $ts->status, (string) $ts->last_error);
        $this->assertSame([1, 1, 'DigiCert', DigiCert::url()], [$this->reserveCalls, $ts->attempts, $ts->meta('authority'), $ts->meta('url')]);
        $this->assertStringContainsString('emitido pela DigiCert', $env->auditEvents()->where('action', 'timestamped')->value('description'));

        // Envelope, comprovante, trilha completa e verificação pública dizem quem emitiu.
        $this->actingAs($sender)->get(route('envelopes.show', $env))->assertInertia(fn ($p) => $p->where('envelope.proofs.timestamp.provider', 'DigiCert'));
        $html = view('pdf.certificate', ['envelope' => $env->fresh(), 'seal' => null, 'timestamp' => $ts, 'sealProof' => null])->render();
        $this->assertStringContainsString('A DigiCert atesta que esta versão', $html);
        $this->assertStringNotContainsString('FreeTSA', $html);
        $zip = $this->get(route('envelopes.download', [$env, 'package']))->assertOk()->getContent();
        $names = $this->zipNames($zip);
        $this->assertStringContainsString('verificacao/digicert-cacert.pem', $names);
        $this->assertStringNotContainsString('freetsa', $names);
        $file = $this->scratchDir().'/pacote.zip';
        file_put_contents($file, $zip);
        $readme = (string) file_get_contents("zip://{$file}#LEIA-ME.txt");
        $this->assertStringContainsString('-CAfile verificacao/digicert-cacert.pem', $readme);
        $this->assertStringNotContainsString('-untrusted', $readme);
        $final = $this->get(route('envelopes.download', [$env, 'final']))->getContent();

        // O que já esperava a FreeTSA sai pela reserva na tentativa seguinte.
        IssueTimestamp::dispatchSync($pending->id);
        $this->assertSame(['issued', 'DigiCert'], [$pending->fresh()->status, $pending->fresh()->meta('authority')]);

        // Com as duas fora do ar, fica pendente com os dois motivos.
        $this->reserveDown = true;
        $both = $this->completedEnvelope()->proof('timestamp');
        $this->assertSame('pending', $both->status);
        $this->assertSame('FreeTSA indisponível: sem conexão ou tempo esgotado. Reserva: DigiCert indisponível: respondeu HTTP 503.', $both->last_error);

        // O teste da integração fala com a própria DigiCert.
        $this->reserveDown = false;
        $this->actingAs($admin)->post(route('superadmin.integrations.test', 'digicert'))->assertSessionHas('success');
        $this->assertTrue(Integration::where('type', 'digicert')->first()->last_test_ok);
        $this->get(route('superadmin.integrations.index', ['tab' => 'digicert']))->assertInertia(fn ($p) => $p->where('tsa.digicert.test_pending', false)->has('tsa.digicert.test_result'));

        // Verificação pública, com a conferência refeita sobre o arquivo enviado.
        $this->post(route('verify.check'), ['file' => UploadedFile::fake()->createWithContent('contrato.pdf', $final)])
            ->assertInertia(fn ($p) => $p->where('result.live.timestamp.ok', true)->where('result.timestamp.provider', 'DigiCert'));
    }

    public function test_real_digicert_response_is_verified_up_to_the_stored_root(): void
    {
        config(['proofs.digicert.ca_file' => resource_path('certs/digicert/cacert.pem')]);
        $dir = base_path('tests/Fixtures/tsa');
        $tsr = (string) file_get_contents("{$dir}/digicert.tsr");
        $r = app(DigiCert::class)->verifyFile($tsr, "{$dir}/dados.bin");
        $this->assertTrue($r['ok'], (string) $r['reason']);
        $this->assertStringContainsString('Timestamp Responder', (string) $r['token']->signerName());
        $this->assertFalse(app(FreeTsa::class)->verifyFile($tsr, "{$dir}/dados.bin")['ok'], 'a raiz de uma autoridade não vale para a outra');

        // Cadeia que não começa por quem assinou: o nome vem do SignerInfo, não do primeiro certificado.
        $other = TimestampToken::parse((string) file_get_contents("{$dir}/cadeia-fora-de-ordem.tsr"));
        $this->assertStringNotContainsString('Root', (string) $other->signerName());
    }

    public function test_freetsa_down_for_days_keeps_the_timestamp_pending_until_it_returns(): void
    {
        $this->enableProofIntegrations(seal: false);
        $this->tsaDown = true;
        $ts = $this->completedEnvelope()->proof('timestamp');
        $start = now();

        while ($start->diffInDays(now()) < 6) {
            $this->assertSame('pending', $ts->status, "tentativa {$ts->attempts}: {$ts->last_error}");
            $this->travelTo($ts->next_attempt_at);
            IssueTimestamp::dispatchSync($ts->id);
            $ts->refresh();
        }
        $this->assertSame(7200, (int) $ts->last_attempt_at->diffInSeconds($ts->next_attempt_at), 'uma tentativa a cada 2 h');

        $this->tsaDown = false;
        $this->travelTo($ts->next_attempt_at);
        IssueTimestamp::dispatchSync($ts->id);
        $this->assertSame('issued', $ts->fresh()->status, (string) $ts->fresh()->last_error);
    }

    public function test_exhausted_retries_fail_with_own_reason_and_can_be_reprocessed(): void
    {
        config(['proofs.freetsa.tries' => 1]);
        $this->enableProofIntegrations(seal: false);
        $this->tsaDown = true;
        $env = $this->completedEnvelope();
        $ts = $env->proof('timestamp');
        $this->assertSame('failed', $ts->status);
        $this->assertStringContainsString('Sem sucesso após 1 tentativas', $ts->last_error);
        $this->assertNull($env->proof('seal'), 'selo desligado: não aplicado');
        $this->actingAs($env->sender)->get(route('envelopes.show', $env))->assertInertia(fn ($p) => $p->where('envelope.proofs.timestamp.status', 'failed')->where('envelope.proofs.seal', null));
        // Sem prova emitida, o "tudo junto" continua sendo o PDF de sempre
        $this->get(route('envelopes.download', [$env, 'combined']))->assertOk()->assertHeader('content-type', 'application/pdf');

        $this->tsaDown = false;
        $this->post(route('envelopes.proofs.retry', [$env, 'timestamp']))->assertSessionHas('success');
        $issued = $ts->fresh();
        $this->assertSame('issued', $issued->status);

        // Uma segunda solicitação já havia lido a falha quando a primeira emitiu o carimbo.
        $calls = $this->tsaCalls;
        $this->assertFalse(app(ProofManager::class)->retry($ts));
        $this->assertSame($calls, $this->tsaCalls);
        $this->assertSame($issued->sha256, $ts->fresh()->sha256);
        $this->post(route('envelopes.proofs.retry', [$env, 'timestamp']))->assertSessionHas('error');
    }

    public function test_reprocessing_a_pending_timestamp_waiting_for_backoff_runs_now_without_duplicating(): void
    {
        $this->enableProofIntegrations(seal: false);
        $this->tsaDown = true;
        $env = $this->completedEnvelope();
        $ts = $env->proof('timestamp');
        $this->assertSame('pending', $ts->status);
        $this->assertTrue($ts->next_attempt_at->isFuture(), 'à espera da próxima tentativa (job devolvido à fila com atraso)');

        // O job atrasado ainda segura o bloqueio de job único: o Reprocessar precisa rodar agora mesmo assim.
        $this->tsaDown = false;
        $this->actingAs($env->sender)->post(route('envelopes.proofs.retry', [$env, 'timestamp']))->assertSessionHas('success');
        $ts->refresh();
        $this->assertSame('issued', $ts->status, (string) $ts->last_error);
        $this->assertSame(1, $ts->attempts);
        $calls = $this->tsaCalls;

        // O job atrasado que roda depois encontra a prova emitida e não pede outro carimbo.
        IssueTimestamp::dispatchSync($ts->id);
        $this->assertSame($calls, $this->tsaCalls);
        $this->assertSame(1, EnvelopeProof::where('envelope_id', $env->id)->where('kind', 'timestamp')->count());
    }

    public function test_timestamp_download_and_reprocessing_respect_envelope_access(): void
    {
        config(['proofs.freetsa.tries' => 1]);
        $this->enableProofIntegrations(seal: false);
        $this->tsaDown = true;
        $env = $this->completedEnvelope();
        $this->assertSame('failed', $env->proof('timestamp')->status);
        $this->tsaDown = false;
        $calls = $this->tsaCalls;

        // Outra conta: o envelope não existe para ela (tenant), nem para baixar nem para reprocessar.
        $stranger = User::factory()->create();
        $this->actingAs($stranger)->get(route('envelopes.download', [$env, 'timestamp']))->assertNotFound();
        $this->post(route('envelopes.proofs.retry', [$env, 'timestamp']))->assertNotFound();
        [, $apiToken] = ApiToken::issue($stranger, 'teste');
        $this->withToken($apiToken)->get('/api/v1/envelopes/'.$env->id.'/documents/timestamp')->assertNotFound();

        // Mesma conta: colega remetente não vê; visualizador vê, mas não reprocessa.
        $colleague = User::factory()->role('sender')->create(['account_id' => $env->account_id]);
        $this->actingAs($colleague)->get(route('envelopes.download', [$env, 'timestamp']))->assertForbidden();
        $this->post(route('envelopes.proofs.retry', [$env, 'timestamp']))->assertForbidden();
        $viewer = User::factory()->role('viewer')->create(['account_id' => $env->account_id]);
        $this->actingAs($viewer)->post(route('envelopes.proofs.retry', [$env, 'timestamp']))->assertForbidden();
        $this->assertSame('failed', $env->proof('timestamp')->fresh()->status);
        $this->assertSame($calls, $this->tsaCalls, 'nenhuma requisição à FreeTSA sem permissão');

        // Só quem gerencia o envelope reprocessa; tipo de prova desconhecido não existe.
        $this->actingAs($env->sender)->post(route('envelopes.proofs.retry', [$env, 'outra']))->assertNotFound();
        $this->post(route('envelopes.proofs.retry', [$env, 'timestamp']))->assertSessionHas('success');
        $this->assertSame('issued', $env->proof('timestamp')->fresh()->status);
    }

    public function test_unexpected_job_errors_keep_internal_details_out_of_the_proof(): void
    {
        $this->enableProofIntegrations(seal: false);
        Queue::fake()->except([CompleteEnvelope::class, AnnounceCompletion::class]);
        $proof = $this->completedEnvelope()->proof('timestamp');
        $timestamps = $this->mock(TimestampService::class);
        $timestamps->shouldReceive('issue')->once()->andThrow(new \RuntimeException('Detalhe interno do armazenamento'));

        (new IssueTimestamp($proof->id))->handle($timestamps);

        $proof->refresh();
        $this->assertSame('pending', $proof->status);
        $this->assertSame('Ocorreu um erro inesperado durante a emissão da prova.', $proof->last_error);
    }

    public function test_public_verification_only_lists_signers(): void
    {
        $env = $this->completedEnvelope();
        $signer = $env->recipients->first();
        foreach (['viewer', 'cc'] as $type) {
            $env->recipients()->create(['name' => 'Participante '.$type, 'email' => $type.'@example.test', 'type' => $type, 'status' => 'completed']);
        }

        auth()->logout();
        $this->get(route('verify.show', $env->final_sha256))->assertInertia(fn ($page) => $page
            ->has('result.signers', 1)->where('result.signers.0.name', $signer->name));
    }

    public function test_public_verification_survives_a_missing_timestamp_file(): void
    {
        $this->enableProofIntegrations(seal: false);
        $env = $this->completedEnvelope();
        $ts = $env->proof('timestamp');
        $final = Storage::disk('local')->get($env->final_document_path);
        Storage::disk('local')->delete($ts->path);
        auth()->logout();

        $this->post(route('verify.check'), ['file' => UploadedFile::fake()->createWithContent('contrato.pdf', $final)])->assertOk()
            ->assertInertia(fn ($p) => $p->where('result.match', 'contract')->where('result.live.timestamp.ok', false)
                ->where('result.live.timestamp.reason', fn ($r) => str_contains((string) $r, 'indisponível')));
    }

    public function test_repeated_completion_and_retries_keep_the_same_contract_and_proofs(): void
    {
        $this->enableProofIntegrations();
        $env = $this->completedEnvelope();
        $before = [$env->final_document_path, $env->final_sha256, $env->certificate_path, $env->proof('timestamp')->sha256, $env->proof('seal')->sha256];
        $calls = $this->tsaCalls;

        app(CompletionService::class)->complete($env);
        IssueTimestamp::dispatchSync($env->proof('timestamp')->id);
        SealCompletionCertificate::dispatchSync($env->proof('seal')->id);
        app(ProofManager::class)->dispatch($env);
        $this->assertSame(0, app(ProofManager::class)->sweep());

        $env = $env->fresh(['proofs']);
        $this->assertSame($before, [$env->final_document_path, $env->final_sha256, $env->certificate_path, $env->proof('timestamp')->sha256, $env->proof('seal')->sha256]);
        $this->assertSame($calls, $this->tsaCalls, 'nenhum carimbo novo para a mesma versão');
        $this->assertSame(2, EnvelopeProof::where('envelope_id', $env->id)->count());
        $this->assertSame(hash('sha256', Storage::disk('local')->get($env->final_document_path)), $env->final_sha256);
    }

    public function test_concurrent_completion_loser_does_not_overwrite_the_winner_contract(): void
    {
        $this->enableProofIntegrations(seal: false);
        $env = $this->completedEnvelope();
        $winner = Storage::disk('local')->get($env->final_document_path);
        // Simula a execução que perdeu a disputa: grava a própria versão e desiste no bloqueio.
        $env->forceFill(['status' => 'sent'])->saveQuietly();
        Envelope::withoutGlobalScopes()->whereKey($env->id)->update(['status' => 'completed']);
        app(CompletionService::class)->complete($env->fresh());
        $this->assertSame($winner, Storage::disk('local')->get($env->fresh()->final_document_path));
        $this->assertCount(1, collect(Storage::disk('local')->files("envelopes/{$env->account_id}/{$env->id}"))->filter(fn ($f) => preg_match('/final-[0-9a-f]{16}\.pdf$/', $f)));
    }

    public function test_seal_rejects_a_stored_contract_that_differs_from_the_registered_hash(): void
    {
        $this->enableProofIntegrations(freetsa: false);
        Queue::fake()->except([CompleteEnvelope::class, AnnounceCompletion::class]);
        $env = $this->completedEnvelope();
        $seal = $env->proof('seal');
        $certificatePath = $env->certificate_path;
        $contract = Storage::disk('local')->get($env->final_document_path);
        Storage::disk('local')->put($env->final_document_path, $contract."\n");

        (new SealCompletionCertificate($seal->id))->handle(app(SealService::class));

        $seal->refresh();
        $this->assertSame('failed', $seal->status);
        $this->assertStringContainsString('SHA-256', $seal->last_error);
        $this->assertNull($seal->path);
        // O comprovante publicado continua sem o selo e passa a dizer que ele não foi aplicado; o de antes segue guardado.
        $this->assertMatchesRegularExpression('#/comprovante-[0-9a-f]{16}\.pdf$#', $env->fresh()->certificate_path);
        $this->assertNotSame($certificatePath, $env->fresh()->certificate_path);
        Storage::disk('local')->assertExists([$certificatePath, $env->fresh()->certificate_path]);
    }

    public function test_seal_certificate_change_only_affects_new_seals(): void
    {
        $admin = $this->enableProofIntegrations(freetsa: false);
        $old = $this->completedEnvelope();
        $oldSealed = Storage::disk('local')->get($old->certificate_path);
        $oldCert = $old->proof('seal')->seal_certificate_id;

        $this->uploadSeal($admin, 'seal-legacy.p12')->assertSessionHasNoErrors();
        $this->actingAs($admin)->delete(route('superadmin.integrations.seal.destroy'))->assertSessionHas('success');
        $this->assertSame($oldSealed, Storage::disk('local')->get($old->fresh()->certificate_path));
        $this->assertSame($oldCert, $old->proof('seal')->fresh()->seal_certificate_id);
        $this->assertTrue(app(PadesVerifier::class)->verify($oldSealed)['valid']);

        // Sem certificado ativo o selo fica desligado: envelope novo sem selo (estado real "não aplicado").
        $new = $this->completedEnvelope();
        $this->assertNull($new->proof('seal'));
    }

    public function test_expired_or_removed_seal_fails_with_reason_and_can_be_reprocessed(): void
    {
        $admin = $this->enableProofIntegrations(freetsa: false);
        $issued = $this->completedEnvelope();
        $issuedBytes = Storage::disk('local')->get($issued->certificate_path);
        $this->assertSame('issued', $issued->proof('seal')->status);

        // Certificado vencido: a prova nova falha com o motivo e o comprovante publicado é o sem selo.
        SealCertificate::current()->forceFill(['not_after' => now()->subDay()])->save();
        $env = $this->completedEnvelope();
        $seal = $env->proof('seal');
        $this->assertSame('failed', $seal->status);
        $this->assertStringContainsString('O certificado de selo expirou em', $seal->last_error);
        $this->assertNotSame($seal->path, $env->certificate_path);
        $this->actingAs($env->sender)->get(route('envelopes.show', $env))->assertInertia(fn ($p) => $p->where('envelope.proofs.seal.status', 'failed'));
        $this->get(route('envelopes.download', [$env, 'certificate']))->assertOk();

        // Outra conta não reprocessa nem baixa (tenant); a prova não muda.
        $stranger = User::factory()->create();
        $this->actingAs($stranger)->post(route('envelopes.proofs.retry', [$env, 'seal']))->assertNotFound();
        $this->get(route('envelopes.download', [$env, 'certificate']))->assertNotFound();
        $this->get(route('envelopes.download', [$issued, 'package']))->assertNotFound();
        [, $apiToken] = ApiToken::issue($stranger, 'teste');
        $this->withToken($apiToken)->get('/api/v1/envelopes/'.$issued->id.'/documents/certificate')->assertNotFound();
        $this->assertSame('failed', $seal->fresh()->status);

        // Novo certificado e Reprocessar: sela agora, com o certificado novo, sobre a mesma versão do contrato.
        $this->uploadSeal($admin, 'seal-legacy.p12')->assertSessionHasNoErrors();
        $this->actingAs($env->sender)->post(route('envelopes.proofs.retry', [$env, 'seal']))->assertSessionHas('success');
        $seal->refresh();
        $env->refresh();
        $this->assertSame('issued', $seal->status, (string) $seal->last_error);
        $this->assertSame($env->final_sha256, $seal->subject_sha256);
        $this->assertSame($seal->path, $env->certificate_path);
        $this->assertSame(SealCertificate::current()->id, $seal->seal_certificate_id);
        $this->assertTrue(app(PadesVerifier::class)->verify(Storage::disk('local')->get($seal->path))['valid']);

        // Removido com uma prova pendente na fila: falha com o motivo (integração desligada), sem tocar nas emitidas.
        Queue::fake()->except([CompleteEnvelope::class, AnnounceCompletion::class]);
        $pending = $this->completedEnvelope()->proof('seal');
        $this->assertSame('pending', $pending->status);
        $this->actingAs($admin)->delete(route('superadmin.integrations.seal.destroy'))->assertSessionHas('success');
        (new SealCompletionCertificate($pending->id))->handle(app(SealService::class));
        $pending->refresh();
        $this->assertSame('failed', $pending->status);
        $this->assertStringContainsString('desligada', $pending->last_error);
        $this->assertSame($issuedBytes, Storage::disk('local')->get($issued->fresh()->certificate_path));
        $this->assertTrue(app(PadesVerifier::class)->verify($issuedBytes)['valid']);
    }

    public function test_proofs_wait_while_the_integration_is_off_for_a_moment(): void
    {
        $this->enableProofIntegrations();
        config(['queue.default' => 'database']);
        // Limite de memória folgado: com o de 128 MB, o processo da suíte inteira pararia a fila no primeiro job.
        $work = fn (string $queue) => $this->artisan('queue:work', ['--stop-when-empty' => true, '--queue' => $queue, '--memory' => 4096]);
        $env = $this->completedEnvelope();
        $work('default'); // o que a conclusão tiver na fila rápida; o carimbo e o selo ficam na lenta
        Integration::whereIn('type', ['freetsa', 'icp_seal'])->update(['active' => false]);
        $work('slow');
        foreach (['timestamp', 'seal'] as $kind) {
            $this->assertSame('pending', $env->fresh()->proof($kind)->status, $kind);
        }

        // Religadas: saem nas tentativas seguintes (mais de uma rodada só para uma máquina lenta não derrubar o teste).
        Integration::whereIn('type', ['freetsa', 'icp_seal'])->update(['active' => true]);
        for ($round = 0; $round < 3 && $env->proofs()->where('status', 'pending')->exists(); $round++) {
            $this->travel(3)->hours();
            $this->artisan('proofs:sweep');
            $work('slow');
        }
        foreach (['timestamp', 'seal'] as $kind) {
            $this->assertSame('issued', $env->fresh()->proof($kind)->status, $kind);
        }
    }

    protected function opensslCms(string $pdf, string $dir): array
    {
        preg_match_all('/\/ByteRange\s*\[\s*(\d+)\s+(\d+)\s+(\d+)\s+(\d+)\s*\]/', $pdf, $m, PREG_SET_ORDER);
        [, $a, $b, $c, $d] = array_map('intval', end($m));
        file_put_contents("{$dir}/signed.bin", substr($pdf, $a, $b).substr($pdf, $c, $d));
        // Comprimento exato pelo próprio DER (o espaço reservado é completado com zeros).
        $der = (string) hex2bin(substr($pdf, $b + 1, $c - $b - 2));
        $node = Der::read($der);
        file_put_contents("{$dir}/sig.der", $node['raw']);
        file_put_contents("{$dir}/ca.pem", file_get_contents($this->pki('root.crt')));

        return $this->openssl(['cms', '-verify', '-binary', '-inform', 'DER', '-in', "{$dir}/sig.der", '-content', "{$dir}/signed.bin", '-CAfile', "{$dir}/ca.pem", '-purpose', 'any', '-out', "{$dir}/out.bin"]);
    }

    protected function zipNames(string $content): string
    {
        $f = tempnam(sys_get_temp_dir(), 'z');
        file_put_contents($f, $content);
        $zip = new \ZipArchive;
        $zip->open($f);
        $names = [];
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $names[] = $zip->getNameIndex($i);
        }
        @unlink($f);

        return implode(',', $names);
    }
}
