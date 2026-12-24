<?php

namespace Tests\Feature;

use App\Models\Envelope;
use App\Models\Recipient;
use App\Models\User;
use App\Services\CompletionService;
use App\Services\EnvelopeService;
use App\Services\Pdf\OdsFpdi;
use App\Services\Pdf\PdfService;
use App\Services\Storage\DocumentStorage;
use Illuminate\Http\UploadedFile;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\Concerns\ComparesPdfPages;
use Tests\Support\SamplePdf;
use Tests\TestCase;

/**
 * A invariante do documento (22/12/2026): o que a pessoa vê antes de assinar é o que fica no documento assinado. Cada página
 * do arquivo enviado, do que a tela mostra e do documento final é desenhada e comparada. INVARIANT_OUT=<pasta> grava os PDFs.
 */
class DocumentInvariantTest extends TestCase
{
    use ComparesPdfPages;

    protected function setUp(): void
    {
        parent::setUp();
        $this->requireGhostscript();
    }

    public function test_every_page_of_the_uploaded_file_stays_as_it_was(): void
    {
        $original = $this->difficultPages();
        [$screen, $final] = $this->finish(['difíceis' => $original]);
        $before = $this->draw($original);
        $this->assertCount(17, $before);
        $this->assertPagesKept($before, $this->draw($screen[0]), 'tela de assinatura');
        $this->assertPagesKept($before, $this->draw($final), 'documento final');
        $words = $this->words($final);
        foreach (['R$ 250.000,00', 'Multa de 10%', 'APROVADO', 'Compressão com previsor'] as $text) {
            $this->assertStringContainsString($text, $words);
        }
        $this->assertStringNotContainsString('TEXTO OCULTO', $words);
    }

    /** Os documentos de envelopes enviados antes da correção estão guardados com os campos por cima da página. */
    public function test_documents_stored_before_the_fix_also_keep_everything(): void
    {
        $original = $this->difficultPages();
        [, $final] = $this->finish(['antigo' => $original], stored: $original);
        $this->assertPagesKept($this->draw($original), $this->draw($final), 'envelope antigo');
    }

    /** "Documento original" com vários documentos: um arquivo só, com cada página igual à enviada. */
    #[DataProvider('newOrStoredBefore')]
    public function test_the_original_download_with_several_documents_keeps_every_page(bool $before): void
    {
        $env = $this->draft();
        $files = [$this->difficultPages(), (new SamplePdf)->page(SamplePdf::contract(841.89, 595.28, 40), 841.89, 595.28)->bytes()];
        foreach ($files as $i => $bytes) {
            $this->upload($env, "Documento {$i}", $bytes)->assertOk();
        }
        if ($before) {
            app(DocumentStorage::class)->put($env->documents()->orderBy('order')->firstOrFail()->pdf_path, $files[0]);
        }
        $original = $this->get(route('envelopes.download', [$env, 'original']))->assertOk()->getContent();
        $sent = [...$this->draw($files[0]), ...$this->draw($files[1])];
        $this->assertCount(count($sent), $this->draw($original));
        $this->assertPagesKept($sent, $this->draw($original), 'documento original');
        $this->assertStringContainsString('R$ 250.000,00', $this->words($original));
        $this->assertStringNotContainsString('TEXTO OCULTO', $this->words($original));
    }

    /** @return array<string, array{0: bool}> */
    public static function newOrStoredBefore(): array
    {
        return ['enviado agora' => [false], 'guardado como veio, antes de 22/12/2026' => [true]];
    }

    /**
     * Nesses envelopes, o que a tela não desenhava (valor sem aparência, num arquivo que não avisa que falta) não surge depois
     * no documento assinado; o que ela desenhava (NeedAppearances) fica.
     */
    public function test_old_envelopes_do_not_gain_what_the_screen_never_showed(): void
    {
        $filled = function (string $flag): string {
            $pdf = new SamplePdf;
            $n = $pdf->add('<< /Type /Annot /Subtype /Widget /FT /Tx /T (valor) /V (R$ 99.000,00) /DA (/Helv 11 Tf 0 g) /Rect [60 30 260 50] /F 4 >>');
            $pdf->catalog['AcroForm'] = "<< /Fields [{$n} 0 R] {$flag} >>";

            return $pdf->page(SamplePdf::contract(), annots: [$n, '<< /Type /Annot /Subtype /FreeText /Rect [300 30 500 50] /Contents (Texto sem desenho) /DA (/Helv 11 Tf 0 g) /F 4 >>'])->bytes();
        };
        $unseen = $this->words($this->finish(['a' => $filled('')], stored: $filled(''))[1]);
        $this->assertStringNotContainsString('99.000,00', $unseen);
        $this->assertStringNotContainsString('Texto sem desenho', $unseen);
        $seen = $this->words($this->finish(['b' => $filled('/NeedAppearances true')], stored: $filled('/NeedAppearances true'))[1]);
        $this->assertStringContainsString('R$ 99.000,00', $seen);
        $this->assertStringNotContainsString('Texto sem desenho', $seen);
        // Num envio novo, os dois aparecem na tela e no documento final.
        [$screen, $final] = $this->finish(['c' => $filled('')]);
        foreach ([$screen[0], $final] as $bytes) {
            $this->assertStringContainsString('R$ 99.000,00', $this->words($bytes));
            $this->assertStringContainsString('Texto sem desenho', $this->words($bytes));
        }
    }

    /** Campos preenchidos por programa que deixa o desenho para o leitor: a tela e o documento final mostram o valor inteiro. */
    #[DataProvider('withOrWithoutTheFlag')]
    public function test_filled_fields_without_a_drawing_are_drawn(bool $flag): void
    {
        $pdf = new SamplePdf;
        $field = fn (string $name, string $value, string $rect, string $more = '') => $pdf->add("<< /Type /Annot /Subtype /Widget /FT /Tx /T ({$name}) /V {$value} /DA (/Helv 11 Tf 0 g) /Rect [{$rect}] /F 4 {$more} >>");
        $fields = [
            $field('valor', '(R$ 250.000,00)', '60 700 260 720', '/Q 2'),
            $field('nome', SamplePdf::string('José d’Ávila – Łódź'), '60 660 260 680'),
            $field('endereco', SamplePdf::string("Rua das Acácias, 120\nBairro São José, Curitiba/PR, CEP 80000-000, com um complemento comprido que precisa quebrar de linha"), '60 540 260 640', '/Ff 4096'),
            $field('automatico', '(Tamanho que encolhe ate caber na largura toda do campo)', '60 500 260 520', '/DA (/Helv 0 Tf 0 g)'),
            $field('casas', '(12345678)', '60 460 260 480', '/Ff 16777216 /MaxLen 8'),
            $field('vazio', '()', '60 420 260 440'),
        ];
        $pdf->page(SamplePdf::text(60, 760, 'Dados do contrato'), annots: $fields);
        $pdf->catalog['AcroForm'] = '<< /Fields ['.implode(' ', array_map(fn ($n) => "{$n} 0 R", $fields)).'] /DA (/Helv 0 Tf 0 g) '.($flag ? '/NeedAppearances true ' : '').'>>';

        [$screen, $final] = $this->finish(['campos' => $pdf->bytes()]);
        foreach (['tela' => $screen[0], 'final' => $final] as $where => $bytes) {
            $words = $this->words($bytes);
            foreach (['R$ 250.000,00', 'José d’Ávila – Łódź', 'Rua das Acácias, 120', 'Bairro São José, Curitiba/PR', 'quebrar de linha', 'Tamanho que encolhe ate caber na largura toda do campo'] as $text) {
                $this->assertStringContainsString($text, $words, $where);
            }
            $page = $this->draw($bytes)[0];
            // Alinhado à direita: o valor encosta na borda direita do campo, e a metade esquerda fica livre.
            $this->assertSame(0, $this->inked($page, 62, 842 - 719, 90, 17), "{$where}: metade esquerda do valor");
            $this->assertGreaterThan(20, $this->inked($page, 190, 842 - 719, 70, 17), "{$where}: valor à direita");
            $this->assertSame(0, $this->inked($page, 62, 842 - 439, 196, 17), "{$where}: campo vazio");
            foreach ([540, 460, 500] as $bottom) {
                $this->assertSame(0, $this->inked($page, 261, 842 - $bottom - 100, 200, 100), "{$where}: nada passa da borda do campo");
            }
        }
    }

