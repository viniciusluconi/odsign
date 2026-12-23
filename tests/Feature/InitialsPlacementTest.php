<?php

namespace Tests\Feature;

use App\Models\Envelope;
use App\Models\Recipient;
use App\Models\User;
use App\Services\Pdf\OdsFpdi;
use App\Services\Pdf\PageInk;
use App\Services\Pdf\PdfFont;
use App\Services\Pdf\PdfService;
use App\Services\Storage\DocumentStorage;
use App\Support\Hosting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Tests\Support\SamplePdf;
use Tests\TestCase;

/**
 * Rubricas na margem lateral das páginas (22/12/2026): uma por linha, numa coluna só, sem fundo e sem cobrir o conteúdo.
 * INITIALS_SAMPLE_OUT=<pasta> grava os documentos para conferir com os olhos.
 */
class InitialsPlacementTest extends TestCase
{
    use RefreshDatabase;

    protected const W = 595.28;

    protected const H = 841.89;

    /** @var array{stamp: list<int>, initials: array<int, list<int>>} do último documento montado */
    protected array $noRoom;

    /** @var list<list<string>> a segunda linha de cada rubrica, por página */
    protected array $ids;

    protected function setUp(): void
    {
        parent::setUp();
        if (! Hosting::binary(config('services.ghostscript.binary'), 'gs')) {
            $this->markTestSkipped('Ghostscript não instalado.');
        }
    }

    public function test_ten_people_stack_in_one_column_in_the_right_margin(): void
    {
        // Margem de 1,27 cm (a "Estreita" do Word) e texto até o pé da página.
        [$slots] = $this->render('margem-estreita', fn (OdsFpdi $pdf) => $this->text($pdf, 36, 36));
        $this->assertColumn($slots, 10, self::W - 34);
        // Embaixo do nome, os 6 primeiros caracteres do ID da assinatura; sem ID (registro antigo), "Rubrica".
        $this->assertSame([[...array_map(fn (int $i) => "ID C1041{$i}...", range(0, 8)), 'Rubrica']], $this->ids);
    }

    public function test_margin_content_is_skipped(): void
    {
        // Número da página no canto e um desenho no meio da margem direita.
        [$slots] = $this->render('numero-na-margem', function (OdsFpdi $pdf) {
            $this->text($pdf, 71, 71);
            $pdf->Text(self::W - 30, self::H - 40, '12');
            $pdf->Rect(self::W - 40, 600, 40, 50, 'F', [], [47, 75, 227]);
        });
        $this->assertColumn($slots, 10, self::W - 34);
        foreach ($slots as $s) {
            $this->assertTrue($s['y'] + 22 <= 600 || $s['y'] >= 650, 'fora do desenho');
            $this->assertLessThanOrEqual(self::H - 40, $s['y'] + 22, 'acima do número da página');
        }
    }

    public function test_left_margin_is_used_when_the_right_one_is_taken(): void
    {
        [$slots] = $this->render('margem-esquerda', fn (OdsFpdi $pdf) => $this->text($pdf, 71, 10));
        $this->assertColumn($slots, 10, 7);
        $this->assertLessThanOrEqual(self::H - 24, end($slots)['y'] + 22, 'acima do carimbo do envelope');
    }

    /** Sem lugar (23/12/2026): a rubrica não é desenhada por cima do texto nem encolhe; a trilha diz a página. */
    public function test_who_does_not_fit_stays_only_in_the_trail(): void
    {
        [$slots] = $this->render('pagina-cheia', fn (OdsFpdi $pdf) => $this->text($pdf, 2, 2));
        $this->assertLessThanOrEqual(4, count($slots), 'só acima e abaixo do texto');
        foreach ($slots as $s) {
            $this->assertTrue($s['y'] + 22 <= 38 || $s['y'] >= 782);
        }
        $this->assertCount(10 - count($slots), $this->noRoom['initials']);
        $this->assertSame([[1]], array_values(array_unique($this->noRoom['initials'], SORT_REGULAR)));

        [$slots] = $this->render('multidao', fn (OdsFpdi $pdf) => $this->text($pdf, 71, 71), 70);
        $this->assertGreaterThan(50, count($slots));
        $this->assertCount(70 - count($slots), $this->noRoom['initials']);
        $this->assertGreaterThanOrEqual(16, min(array_column($slots, 'y')));
        $this->assertSame([], $this->noRoom['stamp']);
    }

