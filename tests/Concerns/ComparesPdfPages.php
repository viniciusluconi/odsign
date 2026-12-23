<?php

namespace Tests\Concerns;

use App\Services\Pdf\PageInk;
use Illuminate\Support\Facades\File;
use Symfony\Component\Process\Process;

/**
 * A invariante do documento: tudo o que aparecia na página enviada continua aparecendo no documento final, e tudo o que o
 * ODSign acrescenta cai em espaço em branco. As páginas são desenhadas pelo Ghostscript e comparadas ponto a ponto.
 */
trait ComparesPdfPages
{
    /** Diferença de cor (soma dos três canais) que conta como outra cor. */
    protected int $colorTolerance = 90;

    /** @var array<string, list<array{w: int, h: int, data: string}>> páginas já desenhadas neste teste */
    private array $drawn = [];

    /** Distância mínima, em pontos, entre o que o ODSign acrescenta e o conteúdo da página. */
    protected int $clearance = 2;

    protected function requireGhostscript(): void
    {
        if (! PageInk::ghostscript()) {
            $this->markTestSkipped('Ghostscript não instalado.');
        }
    }

    /**
     * Páginas de um PDF como aparecem na tela, a 72 pontos por polegada (um ponto da imagem = um ponto do PDF).
     *
     * @return list<array{w: int, h: int, data: string}> 3 bytes por ponto
     */
    protected function draw(string $pdf): array
    {
        if (isset($this->drawn[$key = hash('xxh128', $pdf)])) {
            return $this->drawn[$key];
        }
        $dir = sys_get_temp_dir().'/odt'.bin2hex(random_bytes(6));
        File::makeDirectory($dir);
        try {
            file_put_contents("{$dir}/in.pdf", $pdf);
            $process = new Process([(string) PageInk::ghostscript(), '-q', '-dSAFER', '-dBATCH', '-dNOPAUSE', '-dUseCropBox', '-dPrinted=false', '-sDEVICE=ppmraw', '-r72', '-dTextAlphaBits=4', '-dGraphicsAlphaBits=4', "-sOutputFile={$dir}/%04d.ppm", "{$dir}/in.pdf"], null, null, null, 60);
            $this->assertSame(0, $process->run(), $process->getErrorOutput().$process->getOutput());
            $pages = [];
            foreach (glob("{$dir}/*.ppm") ?: [] as $file) {
                $raw = (string) file_get_contents($file);
                $this->assertSame(1, preg_match('/^P6\s+(?:#[^\n]*\n\s*)*(\d+)\s+(\d+)\s+255\s/', $raw, $m));
                $pages[] = ['w' => (int) $m[1], 'h' => (int) $m[2], 'data' => substr($raw, strlen($m[0]))];
            }

            return $this->drawn[$key] = $pages;
        } finally {
            File::deleteDirectory($dir);
        }
    }

    /** Texto do PDF, na ordem em que aparece (até a página $last, quando dada). */
    protected function words(string $pdf, ?int $last = null): string
    {
        $file = tempnam(sys_get_temp_dir(), 'odt');
        try {
            file_put_contents($file, $pdf);
            $process = new Process([(string) PageInk::ghostscript(), '-q', '-dSAFER', '-dBATCH', '-dNOPAUSE', '-sDEVICE=txtwrite', '-sOutputFile=-', ...($last ? ["-dLastPage={$last}"] : []), $file], null, null, null, 60);
            $process->mustRun();

            return (string) preg_replace('/\s+/u', ' ', $process->getOutput());
        } finally {
            @unlink($file);
        }
    }

    /**
     * Cada letra do PDF na ordem em que foi escrita, com a posição em pontos a partir do canto superior esquerdo da página ($y é a
     * linha de base). O texto de uma célula vem inteiro, mesmo quebrado em várias linhas.
     *
     * @return list<array{page: int, left: int, right: int, y: int, text: string}>
     */
    protected function letters(string $pdf): array
    {
        $file = tempnam(sys_get_temp_dir(), 'odt');
        try {
            file_put_contents($file, $pdf);
            $process = new Process([(string) PageInk::ghostscript(), '-q', '-dSAFER', '-dBATCH', '-dNOPAUSE', '-sDEVICE=txtwrite', '-dTextFormat=0', '-sOutputFile=-', $file], null, null, null, 120);
            $process->mustRun();
            $letters = [];
            foreach (array_slice(explode('<page>', $process->getOutput()), 1) as $page => $xml) {
                preg_match_all('/<char bbox="(-?\d+) (-?\d+) (-?\d+) -?\d+" c="([^"]*)"/', $xml, $found, PREG_SET_ORDER);
                foreach ($found as [, $left, $y, $right, $char]) {
                    $letters[] = ['page' => $page + 1, 'left' => (int) $left, 'right' => (int) $right, 'y' => (int) $y, 'text' => html_entity_decode($char, ENT_QUOTES | ENT_XML1, 'UTF-8')];
                }
            }

            return $letters;
        } finally {
            @unlink($file);
        }
    }

    /**
     * @param  array{w: int, h: int, data: string}  $page
     * @return array{0: int, 1: int, 2: int}
     */
    protected function pixel(array $page, float $x, float $y): array
    {
        return array_values(unpack('C3', $page['data'], 3 * ((int) $y * $page['w'] + (int) $x)));
    }