    /** @return array<string, array{0: bool}> */
    public static function withOrWithoutTheFlag(): array
    {
        return ['com NeedAppearances' => [true], 'sem aparência nem aviso' => [false]];
    }

    public function test_markup_without_a_drawing_stays_over_the_text(): void
    {
        $pdf = new SamplePdf;
        $pdf->page(SamplePdf::contract(), annots: [
            '<< /Type /Annot /Subtype /Highlight /Rect [71 700 400 714] /QuadPoints [71 714 400 714 71 700 400 700] /C [1 1 0] /F 4 >>',
            $pdf->add('<< /Type /Annot /Subtype /StrikeOut /Rect [71 640 400 654] /QuadPoints [71 654 400 654 71 640 400 640] /C [1 0 0] /F 4 >>'),
            $pdf->add('<< /Type /Annot /Subtype /Square /Rect [440 400 500 460] /C [0 0 1] /IC [0 1 0] /BS << /W 4 >> /F 4 >>'),
            $pdf->add('<< /Type /Annot /Subtype /Ink /Rect [520 400 580 460] /InkList [[525 405 575 455]] /C [1 0 0] /BS << /W 4 >> /F 4 >>'),
            $pdf->add('<< /Type /Annot /Subtype /FreeText /Rect [71 30 371 50] /Contents (Multa de 10% acrescentada) /DA (/Helv 12 Tf 1 0 0 rg) /F 4 >>'),
        ]);
        [$screen, $final] = $this->finish(['marcas' => $pdf->bytes()]);
        foreach ([$screen[0], $final] as $bytes) {
            $page = $this->draw($bytes)[0];
            $this->assertSame([255, 255, 0], $this->pixel($page, 390, 842 - 712), 'destaque amarelo');
            $this->assertSame([0, 255, 0], $this->pixel($page, 470, 842 - 430), 'miolo do quadrado');
            $this->assertSame([0, 0, 255], $this->pixel($page, 441, 842 - 430), 'contorno do quadrado');
            $this->assertSame([255, 0, 0], $this->pixel($page, 550, 842 - 430), 'traço à mão');
            $this->assertStringContainsString('Multa de 10% acrescentada', $this->words($bytes));
        }
        // O destaque não cobre o texto que está embaixo dele.
        $plain = $this->draw((new SamplePdf)->page(SamplePdf::contract())->bytes())[0];
        $this->assertGreaterThanOrEqual($this->inked($plain, 71, 842 - 714, 329, 14), $this->inked($this->draw($final)[0], 71, 842 - 714, 329, 14));
    }

    /** Vale o que a tela mostra, com a camada escondida pela configuração do arquivo ou pelo uso dela; o da impressão não conta. */
    #[TestWith([true])]
    #[TestWith([false])]
    public function test_content_of_a_hidden_layer_never_appears_in_the_signed_document(bool $byUsage): void
    {
        $pdf = new SamplePdf;
        $on = $pdf->add('<< /Type /OCG /Name (Visivel) >>');
        $off = $pdf->add('<< /Type /OCG /Name (Rascunho) >>');
        $screenOff = $pdf->add('<< /Type /OCG /Name (SoImpressao) /Usage << /View << /ViewState /OFF >> >> >>');
        $printOff = $pdf->add('<< /Type /OCG /Name (SoTela) /Usage << /Print << /PrintState /OFF >> /View << /ViewState /ON >> >> >>');
        $used = $byUsage ? " {$screenOff} 0 R" : '';
        $pdf->catalog['OCProperties'] = "<< /OCGs [{$on} 0 R {$off} 0 R {$printOff} 0 R{$used}] /D << /ON [{$on} 0 R {$printOff} 0 R{$used}] /OFF [{$off} 0 R] "
            ."/AS [<< /Event /Print /Category [/Print] /OCGs [{$printOff} 0 R] >> << /Event /View /Category [/View] /OCGs [{$printOff} 0 R{$used}] >>] >> >>";
        $link = '<< /Type /Annot /Subtype /Link /Rect [71 40 300 56] /Border [0 0 0] /A << /S /URI /URI (https://example.com/com-camadas) >> >>';
        $pdf->page(SamplePdf::contract(more: "/OC /L1 BDC\n".SamplePdf::text(71, 60, 'Camada ligada')."EMC\n/OC /L2 BDC\n".SamplePdf::text(71, 40, 'Clausula escondida de R$ 1.000.000,00')."EMC\n/OC /L3 BDC\n".SamplePdf::text(71, 20, $byUsage ? 'Outra escondida' : '')."EMC\n/OC /L4 BDC\n".SamplePdf::text(300, 60, 'Fora da impressao')."EMC\n"),
            annots: [$link], resources: "/Properties << /L1 {$on} 0 R /L2 {$off} 0 R /L3 {$screenOff} 0 R /L4 {$printOff} 0 R >>");
        [$screen, $final] = $this->finish(['camadas' => $pdf->bytes()]);
        foreach ([$screen[0], $final] as $bytes) {
            $this->assertStringContainsString('Camada ligada', $this->words($bytes));
            $this->assertStringContainsString('Fora da impressao', $this->words($bytes));
            $this->assertStringNotContainsString('scondida', $this->words($bytes));
            $this->assertStringContainsString('https://example.com/com-camadas', $bytes);
        }
        $this->assertPagesKept([$this->draw($screen[0])[0]], $this->draw($final), 'camadas');
    }

    public function test_external_links_keep_working_in_the_signed_document(): void
    {
        $pdf = new SamplePdf;
        $link = fn (string $to) => "<< /Type /Annot /Subtype /Link /Rect [71 700 271 714] /Border [0 0 0] /A << /S /URI /URI (https://example.com/{$to}) >> >>";
        $pdf->page(SamplePdf::contract(), annots: [$link('politica?a=1&b=2')])->page(SamplePdf::contract(), annots: [$link('girada')], extra: '/Rotate 90');
        [, $final] = $this->finish(['links' => $pdf->bytes(), 'segundo' => (new SamplePdf)->page(SamplePdf::contract(), annots: [$link('outro-documento')])->bytes()]);
        foreach (['politica?a=1&b=2' => '71.000000 700.000000 271.000000 714.000000', 'girada' => '700.000000 324.280000 714.000000 524.280000', 'outro-documento' => '71.000000 700.000000 271.000000 714.000000'] as $to => $rect) {
            $this->assertMatchesRegularExpression('#/Rect \['.str_replace(['.', ' '], ['\.', '\s'], $rect).'\](?:(?!endobj).)*example\.com/'.preg_quote($to, '#').'#s', $final);
        }
    }

    /** O que vem no lugar do endereço de um link (variável do modelo que ficou sem trocar, script) nunca impede o documento de concluir. */
    public function test_a_link_that_is_not_an_address_never_holds_the_document(): void
    {
        $pdf = new SamplePdf;
        $odd = ['(%20https://example.com/com-espaco)', '(%LINK%)', '(*arquivo)', '(#clausula)', '(anexo.pdf)', '()', '(0)', '(javascript:alert\(1\))', '<2A7>', '(mailto:ana@example.com)'];
        $links = array_map(fn (string $uri, int $i) => '<< /Type /Annot /Subtype /Link /Parent 2 0 R /F /Texto /Rect [71 '.(700 - 14 * $i).' 271 '.(712 - 14 * $i).'] /Border [0 0 '.(str_contains($uri, 'example.com') ? 2 : 0).'] /C [1 0 0] /A << /S /URI /URI '.$uri.' >> >>', $odd, array_keys($odd));
        $original = $pdf->page(SamplePdf::contract(), annots: $links)->bytes();
        [$screen, $final] = $this->finish(['links' => $original]);
        $this->assertPagesKept($this->draw($screen[0]), $this->draw($final), 'links');
        preg_match_all('#/URI \(((?:mailto|https://example)[^)]*)\)#', $final, $found);
        $this->assertSame(['https://example.com/com-espaco', 'mailto:ana@example.com'], $found[1]);
        $this->assertDoesNotMatchRegularExpression('#/S /(?:JavaScript|GoToE|GoToR|GoTo)\b#', $final);
    }

