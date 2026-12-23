<?php

namespace Tests\Feature;

use App\Models\ApiToken;
use App\Models\Document;
use App\Models\Envelope;
use App\Models\User;
use App\Services\Pdf\DocumentConverter;
use App\Services\Pdf\PdfService;
use App\Services\Storage\DocumentStorage;
use App\Support\Trail;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Process\Process;
use Tests\Concerns\ComparesPdfPages;
use Tests\Concerns\SendsEnvelopes;
use Tests\Support\SamplePdf;
use Tests\TestCase;

/**
 * Arquivos que a pessoa envia como documento (docs/modulos/docx-conversion.md): o conteúdo vale mais que o nome, a foto fica de pé,
 * a imagem grande não derruba o envio e o PDF protegido diz o que acontece com ele.
 */
class UploadedFilesTest extends TestCase
{
    use ComparesPdfPages, SendsEnvelopes;

    protected const RED = [220, 30, 30];

    protected const GREEN = [30, 160, 60];

    protected const BLUE = [40, 60, 210];

    protected const YELLOW = [240, 200, 40];

    protected User $sender;

    protected Envelope $envelope;

    protected function setUp(): void
    {
        parent::setUp();
        $this->requireGhostscript();
        $this->sender = User::factory()->create();
        $this->envelope = $this->draft($this->sender, documents: 0);
    }

    /** O que Preparar manda ao soltar o arquivo. */
    protected function upload(string $content, string $name): TestResponse
    {
        return $this->postJson(route('documents.store', $this->envelope), ['files' => [UploadedFile::fake()->createWithContent($name, $content)]]);
    }

    /** O PDF guardado do arquivo enviado. */
    protected function stored(string $content, string $name): string
    {
        $id = $this->upload($content, $name)->assertOk()->json('documents.0.id');

        return app(DocumentStorage::class)->get(Document::findOrFail($id)->pdf_path);
    }

    protected function twoPages(): string
    {
        return (new SamplePdf)->page(SamplePdf::text(72, 700, 'CLÁUSULA PRIMEIRA', 14))->page(SamplePdf::text(72, 700, 'CLÁUSULA SEGUNDA', 14))->bytes();
    }

    /** Foto de $w × $h com um quarto de cada cor (de pé: vermelho e verde em cima, azul e amarelo embaixo), gravada na orientação EXIF dada. */
    protected function photo(int $orientation = 1, int $w = 200, int $h = 300): string
    {
        $image = $orientation < 5 ? imagecreatetruecolor($w, $h) : imagecreatetruecolor($h, $w);
        for ($row = 0; $row < imagesy($image); $row++) {
            for ($col = 0; $col < imagesx($image); $col++) {
                // Onde a primeira linha e a primeira coluna do arquivo ficam na foto de pé (tabela da norma EXIF).
                [$x, $y] = [1 => [$col, $row], 2 => [$w - 1 - $col, $row], 3 => [$w - 1 - $col, $h - 1 - $row], 4 => [$col, $h - 1 - $row],
                    5 => [$row, $col], 6 => [$w - 1 - $row, $col], 7 => [$w - 1 - $row, $h - 1 - $col], 8 => [$row, $h - 1 - $col]][$orientation];
                [$r, $g, $b] = [[self::RED, self::GREEN], [self::BLUE, self::YELLOW]][(int) ($y >= $h / 2)][(int) ($x >= $w / 2)];
                imagesetpixel($image, $col, $row, $r << 16 | $g << 8 | $b);
            }
        }
        ob_start();
        imagejpeg($image, null, 95);
        $jpeg = (string) ob_get_clean();
        // Bloco EXIF com uma entrada só: a orientação (0x0112).
        $exif = "Exif\0\0II*\0".pack('VvvvVvvV', 8, 1, 0x0112, 3, 1, $orientation, 0, 0);

        return substr($jpeg, 0, 2)."\xFF\xE1".pack('n', strlen($exif) + 2).$exif.substr($jpeg, 2);
    }

    /** @param  list<string>  $options  opções do qpdf depois das duas senhas */
    protected function protect(string $pdf, string $open, string $owner = 'dono', array $options = []): string
    {
        if (! $qpdf = PdfService::qpdf()) {
            $this->markTestSkipped('qpdf não instalado.');
        }
        // Com o final .pdf: no Ubuntu do CI, o qpdf só abre arquivos assim.
        [$in, $out] = [app(PdfService::class)->tempFile('odt'), app(PdfService::class)->tempFile('odt')];
        try {
            file_put_contents($in, $pdf);
            (new Process([$qpdf, '--encrypt', $open, $owner, '256', ...$options, '--', $in, $out]))->mustRun();

            return (string) file_get_contents($out);
        } finally {
            @unlink($in);
            @unlink($out);
        }
    }

