<?php

namespace Tests\Feature;

use App\Services\Identity\FaceDetector;
use GdImage;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Process;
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

    protected function setUp(): void
    {
        parent::setUp();
        Process::fake(['*' => Process::result('', '', 127)]); // sem o OCR, que é só um extra da selfie
        Cache::forget('identity.tesseract.available');
    }

    protected function image(string $name): GdImage
    {
        return imagecreatefromjpeg(base_path("tests/Fixtures/camera/{$name}.jpg"));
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
    }
}