    /** O primeiro nome (23/12/2026); repetido entre quem rubrica, a primeira letra e o último sobrenome. */
    public function test_the_rubric_is_the_first_name_or_the_letter_and_the_surname_when_it_repeats(): void
    {
        $env = Envelope::withoutGlobalScopes()->forceCreate(['account_id' => ($u = User::factory()->create())->account_id, 'sender_id' => $u->id, 'subject' => 'Nomes', 'status' => 'sent']);
        $add = fn (string $name, bool $initials = true) => Recipient::create(['envelope_id' => $env->id, 'type' => 'signer', 'name' => $name, 'email' => 'p@example.com', 'initials' => $initials, 'status' => 'sent']);
        $texts = fn () => Recipient::where('envelope_id', $env->id)->where('initials', true)->orderBy('id')->get()->map->initialsText()->all();
        foreach (['Fabio Moura', 'FÁBIO DE SOUZA', 'SERGIO NUNES', 'bruno.teste@example.com', 'Dra. Élida Regina de Castro Prado', 'ÍTALO RENATO DE CASTRO FILHO', 'Italo', 'Laura McArthur'] as $name) {
            $add($name);
        }
        $add('Sergio Alves', false); // não rubrica: não conta como repetido
        $this->assertSame(['F Moura', 'F Souza', 'Sergio', 'Bruno', 'Élida', 'Í Castro Filho', 'Italo', 'Laura'], $texts());

        // Quem já rubricou continua com o que confirmou; quem entra depois é que muda.
        $laura = Recipient::where('name', 'Laura McArthur')->sole();
        $laura->forceFill(['initialed_at' => now()])->save();
        $this->travel(5)->minutes();
        $add('Laura Regina Pires');
        $this->assertSame(['Laura', 'L Pires'], array_slice($texts(), 7));
    }

    /** O nome na Ms Madi cabe no espaço que as iniciais tinham: a tinta não passa de 27 × 10 pontos. */
    public function test_the_name_never_leaves_the_space_of_the_rubric(): void
    {
        foreach (['Jo', 'Fabio', 'Ângela', 'Í Castro Filho', 'Maximiliano', 'Guilherme', 'F Moura', 'Yggy', str_repeat('W', 24)] as $name) {
            $fit = PdfFont::rubric($name, PdfService::INITIALS_W, PdfService::INITIALS_NAME_H);
            $box = imagettfbbox($fit['size'] * 75, 0, resource_path('fonts/web/ms-madi/MsMadi-Regular.ttf'), $name); // 100 px por ponto
            $this->assertGreaterThanOrEqual(-0.05, $fit['x'] + $box[0] / 100, $name);
            $this->assertLessThanOrEqual(PdfService::INITIALS_W + 0.05, $fit['x'] + $box[2] / 100, $name);
            $this->assertGreaterThanOrEqual(-0.05, $fit['y'] + $box[7] / 100, $name);
            $this->assertLessThanOrEqual(PdfService::INITIALS_NAME_H + 0.05, $fit['y'] + $box[1] / 100, $name);
        }
        $this->assertNull(PdfFont::rubric('—ƀ', 27, 10), 'letra que a Ms Madi não tem: sai na Arial');
    }

