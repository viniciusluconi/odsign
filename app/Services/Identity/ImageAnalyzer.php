<?php

namespace App\Services\Identity;

use GdImage;

/**
 * Análise da foto do documento pessoal (GD, sem dependências): luminosidade, contraste, nitidez, reflexo, densidade
 * de bordas e as bordas retas do cartão perto das margens do recorte (a moldura da câmera recorta o documento com
 * folga de 5%). É o mesmo critério da análise ao vivo no navegador (resources/js/lib/idCapture.ts), que pinta a
 * moldura de verde (a foto só sai pelo botão); aqui ele é refeito sobre a imagem recebida, sem confiar no que o navegador informou.
 */
final class ImageAnalyzer
{
    /** Largura da versão reduzida usada nas medidas (a mesma do navegador). */
    public const WIDTH = 360;

    /**
     * $band: até onde, a partir de cada margem, as bordas do cartão são procuradas (fração do lado). O recorte do
     * documento pessoal tem só 5% de folga (0,24 basta); na selfie, o documento seguro na mão fica em qualquer ponto da
     * moldura (0,42).
     *
     * @return array{brightness: float, contrast: float, sharpness: float, glare: float, density: float, sides: int, side_flags: array<string, bool>, hash: string}
     */
    public function analyze(GdImage $img, float $band = 0.24): array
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
        for ($y = $y0; $y < $y1; $y++) {
            $row = $y * $w;
            for ($x = $x0; $x < $x1; $x++) {
                $v = $l[$row + $x];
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
        $flags = $this->cardSides($l, $w, $h, 0.0, $band);

        return [
            'brightness' => round($mean, 1),
            'contrast' => round(sqrt(max(0, $sq / $n - $mean * $mean)), 1),
            'sharpness' => round(max(0, $lapSq / $n - $lapMean * $lapMean), 1),
            'glare' => round($glare / $n, 4),
            'density' => round($edges / $n, 4),
            'sides' => count(array_filter($flags)),
            'side_flags' => $flags,
            'hash' => $this->dhash($img),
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
        $l = [];
        for ($y = 0; $y < $h; $y++) {
            for ($x = 0; $x < $width; $x++) {
                $c = imagecolorat($small, $x, $y);
                $l[] = (int) ((($c >> 16) & 0xFF) * 0.299 + (($c >> 8) & 0xFF) * 0.587 + ($c & 0xFF) * 0.114);
            }
        }

        return ['w' => $width, 'h' => $h, 'l' => $l];
    }

    /**
     * Bordas retas do cartão em cada lado, procuradas na faixa entre $from e $to (fração da altura ou da largura,
     * medida a partir da margem).
     *
     * @param  list<int>  $l
     * @return array{top: bool, bottom: bool, left: bool, right: bool}
     */
    public function cardSides(array $l, int $w, int $h, float $from = 0.0, float $to = 0.24): array
    {
        return [
            'top' => $this->edge($l, $w, $h, true, (int) ($h * $from), (int) ($h * $to)),
            'bottom' => $this->edge($l, $w, $h, true, (int) ($h * (1 - $to)), (int) ($h * (1 - $from))),
            'left' => $this->edge($l, $w, $h, false, (int) ($w * $from), (int) ($w * $to)),
            'right' => $this->edge($l, $w, $h, false, (int) ($w * (1 - $to)), (int) ($w * (1 - $from))),
        ];
    }

    /**
     * Há uma borda reta paralela ao lado? O lado é dividido em 8 trechos; em cada um, a linha (ou coluna) da faixa com
     * o maior gradiente médio é o pico. Conta como borda quando ao menos 5 trechos têm pico nítido (forte e bem acima
     * da mediana da faixa) e os picos estão alinhados (admite o documento levemente inclinado).
     *
     * @param  list<int>  $l
     */
    protected function edge(array $l, int $w, int $h, bool $horizontal, int $from, int $to): bool
    {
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
            if ($max >= 14 && $max >= 2.2 * max($median, 2)) {
                $peaks[] = (int) array_search($max, $values, true);
            }
        }

        return count($peaks) >= 5 && max($peaks) - min($peaks) <= max(3, ($to - $from) * 0.5);
    }

    /** Impressão da imagem (dHash de 64 bits, 16 dígitos hexadecimais): fotos quase iguais têm impressões próximas. */
    public function dhash(GdImage $img): string
    {
        $small = imagecreatetruecolor(9, 8);
        imagecopyresampled($small, $img, 0, 0, 0, 0, 9, 8, imagesx($img), imagesy($img));
        $bits = '';
        for ($y = 0; $y < 8; $y++) {
            $previous = null;
            for ($x = 0; $x < 9; $x++) {
                $c = imagecolorat($small, $x, $y);
                $v = (($c >> 16) & 0xFF) * 299 + (($c >> 8) & 0xFF) * 587 + ($c & 0xFF) * 114;
                if ($previous !== null) {
                    $bits .= $previous > $v ? '1' : '0';
                }
                $previous = $v;
            }
        }

        return implode('', array_map(fn ($chunk) => dechex((int) bindec($chunk)), str_split($bits, 4)));
    }

    /** Bits diferentes entre duas impressões (64 quando uma delas falta). */
    public static function distance(?string $a, ?string $b): int
    {
        if (! $a || ! $b || strlen($a) !== strlen($b)) {
            return 64;
        }
        $bits = 0;
        for ($i = 0; $i < strlen($a); $i++) {
            $bits += substr_count(decbin(hexdec($a[$i]) ^ hexdec($b[$i])), '1');
        }

        return $bits;
    }
}
