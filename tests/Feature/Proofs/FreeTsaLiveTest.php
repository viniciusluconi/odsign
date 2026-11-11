<?php

namespace Tests\Feature\Proofs;

use App\Services\Proofs\Seal\DevPki;
use App\Services\Proofs\Timestamp\FreeTsa;
use GuzzleHttp\Client;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Demonstração com a FreeTSA real (rede): só roda com FREETSA_LIVE=1. Conclui um envelope fictício, pede o
 * carimbo de verdade a freetsa.org (validado contra a raiz e o certificado oficiais guardados no repositório),
 * sela o comprovante com a credencial de DESENVOLVIMENTO e grava os arquivos em FREETSA_LIVE_OUT para a
 * verificação independente com o openssl. Faz uma única requisição à FreeTSA.
 */
class FreeTsaLiveTest extends TestCase
{
    use InteractsWithProofs;

    public function test_real_freetsa_timestamp_and_dev_seal_end_to_end(): void
    {
        if (! getenv('FREETSA_LIVE')) {
            $this->markTestSkipped('Demonstração com a FreeTSA real: rode com FREETSA_LIVE=1.');
        }
        $this->setUpProofs(fakeHttp: false);
        config(['proofs.freetsa.ca_file' => resource_path('certs/freetsa/cacert.pem'), 'proofs.freetsa.tsa_cert' => resource_path('certs/freetsa/tsa.crt'), 'proofs.freetsa.min_interval_ms' => 1000]);
        Http::fake([
            FreeTsa::url() => function ($request) {
                $this->tsaCalls++;
                $res = (new Client(['timeout' => 20]))->post(FreeTsa::url(), ['body' => $request->body(), 'headers' => ['Content-Type' => 'application/timestamp-query']]);

                return Http::response((string) $res->getBody(), $res->getStatusCode(), ['Content-Type' => $res->getHeaderLine('Content-Type')]);
            },
            DevPki::HOST.'/*' => fn ($r) => Http::response((string) file_get_contents($this->pki(basename(parse_url($r->url(), PHP_URL_PATH))))),
        ]);
        $this->enableProofIntegrations();
        $env = $this->completedEnvelope();

        $ts = $env->proof('timestamp');
        $seal = $env->proof('seal');
        $this->assertSame('issued', $ts->status, (string) $ts->last_error);
        $this->assertSame('issued', $seal->status, (string) $seal->last_error);
        $this->assertSame(1, $this->tsaCalls);
        $this->assertStringContainsString('Free TSA', (string) $ts->meta('tsa_name'));

        $out = getenv('FREETSA_LIVE_OUT') ?: sys_get_temp_dir().'/odsign-freetsa-live';
        @mkdir($out, 0700, true);
        $this->actingAs($env->sender);
        foreach (['final' => 'contrato.pdf', 'certificate' => 'comprovante-selado.pdf', 'timestamp' => 'contrato.pdf.tsr', 'package' => 'pacote.zip'] as $kind => $name) {
            file_put_contents("{$out}/{$name}", $this->get(route('envelopes.download', [$env, $kind]))->assertOk()->getContent());
        }
        copy($this->pki('root.crt'), "{$out}/dev-root.crt");
        file_put_contents("{$out}/registro.json", json_encode([
            'envelope_id' => strtoupper($env->id),
            'final_sha256' => $env->final_sha256,
            'timestamp' => ['gen_time' => $ts->meta('gen_time'), 'serial' => $ts->meta('serial'), 'policy' => $ts->meta('policy'), 'tsa' => $ts->meta('tsa_name')],
            'seal' => ['sha256' => $seal->sha256, 'subject' => $seal->meta('subject_name'), 'development' => $seal->meta('development')],
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        fwrite(STDERR, "\nArquivos da demonstração em {$out}\n");
    }
}
