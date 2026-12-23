<?php

namespace App\Services\Identity;

use GdImage;

/**
 * Análise da foto do documento pessoal (GD, sem dependências): luminosidade, contraste, nitidez, reflexo, densidade
 * de bordas, as bordas retas do cartão perto das margens do recorte (a moldura da câmera recorta o documento com
 * folga de 5%), o conteúdo espalhado pela moldura (`coverage`) e o desfoque (`blur`). É o mesmo critério da análise ao
 * vivo no navegador (resources/js/lib/idCapture.ts), que pinta a moldura de verde (a foto só sai pelo botão); aqui ele
 * é refeito sobre a imagem recebida, sem confiar no que o navegador informou.
 */
final class ImageAnalyzer
{
    /** Largura da versão reduzida usada nas medidas (a mesma do navegador). */
    public const WIDTH = 360;

    /** Largura do recorte na medida do desfoque (a mesma do navegador: BLUR_WIDTH em idCapture.ts). */
    public const BLUR_WIDTH = 480;

    /** Tamanho da média que borra a foto de novo na medida do desfoque (o padrão do skimage.measure.blur_effect). */
    public const BLUR_FILTER = 11;

    /**
     * Faixas em que se procura a borda do cartão, a partir da margem do recorte: a larga acha o documento menor que a
     * moldura; a estreita, só em volta da linha dela, o que tem muito texto junto da borda (RG e passaporte abertos).
     */
    public const BANDS = [0.24, 0.155];

    /**
     * Critérios da borda: trechos do lado com pico (de 8), pico mínimo, quantas vezes a mediana da faixa ele tem e o
     * menor valor contado como mediana.
     */
    public const STRICT = [5, 14, 2.2, 2];

    public const TOLERANT = [4, 10, 1.8, 2];

    public const FAINT = [5, 4, 2.0, 0.8];

    /** Largura do recorte em pé, em alturas da foto: os lados do RG e do passaporte abertos caem nas faixas dele. */
    public const STANDING_RATIO = 0.9;

    /**
     * As bordas do cartão são procuradas junto às margens (o recorte do documento pessoal tem só 5% de folga; o da selfie
     * é procurado pelo CardFinder). $tolerant: bordas pelo critério tolerante da análise ao vivo, que acha também a borda
     * suave do cartão claro sobre a mesa clara. A luz (`light`) é o ponto claro da foto (percentil 97), e não a média: um
     * documento preto com boa luz não é uma foto escura. A página mede o mesmo recorte com a mesma conta (`measureShot` em
     * idCapture.ts): mudou aqui, mude lá.
     *
     * @return array{light: int, brightness: float, contrast: float, sharpness: float, glare: float, density: float, sides: int, side_flags: array<string, bool>, coverage: int}
     */
    public function analyze(GdImage $img, bool $tolerant = false): array
    {
        ['w' => $w, 'h' => $h, 'l' => $l] = $this->luma($img);
        // Área interna: sem as faixas das margens (fundo e bordas do cartão).
        $x0 = max(1, (int) ($w * 0.12));
        $x1 = min($w - 2, (int) ($w * 0.88));
        $y0 = max(1, (int) ($h * 0.15));
        $y1 = min($h - 2, (int) ($h * 0.85));
        $n = 0;
        $sum = 0;
        $sq = 0;
        $glare = 0;
        $edges = 0;
        $lap = 0;
        $lapSq = 0;
        $levels = array_fill(0, 256, 0);
        for ($y = $y0; $y < $y1; $y++) {
            $row = $y * $w;
            for ($x = $x0; $x < $x1; $x++) {
                $v = $l[$row + $x];
                $levels[$v]++;
                $n++;
                $sum += $v;
                $sq += $v * $v;
                if ($v >= 250) {
                    $glare++;
                }
                $left = $l[$row + $x - 1];
                $right = $l[$row + $x + 1];
                $up = $l[$row - $w + $x];
                $down = $l[$row + $w + $x];
                if (abs($right - $left) + abs($down - $up) > 48) {
                    $edges++;
                }
                $lv = 4 * $v - $left - $right - $up - $down;
                $lap += $lv;
                $lapSq += $lv * $lv;
            }
        }
        $n = max(1, $n);
        $mean = $sum / $n;
        $lapMean = $lap / $n;
        $light = 255;
        for ($above = $levels[$light]; $light > 0 && $above <= $n * 0.03;) {
            $above += $levels[--$light];
        }
        $flags = $tolerant ? $this->sides($l, $w, $h, self::TOLERANT) : $this->sides($l, $w, $h, self::STRICT, [self::BANDS[0]]);

        return [
            'light' => $light,
            'brightness' => round($mean, 1),
            'contrast' => round(sqrt(max(0, $sq / $n - $mean * $mean)), 1),
            'sharpness' => round(max(0, $lapSq / $n - $lapMean * $lapMean), 1),
            'glare' => round($glare / $n, 4),
            'density' => round($edges / $n, 4),
            'sides' => count(array_filter($flags)),
            'side_flags' => $flags,
            'coverage' => $this->coverage($l, $w, $h),
        ];
    }