    /** @param  array{0: int, 1: int, 2: int}  $expected */
    protected function assertColor(array $expected, array $page, float $x, float $y, string $message): void
    {
        $pixel = $this->pixel($page, $x, $y);
        $this->assertLessThan(60, array_sum(array_map(fn ($a, $b) => abs($a - $b), $expected, $pixel)), "{$message}: ".implode(',', $pixel));
    }

    /** PNG escrito à mão, só com o cabeçalho e os pontos dados: dá para dizer um tamanho que não caberia na memória. */
    protected function png(int $w, int $h, int $depth, int $type, string $pixels): string
    {
        $chunk = fn (string $name, string $data) => pack('N', strlen($data)).$name.$data.pack('N', crc32($name.$data));

        return "\x89PNG\r\n\x1a\n".$chunk('IHDR', pack('NNCCCCC', $w, $h, $depth, $type, 0, 0, 0)).$chunk('IDAT', (string) gzcompress($pixels)).$chunk('IEND', '');
    }

    // ---------------------------------------------------------------- o conteúdo vale mais que o nome

    public function test_a_file_is_what_its_content_says(): void
    {
        foreach (['contrato.jpg', 'plano.PNG', 'contrato.pdf'] as $name) {
            $pdf = $this->stored($this->twoPages(), $name);
            $this->assertCount(2, $this->draw($pdf), $name);
            $this->assertStringContainsString('CLÁUSULA SEGUNDA', $this->words($pdf), $name);
        }
        $this->assertSame(['contrato.pdf', 'plano.pdf', 'contrato.pdf'], $this->envelope->documents()->pluck('name')->all());

        [$page] = $this->draw($this->stored($this->photo(), 'foto.pdf'));
        $this->assertColor(self::RED, $page, 248, 111, 'a foto chamada .pdf é uma foto');
    }

    public function test_a_pdf_named_as_word_is_not_converted_again(): void
    {
        config(['services.gotenberg.url' => 'http://gotenberg:3000']);
        Http::fake();
        $this->assertCount(2, $this->draw($this->stored($this->twoPages(), 'contrato.docx')));
        Http::assertNothingSent();
    }

    // ---------------------------------------------------------------- fotos e imagens

    #[DataProvider('orientations')]
    public function test_the_photo_stands_as_the_phone_shows_it(int $orientation): void
    {
        $jpeg = $this->photo($orientation);
        $pdf = $this->stored($jpeg, 'foto.jpg');
        $this->assertStringContainsString((string) strstr($jpeg, "\xFF\xDA"), $pdf, 'a imagem entra como veio, sem perder qualidade');
        [$page] = $this->draw($pdf);
        // 200 × 300 pontos, no meio da folha, a 36 pontos do alto.
        [$left, $top] = [(595.28 - 200) / 2, 36];
        foreach ([[50, 75, self::RED], [150, 75, self::GREEN], [50, 225, self::BLUE], [150, 225, self::YELLOW]] as [$x, $y, $color]) {
            $this->assertColor($color, $page, $left + $x, $top + $y, "orientação {$orientation}, ponto {$x},{$y}");
        }
        foreach ([[-6, 150], [206, 150], [100, -6], [100, 306]] as [$x, $y]) {
            $this->assertColor([255, 255, 255], $page, $left + $x, $top + $y, 'nada fora do lugar');
        }
    }

    /** @return array<string, array{0: int}> */
    public static function orientations(): array
    {
        return collect(range(1, 8))->mapWithKeys(fn (int $n) => ["orientação {$n}" => [$n]])->all();
    }