    /**
     * Compara a página enviada com a do documento final.
     *
     * @param  array{w: int, h: int, data: string}  $before
     * @param  array{w: int, h: int, data: string}  $after
     * @param  list<array{x: float, y: float, w: float, h: float}>  $fields  campos posicionados por quem enviou (podem cobrir)
     * @return array{lost: int, over: int, box: string} pontos do original que sumiram, pontos acrescentados em cima dele ou encostados e onde
     */
    protected function comparePages(array $before, array $after, array $fields = []): array
    {
        [$w, $h] = [$before['w'], $before['h']];
        if (abs($after['w'] - $w) > 1 || abs($after['h'] - $h) > 1) {
            return ['lost' => $w * $h, 'over' => 0, 'box' => "tamanho {$w}×{$h} → {$after['w']}×{$after['h']}"];
        }
        $row = $w * 3;
        // A cor do papel é a mais comum da página (uma linha a cada quatro basta).
        $colors = [];
        for ($y = 0; $y < $h; $y += 4) {
            foreach (array_count_values(str_split(substr($before['data'], $y * $row, $row), 3)) as $color => $count) {
                $colors[$color] = ($colors[$color] ?? 0) + $count;
            }
        }
        arsort($colors);
        $paper = array_values(unpack('C3', (string) array_key_first($colors)));
        $at = function (array $page, int $x, int $y): array {
            $i = 3 * (min($page['h'] - 1, max(0, $y)) * $page['w'] + min($page['w'] - 1, max(0, $x)));

            return [ord($page['data'][$i]), ord($page['data'][$i + 1]), ord($page['data'][$i + 2])];
        };
        $far = fn (array $a, array $b) => abs($a[0] - $b[0]) + abs($a[1] - $b[1]) + abs($a[2] - $b[2]) > $this->colorTolerance;
        // Um ponto de folga: a mesma linha desenhada por outro caminho pode cair no ponto vizinho.
        $missing = function (array $color, array $page, int $x, int $y) use ($at, $far): bool {
            foreach ([0, -1, 1] as $dy) {
                foreach ([0, -1, 1] as $dx) {
                    if (! $far($color, $at($page, $x + $dx, $y + $dy))) {
                        return false;
                    }
                }
            }

            return true;
        };
        $lost = $over = 0;
        $box = [PHP_INT_MAX, PHP_INT_MAX, 0, 0];
        for ($y = 0; $y < $h; $y++) {
            $a = substr($before['data'], $y * $row, $row);
            $b = $w === $after['w'] ? substr($after['data'], $y * $row, $row) : str_repeat("\xFF", $row);
            // Só os pontos diferentes: o ou exclusivo das duas linhas é zero onde elas são iguais.
            $changes = $a ^ $b;
            for ($i = strspn($changes, "\0"); $i < $row; $i += strspn($changes, "\0", $i)) {
                $x = intdiv($i, 3);
                $i = 3 * ($x + 1);
                foreach ($fields as $f) {
                    if ($x >= $f['x'] - 1 && $x <= $f['x'] + $f['w'] + 1 && $y >= $f['y'] - 1 && $y <= $f['y'] + $f['h'] + 1) {
                        continue 2;
                    }
                }
                $was = $at($before, $x, $y);
                $now = $at($after, $x, $y);
                $wrong = false;
                if ($far($was, $paper) && $missing($was, $after, $x, $y)) {
                    $lost++;
                    $wrong = true;
                } elseif ($far($now, $was) && $missing($now, $before, $x, $y)) {
                    for ($dy = -$this->clearance; $dy <= $this->clearance && ! $wrong; $dy++) {
                        for ($dx = -$this->clearance; $dx <= $this->clearance && ! $wrong; $dx++) {
                            $wrong = $far($at($before, $x + $dx, $y + $dy), $paper);
                        }
                    }
                    $over += $wrong ? 1 : 0;
                }
                if ($wrong) {
                    $box = [min($box[0], $x), min($box[1], $y), max($box[2], $x), max($box[3], $y)];
                }
            }
        }

        return ['lost' => $lost, 'over' => $over, 'box' => $lost + $over ? implode(',', $box) : ''];
    }

    /**
     * @param  list<array{w: int, h: int, data: string}>  $before
     * @param  list<array{w: int, h: int, data: string}>  $after
     * @param  array<int, list<array{x: float, y: float, w: float, h: float}>>  $fields  por página (a partir de 0)
     */
    protected function assertPagesKept(array $before, array $after, string $name, array $fields = []): void
    {
        $this->assertGreaterThanOrEqual(count($before), count($after), "{$name}: faltam páginas");
        foreach ($before as $i => $page) {
            $result = $this->comparePages($page, $after[$i], $fields[$i] ?? []);
            $where = "{$name}, página ".($i + 1).", em {$result['box']}";
            $this->assertLessThanOrEqual(3, $result['lost'], "Sumiu conteúdo do original: {$where}");
            $this->assertLessThanOrEqual(3, $result['over'], "O ODSign desenhou em cima do conteúdo ou encostado nele: {$where}");
        }
    }
}
