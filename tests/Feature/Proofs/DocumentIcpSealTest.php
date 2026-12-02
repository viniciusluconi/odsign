<?php

namespace Tests\Feature\Proofs;

use App\Models\AuditEvent;
use App\Models\Integration;
use App\Services\Proofs\Seal\PadesVerifier;
use App\Services\Proofs\SealService;
use App\Services\Storage\DocumentStorage;
use Tests\TestCase;

/**
 * Assinatura digital ICP-Brasil da operadora no documento assinado (documento + trilha), como nos PDFs da
 * Clicksign: aplicada na conclusão, antes do SHA-256, e citada no bloco de validade da trilha; a marca ICP-Brasil só
 * aparece com a opção ligada (exige autorização do ITI) e nunca com credencial de desenvolvimento.
 */
class DocumentIcpSealTest extends TestCase
{
    use InteractsWithProofs;

    protected const PNG = 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==';

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpProofs();
    }

    public function test_signed_document_is_sealed_with_the_operator_certificate_before_the_hash(): void
    {
        $this->enableProofIntegrations(freetsa: false);
        $env = $this->completedEnvelope();

        $final = app(DocumentStorage::class)->get($env->final_document_path);
        $this->assertSame($env->final_sha256, hash('sha256', $final), 'o SHA-256 (e o carimbo) cobre o arquivo já assinado');
        $check = app(PadesVerifier::class)->verify($final);
        $this->assertTrue($check['valid'], implode(' ', $check['errors']));
        $this->assertTrue($check['covers_whole_file']);
        $this->assertSame('11222333000181', $check['signer']['cnpj']);
        $this->assertTrue((bool) AuditEvent::where('envelope_id', $env->id)->where('action', 'completed')->first()->meta['icp']);
        $this->assertStringContainsString('Documento assinado digitalmente com o certificado ICP-Brasil', AuditEvent::where('envelope_id', $env->id)->where('action', 'document_sealed')->value('description'));
        // O download "Documento assinado" entrega exatamente esse arquivo.
        $this->actingAs($env->sender)->get(route('envelopes.download', [$env, 'signed']))->assertOk()->assertContent($final);
    }

    public function test_without_the_seal_the_document_is_not_signed_and_the_trail_says_electronic_only(): void
    {
        $this->enableProofIntegrations(freetsa: false, seal: false);
        $env = $this->completedEnvelope();
        $final = app(DocumentStorage::class)->get($env->final_document_path);
        $this->assertStringNotContainsString('/ByteRange', $final);
        $this->assertFalse((bool) AuditEvent::where('envelope_id', $env->id)->where('action', 'completed')->first()->meta['icp']);
        $html = view('pdf.certificate', ['envelope' => $env, 'mode' => 'trail'])->render();
        $this->assertStringContainsString('Documento assinado eletronicamente com validade jurídica.', $html);
        $this->assertStringNotContainsString('assinado digitalmente com certificado ICP-Brasil', $html);
    }

    public function test_icp_brand_only_with_the_switch_and_a_real_certificate(): void
    {
        $this->enableProofIntegrations(freetsa: false, seal: false);
        $env = $this->completedEnvelope();
        $icp = ['subject_name' => 'EMPRESA LTDA', 'cnpj' => '11222333000181', 'issuer_name' => 'AC TESTE', 'not_after' => now()->addYear(), 'development' => false, 'policy' => null];
        $render = fn (array $info) => view('pdf.certificate', ['envelope' => $env, 'mode' => 'trail', 'icp' => $info])->render();

        $withBrand = $render($icp + ['brand' => true]);
        $this->assertStringContainsString('alt="ICP-Brasil"', $withBrand);
        $this->assertStringContainsString('Documento assinado digitalmente com certificado ICP-Brasil</b>', $withBrand);
        $this->assertStringContainsString('EMPRESA LTDA (CNPJ 11.222.333/0001-81)', $withBrand);

        $this->assertStringNotContainsString('alt="ICP-Brasil"', $render($icp + ['brand' => false]), 'sem a opção ligada, sem a marca');
        $dev = $render(['development' => true, 'brand' => true] + $icp);
        $this->assertStringNotContainsString('alt="ICP-Brasil"', $dev, 'credencial de desenvolvimento não é ICP-Brasil');
        $this->assertStringContainsString('CREDENCIAL DE DESENVOLVIMENTO', $dev);
    }

    public function test_superadmin_switch_saves_the_brand_option(): void
    {
        $admin = $this->enableProofIntegrations(freetsa: false);
        $this->assertFalse(SealService::showBrand(), 'desligada por padrão');
        $this->actingAs($admin)->put(route('superadmin.integrations.update', 'icp_seal'), ['active' => true, 'credentials' => ['operator_cnpj' => '11.222.333/0001-81', 'icp_brand' => true]])->assertSessionHasNoErrors();
        $this->assertTrue(SealService::showBrand());
        $this->assertTrue(app(SealService::class)->documentSeal()['brand']);
        $this->assertSame(['operator_cnpj' => '11222333000181', 'icp_brand' => true], Integration::where('type', 'icp_seal')->first()->credentials);
        $this->put(route('superadmin.integrations.update', 'icp_seal'), ['active' => true, 'credentials' => ['operator_cnpj' => '11222333000181', 'icp_brand' => false]])->assertSessionHasNoErrors();
        $this->assertFalse(SealService::showBrand());
    }
}