    public function test_a_large_photo_fits_the_page_without_being_opened(): void
    {
        [$page] = $this->draw($this->stored($this->photo(6, 900, 1200), 'foto.jpg'));
        // 900 × 1200 cabe em 523 × 698 pontos.
        $this->assertColor(self::RED, $page, 40, 40, 'canto de cima, à esquerda');
        $this->assertColor(self::YELLOW, $page, 555, 730, 'canto de baixo, à direita');
        $this->assertColor([255, 255, 255], $page, 30, 400, 'margem');
        $this->assertColor([255, 255, 255], $page, 300, 740, 'embaixo da foto');

        // Foto de 50 megapixels e planta de 7.000 × 7.000 em preto e branco: abertas, passariam de 190 MB.
        $jpeg = $this->photo();
        $camera = substr_replace($jpeg, pack('nn', 6120, 8160), (int) strpos($jpeg, "\xFF\xC0") + 5, 4);
        $plan = $this->png(7000, 7000, 1, 0, str_repeat("\0".str_repeat("\xFF", 875), 7000));
        foreach (['camera.jpg' => $camera, 'planta.png' => $plan] as $name => $content) {
            memory_reset_peak_usage();
            $before = memory_get_usage();
            $this->upload($content, $name)->assertOk()->assertJsonPath('documents.0.pages', 1);
            $this->assertLessThan(60 * 1024 * 1024, memory_get_peak_usage() - $before, $name);
        }
    }

    /** A câmera grava o lugar e o aparelho dentro da foto, e o documento vai para todos os participantes. */
    public function test_the_photo_loses_the_place_and_the_device_it_came_from(): void
    {
        $photo = $this->photo(6);
        $note = 'Aparelho e lugar da foto';
        $stored = $this->stored(substr($photo, 0, 2)."\xFF\xFE".pack('n', strlen($note) + 2).$note.substr($photo, 2), 'foto.jpg');
        $this->assertStringContainsString('/DCTDecode', $stored);
        $this->assertStringNotContainsString($note, $stored);
    }

    public function test_a_transparent_image_is_drawn_on_white_paper(): void
    {
        $image = imagecreatetruecolor(2600, 1300);
        imagealphablending($image, false);
        imagesavealpha($image, true);
        imagefilledrectangle($image, 0, 0, 2600, 1300, (int) imagecolorallocatealpha($image, 0, 0, 0, 127));
        imagefilledrectangle($image, 0, 0, 1300, 650, (int) imagecolorallocatealpha($image, ...[...self::BLUE, 0]));
        ob_start();
        imagepng($image);
        $pdf = $this->stored((string) ob_get_clean(), 'logo.png');
        [$page] = $this->draw($pdf);
        // 523 × 262 pontos na folha.
        $this->assertColor(self::BLUE, $page, 160, 100, 'o desenho');
        $this->assertColor([255, 255, 255], $page, 430, 100, 'o transparente é o branco da folha');
        $this->assertColor([255, 255, 255], $page, 160, 230, 'o transparente é o branco da folha');
        $this->assertStringNotContainsString('/SMask', $pdf);
        $this->assertSame(1, preg_match('#/Subtype /Image[^>]*?/Width (\d+)#s', $pdf, $m));
        $this->assertSame(2180, (int) $m[1], '300 pontos por polegada bastam para imprimir');
    }

    public function test_an_image_that_does_not_open_says_what_to_do(): void
    {
        $this->upload($this->png(8000, 8000, 8, 6, "\0"), 'arte.png')->assertStatus(422)->assertJsonPath('errors.files.0', PdfService::LARGE_IMAGE);

        $image = imagecreatetruecolor(300, 300);
        $broken = ['sem-cores.png' => $this->png(100, 100, 8, 3, str_repeat("\0".str_repeat("\1", 100), 100)), 'vazia.jpg' => "\xFF\xD8\xFF\xE0\0\x10JFIF\0\1\1\0\0\1\0\1\0\0"];
        foreach ($broken as $name => $content) {
            $this->upload($content, $name)->assertStatus(422)->assertJsonPath('errors.files.0', PdfService::BAD_IMAGE);
        }
        $this->assertSame(0, $this->envelope->documents()->count());
    }