    /**
     * Luminância (0–255) da imagem reduzida para WIDTH de largura, linha a linha.
     *
     * @return array{w: int, h: int, l: list<int>}
     */
    public function luma(GdImage $img, int $width = self::WIDTH): array
    {
        $h = max(3, (int) round(imagesy($img) * $width / max(1, imagesx($img))));
        $small = imagecreatetruecolor($width, $h);
        imagecopyresampled($small, $img, 0, 0, 0, 0, $width, $h, imagesx($img), imagesy($img));

        return ['w' => $width, 'h' => $h, 'l' => $this->pixels($small)];
    }

    /**
     * Desfoque da área interna (0 = nítida, 1 = toda borrada), pela métrica de Crété-Roffet et al. ("The blur effect",
     * SPIE 2007), a mesma do skimage.measure.blur_effect e da análise ao vivo (blurEffect em idCapture.ts): compara as
     * variações da foto com as de uma cópia borrada de novo (média de 11 px em cada direção). Na foto nítida, borrar de
     * novo apaga boa parte das variações; na já borrada (fora de foco ou tremida), quase nada muda. Por ser uma razão,
     * não depende de quanto texto o documento tem, ao contrário da variância do laplaciano (o verso claro da CNH, nítido,
     * tem bem menos detalhe que a frente). Medida na área interna do recorte reduzido a BLUR_WIDTH (sem ampliar a foto
     * menor que isso); vale a pior das duas direções (tremida é borrada numa direção só).
     */
    public function blur(GdImage $img): float
    {
        $sw = imagesx($img);
        $sh = imagesy($img);
        $w = min(self::BLUR_WIDTH, $sw);
        $h = max(8, (int) round($sh * $w / $sw));
        $x0 = max(1, (int) ($w * 0.12));
        $x1 = min($w - 2, (int) ($w * 0.88));
        $y0 = max(1, (int) ($h * 0.15));
        $y1 = min($h - 2, (int) ($h * 0.85));
        // Só a área interna, com folga para a média e o Sobel, reduzida à escala da medida.
        $m = intdiv(self::BLUR_FILTER, 2) + 2;
        $ax = max(0, $x0 - $m);
        $ay = max(0, $y0 - $m);
        $aw = min($w, $x1 + $m) - $ax;
        $ah = min($h, $y1 + $m) - $ay;
        $k = $sw / $w;
        $small = imagecreatetruecolor($aw, $ah);
        imagecopyresampled($small, $img, 0, 0, (int) round($ax * $k), (int) round($ay * $k), $aw, $ah, (int) round($aw * $k), (int) round($ah * $k));
        $l = $this->pixels($small);

        return round(max(
            $this->blurAlong($l, $aw, $ah, $x0 - $ax, $x1 - $ax, $y0 - $ay, $y1 - $ay, true),
            $this->blurAlong($l, $aw, $ah, $x0 - $ax, $x1 - $ax, $y0 - $ay, $y1 - $ay, false),
        ), 3);
    }

