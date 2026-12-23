<?php

namespace Tests\Feature;

use App\Models\AuditEvent;
use App\Models\Envelope;
use App\Models\IdentityDocument;
use App\Models\Recipient;
use App\Models\RecipientAttachment;
use App\Models\User;
use App\Services\Identity\FaceDetector;
use App\Services\Identity\IdDocumentService;
use App\Services\Identity\ImageAnalyzer;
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
use PHPUnit\Framework\Attributes\TestWith;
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

    /** A mesma cena com $part da luz. */
    protected function dim(GdImage $img, float $part): GdImage
    {
        imagecopymerge($img, imagecreatetruecolor(imagesx($img), imagesy($img)), 0, 0, 0, 0, imagesx($img), imagesy($img), (int) round(100 * (1 - $part)));

        return $img;
    }

    /** Fora de foco. O borrado sai na foto reduzida a um terço: no tamanho inteiro, o GD levaria segundos. */
    protected function blurred(GdImage $img): GdImage
    {
        [$w, $h] = [imagesx($img), imagesy($img)];
        $small = imagescale($img, intdiv($w, 3), intdiv($h, 3), IMG_BILINEAR_FIXED);
        imagefilter($small, IMG_FILTER_GAUSSIAN_BLUR);
        imagefilter($small, IMG_FILTER_GAUSSIAN_BLUR);

        return imagescale($small, $w, $h, IMG_BILINEAR_FIXED);
    }

    protected function jpeg(GdImage $img): string
    {
        ob_start();
        imagejpeg($img, null, 90);

        return (string) ob_get_clean();
    }

    /** O que não é documento, no tamanho do recorte: a luz de cada ponto sai de $light(x, y). */
    protected function scene(\Closure $light, int $w = 480, int $h = 302): GdImage
    {
        mt_srand(3);
        $img = imagecreatetruecolor($w, $h);
        for ($y = 0; $y < $h; $y++) {
            for ($x = 0; $x < $w; $x++) {
                $v = (int) max(0, min(255, $light($x, $y) + mt_rand(-2, 2)));
                imagesetpixel($img, $x, $y, ($v << 16) | ($v << 8) | $v);
            }
        }

        return $img;
    }

    /** @return array<string, GdImage> */
    protected function empties(): array
    {
        return [
            'parede lisa' => $this->scene(fn ($x, $y) => 205 + $x / 40),
            'mesa de madeira' => $this->scene(fn ($x, $y) => 170 + 9 * sin($y / 4 + 2 * sin($x / 90)) + 5 * sin($y / 11 + $x / 200)),
            'toalha de tecido' => $this->scene(fn ($x, $y) => 95 + 6 * sin($x / 1.3) + 6 * sin($y / 1.3)),
            'luz forte na mesa' => $this->scene(fn ($x, $y) => 70 + 170 * exp(-(($x - 200) ** 2 / 9000 + ($y - 130) ** 2 / 4000))),
            'foto preta' => $this->scene(fn () => 5),
        ];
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

    /** Envia a mesma foto até ser aceita, no máximo $times vezes. @return list<string> o motivo de cada recusa, ou "aceita" */
    protected function insist(string $token, string $side, GdImage $photo, int $times): array
    {
        $answers = [];
        while (count($answers) < $times && end($answers) !== 'aceita') {
            $res = $this->send($token, $side, $photo)->assertOk();
            $answers[] = $res->json('accepted') ? 'aceita' : $res->json('reason');
        }

        return $answers;
    }

    // ---------------------------------------------------------------- documento pessoal

    public function test_document_with_text_close_to_its_border_is_found_as_in_the_green_frame(): void
    {
        [, , $token] = $this->link('document');
        $this->assertSame(['aceita'], $this->insist($token, 'front', $this->image('rg_aberto_madeira_clara'), 1));
    }

    public function test_worn_document_passes_after_two_refusals_of_the_same_side(): void
    {
        [, $r, $token] = $this->link('document');
        $worn = $this->image('rg_gasto_mesa_branca');
        $this->assertSame('Não encontramos um documento na foto. Encaixe o documento inteiro na moldura e tente de novo.', $this->send($token, 'front', $worn)->json('message'));
        $this->assertSame(['no_document', 'aceita'], $this->insist($token, 'front', $worn, 4));
        $this->assertNull(Cache::get("identity-shape:{$r->id}:front"), 'a conta zera com a foto aceita');
        $this->assertSame(['no_document', 'no_document', 'aceita'], $this->insist($token, 'back', $worn, 4), 'cada lado tem a própria conta');
    }

    /** Aberto e em pé, o RG ou o passaporte ocupa só o meio da moldura deitada, e a mesa branca esconde as bordas dele. */
    #[TestWith(['rg_aberto_mesa_branca'])]
    #[TestWith(['passaporte_aberto_papel'])]
    public function test_open_document_on_a_white_table_passes_after_two_refusals(string $photo): void
    {
        [, , $token] = $this->link('document');
        $this->assertSame(['no_document', 'no_document', 'aceita'], $this->insist($token, 'front', $this->image($photo), 4));
    }

    public function test_what_is_not_a_document_is_refused_however_much_the_person_insists(): void
    {
        foreach ($this->empties() as $what => $photo) {
            [, , $token] = $this->link('document');
            $this->assertNotContains('aceita', $this->insist($token, 'front', $photo, 4), $what);
        }
        $this->assertSame(0, IdentityDocument::count());
    }

    public function test_dark_document_in_good_light_is_not_a_dark_photo(): void
    {
        [, , $token] = $this->link('document');
        $this->assertSame(['aceita'], $this->insist($token, 'back', $this->image('capa_passaporte'), 1));
        $this->assertSame(['aceita'], $this->insist($token, 'back', $this->dim($this->image('capa_passaporte'), 0.7), 1));

        // Sem luz de verdade, volta sempre: o documento claro e o escuro.
        foreach (['capa_passaporte' => 0.4, 'rg_aberto_madeira_clara' => 0.17] as $name => $light) {
            $this->assertSame(['dark', 'dark', 'dark'], $this->insist($token, 'front', $this->dim($this->image($name), $light), 3), $name);
        }
    }

    // ---------------------------------------------------------------- selfie com documento

    public function test_the_same_light_is_enough_for_every_skin_tone(): void
    {
        foreach (['selfie_pele_clara', 'selfie_pele_escura', 'selfie_pele_mais_escura'] as $name) {
            foreach (['luz normal' => 1.0, 'meia luz' => 0.5] as $scene => $light) {
                [, , $token] = $this->link('selfie');
                $this->assertSame(['aceita'], $this->insist($token, 'selfie', $this->dim($this->image($name), $light), 1), "{$name}, {$scene}");
            }
            [, , $token] = $this->link('selfie');
            $this->assertSame(['dark', 'dark', 'dark'], $this->insist($token, 'selfie', $this->dim($this->image($name), 0.17), 3), "{$name}, quarto escuro");
        }
    }

    public function test_soft_focus_selfie_passes_after_two_refusals_but_never_without_a_face(): void
    {
        $soft = $this->blurred($this->image('selfie_pele_clara'));
        [, , $token] = $this->link('selfie');
        $this->assertSame('A foto ficou tremida ou fora de foco. Segure o celular firme e tente de novo.', $this->send($token, 'selfie', $soft)->json('message'));
        $this->assertSame(['blur', 'aceita'], $this->insist($token, 'selfie', $soft, 4));

        // Sem o rosto (a parede no lugar dele), a foto volta sempre, nítida ou não, com muita ou pouca luz.
        foreach (['nítida' => fn ($i) => $i, 'borrada' => fn ($i) => $this->blurred($i), 'meia luz' => fn ($i) => $this->dim($i, 0.5)] as $what => $edit) {
            $faceless = $this->image('selfie_pele_clara');
            imagefilledrectangle($faceless, 0, 0, 325, imagesy($faceless), imagecolorat($faceless, 4, 4));
            [, , $token] = $this->link('selfie');
            $this->assertNotContains('aceita', $this->insist($token, 'selfie', $edit($faceless), 4), $what);
        }
    }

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

    // ---------------------------------------------------------------- câmera do WhatsApp

    /** @return array{accepted: bool, reason?: string} */
    protected function fromWhatsApp(Recipient $r, string $bytes): array
    {
        return app(IdDocumentService::class)->captureBytes($r, 'front', 'rg', $bytes, ['source' => 'whatsapp'], ['ip' => null, 'user_agent' => 'WhatsApp']);
    }

    public function test_whole_whatsapp_photo_is_accepted_with_the_document_in_the_middle_and_refused_without_one(): void
    {
        [, $r] = $this->link('document');
        $this->assertTrue($this->fromWhatsApp($r, $this->jpeg($this->image('whatsapp_rg_mesa_branca')))['accepted']);
        foreach ($this->empties() as $what => $photo) {
            [, $r] = $this->link('document');
            foreach (range(1, 4) as $try) {
                $this->assertFalse($this->fromWhatsApp($r, $this->jpeg($photo))['accepted'], "{$what}, tentativa {$try}");
            }
        }
    }

    public function test_photo_recorded_on_its_side_is_stored_upright(): void
    {
        [, $r] = $this->link('document');
        // Como a câmera do celular grava a foto em pé: os pontos deitados e o giro nos metadados (EXIF).
        $lying = $this->jpeg(imagerotate($this->image('whatsapp_rg_mesa_branca'), 90, 0));
        $exif = "Exif\0\0MM\x00\x2A".pack('N', 8).pack('n', 1).pack('nnN', 0x0112, 3, 1).pack('nn', 6, 0).pack('N', 0);
        $this->assertTrue($this->fromWhatsApp($r, substr($lying, 0, 2)."\xFF\xE1".pack('n', strlen($exif) + 2).$exif.substr($lying, 2))['accepted']);
        $photo = IdentityDocument::sole();
        $this->assertSame([600, 800], [$photo->width, $photo->height]);
    }

    public function test_photo_from_the_page_is_always_from_the_browser_camera(): void
    {
        [, , $token] = $this->link('document');
        $this->send($token, 'front', $this->card(), ['source' => 'whatsapp'])->assertJson(['accepted' => true]);
        $this->assertSame('câmera do navegador', IdentityDocument::sole()->cameraLabel());
        $this->send($token, 'back', $this->image('whatsapp_rg_mesa_branca'), ['source' => 'whatsapp'])->assertJson(['reason' => 'no_document']);

        [, , $token] = $this->link('selfie');
        $this->send($token, 'selfie', $this->image('selfie_pele_clara'), ['source' => 'whatsapp', 'facing' => 'user'])->assertJson(['accepted' => true]);
        $this->assertSame('câmera frontal do navegador', IdentityDocument::where('side', 'selfie')->sole()->cameraLabel());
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

    /** Número de um limite escrito na página ("minLight: 52" ou "const MIN_SIDE = 380"). */
    protected function onPage(string $file, string $name): float
    {
        $this->assertSame(1, preg_match('/\b'.$name.'(?::| =) ([\d.]+)/', (string) file_get_contents(resource_path("js/lib/{$file}.ts")), $m), "{$file}.ts: {$name}");

        return (float) $m[1];
    }

    public function test_green_frame_asks_for_a_little_more_than_the_server(): void
    {
        $this->assertGreaterThan(IdDocumentService::LIGHT_MIN, $this->onPage('idCapture', 'minLight'));
        $this->assertGreaterThan(IdDocumentService::FILL_COVERAGE, $this->onPage('idCapture', 'fillCoverage'));
        $this->assertGreaterThanOrEqual(IdDocumentService::FILL_DENSITY, $this->onPage('idCapture', 'fillDensity'));
        $this->assertLessThan(IdDocumentService::BLUR_MAX, $this->onPage('idCapture', 'maxBlur'));
        $this->assertGreaterThan(ImageAnalyzer::TOLERANT[1], $this->onPage('idCapture', 'SHOT_PEAK'));
        $this->assertGreaterThan(IdDocumentService::SELFIE_FACE_LIGHT_MIN, $this->onPage('selfieCapture', 'faceDark'));
        $this->assertGreaterThan(IdDocumentService::SELFIE_SHARPNESS_MIN, $this->onPage('selfieCapture', 'minSharpness'));
        $this->assertLessThan(IdDocumentService::SELFIE_BLUR_MAX, $this->onPage('selfieCapture', 'maxBlur'));
        $this->assertGreaterThan(IdDocumentService::CARD_MIN_SCORE, $this->onPage('selfieCapture', 'cardScore'));
        $this->assertGreaterThan(IdDocumentService::SELFIE_MIN_SIDE, $this->onPage('selfieCapture', 'MIN_SIDE'));
        // O mesmo recorte, do mesmo jeito.
        $this->assertSame((float) IdDocumentService::SELFIE_FACE_IN_CARD, $this->onPage('selfieCapture', 'FACE_IN_CARD'));
        $this->assertSame((float) ImageAnalyzer::WIDTH, $this->onPage('idCapture', 'SHOT_WIDTH'));
        $this->assertStringContainsString('const BANDS = ['.implode(', ', ImageAnalyzer::BANDS).'];', (string) file_get_contents(resource_path('js/lib/idCapture.ts')));
    }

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
        // A câmera não espera o detector de rosto baixar.
        $this->assertStringNotContainsString('Promise.all([openCamera', $read('SelfieCapture'));
        // A consulta do Continuar no celular passa por uma falha sem tirar o QR Code da tela.
        $this->assertMatchesRegularExpression('/onHttpException:.*429.*false/', $read('CaptureHandoff'));
        $this->assertStringContainsString('onNetworkError: () => false', $read('CaptureHandoff'));
        // Navegador sem câmera ou permissão negada: há o que fazer também no celular.
        foreach (['Copiar link', 'Safari', 'Chrome', 'Recarregar a página'] as $needed) {
            $this->assertStringContainsString($needed, $read('CameraErrorPanel'));
        }
    }
}
