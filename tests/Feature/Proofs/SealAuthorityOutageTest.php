<?php

namespace Tests\Feature\Proofs;

use App\Jobs\SealCompletionCertificate;
use App\Models\Envelope;
use App\Models\Integration;
use App\Models\SealCertificate;
use App\Models\User;
use App\Services\Proofs\Seal\DevPki;
use App\Services\Storage\DocumentStorage;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

/**
 * Falha passageira da autoridade certificadora (22/12/2026): lista de revogados vencida no cache é baixada de novo, a AC fora do ar
 * não impede o selo quando os certificados dela já estão guardados, e o que não dá para confirmar agora é tentado depois.
 */
class SealAuthorityOutageTest extends TestCase
{
    use InteractsWithProofs;

    protected const CRL = DevPki::HOST.'/inter.crl';

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpProofs();
    }

    /** LCR da AC fictícia que vence em $seconds (negativo: já vencida). */
    protected function crl(int $seconds): string
    {
        return app(DevPki::class)->crl($this->pki('inter.crt'), $this->pki('inter.key'), [], $seconds);
    }

    protected function downloads(string $url): int
    {
        return Http::recorded(fn ($request) => $request->url() === $url)->count();
    }

    protected function assertSealed(Envelope $env, string $why): void
    {
        $this->assertSame('issued', $env->proof('seal')->status, $why.': '.$env->proof('seal')->last_error);
        $this->assertStringContainsString('/ByteRange', app(DocumentStorage::class)->get($env->final_document_path), $why.': o documento assinado também');
    }

    public function test_a_list_that_expired_in_the_cache_is_downloaded_again(): void
    {
        $this->enableProofIntegrations(freetsa: false);
        $sender = User::factory()->create();
        $this->assertSealed($this->completedEnvelope($sender), 'com a lista valendo');
        $before = $this->downloads(self::CRL);
        $this->assertSealed($this->completedEnvelope($sender), 'com a mesma lista, do cache');
        $this->assertSame($before, $this->downloads(self::CRL));

        Cache::put('proofs:seal:crl:'.hash('sha256', self::CRL), base64_encode($this->crl(-60)), 3600);
        $this->assertSealed($this->completedEnvelope($sender), 'com a do cache vencida e a nova já publicada');
        $this->assertSame($before + 1, $this->downloads(self::CRL));
    }

    /** A lista só fica no cache até a hora em que ela mesma vence. */
    public function test_a_list_is_never_kept_after_its_own_expiry(): void
    {
        $this->pkiOverrides['inter.crl'] = [$this->crl(600), 200];
        $this->enableProofIntegrations(freetsa: false);
        $sender = User::factory()->create();
        $this->assertSealed($this->completedEnvelope($sender), 'dentro do prazo da lista');
        $before = $this->downloads(self::CRL);
        $this->travel(9)->minutes();
        $this->completedEnvelope($sender);
        $this->assertSame($before, $this->downloads(self::CRL));
        $this->travel(2)->minutes();
        $this->completedEnvelope($sender);
        $this->assertSame($before + 1, $this->downloads(self::CRL));
    }

    /** A lista vale por dias: fora do ar ou com uma página de manutenção no lugar dela, a última baixada continua servindo. */
    #[TestWith(['', 503])]
    #[TestWith(['<html><body>Em manutenção</body></html>', 200])]
    public function test_the_last_list_is_used_while_it_is_valid(string $body, int $status): void
    {
        $this->pkiOverrides['inter.crl'] = [$this->crl(7 * 86400), 200];
        $this->enableProofIntegrations(freetsa: false);
        $sender = User::factory()->create();
        $this->assertSealed($this->completedEnvelope($sender), 'com a autoridade no ar');

        $this->pkiOverrides['inter.crl'] = [$body, $status];
        $this->travel(3)->hours();
        $before = $this->downloads(self::CRL);
        $this->assertSealed($this->completedEnvelope($sender), 'com a autoridade fora do ar');
        $this->assertSame($before + 1, $this->downloads(self::CRL), 'uma tentativa só, e não uma a cada uso');

        // Sem nenhuma lista guardada, a página de manutenção não fica no lugar dela: o selo sai assim que ela volta.
        Cache::flush();
        $seal = $this->completedEnvelope($sender)->proof('seal');
        $this->assertSame('pending', $seal->status);
        $this->pkiOverrides['inter.crl'] = [$this->crl(7 * 86400), 200];
        SealCompletionCertificate::dispatchSync($seal->id);
        $this->assertSame('issued', $seal->fresh()->status, (string) $seal->fresh()->last_error);
    }

    public function test_while_the_authority_does_not_publish_the_new_list_the_seal_waits(): void
    {
        $this->enableProofIntegrations(freetsa: false);
        Cache::flush();
        $this->pkiOverrides['inter.crl'] = [$this->crl(-60), 200];
        $env = $this->completedEnvelope(User::factory()->create());
        $seal = $env->proof('seal');
        $this->assertSame(['completed', 'pending'], [$env->status, $seal->status], 'o envelope conclui, e o selo é tentado de novo');
        $this->assertNotNull($seal->next_attempt_at);
        $this->assertStringContainsString('A LCR está vencida', $seal->last_error);

        $this->pkiOverrides = [];
        SealCompletionCertificate::dispatchSync($seal->id);
        $this->assertSame('issued', $seal->fresh()->status);
    }

    /** Certificado exportado sem a cadeia: a AC conferida na instalação fica guardada, e a selagem não depende do repositório dela. */
    public function test_the_chain_checked_at_the_installation_is_used_when_the_authority_is_down(): void
    {
        $admin = $this->enableProofIntegrations(freetsa: false, seal: false);
        $dir = $this->pki();
        $this->assertSame(0, $this->openssl(['pkcs12', '-export', '-inkey', "{$dir}/seal.key", '-in', "{$dir}/seal.crt", '-passout', 'pass:senha-dev-123', '-out', "{$dir}/sem-cadeia.p12"])['code']);
        $this->uploadSeal($admin, 'sem-cadeia.p12')->assertSessionHasNoErrors();
        Integration::where('type', 'icp_seal')->update(['active' => true]);
        Cache::flush();
        $this->pkiOverrides = ['inter.crt' => ['', 503]];
        $sender = User::factory()->create();
        $this->assertSealed($this->completedEnvelope($sender), 'repositório da AC fora do ar');

        // Certificado instalado antes de a cadeia ser guardada: falha passageira, com o motivo certo.
        SealCertificate::current()->forceFill(['chain_pem' => null])->save();
        $seal = $this->completedEnvelope($sender)->proof('seal');
        $this->assertSame('pending', $seal->status);
        $this->assertStringContainsString('Não foi possível baixar o certificado da AC emissora', $seal->last_error);
        $this->pkiOverrides = [];
        SealCompletionCertificate::dispatchSync($seal->id);
        $this->assertSame('issued', $seal->fresh()->status);
    }
}