    /**
     * Desfoque numa direção: Sobel da foto (S) e da foto borrada de novo só nessa direção (B, média de BLUR_FILTER
     * px com a borda repetida); (ΣS − Σmax(0, S − B)) / ΣS na área [x0, x1) × [y0, y1).
     *
     * @param  list<int>  $l
     */
    protected function blurAlong(array $l, int $w, int $h, int $x0, int $x1, int $y0, int $y1, bool $alongX): float
    {
        $r = intdiv(self::BLUR_FILTER, 2);
        $n = 2 * $r + 1;
        $b = [];
        if ($alongX) {
            for ($y = $y0 - 1; $y <= $y1; $y++) {
                $row = $y * $w;
                $s = 0;
                for ($i = -$r; $i <= $r; $i++) {
                    $s += $l[$row + min($w - 1, max(0, $x0 - 1 + $i))];
                }
                for ($x = $x0 - 1; $x <= $x1; $x++) {
                    $b[$row + $x] = $s / $n;
                    $s += $l[$row + min($w - 1, $x + 1 + $r)] - $l[$row + max(0, $x - $r)];
                }
            }
        } else {
            for ($x = $x0 - 1; $x <= $x1; $x++) {
                $s = 0;
                for ($i = -$r; $i <= $r; $i++) {
                    $s += $l[min($h - 1, max(0, $y0 - 1 + $i)) * $w + $x];
                }
                for ($y = $y0 - 1; $y <= $y1; $y++) {
                    $b[$y * $w + $x] = $s / $n;
                    $s += $l[min($h - 1, $y + 1 + $r) * $w + $x] - $l[max(0, $y - $r) * $w + $x];
                }
            }
        }
        $m1 = 0.0;
        $m2 = 0.0;
        for ($y = $y0; $y < $y1; $y++) {
            for ($x = $x0; $x < $x1; $x++) {
                $i = $y * $w + $x;
                if ($alongX) {
                    $s = abs($l[$i - $w + 1] + 2 * $l[$i + 1] + $l[$i + $w + 1] - $l[$i - $w - 1] - 2 * $l[$i - 1] - $l[$i + $w - 1]);
                    $t = abs($b[$i - $w + 1] + 2 * $b[$i + 1] + $b[$i + $w + 1] - $b[$i - $w - 1] - 2 * $b[$i - 1] - $b[$i + $w - 1]);
                } else {
                    $s = abs($l[$i + $w - 1] + 2 * $l[$i + $w] + $l[$i + $w + 1] - $l[$i - $w - 1] - 2 * $l[$i - $w] - $l[$i - $w + 1]);
                    $t = abs($b[$i + $w - 1] + 2 * $b[$i + $w] + $b[$i + $w + 1] - $b[$i - $w - 1] - 2 * $b[$i - $w] - $b[$i - $w + 1]);
                }
                $m1 += $s;
                if ($s > $t) {
                    $m2 += $s - $t;
                }
            }
        }

        // Área lisa (sem nenhuma variação): nada a medir, conta como borrada.
        return $m1 > 0 ? ($m1 - $m2) / $m1 : 1.0;
    }

    /**
     * Conteúdo espalhado pela moldura: das 12 partes (4 × 3) da área do documento, quantas têm bordas fortes (texto,
     * foto, linhas) em ao menos 1% dos pixels. Um documento maior que a moldura, com as bordas do cartão por fora
     * dela, enche quase todas; parede, rosto, teto ou mesa vazia, poucas.
     *
     * @param  list<int>  $l
     */
    public function coverage(array $l, int $w, int $h, float $min = 0.01): int
    {
        $ax = $w * 0.08;
        $aw = $w * 0.84;
        $ay = $h * 0.1;
        $ah = $h * 0.8;
        $cells = 0;
        for ($row = 0; $row < 3; $row++) {
            for ($col = 0; $col < 4; $col++) {
                $xa = max(1, (int) ($ax + $aw * $col / 4));
                $xb = min($w - 1, (int) ($ax + $aw * ($col + 1) / 4));
                $ya = max(1, (int) ($ay + $ah * $row / 3));
                $yb = min($h - 1, (int) ($ay + $ah * ($row + 1) / 3));
                $n = 0;
                $edges = 0;
                for ($y = $ya; $y < $yb; $y++) {
                    for ($x = $xa; $x < $xb; $x++) {
                        $i = $y * $w + $x;
                        $n++;
                        if (abs($l[$i + 1] - $l[$i - 1]) + abs($l[$i + $w] - $l[$i - $w]) > 48) {
                            $edges++;
                        }
                    }
                }
                if ($n && $edges / $n >= $min) {
                    $cells++;
                }
            }
        }

        return $cells;
    }

    /** Lados com uma borda reta bem fraca: o documento gasto ou da cor da mesa, visto de novo depois de duas recusas. */
    public function faintSides(GdImage $img): int
    {
        ['w' => $w, 'h' => $h, 'l' => $l] = $this->luma($img);

        return count(array_filter($this->sides($l, $w, $h, self::FAINT)));
    }