    /** Uma fonte embutida inteira tem a largura de dezenas de milhares de letras. */
    public function test_a_whole_embedded_font_does_not_hold_the_document(): void
    {
        $pdf = new SamplePdf;
        $font = $pdf->add('<< /Type /Font /Subtype /TrueType /BaseFont /Grande /FirstChar 0 /LastChar 59999 /Encoding /WinAnsiEncoding /Widths ['.str_repeat('500 ', 60000).'] >>');
        $original = $pdf->page(SamplePdf::contract(), resources: "/Font << /F1 {$pdf->font} 0 R /F9 {$font} 0 R >>")->bytes();
        [, $final] = $this->finish(['fonte' => $original]);
        $this->assertStringContainsString('CONTRATO DE PRESTA', $this->words($final));
    }

    /** O que não dá para montar é recusado no envio, e não depois de todos assinarem. */
    public function test_a_file_that_cannot_be_assembled_is_refused_on_upload(): void
    {
        $env = $this->draft();
        $this->app->instance(PdfService::class, new class(app(DocumentStorage::class)) extends PdfService
        {
            protected function newPdf(): OdsFpdi
            {
                return new class('P', 'pt') extends OdsFpdi
                {
                    public function Output($name = 'doc.pdf', $dest = 'I')
                    {
                        throw new \ErrorException('Undefined array key "x"');
                    }
                };
            }
        });
        $this->assertStringContainsString('Não foi possível ler o arquivo', (string) $this->upload($env, 'impossivel', (new SamplePdf)->page(SamplePdf::contract())->bytes())->assertStatus(422)->json('errors.files.0'));
        $this->assertSame(0, $env->documents()->count());
    }

    /** Uma opção marcada continua marcada: vale o desenho que o arquivo escolhe, como em todos os leitores, e não o valor guardado. */
    public function test_a_checked_box_never_changes(): void
    {
        $pdf = new SamplePdf;
        $on = $pdf->drawing('0 0 20 20 re f', 20, 20);
        $off = $pdf->drawing('1 w 1 1 18 18 re S', 20, 20);
        $fields = [];
        foreach (['/AS /Sim', '/AS /Sim /V (Sim)', '/AS /Sim /V /Outro', '/AS /Off /V /Sim', '/AS /Sim /V /Sim', '/AS /Off /V /Off'] as $i => $state) {
            $fields[] = $pdf->add('<< /Type /Annot /Subtype /Widget /FT /Btn /T (opcao'.$i.') '.$state.' /F 4 /Rect ['.(100 + 50 * $i).' 300 '.(120 + 50 * $i)." 320] /AP << /N << /Sim {$on} 0 R /Off {$off} 0 R >> >> >>");
        }
        $pdf->catalog['AcroForm'] = '<< /NeedAppearances true /Fields ['.implode(' ', array_map(fn ($n) => "{$n} 0 R", $fields)).'] >>';
        $original = $pdf->page(SamplePdf::text(71, 700, 'Escolha uma opcao'), annots: $fields)->bytes();
        [$screen, $final] = $this->finish(['opcoes' => $original]);
        foreach ([$screen[0], $final] as $bytes) {
            $page = $this->draw($bytes)[0];
            $this->assertSame([true, true, true, false, true, false], array_map(fn (int $i) => array_sum($this->pixel($page, 110 + 50 * $i, 842 - 310)) < 100, range(0, 5)));
            $this->assertPagesKept($this->draw($original), [$page], 'opções');
        }
    }

    /** O que a tela (pdf.js) desenha quando o arquivo não diz tudo: a caixa pelo valor do campo; o botão sem desenho e a figura sem contorno, nada. */
    public function test_what_the_file_leaves_out_follows_the_screen(): void
    {
        $pdf = new SamplePdf;
        [$on, $off] = [$pdf->drawing('0 0 20 20 re f', 20, 20), $pdf->drawing('', 20, 20)];
        $drawings = "/AP << /N << /Sim {$on} 0 R /Off {$off} 0 R >> >>";
        $box = '/Subtype /Widget /FT /Btn';
        $shown = [
            "{$box} /T (a) /V /Sim {$drawings}" => true,
            "{$box} /T (b) /V (Sim) {$drawings}" => true,
            "{$box} /T (c) /V /Outro {$drawings}" => false,
            "{$box} /Ff 32768 /T (d) /V /Sim {$drawings}" => true,
            "{$box} /T (e) /AS /Sim" => true,
            "{$box} /Ff 32768 /T (f) /AS /Sim /V /Sim" => false,
            '/Subtype /Square' => false,
            '/Subtype /Circle' => false,
        ];
        $annots = array_map(fn (string $entry, int $i) => $pdf->add("<< /Type /Annot {$entry} /F 4 /Rect [".(40 + 50 * $i).' 300 '.(60 + 50 * $i).' 320] >>'), array_keys($shown), range(0, 7));
        $pdf->catalog['AcroForm'] = '<< /Fields ['.implode(' ', array_map(fn (int $n) => "{$n} 0 R", array_slice($annots, 0, 6))).'] >>';
        $original = $pdf->page(SamplePdf::text(71, 700, 'Formulario'), annots: $annots)->bytes();
        $stored = $this->draft();
        $this->upload($stored, 'antigo', $original)->assertOk();
        app(DocumentStorage::class)->put($stored->documents()->sole()->pdf_path, $original);
        [$screen, $final] = $this->finish(['formulario' => $original]);
        foreach (['tela' => $screen[0], 'final' => $final, 'em curso' => app(PdfService::class)->renderFinal($stored->fresh())] as $where => $bytes) {
            $page = $this->draw($bytes)[0];
            $this->assertSame(array_values($shown), array_map(fn (int $i) => $this->inked($page, 38 + 50 * $i, 842 - 322, 24, 24) > 10, range(0, 7)), $where);
        }
    }

    /**
     * O estado do botão que não é o nome de nenhum desenho (o LibreOffice troca o acento por "?") não apaga a opção escolhida: vale o
     * valor do grupo. E o mesmo nome escrito de outro jeito continua sendo o mesmo desenho.
     */
    public function test_the_chosen_option_survives_a_state_that_names_no_drawing(): void
    {
        $pdf = new SamplePdf;
        [$on, $off] = [$pdf->drawing('0 0 20 20 re f', 20, 20), $pdf->drawing('', 20, 20)];
        $button = fn (string $entry, string $key, int $i) => $pdf->add("<< /Type /Annot /Subtype /Widget {$entry} /AP << /N << /{$key} {$on} 0 R /Off {$off} 0 R >> >> /F 4 /Rect [".(40 + 50 * $i).' 300 '.(60 + 50 * $i).' 320] >>');
        // O grupo é o primeiro objeto depois dos três botões, que apontam para ele.
        $group = $off + 4;
        $buttons = [$button("/Parent {$group} 0 R /AS /Off", 'Sim', 0), $button("/Parent {$group} 0 R /AS /N?o", 'N#C3#A3o', 1), $button("/Parent {$group} 0 R /AS /Off", 'Talvez', 2)];
        $this->assertSame($group, $pdf->add('<< /FT /Btn /Ff 49152 /T (multa) /V /N#C3#A3o /Kids ['.implode(' ', array_map(fn (int $n) => "{$n} 0 R", $buttons)).'] >>'));
        $box = $button('/FT /Btn /T (aceito) /V /Sim! /AS /Sim!', 'Sim!', 3);
        $pdf->catalog['AcroForm'] = "<< /Fields [{$group} 0 R {$box} 0 R] /NeedAppearances true >>";
        $original = $pdf->page(SamplePdf::text(71, 700, 'Escolha'), annots: [...$buttons, $box])->bytes();
        foreach ($this->everywhere($original) as $where => $bytes) {
            $this->assertSame([false, true, false, true], $this->marked($bytes, 4), $where);
        }
    }

