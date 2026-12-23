<?php

namespace Tests\Feature;

use App\Models\Recipient;
use App\Models\User;
use App\Models\UserSignature;
use App\Services\Identity\IdDocumentService;
use App\Support\Avatar;
use App\Support\Raster;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\SendsEnvelopes;
use Tests\TestCase;

/**
 * Imagens enviadas: as medidas são conferidas antes de abrir, em todo lugar em que o servidor abre uma imagem. As fotos de
 * qualquer celular, as telas de densidade alta e os nomes longos continuam entrando.
 */
class UploadedImagesTest extends TestCase
{
    use SendsEnvelopes;

    /** PNG de $w × $h todo igual, montado em pedaços (12.000 × 12.000 pixels de 1 bit cabem em 17 KB). */
    protected function png(int $w, int $h, int $bits = 1, int $type = 0): string
    {
        $chunk = fn (string $name, string $data) => pack('N', strlen($data)).$name.$data.pack('N', crc32($name.$data));
        $z = deflate_init(ZLIB_ENCODING_DEFLATE);
        $row = "\0".str_repeat("\0", intdiv($w * $bits * [0 => 1, 2 => 3, 6 => 4][$type] + 7, 8));
        $data = '';
        for ($i = 0; $i < $h; $i++) {
            $data .= deflate_add($z, $row, ZLIB_NO_FLUSH);
        }

        return "\x89PNG\r\n\x1a\n".$chunk('IHDR', pack('NNCCCCC', $w, $h, $bits, $type, 0, 0, 0)).$chunk('IDAT', $data.deflate_add($z, '', ZLIB_FINISH)).$chunk('IEND', '');
    }

    /** JPEG com as medidas da câmera no cabeçalho: o servidor não abre a foto, então o conteúdo não importa. */
    protected function photo(int $w, int $h): string
    {
        ob_start();
        imagejpeg(imagecreatetruecolor(64, 48));
        $jpeg = (string) ob_get_clean();
        $sof = strpos($jpeg, "\xFF\xC0");

        return substr_replace($jpeg, pack('nn', $h, $w), $sof + 5, 4);
    }

    /** Traço sobre fundo transparente, como o quadro da assinatura manda. */
    protected function drawing(int $w, int $h): string
    {
        $img = imagecreatetruecolor($w, $h);
        imagealphablending($img, false);
        imagefill($img, 0, 0, imagecolorallocatealpha($img, 0, 0, 0, 127));
        imagefilledrectangle($img, intdiv($w, 4), intdiv($h, 3), intdiv($w * 3, 4), intdiv($h * 2, 3), imagecolorallocatealpha($img, 14, 19, 47, 0));

        return Raster::png($img);
    }

    protected function upload(string $bytes, string $name): UploadedFile
    {
        $path = (string) tempnam(sys_get_temp_dir(), 'img');
        file_put_contents($path, $bytes);

        return new UploadedFile($path, $name, null, null, true);
    }

    protected function uri(string $bytes): string
    {
        return 'data:image/png;base64,'.base64_encode($bytes);
    }

    /** @return array{0: Recipient, 1: string} quem assina na tela e o link */
    protected function signer(): array
    {
        $env = $this->sent(User::factory()->create(), [$this->person('Ana', 'ana@teste.test', null, ['auth_method' => 'signature', 'auth_methods' => ['signature']])]);

        return [$env->recipients->first(), $this->tokenFrom($this->mailsTo('ana@teste.test')->last())];
    }

    public function test_an_image_too_large_to_open_is_refused_wherever_the_server_opens_one(): void
    {
        $huge = $this->png(12000, 12000);
        $this->assertLessThan(20_000, strlen($huge));
        [$ana, $t] = $this->signer();
        $page = $this->openPage($t);
        $signature = ['type' => 'draw', 'full_name' => 'Ana', 'initials' => 'A'];
        $this->postJson(route('signing.adopt', $t), $signature + ['signature' => $this->uri($huge)], $page)->assertStatus(422)->assertJsonValidationErrors('signature');
        $this->postJson(route('signing.adopt', $t), $signature + ['signature' => $this->uri($this->drawing(300, 100)), 'initials_image' => $this->uri($huge)], $page)->assertStatus(422)->assertJsonValidationErrors('signature');
        $this->assertNull($ana->fresh()->signature_path);

        $user = User::factory()->create();
        $this->actingAs($user)->post(route('settings.signature.save'), $signature + ['signature' => $this->uri($huge)])->assertSessionHasErrors('signature');
        $this->assertSame(0, UserSignature::count());
        $this->post(route('settings.avatar.store'), ['avatar' => $this->upload($huge, 'eu.png')])->assertSessionHasErrors('avatar');
        $env = $this->draft($user);
        $this->postJson(route('documents.store', $env), ['files' => [$this->upload($huge, 'planta.png')]])->assertStatus(422)
            ->assertJsonPath('errors.files.0', 'Esta imagem tem resolução maior que a aceita. Salve-a menor ou em PDF e envie de novo.');
        $this->assertSame(1, $env->documents()->count());
        $this->assertSame('unreadable', app(IdDocumentService::class)->captureBytes($ana, 'front', 'cnh', $huge)['reason']);
        $this->assertSame('unreadable', app(IdDocumentService::class)->captureSelfie($ana, 'cnh', $this->upload($huge, 'selfie.png'))['reason']);
        // Uma coluna só, com poucos pixels: cada linha custa memória do mesmo jeito.
        $this->assertNull(Raster::open($this->png(1, 30000)));
    }