    /**
     * Documento em pé no meio da moldura, que é deitada (o RG ou o passaporte aberto): os dois lados compridos dele, também com a
     * borda bem fraca, num recorte em pé da foto.
     */
    public function standing(GdImage $img): bool
    {
        [$w, $h] = [imagesx($img), imagesy($img)];
        $part = (int) min($w, self::STANDING_RATIO * $h);
        $crop = imagecrop($img, ['x' => intdiv($w - $part, 2), 'y' => 0, 'width' => $part, 'height' => $h]);
        if (! $crop) {
            return false;
        }
        ['w' => $w, 'h' => $h, 'l' => $l] = $this->luma($crop);
        $sides = $this->sides($l, $w, $h, self::FAINT);

        return $sides['left'] && $sides['right'];
    }

    /**
     * Bordas retas do cartão em cada lado, em qualquer uma das faixas junto à margem.
     *
     * @param  list<int>  $l
     * @param  array{0: int, 1: int, 2: float, 3: float}  $rule
     * @param  list<float>  $bands
     * @return array{top: bool, bottom: bool, left: bool, right: bool}
     */
    protected function sides(array $l, int $w, int $h, array $rule, array $bands = self::BANDS): array
    {
        $sides = ['top' => false, 'bottom' => false, 'left' => false, 'right' => false];
        foreach ($bands as $band) {
            $sides['top'] = $sides['top'] || $this->edge($l, $w, $h, true, 0, (int) ($h * $band), $rule);
            $sides['bottom'] = $sides['bottom'] || $this->edge($l, $w, $h, true, (int) ($h * (1 - $band)), $h, $rule);
            $sides['left'] = $sides['left'] || $this->edge($l, $w, $h, false, 0, (int) ($w * $band), $rule);
            $sides['right'] = $sides['right'] || $this->edge($l, $w, $h, false, (int) ($w * (1 - $band)), $w, $rule);
        }

        return $sides;
    }

    /**
     * Há uma borda reta paralela ao lado? O lado é dividido em 8 trechos; em cada um, a linha (ou coluna) da faixa com
     * o maior gradiente médio é o pico. Conta como borda quando trechos bastantes têm pico nítido (forte e bem acima da
     * mediana da faixa, conforme $rule) e os picos estão alinhados (admite o documento levemente inclinado).
     *
     * @param  list<int>  $l
     * @param  array{0: int, 1: int, 2: float, 3: float}  $rule
     */
    protected function edge(array $l, int $w, int $h, bool $horizontal, int $from, int $to, array $rule): bool
    {
        [$minSegments, $minPeak, $ratio, $floor] = $rule;
        $from = max(1, $from);
        $to = min(($horizontal ? $h : $w) - 2, $to);
        if ($to - $from < 3) {
            return false;
        }
        $length = $horizontal ? $w : $h;
        $start = (int) ($length * 0.08);
        $segment = max(4, intdiv((int) ($length * 0.92) - $start, 8));
        $peaks = [];
        for ($s = 0; $s < 8; $s++) {
            $a = $start + $s * $segment;
            $b = min($length - 1, $a + $segment);
            $values = [];
            for ($p = $from; $p <= $to; $p++) {
                $g = 0;
                for ($q = $a; $q < $b; $q++) {
                    $g += $horizontal
                        ? abs($l[($p + 1) * $w + $q] - $l[($p - 1) * $w + $q])
                        : abs($l[$q * $w + $p + 1] - $l[$q * $w + $p - 1]);
                }
                $values[$p] = $g / max(1, $b - $a);
            }
            $max = max($values);
            $sorted = array_values($values);
            sort($sorted);
            $median = $sorted[intdiv(count($sorted), 2)];
            if ($max >= $minPeak && $max >= $ratio * max($median, $floor)) {
                $peaks[] = (int) array_search($max, $values, true);
            }
        }

        return count($peaks) >= $minSegments && max($peaks) - min($peaks) <= max(3, ($to - $from) * 0.5);
    }

    /**
     * Luminância (0–255) de cada pixel, linha a linha.
     *
     * @return list<int>
     */
    protected function pixels(GdImage $img): array
    {
        $w = imagesx($img);
        $h = imagesy($img);
        $l = [];
        for ($y = 0; $y < $h; $y++) {
            for ($x = 0; $x < $w; $x++) {
                $c = imagecolorat($img, $x, $y);
                $l[] = (int) ((($c >> 16) & 0xFF) * 0.299 + (($c >> 8) & 0xFF) * 0.587 + ($c & 0xFF) * 0.114);
            }
        }

        return $l;
    }
}