    /** Num envelope em curso, vale a opção que a tela mostrou: a do valor do grupo, quando o formulário manda redesenhar os botões. */
    public function test_old_envelopes_keep_the_option_the_screen_showed(): void
    {
        foreach (['/V /c' => ['b', [false, false, true]], '/V /b' => ['', [false, true, false]], '' => ['b', [false, false, false]]] as $value => [$state, $shown]) {
            $pdf = new SamplePdf;
            [$on, $off] = [$pdf->drawing('0 0 20 20 re f', 20, 20), $pdf->drawing('', 20, 20)];
            $group = $off + 4;
            $buttons = array_map(fn (string $key, int $i) => $pdf->add("<< /Type /Annot /Subtype /Widget /Parent {$group} 0 R /AS /".($key === $state ? $key : 'Off')." /AP << /N << /{$key} {$on} 0 R /Off {$off} 0 R >> >> /F 4 /Rect [".(40 + 50 * $i).' 300 '.(60 + 50 * $i).' 320] >>'), ['a', 'b', 'c'], [0, 1, 2]);
            $pdf->add("<< /FT /Btn /Ff 49152 /T (g) {$value} /Kids [".implode(' ', array_map(fn (int $n) => "{$n} 0 R", $buttons)).'] >>');
            $pdf->catalog['AcroForm'] = "<< /Fields [{$group} 0 R] /NeedAppearances true >>";
            $original = $pdf->page(SamplePdf::text(71, 700, 'Escolha'), annots: $buttons)->bytes();
            ['tela' => $screen, 'final' => $final, 'em curso' => $old] = $this->everywhere($original);
            $this->assertSame($shown, $this->marked($old, 3), "em curso, {$value}");
            // No envio novo, a tela já mostra o que o botão diz, como nos outros leitores.
            foreach ([$screen, $final] as $bytes) {
                $this->assertSame([false, $state === 'b', false], $this->marked($bytes, 3), $value);
            }
        }
    }

    /** A figura desenhada em volta de uma cláusula, sem a espessura escrita: os leitores a mostram, e ela fica. */
    public function test_a_figure_with_a_color_keeps_its_line(): void
    {
        $shapes = ['/Subtype /Square /C [0 0 1]' => false, '/Subtype /Circle /C [0 0 1]' => false, '/Subtype /Square /C [0 0 1] /BS << /S /S >>' => true, '/Subtype /Circle /C [0 0 1] /BS << /S /S >>' => true, '/Subtype /Square /C [0 0 1] /Border [0 0 0]' => null];
        $annots = array_map(fn (string $entry, int $i) => "<< /Type /Annot {$entry} /F 4 /Rect [".(40 + 50 * $i).' 300 '.(60 + 50 * $i).' 320] >>', array_keys($shapes), range(0, 4));
        $original = (new SamplePdf)->page(SamplePdf::text(71, 700, 'Contrato'), annots: $annots)->bytes();
        foreach ($this->everywhere($original) as $where => $bytes) {
            // Sem dizer nada do contorno (false), a tela do envelope em curso não a mostrava.
            $this->assertSame(array_map(fn (?bool $always) => $always ?? false ?: $always === false && $where !== 'em curso', array_values($shapes)), $this->marked($bytes, 5), $where);
        }
    }

    /** O bit "invisível" só vale para um tipo de anotação que o leitor não conhece: o campo e o carimbo com ele aparecem na tela e ficam. */
    public function test_a_field_with_the_invisible_bit_stays_as_on_the_screen(): void
    {
        $pdf = new SamplePdf;
        $drawing = $pdf->drawing('0 0 20 20 re f', 20, 20);
        $kinds = ['/Subtype /Widget /FT /Tx /T (a) /V (x) /F 5', '/Subtype /Stamp /F 1', '/Subtype /Widget /FT /Tx /T (b) /V (x) /F 3', '/Subtype /Desconhecido /F 1'];
        $annots = array_map(fn (string $entry, int $i) => $pdf->add("<< /Type /Annot {$entry} /AP << /N {$drawing} 0 R >> /Rect [".(40 + 50 * $i).' 300 '.(60 + 50 * $i).' 320] >>'), $kinds, range(0, 3));
        $pdf->catalog['AcroForm'] = "<< /Fields [{$annots[0]} 0 R {$annots[2]} 0 R] >>";
        foreach ($this->everywhere($pdf->page(SamplePdf::text(71, 700, 'Contrato'), annots: $annots)->bytes()) as $where => $bytes) {
            $this->assertSame([true, true, false, false], $this->marked($bytes, 4), $where);
        }
    }

    /** Caixas que deixam o desenho para o leitor: as vazias ficam no documento, com o contorno que a tela mostra, e não só a marcada. */
    public function test_empty_boxes_without_a_drawing_stay_in_the_document(): void
    {
        $pdf = new SamplePdf;
        $look = '/MK << /BC [0] >> /Subtype /Widget /FT /Btn';
        $kinds = ["{$look} /T (a) /V /Off /AS /Off", "{$look} /T (b)", "{$look} /T (c) /V /Sim /AS /Sim", "{$look} /Ff 32768 /T (d) /V /Sim /AS /Sim", "{$look} /Ff 32768 /T (e) /V /Sim"];
        $annots = array_map(fn (string $entry, int $i) => $pdf->add("<< /Type /Annot {$entry} /F 4 /Rect [".(40 + 50 * $i).' 300 '.(60 + 50 * $i).' 320] >>'), $kinds, range(0, 4));
        $pdf->catalog['AcroForm'] = '<< /Fields ['.implode(' ', array_map(fn (int $n) => "{$n} 0 R", $annots)).'] /NeedAppearances true >>';
        foreach ($this->everywhere($pdf->page(SamplePdf::text(71, 700, 'Formulario'), annots: $annots)->bytes()) as $where => $bytes) {
            $page = $this->draw($bytes)[0];
            // A tela do envelope em curso não mostrava os botões de opção sem desenho.
            $this->assertSame([true, true, true, $where !== 'em curso', $where !== 'em curso'], $this->marked($bytes, 5), $where);
            $this->assertSame([false, false, true, $where !== 'em curso', false], array_map(fn (int $i) => $this->inked($page, 44 + 50 * $i, 842 - 316, 12, 12) > 5, range(0, 4)), "{$where}: o visto");
        }
    }

    /** O contorno de um link (sublinhado, tracejado) fica como era, o endereço sem http continua abrindo e o link oculto não aparece. */
    public function test_a_link_keeps_its_line_and_opens_without_http(): void
    {
        $kinds = ['www.example.com/a' => '/Border [0 0 0]', 'https://example.com/b' => '/BS << /W 1 /S /U >>', 'https://example.com/c' => '/BS << /W 2 /S /D /D [3 2] >>', 'https://example.com/d' => '/Border [0 0 1 [4 2]]', 'https://example.com/oculto' => '/Border [0 0 1] /F 2', 'www.exemplo' => '/Border [0 0 0]'];
        $links = array_map(fn (string $uri, string $look, int $i) => "<< /Type /Annot /Subtype /Link {$look} /C [1 0 0] /Rect [71 ".(700 - 20 * $i).' 271 '.(712 - 20 * $i)."] /A << /S /URI /URI ({$uri}) >> >>", array_keys($kinds), $kinds, range(0, 5));
        [$screen, $final] = $this->finish(['links' => (new SamplePdf)->page(SamplePdf::contract(), annots: $links)->bytes()]);
        preg_match_all('#/Subtype /Link(?:(?!endobj).)*?(/BS <<(?:(?!>>).)*>>|/Border \[[^\]]*\]?\s?\])(?:(?!endobj).)*?/URI \(([^)]*)\)#s', $final, $found, PREG_SET_ORDER);
        $lines = array_column(array_map(fn (array $m) => [$m[2], (string) preg_replace('/\s+/', ' ', $m[1])], $found), 1, 0);
        $this->assertArrayHasKey('http://www.example.com/a', $lines);
        $this->assertStringContainsString('/S /U', $lines['https://example.com/b']);
        $this->assertMatchesRegularExpression('#/W 2 .*/S /D .*/D \[ 3 2\]#', $lines['https://example.com/c']);
        $this->assertStringContainsString('1 [4 2 ]', $lines['https://example.com/d']);
        foreach ([$screen[0], $final] as $bytes) {
            $this->assertStringNotContainsString('example.com/oculto', $bytes);
        }
        $this->assertArrayNotHasKey('http://www.exemplo', $lines);
    }

