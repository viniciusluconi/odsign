<?php

namespace Tests\Feature\Proofs;

use App\Jobs\TestTimestampAuthority;
use App\Models\ActivityLog;
use App\Models\Integration;
use App\Models\SealCertificate;
use App\Models\User;
use App\Services\Proofs\EgressThrottle;
use App\Services\Proofs\ProofException;
use App\Services\Proofs\Seal\CertificateInspector;
use App\Services\Proofs\Seal\ChainValidator;
use App\Services\Proofs\Seal\DevPki;
use App\Services\Proofs\Seal\PadesSigner;
use App\Services\Proofs\Seal\Pkcs12Reader;
use App\Services\Proofs\Seal\SealCredentialValidator;
use App\Services\Proofs\Seal\SealPolicies;
use App\Services\Proofs\Seal\SealValidationException;
use App\Services\Proofs\SealService;
use App\Services\Proofs\Timestamp\FreeTsa;
use App\Services\Proofs\TimestampService;
use App\Support\Der;
use Barryvdh\DomPDF\Facade\Pdf as DomPdf;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class SealAndTimestampIntegrationTest extends TestCase
{
    use InteractsWithProofs;

    protected User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpProofs();
        $this->admin = User::factory()->superadmin()->create();
        Integration::updateOrCreate(['type' => 'icp_seal'], ['active' => false, 'credentials' => ['operator_cnpj' => '11222333000181']]);
    }

    public function test_wrong_password_is_rejected_without_installing(): void
    {
        $this->uploadSeal($this->admin, 'seal.p12', 'senha-errada')->assertSessionHasErrors(['password' => 'Senha incorreta para este arquivo .pfx/.p12.']);
        $this->uploadSeal($this->admin, 'seal-legacy.p12', 'senha-errada')->assertSessionHasErrors('password');
        $this->assertSame(0, SealCertificate::count());
    }

    public function test_ecnpj_a1_is_accepted_as_seal_certificate(): void
    {
        $this->uploadSeal($this->admin, 'ecnpj.p12')->assertSessionHasNoErrors()->assertSessionHas('success');
        $cert = SealCertificate::current();
        $this->assertNotNull($cert);
        $this->assertTrue($cert->hasSecrets());
        $this->assertSame('e-CNPJ A1', $cert->profile);
        $this->assertSame('11222333000181', $cert->cnpj);
        $this->assertSame('EMPRESA FICTICIA DE TESTES LTDA', $cert->subject_name);
        $report = collect(session('sealReport'))->keyBy('key');
        $this->assertTrue($report->every(fn ($r) => $r['ok'] === true));
        $this->assertStringContainsString('e-CNPJ A1', $report['policy']['detail']);
    }

    public function test_hardware_keys_and_certificates_without_cnpj_are_rejected(): void
    {
        $pfx = (string) file_get_contents($this->pki('ecnpj.p12'));
        $cases = [
            'A3' => [['policy_oids' => ['2.16.76.1.2.3.10']], 'policy', 'token, cartão ou HSM'],
            'SE-H' => [['policy_oids' => ['2.16.76.1.2.202.5']], 'policy', 'hardware (SE-H)'],
            'A1 sem CNPJ' => [['cnpj' => null], 'cnpj', 'A1 sem CNPJ'],
            'outra política' => [['policy_oids' => ['1.2.3.4']], 'policy', 'não reconhecida'],
        ];
        foreach ($cases as $case => [$override, $check, $detail]) {
            $inspector = new class($override) extends CertificateInspector
            {
                public function __construct(private array $override) {}

                public function inspect(string $certificate): array
                {
                    return $this->override + parent::inspect($certificate);
                }
            };
            try {
                (new SealCredentialValidator(app(Pkcs12Reader::class), $inspector, app(ChainValidator::class)))->validate($pfx, 'senha-dev-123', '11222333000181');
                $this->fail("{$case}: deveria ser recusado.");
            } catch (SealValidationException $e) {
                $this->assertSame($check, $e->check, $case);
                $policy = collect($e->report)->firstWhere('key', 'policy');
                $this->assertFalse($policy['ok'], $case);
                $this->assertStringContainsString($detail, $policy['detail'], $case);
            }
        }
    }

    public function test_certificate_outside_icp_brasil_roots_and_other_cnpj_are_rejected(): void
    {
        $this->uploadSeal($this->admin, 'foreign.p12')->assertSessionHasErrors('certificate');
        $this->assertFalse(collect(session('sealReport'))->firstWhere('key', 'chain')['ok']);

        Integration::where('type', 'icp_seal')->first()->forceFill(['credentials' => ['operator_cnpj' => '11444777000161']])->save();
        $this->uploadSeal($this->admin)->assertSessionHasErrors('certificate');
        $this->assertStringContainsString('diferente do CNPJ da operadora', session('errors')->first('certificate'));
        $this->assertSame(0, SealCertificate::count());
    }

    public function test_revoked_or_unverifiable_revocation_is_rejected(): void
    {
        $this->pkiOverrides['inter.crl'] = [app(DevPki::class)->crl($this->pki('inter.crt'), $this->pki('inter.key'), [2001]), 200];
        $this->uploadSeal($this->admin)->assertSessionHasErrors('certificate');
        $this->assertFalse(collect(session('sealReport'))->firstWhere('key', 'revocation')['ok']);
        $this->assertStringContainsString('revogado', session('errors')->first('certificate'));

        // LCR fora do ar: situação de revogação não confirmada → recusa com o motivo
        Cache::flush();
        $this->pkiOverrides = ['*' => ['', 503]];
        $this->uploadSeal($this->admin)->assertSessionHasErrors('certificate');
        $this->assertStringContainsString('LCR', session('errors')->first('certificate'));
        $this->assertSame(0, SealCertificate::count());
    }

    public function test_replacement_is_validated_before_swapping_and_secrets_are_wiped(): void
    {
        $this->uploadSeal($this->admin)->assertSessionHasNoErrors();
        $first = SealCertificate::current();
        $this->assertNotNull($first);
        $this->assertTrue($first->hasSecrets());

        // Substituição inválida: o atual continua ativo
        $this->uploadSeal($this->admin, 'foreign.p12')->assertSessionHasErrors('certificate');
        $this->assertSame($first->id, SealCertificate::current()->id);
        $this->assertStringContainsString('O certificado atual continua ativo', session('error'));

        // Substituição válida (PFX legado RC2/3DES): o anterior vira histórico, sem segredos
        $this->uploadSeal($this->admin, 'seal-legacy.p12')->assertSessionHasNoErrors();
        $this->assertNotSame($first->id, SealCertificate::current()->id);
        $first->refresh();
        $this->assertSame('replaced', $first->status);
        $this->assertFalse($first->hasSecrets());
        $this->assertSame($this->admin->id, $first->retired_by);
        $this->assertSame($this->admin->id, SealCertificate::current()->uploaded_by);

        // Ativar sem certificado é recusado; remover desliga o selo
        $this->actingAs($this->admin)->delete(route('superadmin.integrations.seal.destroy'))->assertSessionHas('success');
        $this->assertNull(SealCertificate::current());
        $this->actingAs($this->admin)->put(route('superadmin.integrations.update', 'icp_seal'), ['active' => true, 'credentials' => ['operator_cnpj' => '11.222.333/0001-81']])->assertSessionHas('error');
        $this->assertFalse((bool) Integration::where('type', 'icp_seal')->value('active'));
    }

    public function test_seal_secrets_never_leave_the_vault(): void
    {
        $this->uploadSeal($this->admin)->assertSessionHasNoErrors();
        $cert = SealCertificate::current();
        $this->actingAs($this->admin)->put(route('superadmin.integrations.update', 'icp_seal'), ['active' => true, 'credentials' => ['operator_cnpj' => '11222333000181']])->assertSessionHas('success');

        $page = $this->actingAs($this->admin)->get(route('superadmin.integrations.index', ['tab' => 'icp_seal']))->assertOk();
        $props = json_encode($page->viewData('page')['props']);
        $this->assertStringNotContainsString('senha-dev-123', $props);
        $this->assertStringNotContainsString('ciphertext', $props);
        $this->assertStringNotContainsString((string) $cert->getRawOriginal('pfx_ciphertext'), $props);
        $page->assertInertia(fn ($p) => $p->where('seal.certificate.password_configured', true)->where('seal.certificate.cnpj', '11222333000181')->where('seal.certificate.is_development', true)->where('seal.certificate.subject_name', 'EMPRESA FICTICIA DE TESTES LTDA'));

        $this->assertArrayNotHasKey('pfx_ciphertext', $cert->toArray());
        $this->assertArrayNotHasKey('password_ciphertext', $cert->toArray());
        $logs = ActivityLog::all()->toJson();
        $this->assertStringNotContainsString('senha-dev-123', $logs);
        $this->assertStringNotContainsString('ciphertext', $logs);
        $this->assertTrue(ActivityLog::where('action', 'seal_certificate_installed')->where('user_id', $this->admin->id)->exists());
        $this->assertStringContainsString($cert->fingerprint_sha256, ActivityLog::where('action', 'seal_certificate_installed')->first()->toJson());
        // Cofre com chave própria: o Crypt genérico do app não abre o PFX nem a senha
        $this->expectException(DecryptException::class);
        Crypt::decryptString($cert->getRawOriginal('password_ciphertext'));
    }

    public function test_unexpected_failure_on_upload_is_a_clear_error_without_details(): void
    {
        $this->mock(SealService::class, fn ($m) => $m->shouldReceive('install')->andThrow(new \RuntimeException('detalhe interno do servidor')));
        $this->uploadSeal($this->admin)->assertRedirect()->assertSessionHasErrors('certificate')->assertSessionHas('error', 'Certificado não instalado.');
        $this->assertStringNotContainsString('detalhe interno', session('errors')->first('certificate'));
        $this->assertSame(0, SealCertificate::count());
    }

    public function test_upload_message_tells_when_the_seal_integration_is_still_off(): void
    {
        $this->uploadSeal($this->admin)->assertSessionHasNoErrors();
        $this->assertStringContainsString('Ative a integração do selo', session('success'));
        Integration::where('type', 'icp_seal')->update(['active' => true]);
        $this->uploadSeal($this->admin, 'seal-legacy.p12')->assertSessionHasNoErrors();
        $this->assertStringContainsString('ativo para as próximas selagens', session('success'));
    }

    public function test_operator_cnpj_cannot_be_changed_or_cleared_while_a_certificate_is_active(): void
    {
        $this->uploadSeal($this->admin)->assertSessionHasNoErrors();
        foreach (['11.444.777/0001-61', ''] as $cnpj) {
            $this->actingAs($this->admin)->put(route('superadmin.integrations.update', 'icp_seal'), ['active' => true, 'credentials' => ['operator_cnpj' => $cnpj]])
                ->assertSessionHasErrors('credentials.operator_cnpj');
            $this->assertSame('11222333000181', SealService::operatorCnpj());
        }
        // O mesmo CNPJ (com máscara) continua salvando e ativando.
        $this->put(route('superadmin.integrations.update', 'icp_seal'), ['active' => true, 'credentials' => ['operator_cnpj' => '11.222.333/0001-81']])->assertSessionHas('success');
        $this->assertTrue(SealService::enabled());
    }

    public function test_public_verification_never_fetches_issuer_addresses_from_the_uploaded_file(): void
    {
        // PDF selado por terceiros sem as intermediárias no CMS: o certificado aponta (AIA) para um endereço externo.
        $credential = app(Pkcs12Reader::class)->read((string) file_get_contents($this->pki('seal.p12')), 'senha-dev-123')->withChain([]);
        $pdf = DomPdf::loadHTML('<p>Arquivo de terceiros</p>')->setPaper('a4')->output();
        $signed = app(PadesSigner::class)->sign($pdf, $credential, ['name' => 'Terceiro']);
        $this->assertNotEmpty(app(CertificateInspector::class)->inspect($credential->certificate)['ca_issuers']);
        Cache::flush();
        $before = count(Http::recorded());

        $this->post(route('verify.check'), ['file' => UploadedFile::fake()->createWithContent('terceiro.pdf', $signed)])->assertOk()
            ->assertInertia(fn ($p) => $p->where('result.valid', false)->where('result.live.seal.integrity', true)->where('result.live.seal.chain', false)->where('result.live.seal.ok', false));
        $this->assertSame($before, count(Http::recorded()), 'nenhuma requisição a endereços vindos do arquivo enviado');

        // Envio em massa de arquivos para conferir: limitado por IP.
        for ($i = 0; $i < 19; $i++) {
            $this->post(route('verify.check'), ['file' => UploadedFile::fake()->createWithContent('x.pdf', '%PDF-1.4')]);
        }
        $this->post(route('verify.check'), ['file' => UploadedFile::fake()->createWithContent('x.pdf', '%PDF-1.4')])->assertStatus(429);
    }

    public function test_seal_test_button_seals_and_verifies_a_sample(): void
    {
        $this->actingAs($this->admin)->post(route('superadmin.integrations.test', 'icp_seal'))->assertSessionHas('error');
        $this->uploadSeal($this->admin)->assertSessionHasNoErrors();
        $this->actingAs($this->admin)->post(route('superadmin.integrations.test', 'icp_seal'))->assertSessionHas('success');
        $this->assertStringContainsString('selado e verificado', session('success'));
        $this->assertStringContainsString('DESENVOLVIMENTO', session('success'));
        $this->actingAs($this->admin)->get(route('superadmin.integrations.seal.sample'))->assertOk()->assertHeader('content-type', 'application/pdf');
    }

    public function test_freetsa_test_button_goes_through_the_queue(): void
    {
        Queue::fake();
        $this->actingAs($this->admin)->post(route('superadmin.integrations.test', 'freetsa'))->assertSessionHas('success');
        Queue::assertPushed(TestTimestampAuthority::class);
        $this->actingAs($this->admin)->get(route('superadmin.integrations.index', ['tab' => 'freetsa']))->assertInertia(fn ($p) => $p->where('tsa.freetsa.test_pending', true));

        (new TestTimestampAuthority('freetsa'))->handle(app(TimestampService::class));
        $i = Integration::where('type', 'freetsa')->first();
        $this->assertTrue($i->last_test_ok, (string) $i->last_error);
        $this->actingAs($this->admin)->get(route('superadmin.integrations.index', ['tab' => 'freetsa']))->assertInertia(fn ($p) => $p->where('tsa.freetsa.test_pending', false));
    }

    public function test_lost_freetsa_test_job_does_not_block_new_tests_forever(): void
    {
        Queue::fake();
        $this->actingAs($this->admin)->post(route('superadmin.integrations.test', 'freetsa'))->assertSessionHas('success');
        // Segundo clique com o primeiro ainda na fila: único (não duplica a requisição à FreeTSA).
        $this->post(route('superadmin.integrations.test', 'freetsa'))->assertSessionHas('success');
        Queue::assertPushed(TestTimestampAuthority::class, 1);

        // O job se perdeu (fila limpa, worker reiniciado): passado o aviso "na fila", um novo teste entra na fila.
        $this->travel(7)->minutes();
        $this->post(route('superadmin.integrations.test', 'freetsa'))->assertSessionHas('success');
        Queue::assertPushed(TestTimestampAuthority::class, 2);
    }

    public function test_freetsa_test_failure_is_recorded_without_leaving_pending(): void
    {
        $this->tsaDown = true;
        Cache::put(TestTimestampAuthority::pendingKey('freetsa'), now()->toIso8601String(), 300);
        (new TestTimestampAuthority('freetsa'))->handle(app(TimestampService::class));
        $i = Integration::where('type', 'freetsa')->first();
        $this->assertFalse($i->last_test_ok);
        $this->assertStringContainsString('FreeTSA indisponível', (string) $i->last_error);
        $this->assertFalse(Cache::has(TestTimestampAuthority::pendingKey('freetsa')));
        $this->assertSame(1, $this->tsaCalls, 'o teste faz uma única requisição');
    }

    public function test_freetsa_request_carries_only_the_binary_digest_and_response_is_checked_against_it(): void
    {
        $bytes = "%PDF-1.4 conteúdo fictício\n";
        $digest = hash('sha256', $bytes, true);
        $nonce = FreeTsa::newNonce();
        $request = app(FreeTsa::class)->buildRequest($digest, $nonce);
        $this->assertLessThan(100, strlen($request), 'só o resumo vai na requisição, nunca o documento');
        $this->assertStringContainsString($digest, $request);
        $this->assertStringNotContainsString(hash('sha256', bin2hex($digest), true), $request);
        $this->assertStringNotContainsString(bin2hex($digest), $request);
        // O OpenSSL lê a requisição como RFC 3161 válida, com o mesmo digest
        $dir = $this->scratchDir();
        file_put_contents("{$dir}/req.tsq", $request);
        $text = $this->openssl(['ts', '-query', '-in', "{$dir}/req.tsq", '-text'])['stdout'];
        $this->assertStringContainsString('Hash Algorithm: sha256', $text);
        $this->assertStringContainsString('Certificate required: yes', $text);

        $reply = app(DevPki::class)->timestampReply($this->pki(), $request);
        $token = app(FreeTsa::class)->verifyResponse($reply, $request, $digest, $nonce);
        $this->assertSame(bin2hex($digest), bin2hex($token->digest));

        // Outro digest, outro nonce ou resposta de outra TSA: recusados
        $this->assertProofRejected(fn () => app(FreeTsa::class)->verifyResponse($reply, $request, hash('sha256', 'outro', true), $nonce), 'resumo');
        $this->assertProofRejected(fn () => app(FreeTsa::class)->verifyResponse($reply, $request, $digest, FreeTsa::newNonce()), 'nonce');
        config(['proofs.freetsa.ca_file' => $this->pki('other-root.crt')]);
        $this->assertProofRejected(fn () => app(FreeTsa::class)->verifyResponse($reply, $request, $digest, $nonce), 'cadeia');
    }

    public function test_egress_throttle_spaces_requests_by_one_second(): void
    {
        $t = new EgressThrottle('freetsa', 1000, 'teste');
        $start = microtime(true);
        $t->run(fn () => null);
        $t->run(fn () => null);
        $this->assertGreaterThanOrEqual(0.99, microtime(true) - $start);
    }

    public function test_policy_classification_follows_icp_brasil_oids(): void
    {
        $this->assertSame('SE-S', SealPolicies::classify(['2.16.76.1.2.201.18']));
        $this->assertSame('SE-H', SealPolicies::classify(['2.16.76.1.2.202.5']));
        $this->assertSame('A1', SealPolicies::classify(['2.16.76.1.2.1.51']));
        $this->assertSame('A3', SealPolicies::classify(['2.16.76.1.2.3.10']));
        $this->assertSame('SE-S', SealPolicies::classify(['2.16.76.1.2.1.51', '2.16.76.1.2.201.18']));
        $this->assertSame('OTHER', SealPolicies::classify(['1.2.3.4']));
        $this->assertNotNull(SealPolicies::signaturePolicyAttribute(), 'hash interno da PA_PAdES_AD_RB v1.3 confere com o arquivo oficial');
        // Raízes oficiais da ICP-Brasil presentes; a de desenvolvimento só fora de produção
        $anchors = app(ChainValidator::class)->anchors();
        $this->assertArrayHasKey(strtolower(str_replace(':', '', 'D8:47:8E:37:CE:19:C6:90:CF:65:73:81:E6:8F:E6:00:E4:E1:A0:42:53:68:30:F0:68:47:E0:3E:55:4C:4B:01')), $anchors, 'AC Raiz v12');
        $this->app['env'] = 'production';
        $this->assertFalse(ChainValidator::devTrustAllowed());
        $this->assertSame([], array_filter(app(ChainValidator::class)->anchors(), fn ($a) => $a['dev']));
        $this->assertSame('OTHER', SealPolicies::classify([DevPki::POLICY_SE_S]));
        $this->app['env'] = 'testing';
        $info = app(CertificateInspector::class)->inspect(Der::pemToDer((string) file_get_contents($this->pki('root.crt'))));
        $this->assertTrue($info['self_signed']);
    }

    protected function assertProofRejected(callable $fn, string $contains): void
    {
        try {
            $fn();
            $this->fail('A resposta deveria ser recusada.');
        } catch (ProofException $e) {
            $this->assertStringContainsStringIgnoringCase($contains, $e->getMessage());
        }
    }
}
