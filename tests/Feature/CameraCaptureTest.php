<?php

namespace Tests\Feature;

use App\Models\AuditEvent;
use App\Models\Envelope;
use App\Models\IdentityDocument;
use App\Models\Recipient;
use App\Models\RecipientAttachment;
use App\Models\User;
use App\Services\Identity\FaceDetector;
use App\Services\SignerAttachments;
use App\Services\SigningService;
use App\Services\Storage\DocumentStorage;
use GdImage;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Defer\DeferredCallbackCollection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Process;
use Illuminate\Testing\TestResponse;
use Illuminate\Validation\ValidationException;
use Tests\Concerns\SendsEnvelopes;
use Tests\TestCase;

/**
 * Câmera do documento pessoal e da selfie com documento: quem faz o que a tela pede nunca fica preso, com qualquer tom de
 * pele, documento ou aparelho; e o que não é documento nem rosto continua voltando, por mais que a pessoa insista. As fotos
 * de tests/Fixtures/camera são desenhadas (documentos e rostos fictícios) e recortadas como a página recorta.
 */
class CameraCaptureTest extends TestCase
{
    use SendsEnvelopes;

    protected const PNG = 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+M8AAAMBAQAY3Y2wAAAAAElFTkSuQmCC';

    /** Molduras do rosto e do documento nas selfies de tests/Fixtures/camera, em frações da foto. */
    protected const GUIDES = ['face' => [0.07, 0.097, 0.48, 0.806], 'card' => [0.57, 0.43, 0.4, 0.334]];

    protected function setUp(): void
    {
        parent::setUp();
        Process::fake(['*' => Process::result('', '', 127)]); // sem o OCR, que é só um extra da selfie
        Cache::forget('identity.tesseract.available');
    }

    /** Envelope de uma pessoa, com o termo já aceito. @return array{0: Envelope, 1: Recipient, 2: string} */
    protected function link(string $method, array $person = []): array
    {
        $envelope = $this->sent(User::factory()->create(), [$this->person('Maria Teste', 'maria@teste.test', null, ['auth_method' => $method, 'auth_methods' => [$method]] + $person)]);
        $recipient = $envelope->recipients->first();
        $token = $recipient->issueToken();
        auth()->logout();
        $this->post(route('signing.consent', $token));

        return [$envelope, $recipient->fresh(), $token];
    }

    protected function image(string $name): GdImage
    {
        return imagecreatefromjpeg(base_path("tests/Fixtures/camera/{$name}.jpg"));
    }

    protected function jpeg(GdImage $img): string
    {
        ob_start();
        imagejpeg($img, null, 90);

        return (string) ob_get_clean();
    }

    /** Cartão claro, com linhas de texto, sobre a mesa escura. */
    protected function card(int $ink = 30): GdImage
    {
        $img = imagecreatetruecolor(600, 378);
        imagefill($img, 0, 0, imagecolorallocate($img, 40, 38, 36));
        imagefilledrectangle($img, 27, 17, 572, 360, imagecolorallocate($img, 214, 232, 214));
        for ($y = 50; $y < 330; $y += 24) {
            for ($x = 50; $x < 540; $x += 14 + ($x * $y) % 9) {
                imagefilledrectangle($img, $x, $y, $x + 7, $y + 10, imagecolorallocate($img, $ink, $ink, $ink));
            }
        }

        return $img;
    }

    protected function send(string $token, string $side, GdImage $photo, array $meta = [], string $type = 'rg'): TestResponse
    {
        return $this->post(route('signing.identity.store', $token), [
            'side' => $side, 'document_type' => $type, 'image' => UploadedFile::fake()->createWithContent('foto.jpg', $this->jpeg($photo)),
            'meta' => json_encode($meta + ['source' => 'camera'] + ($side === 'selfie' ? ['guides' => self::GUIDES] : [])),
        ], ['Accept' => 'application/json']);
    }

    // ---------------------------------------------------------------- selfie com documento

    public function test_face_search_leaves_no_php_warnings(): void
    {
        $warnings = [];
        set_error_handler(function (int $level, string $message) use (&$warnings) {
            $warnings[] = $message;

            return true;
        });
        try {
            $faces = app(FaceDetector::class)->detect($this->image('selfie_pele_clara'));
        } finally {
            restore_error_handler();
        }
        $this->assertCount(1, $faces);
        $this->assertSame([], $warnings);
    }