    /** Um grupo pode esconder o conteúdo quando as camadas estão ligadas: escondido na tela, fica fora do documento. */
    public function test_content_hidden_by_the_rule_of_a_group_stays_out_of_the_document(): void
    {
        $pdf = new SamplePdf;
        $on = $pdf->add('<< /Type /OCG /Name (Ligada) >>');
        $pdf->catalog['OCProperties'] = "<< /OCGs [{$on} 0 R] /D << /ON [{$on} 0 R] >> >>";
        $drawing = $pdf->drawing('0 0 20 20 re f', 20, 20);
        $rules = ['/P /AllOff' => false, '/P /AnyOff' => false, "/VE [/Not {$on} 0 R]" => false, "/VE [/Or [/Not {$on} 0 R] {$on} 0 R]" => true, '/P /AllOn' => true];
        [$content, $names, $annots] = ['', '', []];
        foreach (array_keys($rules) as $i => $rule) {
            $group = $pdf->add("<< /Type /OCMD /OCGs [{$on} 0 R] {$rule} >>");
            $names .= "/M{$i} {$group} 0 R ";
            $x = 40 + 50 * $i;
            $content .= "/OC /M{$i} BDC {$x} 300 20 20 re f EMC\n";
            $annots[] = $pdf->add("<< /Type /Annot /Subtype /Stamp /F 4 /OC {$group} 0 R /AP << /N {$drawing} 0 R >> /Rect [{$x} 400 ".($x + 20).' 420] >>');
        }
        $original = $pdf->page($content, annots: $annots, resources: "/Properties << {$names} >>")->bytes();
        foreach ($this->everywhere($original) as $where => $bytes) {
            // Sem ler a regra do grupo, como faz o leitor que não acha a lista de camadas no documento final.
            $bytes = $where === 'tela' ? $bytes : str_replace('/OCMD', '/XXXX', $bytes);
            $this->assertSame(array_values($rules), $this->marked($bytes, 5), "{$where}: a página");
            $this->assertSame(array_values($rules), $this->marked($bytes, 5, 400), "{$where}: o carimbo");
        }
    }

    /** Um código comprido, sem nenhum espaço, dentro de um campo de várias linhas: quebrado em instantes e sem perder nenhuma letra. */
    public function test_a_long_text_without_spaces_is_broken_quickly(): void
    {
        $code = substr(str_repeat(hash('sha256', 'x'), 400), 0, 20000);
        $pdf = new SamplePdf;
        $n = $pdf->add("<< /Type /Annot /Subtype /Widget /FT /Tx /Ff 4096 /T (codigo) /V ({$code}) /DA (/Helv 0 Tf 0 g) /Rect [40 40 560 800] /F 4 >>");
        $pdf->catalog['AcroForm'] = "<< /NeedAppearances true /Fields [{$n} 0 R] >>";
        $start = hrtime(true);
        [$screen] = $this->finish(['codigo' => $pdf->page('', annots: [$n])->bytes()]);
        $this->assertLessThan(15, (hrtime(true) - $start) / 1e9);
        $this->assertStringContainsString($code, str_replace(' ', '', $this->words($screen[0])));
    }

    /** O carimbo ou o campo de uma camada desligada não aparece na tela: também não no documento, nem num envelope que já estava em curso. */
    public function test_what_is_drawn_over_the_page_in_a_hidden_layer_stays_hidden(): void
    {
        $pdf = new SamplePdf;
        $on = $pdf->add('<< /Type /OCG /Name (Visivel) >>');
        $off = $pdf->add('<< /Type /OCG /Name (Interno) >>');
        $group = $pdf->add("<< /Type /OCMD /OCGs [{$off} 0 R] >>");
        $either = $pdf->add("<< /Type /OCMD /OCGs [{$off} 0 R {$on} 0 R] >>");
        $pdf->catalog['OCProperties'] = "<< /OCGs [{$on} 0 R {$off} 0 R] /D << /OFF [{$off} 0 R] >> >>";
        $annots = [];
        foreach (["{$off} 0 R" => 'VALOR INTERNO', "{$group} 0 R" => 'MARGEM INTERNA', "{$on} 0 R" => 'APROVADO', "{$either} 0 R" => 'CONFERIDO'] as $layer => $text) {
            $drawing = $pdf->drawing(SamplePdf::text(2, 6, $text, 12), 200, 20);
            foreach (['/Subtype /Stamp', '/Subtype /Widget /FT /Tx /T (c'.count($annots).') /V ('.$text.')'] as $kind) {
                $y = 600 - 30 * count($annots);
                $annots[] = $pdf->add("<< /Type /Annot {$kind} /F 4 /OC {$layer} /Rect [71 {$y} 271 ".($y + 20)."] /AP << /N {$drawing} 0 R >> >>");
            }
        }
        $original = $pdf->page(SamplePdf::text(71, 700, 'Contrato'), annots: $annots)->bytes();
        $stored = $this->draft();
        $this->upload($stored, 'antigo', $original)->assertOk();
        app(DocumentStorage::class)->put($stored->documents()->sole()->pdf_path, $original);
        [$screen, $final] = $this->finish(['camadas' => $original]);
        foreach (['tela' => $screen[0], 'final' => $final, 'em curso' => app(PdfService::class)->renderFinal($stored->fresh())] as $where => $bytes) {
            $words = $this->words($bytes);
            $this->assertStringNotContainsString('INTERN', $words, $where);
            $this->assertSame([2, 2], [substr_count($words, 'APROVADO'), substr_count($words, 'CONFERIDO')], $where);
        }
    }

    /** Um arquivo anexado dentro do PDF (uma planilha de custos) não vai para quem assina: a tela não o mostra. */
    public function test_files_embedded_in_the_document_never_reach_who_signs(): void
    {
        $pdf = new SamplePdf;
        $file = $pdf->stream('CUSTO INTERNO: R$ 1.200,00', '/Type /EmbeddedFile');
        $spec = $pdf->add("<< /Type /Filespec /F (custos.txt) /UF (custos.txt) /EF << /F {$file} 0 R >> >>");
        $pdf->catalog['Names'] = "<< /Dests << /Names [] >> /EmbeddedFiles << /Names [(custos.txt) {$spec} 0 R] >> >>";
        $pdf->catalog['AF'] = "[{$spec} 0 R]";
        $original = $pdf->page(SamplePdf::contract())->bytes();
        $env = $this->draft();
        $this->upload($env, 'antigo', $original)->assertOk();
        app(DocumentStorage::class)->put($env->documents()->sole()->pdf_path, $original);
        $old = app(PdfService::class)->delivered($original);
        [$screen, $final] = $this->finish(['com-anexo' => $original]);
        foreach (['tela' => $screen[0], 'final' => $final, 'guardado como veio' => $old] as $where => $bytes) {
            $this->assertStringNotContainsString('custos.txt', $bytes, $where);
            $this->assertStringNotContainsString('EmbeddedFile', $bytes, $where);
            $this->assertStringContainsString('CONTRATO', $this->words($bytes), $where);
        }
    }

