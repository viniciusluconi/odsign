<?php

namespace App\Services\Identity;

use GdImage;

/**
 * Acha um documento seguro na mão perto da moldura da selfie: o retângulo inteiro do cartão, em pé ou deitado e
 * inclinado até 24°, no lugar de duas bordas retas soltas (22/12/2026), que também existem em janela, porta, muro e
 * tecido. Não lê o documento nem diz qual é: só mede se há ali um retângulo com a cara de um documento.
 *
 * Como funciona, numa versão pequena da área: para cada inclinação, cada retângulo do tamanho de um documento recebe a
 * fração de cada lado que tem mesmo uma borda; os melhores passam por uma votação de árvores de decisão pequenas, que
 * olha os lados, o tamanho, as letras e linhas dentro e a bagunça em volta. Os pesos ficam em
 * resources/identity/card-model.json e são os mesmos da análise ao vivo da página (resources/js/lib/cardFinder.ts):
 * mudou a conta aqui, mude lá.
 */
final class CardFinder
{
    /** Largura da versão reduzida da área de busca. */
    public const WIDTH = 160;

    /** Folga em volta da moldura do documento, em frações da largura e da altura dela. */
    public const MARGIN_X = 0.3;

    public const MARGIN_Y = 0.4;

    /** Inclinações testadas, em graus. */
    public const ANGLES = [0, -4, 4, -8, 8, -12, 12, -16, 16, -20, 20, -24, 24];

    /** Largura do documento sobre a da moldura, e as proporções (deitado: RG, CNH e passaporte; em pé). */
    public const SCALES = [0.6, 0.68, 0.77, 0.87, 0.98, 1.1, 1.24];

    public const RATIOS = [1.36, 1.5, 1.62, 0.7];

    /** Variação mínima entre pixels vizinhos numa borda do cartão e numa letra ou linha de dentro. */
    public const EDGE = 6;

    public const DETAIL = 10;

    /** @var array{base: float, rate: float, trees: list<list<array{0: int, 1: float, 2: int, 3: int}>>}|null */
    protected static ?array $model = null;

    public static function path(): string
    {
        return resource_path('identity/card-model.json');
    }

    /**
     * O retângulo mais parecido com um documento perto da moldura, ou null quando não há nenhum retângulo. A pontuação
     * vai de negativa (não parece) a positiva (parece); quem chama compara com o limite.
     *
     * @param  array{x: float, y: float, w: float, h: float}  $frame  moldura do documento, em pixels da imagem
     * @return array{score: float, angle: int, ratio: float, sides: list<float>}|null
     */
    public function find(GdImage $img, array $frame): ?array
    {
        $x0 = max(0, (int) round($frame['x'] - self::MARGIN_X * $frame['w']));
        $y0 = max(0, (int) round($frame['y'] - self::MARGIN_Y * $frame['h']));
        $x1 = min(imagesx($img), (int) round($frame['x'] + (1 + self::MARGIN_X) * $frame['w']));
        $y1 = min(imagesy($img), (int) round($frame['y'] + (1 + self::MARGIN_Y) * $frame['h']));
        if ($x1 - $x0 < 60 || $y1 - $y0 < 40) {
            return null;
        }
        $w = self::WIDTH;
        $h = min(2 * $w, max(24, (int) round(($y1 - $y0) * $w / ($x1 - $x0))));
        $small = imagecreatetruecolor($w, $h);
        imagecopyresampled($small, $img, 0, 0, $x0, $y0, $w, $h, $x1 - $x0, $y1 - $y0);
        $gray = [];
        for ($y = 0; $y < $h; $y++) {
            for ($x = 0; $x < $w; $x++) {
                $c = imagecolorat($small, $x, $y);
                $gray[] = (int) ((($c >> 16) & 0xFF) * 0.299 + (($c >> 8) & 0xFF) * 0.587 + ($c & 0xFF) * 0.114);
            }
        }

        return $this->best($gray, $w, $h, $frame['w'] * $w / ($x1 - $x0));
    }

    /**
     * @param  list<int>  $gray  luminosidade da área reduzida, linha a linha
     * @param  float  $frame  largura da moldura nessa escala
     * @return array{score: float, angle: int, ratio: float, sides: list<float>}|null
     */
    public function best(array $gray, int $w, int $h, float $frame): ?array
    {
        $best = null;
        foreach ($this->candidates($gray, $w, $h, $frame) as $c) {
            $score = self::score($c['features']);
            if (! $best || $score > $best['score']) {
                $best = ['score' => round($score, 3), 'angle' => $c['angle'], 'ratio' => round($c['w'] / $c['h'], 2), 'sides' => array_map(fn ($v) => round($v, 2), array_slice($c['features'], 0, 4))];
            }
        }

        return $best;
    }