    // ---------------------------------------------------------------- a prova não muda depois de assinar

    /** Enquanto um arquivo desta pasta é gravado (a foto em conferência, o documento subindo), acontece $meanwhile em outro aparelho. */
    protected function whileSaving(string $folder, \Closure $meanwhile): void
    {
        $storage = new class($folder, $meanwhile) extends DocumentStorage
        {
            public function __construct(protected string $folder, protected ?\Closure $meanwhile) {}

            public function put(string $path, string $contents): string
            {
                if ($this->meanwhile && str_contains($path, "/{$this->folder}/")) {
                    [$run, $this->meanwhile] = [$this->meanwhile, null];
                    $run();
                }

                return parent::put($path, $contents);
            }
        };
        $this->app->instance(DocumentStorage::class, $storage);
    }

    /** @return list<string> arquivos guardados do envelope nesta pasta */
    protected function files(Envelope $e, string $folder): array
    {
        return app(DocumentStorage::class)->disk()->allFiles("envelopes/{$e->account_id}/{$e->id}/{$folder}");
    }

    public function test_photo_being_checked_when_the_person_signs_elsewhere_does_not_replace_the_signed_one(): void
    {
        [$e, $r, $token] = $this->link('document');
        foreach (['front', 'back'] as $side) {
            $this->send($token, $side, $this->card())->assertJson(['accepted' => true]);
        }
        $signed = IdentityDocument::orderBy('id')->pluck('sha256', 'path')->all();

        $this->whileSaving('identity', function () use ($r) {
            app(SigningService::class)->finish(Recipient::find($r->id));
            app(DeferredCallbackCollection::class)->invoke(); // a conclusão sai logo depois da resposta
        });
        $this->send($token, 'front', $this->card(60))->assertStatus(422)->assertJsonPath('errors.envelope.0', 'Este documento não está disponível para assinatura.');

        $this->assertSame('completed', $e->fresh()->status);
        $this->assertSame($signed, IdentityDocument::orderBy('id')->pluck('sha256', 'path')->all());
        $this->assertEqualsCanonicalizing(array_keys($signed), $this->files($e, 'identity'), 'a foto nova não fica guardada e a da assinatura não é apagada');
        $this->assertSame(['signed', 'completed'], AuditEvent::where('envelope_id', $e->id)->whereIn('action', ['identity_document_captured', 'signed', 'completed'])->orderBy('id')->pluck('action')->slice(2)->values()->all());
    }

    public function test_no_photo_file_or_drawing_enters_an_envelope_voided_meanwhile(): void
    {
        $void = fn (Envelope $e) => fn () => Envelope::whereKey($e->id)->update(['status' => 'voided']);

        [$e, , $token] = $this->link('selfie');
        $this->whileSaving('identity', $void($e));
        $this->send($token, 'selfie', $this->image('selfie_pele_clara'))->assertStatus(422)->assertJsonValidationErrors('envelope');
        $this->assertSame([0, []], [IdentityDocument::count(), $this->files($e, 'identity')]);

        [$e, $r, $token] = $this->link('signature', ['attachment_requests' => [['id' => 'abcd1234', 'name' => 'Comprovante de residência', 'required' => false]]]);
        $this->whileSaving('attachments', $void($e));
        $this->post(route('signing.attachments.store', $token), ['request_id' => 'abcd1234', 'file' => $this->fixturePdf()], ['Accept' => 'application/json'])->assertStatus(422)->assertJsonValidationErrors('envelope');
        $this->assertSame([0, []], [RecipientAttachment::count(), $this->files($e, 'attachments')]);

        $e->update(['status' => 'sent']);
        $this->whileSaving('signatures', $void($e));
        $this->postJson(route('signing.adopt', $token), ['type' => 'draw', 'full_name' => 'Maria Teste', 'initials' => 'MT', 'signature' => self::PNG, 'initials_image' => self::PNG])->assertStatus(422)->assertJsonValidationErrors('envelope');
        $this->assertSame([null, []], [$r->fresh()->signature_path, $this->files($e, 'signatures')]);
    }