    /** O mesmo para o arquivo citado fora da lista de anexos: numa página, na estrutura, num campo ou num desenho; e para o campo oculto. */
    public function test_files_mentioned_elsewhere_and_hidden_fields_never_reach_who_signs(): void
    {
        $pdf = new SamplePdf;
        $file = $pdf->stream('CUSTO INTERNO: R$ 1.200,00', '/Type /EmbeddedFile');
        $spec = $pdf->add("<< /Type /Filespec /F (custos.txt) /UF (custos.txt) /EF << /F {$file} 0 R >> >>");
        $pdf->catalog['StructTreeRoot'] = "<< /Type /StructTreeRoot /K << /S /P /AF [{$spec} 0 R] >> >>";
        $drawing = $pdf->stream('60 60 20 20 re f', "/Type /XObject /Subtype /Form /BBox [0 0 595 842] /AF [{$spec} 0 R]");
        $field = $pdf->add("<< /Type /Annot /Subtype /Widget /FT /Tx /T (a) /F 4 /AF {$spec} 0 R /Rect [71 40 271 56] >>");
        $hidden = $pdf->add('<< /Type /Annot /Subtype /Widget /FT /Tx /T (b) /V (MARGEM INTERNA) /F 2 /Rect [300 40 400 56] >>');
        $pdf->catalog['AcroForm'] = "<< /Fields [{$field} 0 R {$hidden} 0 R] >>";
        $original = $pdf->page(SamplePdf::contract(more: "/X1 Do\n"), annots: [$field, $hidden], extra: "/AF [{$spec} 0 R]", resources: "/XObject << /X1 {$drawing} 0 R >>")->bytes();
        $this->assertStringContainsString('MARGEM INTERNA', $original);
        [$screen, $final] = $this->finish(['com-anexo' => $original]);
        foreach (['tela' => $screen[0], 'final' => $final, 'guardado como veio' => app(PdfService::class)->delivered($original)] as $where => $bytes) {
            foreach (['custos.txt', 'EmbeddedFile', 'MARGEM INTERNA'] as $text) {
                $this->assertStringNotContainsString($text, $bytes, $where);
            }
            $this->assertStringContainsString('CONTRATO', $this->words($bytes), $where);
            $this->assertGreaterThan(300, $this->inked($this->draw($bytes)[0], 60, 842 - 80, 20, 20), "{$where}: o desenho fica");
        }
    }

    /** A tela não mostra os comentários de quem escreveu o documento: eles também não vão no arquivo que quem assina recebe. */
    public function test_comments_of_the_file_never_reach_who_signs(): void
    {
        $pdf = new SamplePdf;
        $note = $pdf->add('<< /Type /Annot /Subtype /Text /Rect [500 700 518 718] /T (Ana) /Contents (Comentario interno um) >>');
        $hidden = $pdf->add('<< /Type /Annot /Subtype /Square /F 2 /Rect [60 60 90 90] /Contents (Comentario interno dois) >>');
        $file = $pdf->add('<< /Type /Annot /Subtype /FileAttachment /Rect [500 600 518 618] /Contents (Comentario interno tres) >>');
        // A estrutura de leitura do documento também aponta para o comentário, como nos PDFs que o Word e o LibreOffice geram.
        $pdf->catalog['StructTreeRoot'] = "<< /Type /StructTreeRoot /K << /S /Annot /K << /Type /OBJR /Obj {$note} 0 R >> >> >>";
        $link = '<< /Type /Annot /Subtype /Link /Rect [71 700 271 714] /Border [0 0 0] /A << /S /URI /URI (https://example.com/regras) >> >>';
        $popup = "<< /Type /Annot /Subtype /Popup /Parent {$note} 0 R /Rect [200 200 300 300] /Contents (Comentario interno quatro) >>";
        $original = $pdf->page(SamplePdf::contract(), annots: [$note, $hidden, $link, $popup, $file])->bytes();
        $this->assertSame(4, substr_count($original, 'Comentario interno'));

        [$screen, $final] = $this->finish(['com-comentarios' => $original]);
        foreach (['tela' => $screen[0], 'final' => $final] as $where => $bytes) {
            $this->assertStringNotContainsString('Comentario interno', $bytes, $where);
            $this->assertStringContainsString('https://example.com/regras', $bytes, $where);
        }
        $this->assertPagesKept($this->draw($screen[0]), $this->draw($final), 'com comentários');

        // Guardado como veio, antes de 22/12/2026: nem na página de quem assina, nem no envelope novo feito de um modelo assim.
        $env = $this->draft();
        $this->upload($env, 'antigo', $original)->assertOk();
        $old = $env->documents()->sole();
        app(DocumentStorage::class)->put($old->pdf_path, $original);
        $copy = app(EnvelopeService::class)->duplicate($env->fresh(), $env->sender)->documents()->sole();
        $copied = app(DocumentStorage::class)->get($copy->pdf_path);
        $this->assertSame([hash('sha256', $copied), strlen($copied)], [$copy->sha256, (int) $copy->size]);
        $env->forceFill(['status' => 'sent', 'current_routing_order' => 1])->save();
        $token = Recipient::create(['envelope_id' => $env->id, 'type' => 'signer', 'name' => 'Ana', 'email' => 'ana@example.com', 'channel' => 'email', 'auth_method' => 'link', 'routing_order' => 1, 'status' => 'sent'])->issueToken();
        auth()->logout();
        foreach (['cópia' => $copied, 'página' => (string) $this->get(route('signing.document', [$token, $old->id]))->assertOk()->getContent()] as $where => $bytes) {
            $this->assertStringNotContainsString('Comentario interno', $bytes, $where);
            $this->assertStringContainsString('https://example.com/regras', $bytes, $where);
            $this->assertPagesKept($this->draw($screen[0]), $this->draw($bytes), $where);
        }
    }

    public function test_file_that_cannot_be_kept_whole_is_refused_with_what_to_do(): void
    {
        $filled = function (string $value): string {
            $pdf = new SamplePdf;
            $n = $pdf->add("<< /Type /Annot /Subtype /Widget /FT /Tx /T (nome) /V {$value} /DA (/Helv 11 Tf 0 g) /Rect [60 700 260 720] /F 4 >>");
            $pdf->catalog['AcroForm'] = "<< /Fields [{$n} 0 R] >>";

            return $pdf->page(SamplePdf::contract(), annots: [$n])->bytes();
        };
        $env = $this->draft();
        $message = 'use Imprimir e Salvar como PDF';
        $this->assertStringContainsString($message, (string) $this->upload($env, 'ideograma', $filled(SamplePdf::string('東京')))->assertStatus(422)->json('errors.files.0'));
        $dynamic = (new SamplePdf)->page(SamplePdf::text(60, 700, 'Please wait...'));
        $dynamic->catalog['NeedsRendering'] = 'true';
        $this->assertStringContainsString($message, (string) $this->upload($env, 'formulario-dinamico', $dynamic->bytes())->assertStatus(422)->json('errors.files.0'));
        config(['services.qpdf.binary' => '/nao/existe/qpdf']);
        $this->assertStringContainsString($message, (string) $this->upload($env, 'sem-qpdf', $filled('(Ana)'))->assertStatus(422)->json('errors.files.0'));
        $this->upload($env, 'simples', (new SamplePdf)->page(SamplePdf::contract())->bytes())->assertOk();
        $this->assertSame(1, $env->documents()->count());
        $this->assertSame([], glob(sys_get_temp_dir().'/od[nag]*') ?: [], 'sem arquivos temporários para trás');
    }

    /** Rubricas de todas as pessoas e o carimbo do envelope, em folhas com espaço livre: nada encosta no conteúdo. */
    #[DataProvider('sheets')]
    public function test_what_odsign_adds_falls_on_blank_space(float $w, float $h, float $margin, int $people): void
    {
        $original = (new SamplePdf)->page(SamplePdf::contract($w, $h, $margin))->page(SamplePdf::contract($w, $h, $margin))->bytes();
        [, $final] = $this->finish(['rubricas' => $original], people: $people, stamp: true);
        $this->assertPagesKept($this->draw($original), $this->draw($final), "{$w}×{$h}, margem {$margin}, {$people} pessoas");
        $this->assertSame(2 * $people, substr_count($this->words($final, last: 2), 'Rubrica'), 'a rubrica de cada pessoa em cada página');
    }