    /** Rodapé com faixa de cor ou imagem (23/12/2026): o carimbo vai por cima, com fundo branco, sem cobrir o texto do documento. */
    public function test_the_stamp_goes_over_a_colored_or_image_footer_but_never_over_text(): void
    {
        $photo = function (): string {
            $im = imagecreatetruecolor(600, 200);
            for ($x = 0; $x < 600; $x++) {
                for ($y = 0; $y < 200; $y++) {
                    imagesetpixel($im, $x, $y, imagecolorallocate($im, ($x * 7 + $y * 13) % 200, ($x * 3 + $y * 5) % 160, ($x + $y * 11) % 220));
                }
            }
            ob_start();
            imagepng($im);

            return '@'.ob_get_clean();
        };
        $band = function (OdsFpdi $pdf) {
            $pdf->Rect(0, self::H - 110, self::W, 110, 'F', [], [0, 32, 80]);
            $pdf->SetTextColor(255, 255, 255);
            $pdf->Text(60, self::H - 80, 'Cidade - UF');
        };
        $this->render('rodape-de-cor', $band, 1);
        $this->assertSame([], $this->noRoom['stamp'], 'faixa de cor');
        $this->render('rodape-de-imagem', fn (OdsFpdi $pdf) => $pdf->Image($photo(), 0, self::H - 150, self::W, 150), 1);
        $this->assertSame([], $this->noRoom['stamp'], 'imagem');
        $this->render('pagina-inteira-de-imagem', fn (OdsFpdi $pdf) => $pdf->Image($photo(), 0, 0, self::W, self::H), 1);
        $this->assertSame([], $this->noRoom['stamp'], 'página inteira de imagem');

        // Texto do documento em todo o pé da faixa: nenhum lugar, e a trilha diz a página.
        $this->render('rodape-de-texto', function (OdsFpdi $pdf) use ($band) {
            $band($pdf);
            $pdf->SetFont('helvetica', '', 7);
            for ($y = 45; $y > 5; $y -= 7) {
                $pdf->Text(4, self::H - $y, str_repeat('Endereço e telefones do escritório ', 6));
            }
        }, 1);
        $this->assertSame([1], $this->noRoom['stamp'], 'só texto');
    }

    /** A camada que só some na impressão aparece na tela e no documento assinado: conta como conteúdo. */
    public function test_content_hidden_only_in_printing_is_not_blank_space(): void
    {
        $pdf = new SamplePdf;
        $layer = $pdf->add('<< /Type /OCG /Name (SoTela) /Usage << /Print << /PrintState /OFF >> >> >>');
        $pdf->catalog['OCProperties'] = "<< /OCGs [{$layer} 0 R] /D << /ON [{$layer} 0 R] /AS [<< /Event /Print /Category [/Print] /OCGs [{$layer} 0 R] >>] >> >>";
        $pdf->page("/OC /L1 BDC\n0 0 0 rg 500 400 60 60 re f\nEMC\n", resources: "/Properties << /L1 {$layer} 0 R >>");
        $file = tempnam(sys_get_temp_dir(), 'odt');
        file_put_contents($file, $pdf->bytes());
        try {
            $ink = PageInk::open($file);
            $this->assertFalse($ink->blank(1, self::W, self::H, 500, self::H - 460, 60, 60));
            $this->assertTrue($ink->blank(1, self::W, self::H, 100, self::H - 460, 60, 60));
        } finally {
            unlink($file);
            isset($ink) && $ink->close();
        }
    }

    /** Sem o Ghostscript não dá para saber onde há conteúdo: nada é desenhado às cegas. */
    public function test_without_ghostscript_nothing_is_drawn_blindly(): void
    {
        config(['services.ghostscript.binary' => '/nao/existe/gs']);
        [$slots] = $this->render('sem-ghostscript', fn (OdsFpdi $pdf) => $this->text($pdf, 71, 71));
        $this->assertSame([], $slots);
        $this->assertSame([1], $this->noRoom['stamp']);
        $this->assertCount(10, $this->noRoom['initials']);
    }

    /** O que mal se vê também é conteúdo: um fio, um texto cinza-claro, letra branca numa faixa de cor. */
    public function test_faint_content_is_not_blank_space(): void
    {
        $file = tempnam(sys_get_temp_dir(), 'odt');
        file_put_contents($file, (new SamplePdf)->page("0 G .1 w 60 700.3 m 200 700.3 l S\n.85 g ".SamplePdf::text(60, 600, 'texto cinza-claro', 8)
            .'q .7 g 40 480 200 60 re f 1 g '.SamplePdf::text(60, 505, 'letra branca na faixa', 8).'Q')->bytes());
        try {
            $ink = PageInk::open($file);
            foreach ([700 => 'fio', 604 => 'texto claro', 508 => 'letra branca'] as $y => $what) {
                $this->assertFalse($ink->blank(1, self::W, self::H, 62, self::H - $y - 5, 60, 10), $what);
            }
            $this->assertTrue($ink->blank(1, self::W, self::H, 62, self::H - 665, 60, 40));
            $this->assertFalse($ink->blank(2, self::W, self::H, 62, 100, 60, 40), 'página que não foi lida');
        } finally {
            unlink($file);
            isset($ink) && $ink->close();
        }
    }