    public function test_the_signature_is_stored_reduced_and_transparent(): void
    {
        [$ana, $t] = $this->signer();
        // Quadro de 600 × 300 numa tela de densidade 3; e um nome de 150 letras digitado, que sai numa faixa comprida.
        foreach ([[1800, 900, 800, 400], [4600, 110, 800, 19], [500, 160, 500, 160]] as [$w, $h, $savedW, $savedH]) {
            $image = $this->uri($this->drawing($w, $h));
            $this->postJson(route('signing.adopt', $t), ['type' => 'draw', 'full_name' => 'Ana', 'initials' => 'A', 'signature' => $image, 'initials_image' => $image], $this->openPage($t))->assertOk();
            foreach ([$ana->refresh()->signature_path, $ana->initials_path] as $path) {
                $saved = imagecreatefromstring((string) Storage::disk('local')->get($path));
                $this->assertSame([$savedW, $savedH], [imagesx($saved), imagesy($saved)]);
                $this->assertSame(127, imagecolorsforindex($saved, imagecolorat($saved, 1, 1))['alpha'], 'o fundo continua transparente');
                $this->assertSame(['red' => 14, 'green' => 19, 'blue' => 47, 'alpha' => 0], imagecolorsforindex($saved, imagecolorat($saved, intdiv($savedW, 2), intdiv($savedH, 2))));
            }
        }
        $this->actingAs(User::factory()->create())->post(route('settings.signature.save'), ['type' => 'draw', 'full_name' => 'Bia', 'initials' => 'B', 'signature' => $this->uri($this->drawing(1800, 900))])->assertSessionHasNoErrors();
        $this->assertSame([800, 400], array_slice((array) getimagesizefromstring((string) Storage::disk('local')->get(UserSignature::sole()->signature_path)), 0, 2));
    }

    public function test_photos_of_any_phone_enter_as_documents(): void
    {
        $env = $this->draft(User::factory()->create());
        // 12, 48, 50 e 200 megapixels.
        foreach ([[4032, 3024], [8064, 6048], [6120, 8160], [16320, 12240]] as [$w, $h]) {
            $id = $this->postJson(route('documents.store', $env), ['files' => [$this->upload($this->photo($w, $h), 'foto.jpg')]])->assertOk()->json('documents.0.id');
            $this->assertStringContainsString("/Width {$w}", (string) Storage::disk('local')->get($env->documents()->findOrFail($id)->pdf_path));
        }
        foreach ([[8064, 6048], [8160, 6120]] as [$w, $h]) {
            $this->assertTrue(Raster::fits([$w, $h, IMAGETYPE_JPEG]), 'a foto de 48 ou 50 megapixels também abre no servidor');
        }
    }

    public function test_a_screenshot_with_transparency_enters_over_white_at_print_resolution(): void
    {
        $env = $this->draft(User::factory()->create());
        $id = $this->postJson(route('documents.store', $env), ['files' => [$this->upload($this->png(5120, 2880, 8, 6), 'tela.png')]])->assertOk()->json('documents.0.id');
        $pdf = (string) Storage::disk('local')->get($env->documents()->findOrFail($id)->pdf_path);
        $this->assertStringContainsString('/Width 2180', $pdf);
        $this->assertStringNotContainsString('/SMask', $pdf);
    }

    public function test_the_profile_photo_is_reduced_before_it_is_turned(): void
    {
        $img = imagecreatetruecolor(3000, 2000);
        imagefilledrectangle($img, 0, 0, 1499, 1999, 0xFF0000);
        ob_start();
        imagejpeg($img, null, 90);
        $jpeg = (string) ob_get_clean();
        // Orientação 6 (celular em pé): a metade esquerda da foto fica em cima.
        $tiff = "II*\0\x08\0\0\0\x01\0\x12\x01\x03\0\x01\0\0\0\x06\0\0\0\0\0\0\0";
        $exif = "\xFF\xE1".pack('n', strlen($tiff) + 8)."Exif\0\0".$tiff;
        $photo = imagecreatefromstring((string) Avatar::process($this->upload(substr_replace($jpeg, $exif, 2, 0), 'eu.jpg')));
        $this->assertSame([256, 256], [imagesx($photo), imagesy($photo)]);
        $this->assertGreaterThan(200, imagecolorat($photo, 128, 20) >> 16 & 0xFF);
        $this->assertLessThan(60, imagecolorat($photo, 128, 235) >> 16 & 0xFF);
    }
}