    /**
     * Folhas em que nem tudo cabe (23/12/2026): o que o ODSign acrescenta só cai em espaço em branco, e o que não coube está na
     * trilha, com as páginas. Preparar conta o mesmo antes do envio.
     */
    #[DataProvider('crampedSheets')]
    public function test_what_does_not_fit_stays_only_in_the_trail(string $sheet, int $people): void
    {
        $original = $this->crampedSheet($sheet);
        [, $final] = $this->finish([$sheet => $original], people: $people, stamp: true);
        $env = Envelope::query()->latest('created_at')->firstOrFail();
        $before = $this->draw($original);
        $this->assertPagesKept($before, $this->draw($final), "{$sheet}, {$people} pessoas");

        $noRoom = app(PdfService::class);
        $noRoom->renderFinal($env->fresh());
        ['stamp' => $stamp, 'initials' => $initials] = $noRoom->noRoom;
        $drawn = $this->words($final, last: 2);
        $this->assertSame(2 * $people - array_sum(array_map(count(...), $initials)), substr_count($drawn, 'Rubrica'), 'cada rubrica está na página ou na trilha');
        $this->assertSame(2 - count($stamp), substr_count($drawn, 'Verifique em'), 'e o carimbo também');
        $trail = $this->words($final);
        $this->assertSame((bool) $stamp, str_contains($trail, 'o número do envelope fica só na trilha'));
        $this->assertSame(count($initials), substr_count($trail, 'a rubrica fica só na trilha'));

        $room = $this->actingAs($env->sender)->getJson(route('documents.room', [$env, $env->documents->sole()]))->assertOk()->json('pages');
        $this->assertSame($stamp, array_keys(array_filter([1 => $room[0], 2 => $room[1]], fn (array $p) => ! $p['stamp'])));
        foreach ([1, 2] as $page) {
            $this->assertSame($people - min($people, $room[$page - 1]['initials']), count(array_filter($initials, fn (array $pages) => in_array($page, $pages, true))));
        }
        if (in_array($sheet, ['cheia', 'paisagem cheia', 'digitalizada escura'], true)) {
            // O carimbo, com fundo branco, sai em cima do papel escuro da digitalização; de texto e de linha, nunca (23/12/2026).
            $this->assertSame([$sheet === 'digitalizada escura' ? [] : [1, 2], $people], [$stamp, count($initials)], 'nenhum lugar');
        }
    }

    /** O comprovante, gerado depois (e de novo quando o carimbo do tempo sai), repete o que a conclusão guardou. */
    public function test_the_certificate_also_tells_what_did_not_fit(): void
    {
        $this->finish(['cheia' => $this->crampedSheet('cheia')], people: 2, stamp: true);
        $env = Envelope::query()->latest('created_at')->firstOrFail();
        app(CompletionService::class)->complete($env);
        $env->refresh();
        $this->assertSame('completed', $env->status);
        $words = $this->words(app(PdfService::class)->certificate($env));
        $this->assertSame(2, substr_count($words, 'a rubrica fica só na trilha'));
        $this->assertStringContainsString('o número do envelope fica só na trilha', $words);
    }

    /** @return iterable<string, array{0: string, 1: int}> */
    public static function crampedSheets(): iterable
    {
        foreach (['A6', 'cheia', 'digitalizada', 'digitalizada escura', 'cupom de 80 mm', 'paisagem cheia'] as $sheet) {
            foreach ([1, 10, 50] as $people) {
                yield "{$sheet} e {$people}" => [$sheet, $people];
            }
        }
    }

    /** Duas páginas da folha pedida. */
    protected function crampedSheet(string $sheet): string
    {
        $pdf = new SamplePdf;
        [$w, $h, $margin] = match ($sheet) {
            'A6' => [297.64, 419.53, 20],
            'cupom de 80 mm' => [226.77, 600, 8],
            'paisagem cheia' => [841.89, 595.28, 4],
            default => [595.28, 841.89, 4],
        };
        if (! str_starts_with($sheet, 'digitalizada')) {
            // As cheias são uma tabela de borda a borda.
            $rules = str_contains($sheet, 'cheia') ? implode('', array_map(fn (int $y) => "4 {$y} ".($w - 8)." .5 re f\n", range(4, (int) $h, 15))) : '';
            $page = SamplePdf::contract($w, $h, $margin, $rules);

            return $pdf->page($page, $w, $h)->page($page, $w, $h)->bytes();
        }
        // Papel fotografado: com ruído e um fio fino na margem; o escuro é cinza por inteiro.
        [$light, $ink] = $sheet === 'digitalizada' ? [238, 40] : [110, 20];
        mt_srand(7);
        $image = imagecreatetruecolor(1240, 1754);
        imagefill($image, 0, 0, (int) imagecolorallocate($image, $light, $light, $light));
        for ($i = 0; $i < 60000; $i++) {
            $level = $light + mt_rand(-10, 10);
            [$x, $y] = [mt_rand(0, 1239), mt_rand(0, 1753)];
            imagefilledrectangle($image, $x, $y, $x + 3, $y + 3, (int) imagecolorallocate($image, $level, $level, $level));
        }
        for ($y = 150; $y < 1600; $y += 32) {
            imagefilledrectangle($image, 130, $y, 1090 - $y % 90, $y + 12, (int) imagecolorallocate($image, $ink, $ink, $ink));
        }
        imageline($image, 1190, 0, 1190, 1753, (int) imagecolorallocate($image, $ink, $ink, $ink));
        ob_start();
        imagejpeg($image, null, 85);
        $scan = $pdf->stream((string) ob_get_clean(), '/Type /XObject /Subtype /Image /Width 1240 /Height 1754 /ColorSpace /DeviceRGB /BitsPerComponent 8 /Filter /DCTDecode');
        $draw = "q {$w} 0 0 {$h} 0 0 cm /I Do Q";

        // Declara transparência, como a página final com o carimbo: sem ela, o Ghostscript 10.06 reduz a mesma imagem por outro caminho.
        $resources = "/XObject << /I {$scan} 0 R >> /ExtGState << /T << /ca .5 >> >>";

        return $pdf->page($draw, $w, $h, resources: $resources)->page($draw, $w, $h, resources: $resources)->bytes();
    }

    /** @return array<string, array{0: float, 1: float, 2: float, 3: int}> */
    public static function sheets(): array
    {
        return [
            'A4 e 1 pessoa' => [595.28, 841.89, 71, 1],
            'A4 e 10 pessoas' => [595.28, 841.89, 71, 10],
            'A4 com margem estreita e 10 pessoas' => [595.28, 841.89, 40, 10],
            'A4 e 32 pessoas' => [595.28, 841.89, 71, 32],
            'A4 e 50 pessoas' => [595.28, 841.89, 71, 50],
            'A3 e 50 pessoas' => [841.89, 1190.55, 71, 50],
            'paisagem e 32 pessoas' => [841.89, 595.28, 71, 32],
        ];
    }

    // ---------------------------------------------------------------- apoio

