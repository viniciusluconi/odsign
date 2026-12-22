<?php

namespace Tests\Feature\Proofs;

use App\Models\Envelope;
use App\Models\Integration;
use App\Models\SealCertificate;
use App\Models\User;
use App\Services\Proofs\OpenSsl;
use App\Services\Proofs\Seal\DevPki;
use App\Services\Proofs\Timestamp\DigiCert;
use App\Services\Proofs\Timestamp\FreeTsa;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;

/**
 * Ambiente das provas nos testes: PKI FICTÍCIA de desenvolvimento (gerada uma vez por processo), TSA de
 * desenvolvimento respondendo no lugar da FreeTSA (openssl ts -reply sobre a requisição recebida) e LCR/AIA
 * servidas por HTTP simulado. A validação usa o mesmo código de produção; só as âncoras mudam.
 */
trait InteractsWithProofs
{
    protected static ?string $pkiDir = null;

    protected const PNG = 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==';

    protected int $tsaCalls = 0;

    protected bool $tsaDown = false;

    protected int $reserveCalls = 0;

    protected bool $reserveDown = false;

    /** @var array<string, array{0: string, 1: int}> arquivo da PKI fictícia => [corpo, status] servido no lugar */
    protected array $pkiOverrides = [];

    protected function pki(string $file = ''): string
    {
        if (! self::$pkiDir || ! is_file(self::$pkiDir.'/seal.p12')) {
            self::$pkiDir = sys_get_temp_dir().'/odsign-test-pki-'.getmypid();
            $dir = self::$pkiDir;
            register_shutdown_function(fn () => self::removeDir($dir));
            app(DevPki::class)->generate(self::$pkiDir, '11222333000181', 'senha-dev-123');
            @mkdir(self::$pkiDir.'/roots', 0700);
            copy(self::$pkiDir.'/root.crt', self::$pkiDir.'/roots/dev-root.crt');
        }

        return self::$pkiDir.($file ? "/{$file}" : '');
    }

    protected function setUpProofs(bool $fakeHttp = true): void
    {
        config([
            'proofs.seal.dev_roots_dir' => $this->pki('roots'),
            // Nos testes a "FreeTSA" é a TSA de desenvolvimento, sob a raiz fictícia.
            'proofs.freetsa.ca_file' => $this->pki('root.crt'),
            'proofs.freetsa.tsa_cert' => $this->pki('tsa.crt'),
            'proofs.freetsa.min_interval_ms' => 0,
            'proofs.digicert.ca_file' => $this->pki('root.crt'),
            'proofs.digicert.min_interval_ms' => 0,
            'queue.default' => 'sync',
        ]);
        if ($fakeHttp) {
            $this->fakeHttp();
        }
    }

    protected function fakeHttp(): void
    {
        Http::fake([
            FreeTsa::url() => function ($request) {
                $this->tsaCalls++;
                if ($this->tsaDown) {
                    return Http::failedConnection();
                }

                return Http::response(app(DevPki::class)->timestampReply($this->pki(), $request->body()), 200, ['Content-Type' => 'application/timestamp-reply']);
            },
            DigiCert::url() => function ($request) {
                $this->reserveCalls++;
                if ($this->reserveDown) {
                    return Http::response('', 503);
                }

                return Http::response(app(DevPki::class)->timestampReply($this->pki(), $request->body()), 200, ['Content-Type' => 'application/timestamp-reply']);
            },
            DevPki::HOST.'/*' => function ($request) {
                $file = basename((string) parse_url($request->url(), PHP_URL_PATH));
                [$body, $status] = $this->pkiOverrides[$file] ?? $this->pkiOverrides['*'] ?? [(string) @file_get_contents($this->pki($file)), 200];

                return Http::response($body, $status);
            },
        ]);
    }

    protected function enableProofIntegrations(bool $freetsa = true, bool $seal = true): User
    {
        $admin = User::factory()->superadmin()->create();
        Integration::updateOrCreate(['type' => 'freetsa'], ['active' => $freetsa, 'credentials' => []]);
        Integration::updateOrCreate(['type' => 'icp_seal'], ['active' => false, 'credentials' => ['operator_cnpj' => '11222333000181']]);
        if ($seal) {
            $this->withoutExceptionHandling();
            $res = $this->uploadSeal($admin);
            $this->withExceptionHandling();
            $res->assertSessionHasNoErrors();
            $this->assertNotNull(SealCertificate::current(), 'upload do selo: '.$res->status().' '.$res->headers->get('location').' '.json_encode(session('error')).json_encode(session('sealReport'), JSON_UNESCAPED_UNICODE));
            Integration::where('type', 'icp_seal')->update(['active' => true]);
        }

        return $admin;
    }

    protected function uploadSeal(User $admin, string $file = 'seal.p12', string $password = 'senha-dev-123')
    {
        $upload = new UploadedFile($this->pki($file), $file, 'application/x-pkcs12', null, true);

        return $this->actingAs($admin)->post(route('superadmin.integrations.seal.store'), ['certificate' => $upload, 'password' => $password]);
    }

    /** Envelope com um signatário, enviado e assinado até a conclusão. */
    protected function completedEnvelope(?User $sender = null): Envelope
    {
        $sender ??= User::factory()->create();
        $this->actingAs($sender)->post(route('envelopes.store'))->assertRedirect();
        $env = Envelope::latest()->latest('id')->first(); // dois no mesmo segundo: o id decide
        $this->postJson(route('documents.store', $env), ['files' => [$this->fixturePdf()]])->assertOk();
        $this->put(route('envelopes.update', $env), [
            'subject' => 'Contrato de teste das provas',
            'recipients' => [['type' => 'signer', 'name' => 'Pessoa Fictícia', 'email' => 'ficticia@teste.test', 'routing_order' => 1]],
        ])->assertSessionHasNoErrors();
        $env->refresh()->load(['documents', 'recipients']);
        $r = $env->recipients->first();
        $this->syncFields($env, [
            ['document_id' => $env->documents->first()->id, 'recipient_id' => $r->id, 'type' => 'signature', 'page' => 1, 'x' => 72, 'y' => 560, 'width' => 140, 'height' => 44],
        ]);
        $this->post(route('envelopes.send', $env))->assertRedirect();
        auth()->logout();
        $t = $r->fresh()->issueToken();
        $this->get(route('signing.show', $t))->assertOk();
        $this->post(route('signing.consent', $t));
        $this->postJson(route('signing.adopt', $t), ['type' => 'draw', 'full_name' => 'Pessoa Fictícia', 'initials' => 'PF', 'signature' => self::PNG, 'initials_image' => self::PNG])->assertOk();
        $this->post(route('signing.finish', $t))->assertRedirect();

        return $env->fresh(['proofs', 'recipients']);
    }

    /** Diretório temporário do teste, apagado no fim do processo. */
    protected function scratchDir(): string
    {
        $dir = sys_get_temp_dir().'/odsign-proof-'.uniqid();
        mkdir($dir, 0700);
        register_shutdown_function(fn () => self::removeDir($dir));

        return $dir;
    }

    protected static function removeDir(string $dir): void
    {
        foreach (glob($dir.'/{,.}[!.,!..]*', GLOB_BRACE) ?: [] as $f) {
            is_dir($f) ? self::removeDir($f) : @unlink($f);
        }
        @rmdir($dir);
    }

    protected function openssl(array $args): array
    {
        return app(OpenSsl::class)->run($args);
    }
}