    /**
     * Um download interrompido deixa o arquivo pela metade, e ele ainda abre: o qpdf 12 remonta o PDF com as páginas que
     * chegaram, e o contrato iria para a assinatura sem as últimas.
     */
    public function test_a_file_cut_on_the_way_is_refused(): void
    {
        $pdf = new SamplePdf;
        foreach (range(1, 10) as $ignored) {
            $pdf->page(SamplePdf::contract());
        }
        [$in, $out] = [app(PdfService::class)->tempFile('odt'), app(PdfService::class)->tempFile('odt')];
        file_put_contents($in, $pdf->bytes());
        $files = ['antigo.pdf' => $pdf->bytes()];
        foreach (['para-web.pdf' => ['--linearize'], 'novo.pdf' => ['--object-streams=generate'], 'novo-para-web.pdf' => ['--linearize', '--object-streams=generate']] as $name => $options) {
            (new Process([PdfService::qpdf(), ...$options, $in, $out]))->mustRun();
            $files[$name] = (string) file_get_contents($out);
        }
        @unlink($in);
        @unlink($out);
        // Salvo duas vezes: a segunda versão vem depois do fim da primeira.
        $files['corrigido.pdf'] = $files['antigo.pdf'].substr($files['antigo.pdf'], (int) strpos($files['antigo.pdf'], '1 0 obj'));
        $image = imagecreatetruecolor(400, 300);
        imagefilledrectangle($image, 0, 150, 400, 300, (int) imagecolorallocate($image, ...self::BLUE));
        foreach (['imagejpeg' => 'foto.jpg', 'imagepng' => 'foto.png'] as $write => $name) {
            ob_start();
            $write($image);
            $files[$name] = (string) ob_get_clean();
        }
        // A foto do celular: a miniatura no começo também tem marca de fim, e um vídeo pode vir depois da imagem.
        $files['do-celular.jpg'] = "\xFF\xD8\xFF\xE1".pack('n', 2 + strlen($files['foto.jpg'])).$files['foto.jpg'].substr($files['foto.jpg'], 2);

        foreach ($files as $name => $bytes) {
            foreach ([0.3, 0.6, 0.9] as $part) {
                $keep = $name === 'corrigido.pdf' ? (int) (strlen($bytes) * (1 + $part) / 2) : (int) (strlen($bytes) * $part);
                // A foto cortada antes do desenho nem abre como imagem.
                $this->upload(substr($bytes, 0, $keep), $name)->assertStatus(422)
                    ->assertJsonPath('errors.files.0', fn (string $m) => $m === PdfService::INCOMPLETE || ($m === PdfService::BAD_IMAGE && str_ends_with($name, '.jpg')));
            }
        }
        $this->assertSame(0, $this->envelope->documents()->count());

        $files['com-sobra.pdf'] = $files['antigo.pdf']."\n<html><body>objeto</body></html>\n";
        $files['com-video.jpg'] = $files['do-celular.jpg'].random_bytes(3000);
        foreach ($files as $name => $bytes) {
            $this->upload($bytes, $name)->assertOk();
        }
        $this->assertSame(array_map(fn (string $n) => str_ends_with($n, '.pdf') ? 10 : 1, array_keys($files)), $this->envelope->documents()->orderBy('order')->pluck('pages')->all());
    }

    // ---------------------------------------------------------------- PDF protegido

    public function test_a_pdf_that_asks_for_a_password_says_so_in_every_channel(): void
    {
        $locked = $this->protect($this->twoPages(), 'segredo');
        $this->assertStringContainsString('senha', DocumentConverter::PROTECTED);
        $file = fn () => UploadedFile::fake()->createWithContent('contrato.pdf', $locked);
        $this->upload($locked, 'contrato.pdf')->assertStatus(422)->assertJsonPath('errors.files.0', DocumentConverter::PROTECTED);
        $this->post(route('envelopes.store'), ['files' => [$file()]])->assertSessionHas('error', DocumentConverter::PROTECTED);

        [, $token] = ApiToken::issue($this->sender, 'teste');
        $this->withToken($token)->post('/api/v1/envelopes', ['files' => [$file()], 'recipients' => [['name' => 'Ana', 'email' => 'ana@teste.test']]], ['Accept' => 'application/json'])
            ->assertStatus(422)->assertJsonPath('errors.files.0', DocumentConverter::PROTECTED);

        // Sem o qpdf no servidor, o motivo é o mesmo.
        config(['services.qpdf.binary' => '/nao/existe/qpdf']);
        $this->actingAs($this->sender)->upload($locked, 'contrato.pdf')->assertStatus(422)->assertJsonPath('errors.files.0', DocumentConverter::PROTECTED);
        $this->assertSame(0, Document::count());
    }

    /** O qpdf de alguns sistemas só abre arquivo com o final .pdf, e o arquivo enviado chega sem nenhum. */
    public function test_the_uploaded_file_is_read_also_where_qpdf_only_opens_pdf_names(): void
    {
        $locked = $this->protect($this->twoPages(), 'segredo');
        $strict = tempnam(sys_get_temp_dir(), 'odt');
        file_put_contents($strict, "#!/bin/sh\nfor a in \"\$@\"; do case \"\$a\" in /*.pdf|-*|256) ;; /*) exit 2 ;; esac; done\nexec ".PdfService::qpdf()." \"\$@\"\n");
        chmod($strict, 0755);
        config(['services.qpdf.binary' => $strict]);
        try {
            $this->upload($locked, 'contrato.pdf')->assertStatus(422)->assertJsonPath('errors.files.0', DocumentConverter::PROTECTED);
            $this->upload($this->twoPages(), 'anexo.pdf')->assertOk()->assertJsonPath('documents.0.pages', 2);
        } finally {
            @unlink($strict);
        }
    }