    /** Uma página de cada tipo que já perdeu conteúdo ou pode perder. */
    protected function difficultPages(): string
    {
        $pdf = new SamplePdf;
        $widget = fn (string $name, string $more, string $rect) => $pdf->add("<< /Type /Annot /Subtype /Widget /T ({$name}) /Rect [{$rect}] /F 4 {$more} >>");
        $value = $widget('valor', '/FT /Tx /V (R$ 250.000,00) /DA (/Helv 11 Tf 0 g) /AP << /N '.$pdf->drawing('.9 .93 1 rg 0 0 200 20 re f 0 g BT /F1 12 Tf 4 6 Td (R$ 250.000,00) Tj ET', 200, 20).' 0 R >>', '320 30 520 50');
        $tick = $widget('aceite', '/FT /Btn /V /Sim /AS /Sim /AP << /N << /Sim '.$pdf->drawing('0 G 2 w 1 1 16 16 re S 3 3 m 15 15 l S', 18, 18).' 0 R /Off '.$pdf->drawing('0 G 2 w 1 1 16 16 re S', 18, 18).' 0 R >> >>', '280 30 298 48');
        $pdf->catalog['AcroForm'] = "<< /Fields [{$value} 0 R {$tick} 0 R] >>";
        $stamp = $pdf->add('<< /Type /Annot /Subtype /Stamp /Rect [330 20 530 60] /F 4 /AP << /N '.$pdf->drawing('1 0 0 RG 3 w 2 2 196 36 re S BT /F1 20 Tf 1 0 0 rg 30 13 Td (APROVADO) Tj ET', 200, 40).' 0 R >> >>');
        $note = $pdf->drawing('BT /F1 14 Tf 1 0 0 rg 4 8 Td (Multa de 10% acrescentada) Tj ET', 230, 26);
        $free = fn (float $x, float $y) => "<< /Type /Annot /Subtype /FreeText /Rect [{$x} {$y} ".($x + 230).' '.($y + 26)."] /F 4 /Contents (Multa) /DA (/Helv 12 Tf 0 g) /AP << /N {$note} 0 R >> >>";
        $hidden = $pdf->add('<< /Type /Annot /Subtype /FreeText /Rect [71 40 301 66] /F 2 /Contents (oculto) /DA (/Helv 12 Tf 0 g) /AP << /N '.$pdf->drawing('BT /F1 14 Tf 4 8 Td (TEXTO OCULTO) Tj ET', 230, 26).' 0 R >> >>');
        $plain = SamplePdf::contract();
        $half = "q 0 0 1 RG 3 w 60 60 480 720 re S\n";
        // Compressão com previsor (o FPDI copia o fluxo sem os parâmetros dela).
        $rows = str_split(str_pad($data = SamplePdf::contract(more: SamplePdf::text(71, 40, 'Compressão com previsor')), (int) (ceil(strlen($data) / 16) * 16)), 16);
        $packed = '';
        foreach ($rows as $i => $row) {
            $packed .= "\x02";
            for ($k = 0; $k < 16; $k++) {
                $packed .= chr((ord($row[$k]) - ($i ? ord($rows[$i - 1][$k]) : 0)) & 255);
            }
        }
        $predicted = $pdf->stream((string) gzcompress($packed), '/Filter /FlateDecode /DecodeParms << /Predictor 12 /Columns 16 >>');

        return $pdf->page($plain)
            ->page($plain, annots: [$value, $tick])
            ->page($plain, annots: [$stamp, $hidden, $free(71, 20)])
            ->page($plain, annots: [$free(71, 30)], extra: '/Rotate 90')
            ->page($plain, annots: [$free(71, 30)], extra: '/Rotate 180')
            ->page($plain, annots: [$free(71, 30)], extra: '/Rotate 270')
            ->page($plain, annots: [$free(71, 40)], extra: '/CropBox [40 30 500 800]')
            ->page($plain, annots: [$free(71, 30)], extra: '/MediaBox [-100 -50 495.28 791.89]')
            ->page(SamplePdf::contract(841.89, 1190.55), 841.89, 1190.55, [$free(300, 30)])
            ->page(SamplePdf::contract(297.64, 419.53, 20), 297.64, 419.53)
            ->page(SamplePdf::contract(841.89, 595.28, 28), 841.89, 595.28)
            ->page(SamplePdf::contract(226.77, 600, 8), 226.77, 600)
            ->page('.86 .9 .97 rg 0 0 595.28 841.89 re f 0 g '.$plain)
            ->page($plain.'q /T gs 1 0 0 rg 150 300 250 200 re f 0 0 1 rg 250 350 250 200 re f Q', resources: '/ExtGState << /T << /ca .35 >> >>')
            ->page([$pdf->stream($half), $pdf->stream('Q '.$plain), $pdf->stream((string) gzcompress(str_repeat(' ', 33 * 1024 * 1024).SamplePdf::text(71, 40, 'Fim de um trecho enorme')), '/Filter /FlateDecode')])
            ->page([$predicted])
            ->page('')
            ->bytes();
    }

    protected function draft(): Envelope
    {
        $this->actingAs(User::factory()->create())->post(route('envelopes.store'))->assertRedirect();

        return Envelope::query()->latest('created_at')->firstOrFail();
    }

    protected function upload(Envelope $env, string $name, string $bytes): TestResponse
    {
        return $this->postJson(route('documents.store', $env), ['files' => [UploadedFile::fake()->createWithContent("{$name}.pdf", $bytes)]]);
    }

    /**
     * Envia os arquivos pela tela, com a assinatura das pessoas, e monta o documento final.
     *
     * @param  array<string, string>  $files
     * @param  string|null  $stored  bytes no lugar do documento guardado (envelope anterior à correção)
     * @return array{0: list<string>, 1: string} o que a tela de assinatura mostra de cada documento e o documento final
     */
    protected function finish(array $files, int $people = 1, bool $stamp = false, ?string $stored = null): array
    {
        $env = $this->draft();
        $storage = app(DocumentStorage::class);
        foreach ($files as $name => $bytes) {
            $this->upload($env, $name, $bytes)->assertOk();
        }
        $documents = $env->documents()->orderBy('order')->get();
        if ($stored !== null) {
            $storage->put($documents[0]->pdf_path, $stored);
        }
        $env->forceFill(['envelope_id_stamping' => $stamp, 'status' => 'sent'])->save();
        $names = ['Ana', 'João Freitas Zanetti', 'Ângela Gomes', 'Álvaro Assis', 'Olga Barros'];
        for ($i = 0; $i < $people; $i++) {
            Recipient::create(['envelope_id' => $env->id, 'type' => 'signer', 'name' => $names[$i % 5], 'email' => "p{$i}@example.com", 'channel' => 'email', 'auth_method' => 'link',
                'routing_order' => $i + 1, 'status' => 'signed', 'signed_at' => now(), 'initials' => $stamp])->forceFill(['initialed_at' => $stamp ? now() : null])->save();
        }
        $screen = $documents->map(fn ($d) => $storage->get($d->pdf_path))->all();
        $final = app(PdfService::class)->renderFinal($env->fresh());
        if ($out = getenv('INVARIANT_OUT')) {
            foreach (array_values($files) as $i => $bytes) {
                file_put_contents("{$out}/{$this->name()}-{$i}-enviado.pdf", $bytes);
                file_put_contents("{$out}/{$this->name()}-{$i}-tela.pdf", $screen[$i]);
            }
            file_put_contents("{$out}/{$this->name()}-{$people}-final.pdf", $final);
        }

        return [$screen, $final];
    }

    /** @return array{tela: string, final: string, 'em curso': string} o arquivo num envio novo e num envelope que já estava em curso */
    protected function everywhere(string $original): array
    {
        [$screen, $final] = $this->finish(['novo' => $original]);

        return ['tela' => $screen[0], 'final' => $final, 'em curso' => $this->finish(['antigo' => $original], stored: $original)[1]];
    }

    /** @return list<bool> o que tem desenho, da esquerda para a direita, nas caixas de 20 pontos a cada 50 */
    protected function marked(string $pdf, int $count, float $bottom = 300): array
    {
        $page = $this->draw($pdf)[0];

        return array_map(fn (int $i) => $this->inked($page, 38 + 50 * $i, 842 - $bottom - 22, 24, 24) > 10, range(0, $count - 1));
    }

    /** Pontos escuros num retângulo da página (a partir do alto). */
    protected function inked(array $page, float $x, float $y, float $w, float $h): int
    {
        $count = 0;
        for ($row = (int) $y; $row < $y + $h; $row++) {
            for ($col = (int) $x; $col < $x + $w; $col++) {
                $count += array_sum($this->pixel($page, $col, $row)) < 300 ? 1 : 0;
            }
        }

        return $count;
    }
}
