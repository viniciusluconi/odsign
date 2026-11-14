<?php

namespace Tests\Feature;

use App\Support\SvgPath;
use App\Support\Trail;
use Svg\Document;
use Svg\Style;
use Svg\Surface\SurfaceInterface;
use Tests\TestCase;

/**
 * Marca na trilha em PDF: a php-svg-lib do DomPDF descarta o arco com dx = −dy, e o símbolo saía cortado no canto de
 * baixo à direita (e o pingo do "i" do logotipo também); os arcos viram curvas de Bézier antes de chegar a ela.
 */
class SvgPathTest extends TestCase
{
    public function test_symbol_arcs_become_curves_on_the_same_circles(): void
    {
        $this->assertSame(
            'M0 0L50 0C77.6142 0 100 22.3858 100 50C100 77.6142 77.6142 100 50 100C22.3858 100 0 77.6142 0 50Z'
            .'M25 50C25 63.8071 36.1929 75 50 75C63.8071 75 75 63.8071 75 50C75 36.1929 63.8071 25 50 25C36.1929 25 25 36.1929 25 50Z',
            SvgPath::withoutArcs('M0 0H50A50 50 0 0 1 100 50A50 50 0 0 1 50 100A50 50 0 0 1 0 50ZM25 50A25 25 0 1 0 75 50A25 25 0 1 0 25 50Z'),
        );
    }

    public function test_relative_commands_glued_flags_and_smooth_curve_after_an_arc(): void
    {
        // "1010" = bandeiras 1 e 0 e o número 10; o s depois do arco parte do ponto atual (arco não é curva C)
        $this->assertSame(
            'M10 10C10 12.7614 12.2386 15 15 15C17.7614 15 20 12.7614 20 10C20 10 25 5 30 10Z',
            SvgPath::withoutArcs('m10 10a5 5 0 1010 0s5-5 10 0z'),
        );
        // Sem arco, ou com algo que não dá para ler (bandeira 2), o caminho fica como veio
        $this->assertSame('M356.71 85.5H370.32V30.86H356.71Z', SvgPath::withoutArcs('M356.71 85.5H370.32V30.86H356.71Z'));
        $this->assertSame('M0 0A5 5 0 2 0 10 0', SvgPath::withoutArcs('M0 0A5 5 0 2 0 10 0'));
    }

    public function test_dompdf_draws_the_whole_brand_symbol_and_logo(): void
    {
        // Contorno com os três cantos redondos (o de baixo à direita era o que sumia) e o furo inteiro
        $this->assertSame(['100 50', '50 100', '0 50', '50 75', '75 50', '50 25', '25 50'], $this->curveEnds('brand/odsign-simbolo-ultramar.svg'));

        $logo = $this->curveEnds('brand/odsign-horizontal-cor.svg');
        foreach (['50 100', '371.71 18', '364.21 25.5', '356.71 18'] as $end) {
            $this->assertContains($end, $logo, 'canto do símbolo e do pingo do "i"');
        }
    }

    /** @return list<string> pontos finais das curvas que a php-svg-lib desenha com o SVG preparado por Trail::svg */
    protected function curveEnds(string $brand): array
    {
        $uri = (string) Trail::svg(public_path($brand));
        $file = (string) tempnam(sys_get_temp_dir(), 'svg');
        file_put_contents($file, base64_decode(explode(',', $uri, 2)[1]));
        $ends = [];
        $surface = $this->createStub(SurfaceInterface::class);
        $surface->method('getStyle')->willReturn(new Style);
        $surface->method('bezierCurveTo')->willReturnCallback(function (...$args) use (&$ends): void {
            $ends[] = round($args[4], 2).' '.round($args[5], 2);
        });
        try {
            $doc = new Document;
            $doc->loadFile($file);
            $doc->render($surface);
        } finally {
            @unlink($file);
        }

        return $ends;
    }
}
