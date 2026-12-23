<?php

namespace Tests\Feature;

use App\Models\Envelope;
use App\Models\User;
use App\Services\Storage\DocumentStorage;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Process;
use Tests\TestCase;
use ZipArchive;

/**
 * Documento do Word de verdade pelo conversor de verdade (o contêiner do docker-compose.yml, com as fontes de
 * docker/gotenberg). Roda no CI; aqui, com GOTENBERG_TEST_URL=http://127.0.0.1:3000.
 */
class WordConversionTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $url = (string) getenv('GOTENBERG_TEST_URL');
        if ($url === '') {
            $this->markTestSkipped('Sem GOTENBERG_TEST_URL.');
        }
        config(['services.gotenberg.url' => $url]);
    }

    public function test_what_was_filled_in_word_stays_in_the_text_and_comments_stay_out(): void
    {
        $field = fn (string $value) => '<w:sdt><w:sdtPr><w:alias w:val="CPF"/><w:text/></w:sdtPr><w:sdtContent><w:r><w:t>'.$value.'</w:t></w:r></w:sdtContent></w:sdt>';
        $body = '<w:p><w:r><w:t xml:space="preserve">CPF do locatário: </w:t></w:r>'.$field('529.982.247-25').'<w:r><w:t xml:space="preserve"> e do fiador: </w:t></w:r>'.$field('111.444.777-35').'</w:p>'
            .'<w:p><w:commentRangeStart w:id="1"/><w:r><w:t>Multa de 10% por atraso.</w:t></w:r><w:commentRangeEnd w:id="1"/><w:r><w:commentReference w:id="1"/></w:r></w:p>';
        $pdf = $this->converted($this->docx($body, 'Aceitamos menos, falar com a Ana antes'));

        $text = (string) preg_replace('/\s+/', ' ', $this->tool(['pdftotext', '-layout', $pdf, '-']));
        $this->assertStringContainsString('CPF do locatário: 529.982.247-25 e do fiador: 111.444.777-35', $text);
        $this->assertStringContainsString('Multa de 10% por atraso.', $text);
        $raw = $this->tool(['qpdf', '--qdf', '--object-streams=disable', $pdf, '-']);
        $this->assertStringNotContainsString('/Subtype /Text', $raw);
        $this->assertStringNotContainsString('/AcroForm', $raw);
        $this->assertStringNotContainsStringIgnoringCase(bin2hex((string) mb_convert_encoding('Aceitamos menos', 'UTF-16BE', 'UTF-8')), $raw);
        $this->assertStringNotContainsString('Aceitamos menos', $raw);
    }

    public function test_common_word_fonts_become_a_similar_one(): void
    {
        foreach (['Aptos' => 'Carlito', 'Calibri Light' => 'Carlito', 'Verdana' => 'DejaVuSans', 'Tahoma' => 'NotoSans', 'Arial' => 'LiberationSans', 'Times New Roman' => 'LiberationSerif', 'Century Gothic' => 'URWGothic', 'Book Antiqua' => 'P052'] as $font => $similar) {
            $pdf = $this->converted($this->docx('<w:p><w:r><w:rPr><w:rFonts w:ascii="'.$font.'" w:hAnsi="'.$font.'"/></w:rPr><w:t>Cláusula primeira.</w:t></w:r></w:p>'));
            $this->assertStringContainsString($similar, $this->tool(['pdffonts', $pdf]), $font);
        }
    }

    /** Envia o documento em Preparar e devolve o caminho do PDF guardado, o que a tela de assinatura mostra. */
    protected function converted(string $docx): string
    {
        $this->actingAs(User::factory()->create())->post(route('envelopes.store'))->assertRedirect();
        $env = Envelope::query()->latest('created_at')->firstOrFail();
        $this->postJson(route('documents.store', $env), ['files' => [UploadedFile::fake()->createWithContent('Contrato.docx', $docx)]])->assertOk();
        $path = tempnam(sys_get_temp_dir(), 'word').'.pdf';
        file_put_contents($path, app(DocumentStorage::class)->get($env->documents()->value('pdf_path')));

        return $path;
    }

    protected function docx(string $body, ?string $comment = null): string
    {
        $w = 'xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main"';
        $head = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>';
        $part = 'application/vnd.openxmlformats-officedocument.wordprocessingml';
        $rel = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';
        $files = [
            '[Content_Types].xml' => $head.'<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/>'
                ."<Override PartName=\"/word/document.xml\" ContentType=\"{$part}.document.main+xml\"/><Override PartName=\"/word/comments.xml\" ContentType=\"{$part}.comments+xml\"/></Types>",
            '_rels/.rels' => $head."<Relationships xmlns=\"http://schemas.openxmlformats.org/package/2006/relationships\"><Relationship Id=\"rId1\" Type=\"{$rel}/officeDocument\" Target=\"word/document.xml\"/></Relationships>",
            'word/_rels/document.xml.rels' => $head."<Relationships xmlns=\"http://schemas.openxmlformats.org/package/2006/relationships\"><Relationship Id=\"rId1\" Type=\"{$rel}/comments\" Target=\"comments.xml\"/></Relationships>",
            'word/document.xml' => $head."<w:document {$w}><w:body>{$body}</w:body></w:document>",
            'word/comments.xml' => $head."<w:comments {$w}>".($comment ? '<w:comment w:id="1" w:author="Ana" w:initials="A"><w:p><w:r><w:t>'.$comment.'</w:t></w:r></w:p></w:comment>' : '').'</w:comments>',
        ];
        $path = tempnam(sys_get_temp_dir(), 'word');
        $zip = new ZipArchive;
        $zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE);
        array_map($zip->addFromString(...), array_keys($files), $files);
        $zip->close();

        return (string) file_get_contents($path);
    }

    /** @param  list<string>  $command */
    protected function tool(array $command): string
    {
        return Process::run($command)->throw()->output();
    }
}
