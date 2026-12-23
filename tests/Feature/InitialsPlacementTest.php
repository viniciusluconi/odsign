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
        $this->assertLessThanOrEqual(self::H - 28, end($slots)['y'] + 22, 'acima do carimbo do envelope');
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

            protected function initials(OdsFpdi $pdf, Collection $people, array $slots, string $tz): void
            {
                $this->slots[] = $slots;
                parent::initials($pdf, $people, $slots, $tz);
            }
        };
        $sender = User::factory()->create();
        $this->actingAs($sender)->post(route('envelopes.store'))->assertRedirect();
        $env = Envelope::latest()->latest('id')->first();
        $this->postJson(route('documents.store', $env), ['files' => [UploadedFile::fake()->createWithContent("{$name}.pdf", $source->Output('', 'S'))]])->assertOk();
        $env->forceFill(['envelope_id_stamping' => true, 'status' => 'sent'])->save();
        $names = ['Ricardo', 'João Freitas Zanetti', 'Ângela Gomes Prado', 'Álvaro Assis Ferreira', 'Paulo Farias Vieira', 'Olga Barros Zanetti', 'Gustavo Campos', 'Pedro Freitas Zanetti', 'Júlia Farias Zanetti', 'Ana Dias Zanetti'];
        for ($i = 0; $i < $people; $i++) {
            Recipient::create(['envelope_id' => $env->id, 'type' => 'signer', 'name' => $names[$i % 10], 'email' => "p{$i}@example.com", 'channel' => 'email', 'auth_method' => 'link',
                'routing_order' => $i + 1, 'status' => 'signed', 'signed_at' => now(), 'initials' => true])->forceFill(['initialed_at' => now()])->save();
        }
        $final = $spy->renderFinal($env->fresh());
        $this->noRoom = $spy->noRoom;
        if ($out = getenv('INITIALS_SAMPLE_OUT')) {
            file_put_contents("{$out}/{$name}.pdf", $final);
        }

        return $spy->slots;
    }
}