    public function test_file_sent_before_signing_cannot_be_removed_after_it(): void
    {
        [, $r, $token] = $this->link('link', ['attachment_requests' => [['id' => 'abcd1234', 'name' => 'Comprovante de residência', 'required' => true]]]);
        $this->post(route('signing.attachments.store', $token), ['request_id' => 'abcd1234', 'file' => $this->fixturePdf()], ['Accept' => 'application/json'])->assertOk();
        $file = RecipientAttachment::sole();
        $stale = Recipient::find($r->id); // a página do outro aparelho, aberta antes
        $this->post(route('signing.finish', $token))->assertSessionHasNoErrors();

        $this->assertThrows(fn () => app(SignerAttachments::class)->delete($stale, $file), ValidationException::class);
        $this->assertTrue(app(DocumentStorage::class)->exists($file->path));
        $this->assertSame(1, RecipientAttachment::count());
    }

    // ---------------------------------------------------------------- limites e trilha

    public function test_photo_and_cpf_limits_count_per_link_and_not_per_network(): void
    {
        [, , $token] = $this->link('document', ['require_tax_id' => true]);
        [, , $neighbor] = $this->link('document');
        foreach (range(1, 30) as $try) {
            $this->postJson(route('signing.identity.store', $token))->assertStatus(422);
        }
        $this->postJson(route('signing.identity.store', $token))->assertStatus(429);
        $this->postJson(route('signing.tax-id', $token), ['tax_id' => '529.982.247-25'])->assertOk();
        $this->send($neighbor, 'front', $this->card())->assertOk()->assertJson(['accepted' => true]);
    }

    public function test_trail_says_front_camera_only_when_it_was_and_the_type_as_informed(): void
    {
        foreach (['user' => 'câmera frontal do navegador', 'environment' => 'câmera do navegador'] as $facing => $camera) {
            [$e, $r, $token] = $this->link('selfie');
            $this->send($token, 'selfie', $this->image('selfie_pele_clara'), ['facing' => $facing], 'cnh')->assertJson(['accepted' => true, 'recognized' => 'CNH']);
            $this->post(route('signing.finish', $token))->assertSessionHasNoErrors();
            $texts = [
                AuditEvent::where('envelope_id', $e->id)->where('action', 'identity_document_captured')->value('description'),
                $r->fresh()->authEvidence(),
                view('pdf.certificate', ['envelope' => $e->fresh(), 'mode' => 'trail', 'completedAt' => now()])->render(),
            ];
            foreach ($texts as $text) {
                $this->assertStringContainsString("pela {$camera}", $text);
                $this->assertStringContainsString('tipo informado: CNH', $text);
                $this->assertSame($facing === 'user', str_contains($text, 'frontal'));
            }
            $this->assertSame($facing === 'user', str_contains($r->fresh()->methodLabel(), 'frontal'));
        }
    }

    // ---------------------------------------------------------------- a página (tests/Browser/camera.spec.ts confere na tela)

    public function test_every_capture_screen_keeps_a_way_out(): void
    {
        $read = fn (string $name) => (string) file_get_contents(resource_path("js/Components/Signing/{$name}.vue"));
        foreach (['IdDocumentCapture', 'SelfieCapture'] as $name) {
            // Depois da recusa, os botões ficam por cima dos controles da câmera, e no computador há o celular.
            $this->assertSame(1, preg_match('/<div[^>]*:class="\{ \'z-10\': rejection \}" aria-live="polite">(.*?)<!-- Verificando -->/s', $read($name), $m), $name);
            foreach (['Tentar de novo', 'Continuar no celular', 'pointer-events-auto'] as $needed) {
                $this->assertStringContainsString($needed, $m[1], $name);
            }
        }
        // A consulta do Continuar no celular passa por uma falha sem tirar o QR Code da tela.
        $this->assertMatchesRegularExpression('/onHttpException:.*429.*false/', $read('CaptureHandoff'));
        $this->assertStringContainsString('onNetworkError: () => false', $read('CaptureHandoff'));
        // Navegador sem câmera ou permissão negada: há o que fazer também no celular.
        foreach (['Copiar link', 'Safari', 'Chrome', 'Recarregar a página'] as $needed) {
            $this->assertStringContainsString($needed, $read('CameraErrorPanel'));
        }
    }
}