    /**
     * Os retângulos com os lados mais completos (até 3 por inclinação e 10 no total), com as medidas da votação.
     *
     * @param  list<int>  $gray
     * @return list<array{angle: int, x: int, y: int, w: int, h: int, edges: float, features: list<float>}>
     */
    public function candidates(array $gray, int $w, int $h, float $frame): array
    {
        $soft = self::soften($gray, $w, $h);
        $all = [];
        foreach (self::ANGLES as $angle) {
            [$rows, $columns, $detail] = self::edges(self::rotate($soft, $w, $h, $angle), $w, $h);
            $found = [];
            foreach (self::SCALES as $scale) {
                foreach (self::RATIOS as $ratio) {
                    $cw = (int) ($frame * $scale * ($ratio > 1 ? 1 : 0.7));
                    $ch = (int) ($cw / $ratio);
                    if ($ch >= 20 && ($c = self::place($rows, $columns, $w, $h, $cw, $ch))) {
                        $found[] = $c;
                    }
                }
            }
            usort($found, fn ($a, $b) => $b['edges'] <=> $a['edges']);
            $keep = [];
            foreach ($found as $c) {
                foreach ($keep as $k) {
                    $away = abs($c['x'] + $c['w'] / 2 - $k['x'] - $k['w'] / 2) + abs($c['y'] + $c['h'] / 2 - $k['y'] - $k['h'] / 2);
                    if ($away <= 0.15 * $frame && abs($c['w'] - $k['w']) <= 0.2 * $frame) {
                        continue 2;
                    }
                }
                $keep[] = $c;
                if (count($keep) === 3) {
                    break;
                }
            }
            foreach ($keep as $c) {
                $all[] = ['angle' => $angle] + $c + ['features' => self::features($c, $angle, $rows, $columns, $detail, $w, $h, $frame)];
            }
        }
        usort($all, fn ($a, $b) => $b['edges'] <=> $a['edges']);

        return array_slice($all, 0, 10);
    }

    /**
     * Melhor posição de um retângulo $cw × $ch: a que tem mais borda nos lados. O segundo pior lado pesa mais que o
     * pior, que a mão ou o cabelo costuma cobrir.
     *
     * @param  list<int>  $rows
     * @param  list<int>  $columns
     * @return array{x: int, y: int, w: int, h: int, edges: float, sides: list<float>}|null
     */
    protected static function place(array $rows, array $columns, int $w, int $h, int $cw, int $ch): ?array
    {
        $mx = (int) ($cw * 0.06);
        $my = (int) ($ch * 0.06);
        $lx = $cw - 2 * $mx;
        $ly = $ch - 2 * $my;
        $stride = $w + 1;
        $best = null;
        $max = 0.5;
        for ($y = 1; $y < $h - $ch - 1; $y += 2) {
            $top = $y * $stride + $mx;
            $bottom = $top + $ch * $stride;
            $a = ($y + $my) * $w;
            $b = $a + $ly * $w;
            for ($x = 1; $x < $w - $cw - 1; $x += 2) {
                $t = ($rows[$top + $x + $lx] - $rows[$top + $x]) / $lx;
                $u = ($rows[$bottom + $x + $lx] - $rows[$bottom + $x]) / $lx;
                if ($t < 0.35 && $u < 0.35) {
                    continue;
                }
                $l = ($columns[$b + $x] - $columns[$a + $x]) / $ly;
                $r = ($columns[$b + $x + $cw] - $columns[$a + $x + $cw]) / $ly;
                // Os quatro em ordem crescente, sem chamar sort() a cada posição.
                [$p, $q] = $t < $u ? [$t, $u] : [$u, $t];
                [$i, $j] = $l < $r ? [$l, $r] : [$r, $l];
                [$s0, $m0] = $p < $i ? [$p, $i] : [$i, $p];
                [$m1, $s3] = $q < $j ? [$q, $j] : [$j, $q];
                [$s1, $s2] = $m0 < $m1 ? [$m0, $m1] : [$m1, $m0];
                $edges = 0.2 * $s0 + 0.5 * $s1 + 0.2 * $s2 + 0.1 * $s3;
                if ($edges > $max) {
                    $max = $edges;
                    $best = ['x' => $x, 'y' => $y, 'w' => $cw, 'h' => $ch, 'edges' => $edges, 'sides' => [$s0, $s1, $s2, $s3]];
                }
            }
        }

        return $best;
    }