    /** Mesmo x em todas e uma embaixo da outra, sem encostar. */
    protected function assertColumn(array $slots, int $count, float $x): void
    {
        $this->assertCount($count, $slots);
        foreach ($slots as $i => $s) {
            $this->assertEqualsWithDelta($x, $s['x'], 0.1);
            if ($i) {
                $this->assertGreaterThanOrEqual($slots[$i - 1]['y'] + 22, $s['y'], 'uma por linha');
            }
        }
    }

    protected function text(OdsFpdi $pdf, float $left, float $right): void
    {
        PdfFont::register($pdf);
        $pdf->SetFont(PdfFont::FAMILY, '', 10);
        $pdf->SetTextColor(0, 0, 0);
        $pdf->setCellPaddings(0, 0, 0, 0);
        $line = str_repeat('Cláusula do contrato entre o comprador e a vendedora, com os encargos de mora e os honorários. ', 90);
        $pdf->MultiCell(self::W - $left - $right, 760, $line, 0, 'J', false, 1, $left, 36, true, 0, false, true, 760, 'T', true);
        $pdf->Rect($left, 780, self::W - $left - $right, 2, 'F', [], [0, 0, 0]);
    }

    /** @return list<list<array{x: float, y: float}>> os lugares das rubricas de cada página */
    protected function render(string $name, callable $draw, int $people = 10): array
    {
        $source = new OdsFpdi('P', 'pt');
        $source->setPrintHeader(false);
        $source->setPrintFooter(false);
        $source->SetAutoPageBreak(false);
        $source->SetMargins(0, 0, 0);
        $source->AddPage('P', [self::W, self::H]);
        $draw($source);

        $spy = new class(app(DocumentStorage::class)) extends PdfService
        {
            public array $slots = [];

            public array $ids = [];

            protected function initials(OdsFpdi $pdf, Collection $people, array $slots, string $tz): void
            {
                $this->slots[] = $slots;
                $this->ids[] = $people->map(fn (Recipient $r) => self::initialsId($r))->all();
                parent::initials($pdf, $people, $slots, $tz);
            }
        };
        $sender = User::factory()->create();
        $this->actingAs($sender)->post(route('envelopes.store'))->assertRedirect();
        $env = Envelope::latest()->latest('id')->first();
        $this->postJson(route('documents.store', $env), ['files' => [UploadedFile::fake()->createWithContent("{$name}.pdf", $source->Output('', 'S'))]])->assertOk();
        $env->forceFill(['envelope_id_stamping' => true, 'status' => 'sent'])->save();
        $names = ['Ricardo', 'João Freitas Zanetti', 'Ângela Gomes Prado', 'Álvaro Assis Ferreira', 'Paulo Farias Vieira', 'Olga Barros Zanetti', 'Gustavo Campos', 'Pedro Freitas Zanetti', 'Pedro Farias Moura', 'Ana Dias Zanetti'];
        for ($i = 0; $i < $people; $i++) {
            Recipient::create(['envelope_id' => $env->id, 'type' => 'signer', 'name' => $names[$i % 10], 'email' => "p{$i}@example.com", 'channel' => 'email', 'auth_method' => 'link',
                'routing_order' => $i + 1, 'status' => 'signed', 'signed_at' => now(), 'signature_hash' => $i === 9 ? null : sprintf('C1041%dAB57F3', $i), 'initials' => true])->forceFill(['initialed_at' => now()])->save();
        }
        $final = $spy->renderFinal($env->fresh());
        $this->noRoom = $spy->noRoom;
        $this->ids = $spy->ids;
        if ($out = getenv('INITIALS_SAMPLE_OUT')) {
            file_put_contents("{$out}/{$name}.pdf", $final);
        }

        return $spy->slots;
    }
}