    /** A assinatura digital do arquivo não vale no documento assinado: quem envia é avisado e baixa o arquivo como mandou (23/12/2026). */
    public function test_a_digitally_signed_pdf_warns_and_keeps_the_file_as_it_came(): void
    {
        $signed = function (string $value): string {
            $pdf = new SamplePdf;
            $sig = $pdf->add("<< /Type /Sig /Filter /Adobe.PPKLite /SubFilter /adbe.pkcs7.detached {$value} /Contents <3000> >>");
            $field = $pdf->add("<< /Type /Annot /Subtype /Widget /FT /Sig /T (Assinatura) /V {$sig} 0 R /Rect [0 0 0 0] /F 132 >>");
            $pdf->catalog['AcroForm'] = "<< /Fields [{$field} 0 R] /SigFlags 3 >>";

            return $pdf->page(SamplePdf::contract(), annots: [$field])->bytes();
        };
        $original = $signed('/ByteRange [0 840 960 240]');
        $this->upload($original, 'Contrato já assinado.pdf')->assertOk()->assertJsonPath('documents.0.digitally_signed', true);
        $this->upload($signed(''), 'campo por assinar.pdf')->assertOk()->assertJsonPath('documents.0.digitally_signed', false);
        $this->get(route('envelopes.prepare', $this->envelope))->assertInertia(fn ($p) => $p->where('envelope.documents.0.digitally_signed', true)->where('envelope.documents.1.digitally_signed', false));
        [$doc, $blank] = $this->envelope->documents()->get()->all();

        $download = $this->get(route('documents.uploaded', [$this->envelope, $doc]))->assertOk();
        $this->assertSame($original, $download->getContent());
        $this->assertStringContainsString('ja assinado-enviado.pdf', (string) $download->headers->get('Content-Disposition'));
        $event = $this->envelope->auditEvents()->where('action', 'downloaded')->sole();
        $this->assertStringContainsString('transferiu o documento (arquivo enviado, com a assinatura digital)', Trail::describe($event, $this->envelope));
        // Os outros arquivos enviados podem trazer o que quem assina não viu: seguem sem download.
        $this->get(route('documents.uploaded', [$this->envelope, $blank]))->assertNotFound();

        // A cópia do envelope leva o aviso e o arquivo; quem não gerencia o envelope não baixa.
        $this->post(route('envelopes.duplicate', $this->envelope))->assertRedirect();
        $copy = Envelope::where('id', '!=', $this->envelope->id)->firstOrFail();
        $this->assertSame($original, $this->get(route('documents.uploaded', [$copy, $copy->documents()->first()]))->assertOk()->getContent());
        $colleague = User::factory()->create(['account_id' => $this->envelope->account_id, 'role' => 'member']);
        $this->actingAs($colleague)->get(route('documents.uploaded', [$this->envelope, $doc]))->assertForbidden();
    }

    public function test_a_pdf_with_only_restrictions_goes_in_and_the_sender_is_told(): void
    {
        $restricted = $this->protect($this->twoPages(), '', options: ['--print=none', '--modify=none', '--extract=n']);
        $this->upload($restricted, 'contrato.pdf')->assertOk()->assertJsonPath('documents.0.restricted', true)->assertJsonPath('documents.0.pages', 2);
        $this->upload($this->twoPages(), 'anexo.pdf')->assertOk()->assertJsonPath('documents.0.restricted', false);
        $this->get(route('envelopes.prepare', $this->envelope))->assertInertia(fn ($p) => $p->where('envelope.documents.0.restricted', true)->where('envelope.documents.1.restricted', false));

        // O PDF de quem assina abre sem restrição, e o aviso segue na cópia do envelope.
        $this->assertStringNotContainsString('/Encrypt', app(DocumentStorage::class)->get($this->envelope->documents()->first()->pdf_path));
        $this->post(route('envelopes.duplicate', $this->envelope))->assertRedirect();
        $copy = Envelope::where('id', '!=', $this->envelope->id)->firstOrFail();
        $this->assertSame([true, false], $copy->documents()->get()->map->restricted->all());
    }
}