    /**
     * Medidas da votação: os quatro lados (do pior ao melhor) e a média deles, os detalhes dentro (letras, foto, linhas)
     * e em volta, quanto os lados continuam depois dos cantos, a linha reta mais longa que atravessa o interior (grade de janela, prateleira), o tamanho sobre o da
     * moldura, a inclinação e se está em pé.
     *
     * @param  array{x: int, y: int, w: int, h: int, edges: float, sides: list<float>}  $c
     * @return list<float>
     */
    protected static function features(array $c, int $angle, array $rows, array $columns, array $detail, int $w, int $h, float $frame): array
    {
        ['x' => $x, 'y' => $y, 'w' => $cw, 'h' => $ch] = $c;
        $mx = max(1, (int) ($cw * 0.06));
        $my = max(1, (int) ($ch * 0.06));
        $stride = $w + 1;
        $sum = fn ($xa, $ya, $xb, $yb) => $detail[$yb * $stride + $xb] - $detail[$ya * $stride + $xb] - $detail[$yb * $stride + $xa] + $detail[$ya * $stride + $xa];
        $inside = $sum($x + 2 * $mx, $y + 2 * $my, $x + $cw - 2 * $mx, $y + $ch - 2 * $my) / max(1, ($cw - 4 * $mx) * ($ch - 4 * $my));
        $m = max(4, (int) (0.12 * $cw));
        [$xa, $ya, $xb, $yb] = [max(0, $x - $m), max(0, $y - $m), min($w, $x + $cw + $m), min($h, $y + $ch + $m)];
        $around = ($sum($xa, $ya, $xb, $yb) - $sum($x - 1, $y - 1, $x + $cw + 1, $y + $ch + 1)) / max(1, ($xb - $xa) * ($yb - $ya) - ($cw + 2) * ($ch + 2));
        $across = 0;
        for ($q = $y + (int) ($ch * 0.15), $end = $y + (int) ($ch * 0.85); $q < $end; $q++) {
            $across = max($across, $rows[$q * $stride + $x + $cw - $mx] - $rows[$q * $stride + $x + $mx]);
        }
        $down = 0;
        for ($q = $x + (int) ($cw * 0.15), $end = $x + (int) ($cw * 0.85); $q < $end; $q++) {
            $down = max($down, $columns[($y + $ch - $my) * $w + $q] - $columns[($y + $my) * $w + $q]);
        }

        // Cada lado prolongado para além dos dois cantos: a borda do cartão acaba ali; a de muro, porta ou grade continua.
        $run = fn (array $sums, int $from, int $to, int $step, int $line) => $sums[$to * $step + $line] - $sums[$from * $step + $line];
        $beyond = [];
        $ex = max(6, (int) ($cw * 0.25));
        $ey = max(6, (int) ($ch * 0.25));
        [$xa, $xb, $xc, $xd] = [max(0, $x - $ex), max(0, $x - 2), min($w, $x + $cw + 3), min($w, $x + $cw + $ex)];
        foreach ([$y, $y + $ch] as $q) {
            $beyond[] = ($run($rows, $xa, $xb, 1, $q * $stride) + max(0, $run($rows, $xc, max($xc, $xd), 1, $q * $stride))) / max(1, $xb - $xa + max(0, $xd - $xc));
        }
        [$ya, $yb, $yc, $yd] = [max(0, $y - $ey), max(0, $y - 2), min($h, $y + $ch + 3), min($h, $y + $ch + $ey)];
        foreach ([$x, $x + $cw] as $q) {
            $beyond[] = ($run($columns, $ya, $yb, $w, $q) + max(0, $run($columns, $yc, max($yc, $yd), $w, $q))) / max(1, $yb - $ya + max(0, $yd - $yc));
        }
        sort($beyond);

        return [...$c['sides'], $c['edges'], array_sum($beyond) / 4, $beyond[2], $beyond[3], $inside, $around, $across / ($cw - 2 * $mx), $down / ($ch - 2 * $my), $cw / $frame, abs($angle) / 24, $ch > $cw ? 1.0 : 0.0];
    }

    /**
     * Bordas da área já girada: quantos pixels de borda deitada há em cada linha até cada ponto, quantos de borda em pé
     * em cada coluna (com 1 pixel de tolerância) e quantos pixels com detalhe no retângulo até cada ponto. Com essas
     * somas, medir um lado ou uma área custa sempre o mesmo.
     *
     * @param  list<float>  $l
     * @return array{0: list<int>, 1: list<int>, 2: list<int>}
     */
    protected static function edges(array $l, int $w, int $h): array
    {
        $size = $w * $h;
        $flat = array_fill(0, $size, 0);
        $steep = $flat;
        $fine = $flat;
        for ($y = 1; $y < $h - 1; $y++) {
            for ($x = 1, $p = $y * $w + 1; $x < $w - 1; $x++, $p++) {
                $gx = abs($l[$p + 1] - $l[$p - 1]);
                $gy = abs($l[$p + $w] - $l[$p - $w]);
                if ($gx + $gy < self::EDGE) {
                    continue;
                }
                if ($gx + $gy >= self::DETAIL) {
                    $fine[$p] = 1;
                }
                if ($gy >= self::EDGE && $gy >= 2 * $gx) {
                    $flat[$p] = $flat[$p - $w] = $flat[$p + $w] = 1;
                } elseif ($gx >= self::EDGE && $gx >= 2 * $gy) {
                    $steep[$p] = $steep[$p - 1] = $steep[$p + 1] = 1;
                }
            }
        }
        $rows = [];
        $columns = array_fill(0, $w, 0);
        $detail = array_fill(0, $w + 1, 0);
        $stride = $w + 1;
        for ($y = 0, $p = 0; $y < $h; $y++) {
            $n = 0;
            $d = 0;
            $rows[] = 0;
            $detail[] = 0;
            for ($x = 0; $x < $w; $x++, $p++) {
                $rows[] = $n += $flat[$p];
                $columns[] = $columns[$p] + $steep[$p];
                $detail[] = ($d += $fine[$p]) + $detail[$y * $stride + $x + 1];
            }
        }

        return [$rows, $columns, $detail];
    }

    /**
     * Média de 3 × 3, com a borda repetida.
     *
     * @param  list<int>  $l
     * @return list<float>
     */
    protected static function soften(array $l, int $w, int $h): array
    {
        $out = [];
        for ($y = 0; $y < $h; $y++) {
            $a = max(0, $y - 1) * $w;
            $b = $y * $w;
            $c = min($h - 1, $y + 1) * $w;
            for ($x = 0; $x < $w; $x++) {
                $i = $x > 0 ? $x - 1 : 0;
                $j = $x < $w - 1 ? $x + 1 : $x;
                $out[] = ($l[$a + $i] + $l[$a + $x] + $l[$a + $j] + $l[$b + $i] + $l[$b + $x] + $l[$b + $j] + $l[$c + $i] + $l[$c + $x] + $l[$c + $j]) / 9;
            }
        }

        return $out;
    }

    /**
     * Gira em torno do centro, com interpolação e a borda repetida.
     *
     * @param  list<float>  $l
     * @return list<float>
     */
    protected static function rotate(array $l, int $w, int $h, int $angle): array
    {
        if (! $angle) {
            return $l;
        }
        $cos = cos(deg2rad($angle));
        $sin = sin(deg2rad($angle));
        $cx = $w / 2;
        $cy = $h / 2;
        $maxX = $w - 1.001;
        $maxY = $h - 1.001;
        $out = [];
        for ($y = 0; $y < $h; $y++) {
            $sx = $cx - $cx * $cos - ($y - $cy) * $sin;
            $sy = $cy - $cx * $sin + ($y - $cy) * $cos;
            for ($x = 0; $x < $w; $x++, $sx += $cos, $sy += $sin) {
                $fx = $sx < 0 ? 0.0 : ($sx > $maxX ? $maxX : $sx);
                $fy = $sy < 0 ? 0.0 : ($sy > $maxY ? $maxY : $sy);
                $ix = (int) $fx;
                $iy = (int) $fy;
                $p = $iy * $w + $ix;
                $fx -= $ix;
                $fy -= $iy;
                $out[] = ($l[$p] * (1 - $fx) + $l[$p + 1] * $fx) * (1 - $fy) + ($l[$p + $w] * (1 - $fx) + $l[$p + $w + 1] * $fx) * $fy;
            }
        }

        return $out;
    }

    /**
     * Votação das árvores: cada nó é [medida, corte, nó se menor ou igual, nó se maior]; medida -1 é uma folha, com o
     * voto no lugar do corte.
     *
     * @param  list<float>  $f
     */
    protected static function score(array $f): float
    {
        self::$model ??= json_decode((string) file_get_contents(self::path()), true);
        $score = self::$model['base'];
        foreach (self::$model['trees'] as $tree) {
            $n = $tree[0];
            while ($n[0] >= 0) {
                $n = $tree[$f[$n[0]] <= $n[1] ? $n[2] : $n[3]];
            }
            $score += self::$model['rate'] * $n[1];
        }

        return $score;
    }
}
