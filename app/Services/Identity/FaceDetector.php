<?php

namespace App\Services\Identity;

use GdImage;

/**
 * Detector de rosto YuNet (Wu, Peng e Yu, 2023; OpenCV Zoo, licença MIT): uma rede convolucional pequena (53 mil pesos,
 * resources/identity/facenet.bin), executada aqui em PHP puro, sem extensão nem serviço. A página de assinatura roda a
 * mesma rede com os mesmos pesos para orientar a selfie (resources/js/lib/faceDetect.ts); o servidor refaz a detecção
 * sobre a foto recebida, sem confiar no navegador. No lugar da cascata pico desde 22/12/2026: acha também o rosto
 * inclinado, no escuro, contra a luz e de óculos (docs/modulos/auth-selfie.md).
 *
 * Não reconhece nem compara pessoas: só diz onde há um rosto na imagem.
 */
final class FaceDetector
{
    /**
     * Pontuação mínima (0 a 1). Nas medições com conjuntos públicos, os rostos ficam acima de 0,77, mesmo no escuro ou de
     * óculos, e quase toda imagem sem rosto, abaixo de 0,6 (docs/modulos/auth-selfie.md).
     */
    public const MIN_SCORE = 0.7;

    /** Largura da imagem na rede, múltipla de 32: um rosto que ocupa a moldura fica com 45 a 70 px. */
    public const WIDTH = 128;

    /** A largura em que a página vê a mesma cena: lá, a rede recebe o quadro inteiro da câmera, maior que a foto enviada. */
    public const PAGE_WIDTH = 96;

    /** Lado do quadrado do rosto (de uma orelha à outra, do queixo à testa) sobre a largura da caixa da rede. */
    public const SIZE_RATIO = 1.05;

    /** @var list<array{in: int, out: int, k: int, w: list<float>, b: list<float>}>|null */
    protected static ?array $layers = null;

    public static function path(): string
    {
        return resource_path('identity/facenet.bin');
    }

    public function available(): bool
    {
        return is_readable(self::path()) && function_exists('imagecreatetruecolor');
    }

    /**
     * Rostos na imagem, do maior para o menor: centro (x, y) e lado do quadrado (size), em pixels da imagem original, e
     * a pontuação (0 a 1). $width é a largura usada na rede (a imagem é reduzida antes, para ficar rápido) e $gain, quantas
     * vezes clarear a cópia que ela vê (a foto não muda).
     *
     * @return list<array{x: float, y: float, size: float, score: float}>
     */
    public function detect(GdImage $img, int $width = self::WIDTH, float $minScore = self::MIN_SCORE, float $gain = 1.0): array
    {
        $w = imagesx($img);
        $h = imagesy($img);
        // A imagem cabe em $width na maior das duas medidas; a sobra até o múltiplo de 32 fica preta.
        $scale = $width / max($w, $h);
        $sw = max(1, (int) round($w * $scale));
        $sh = max(1, (int) round($h * $scale));
        $cols = 32 * (int) ceil($sw / 32);
        $rows = 32 * (int) ceil($sh / 32);
        $small = imagecreatetruecolor($cols, $rows);
        imagecopyresampled($small, $img, 0, 0, 0, 0, $sw, $sh, $w, $h);
        $rgb = [[], [], []];
        for ($y = 0; $y < $rows; $y++) {
            for ($x = 0; $x < $cols; $x++) {
                $c = imagecolorat($small, $x, $y);
                $rgb[0][] = min(255.0, $gain * ($c & 0xFF));
                $rgb[1][] = min(255.0, $gain * (($c >> 8) & 0xFF));
                $rgb[2][] = min(255.0, $gain * (($c >> 16) & 0xFF));
            }
        }
        $faces = [];
        foreach ($this->boxes($rgb, $rows, $cols, $minScore) as [$cx, $cy, $bw, $score]) {
            $faces[] = ['x' => $cx / $scale, 'y' => $cy / $scale, 'size' => $bw * self::SIZE_RATIO / $scale, 'score' => round($score, 3)];
        }
        usort($faces, fn ($a, $b) => $b['size'] <=> $a['size']);

        return $faces;
    }

    /**
     * A rede: 6 blocos de convoluções (1 × 1 seguida de 3 × 3 por canal), as três escalas (8, 16 e 32 px) somadas de
     * volta e, em cada ponto, a chance de haver um rosto e a caixa dele. Caixas sobrepostas ficam com a de maior pontuação.
     *
     * @param  array{0: list<float>, 1: list<float>, 2: list<float>}  $x  azul, verde e vermelho (0 a 255), linha a linha
     * @return list<array{0: float, 1: float, 2: float, 3: float}> centro, largura da caixa e pontuação
     */
    protected function boxes(array $x, int $rows, int $cols, float $minScore): array
    {
        $layers = self::layers();
        $n = 0;
        $block = function (array $x, int $h, int $w, bool $relu = true) use ($layers, &$n): array {
            $x = self::pointwise($x, $layers[$n++]);

            return self::depthwise($x, $h, $w, $layers[$n++], $relu);
        };
        [$h, $w] = [intdiv($rows, 2), intdiv($cols, 2)];
        $x = self::first($x, $rows, $cols, $layers[$n++]);
        $x = self::pool($block($x, $h, $w), $h, $w);
        [$h, $w] = [intdiv($h, 2), intdiv($w, 2)];
        for ($i = 0; $i < 4; $i++) {
            $x = $block($x, $h, $w);
        }
        $x = self::pool($x, $h, $w);
        [$h, $w] = [intdiv($h, 2), intdiv($w, 2)];
        $f8 = $block($block($x, $h, $w), $h, $w);
        $f16 = $block($block(self::pool($f8, $h, $w), $h / 2, $w / 2), $h / 2, $w / 2);
        $f32 = $block($block(self::pool($f16, $h / 2, $w / 2), $h / 4, $w / 4), $h / 4, $w / 4);
        $f32 = $block($f32, $h / 4, $w / 4);
        $f16 = $block(self::addUpsampled($f16, $f32, $h / 2, $w / 2), $h / 2, $w / 2);
        $f8 = $block(self::addUpsampled($f8, $f16, $h, $w), $h, $w);
        $levels = [[$f8, $h, $w, 8], [$f16, $h / 2, $w / 2, 16], [$f32, $h / 4, $w / 4, 32]];
        $heads = [];
        foreach (['cls', 'bbox', 'obj'] as $head) {
            foreach ($levels as $i => [$f, $fh, $fw]) {
                $heads[$head][$i] = $block($f, $fh, $fw, false);
            }
        }

        $found = [];
        foreach ($levels as $i => [, $fh, $fw, $stride]) {
            for ($p = 0; $p < $fh * $fw; $p++) {
                $score = sqrt(1 / (1 + exp(-$heads['cls'][$i][0][$p])) / (1 + exp(-$heads['obj'][$i][0][$p])));
                if ($score >= $minScore) {
                    $b = $heads['bbox'][$i];
                    $found[] = [($p % $fw + $b[0][$p]) * $stride, (intdiv($p, $fw) + $b[1][$p]) * $stride, exp($b[2][$p]) * $stride, $score, exp($b[3][$p]) * $stride];
                }
            }
        }
        usort($found, fn ($a, $b) => $b[3] <=> $a[3]);
        $keep = [];
        foreach ($found as $f) {
            foreach ($keep as $k) {
                $ow = max(0, min($f[0] + $f[2] / 2, $k[0] + $k[2] / 2) - max($f[0] - $f[2] / 2, $k[0] - $k[2] / 2));
                $oh = max(0, min($f[1] + $f[4] / 2, $k[1] + $k[4] / 2) - max($f[1] - $f[4] / 2, $k[1] - $k[4] / 2));
                if ($ow * $oh > 0.3 * ($f[2] * $f[4] + $k[2] * $k[4] - $ow * $oh)) {
                    continue 2;
                }
            }
            $keep[] = $f;
        }

        return array_map(fn ($f) => array_slice($f, 0, 4), $keep);
    }

    /** Primeira camada: 3 × 3 sobre as três cores, de 2 em 2 pixels, com a borda preta. */
    protected static function first(array $x, int $h, int $w, array $layer): array
    {
        ['out' => $channels, 'w' => $k, 'b' => $bias] = $layer;
        // Uma moldura de zeros em volta: a conta não precisa conferir a borda.
        $pw = $w + 2;
        foreach ($x as $c => $plane) {
            $padded = array_fill(0, $pw, 0.0);
            for ($y = 0; $y < $h; $y++) {
                array_push($padded, 0.0, ...array_slice($plane, $y * $w, $w));
                $padded[] = 0.0;
            }
            $x[$c] = array_merge($padded, array_fill(0, $pw, 0.0));
        }
        $out = [];
        for ($o = 0; $o < $channels; $o++) {
            $sum = array_fill(0, intdiv($h, 2) * intdiv($w, 2), $bias[$o]);
            foreach ($x as $c => $a) {
                [$k0, $k1, $k2, $k3, $k4, $k5, $k6, $k7, $k8] = array_slice($k, ($o * 3 + $c) * 9, 9);
                $q = 0;
                for ($y = 0; $y < $h; $y += 2) {
                    $p = $y * $pw;
                    for ($end = $p + $w; $p < $end; $p += 2, $q++) {
                        $m = $p + $pw;
                        $d = $m + $pw;
                        $sum[$q] += $k0 * $a[$p] + $k1 * $a[$p + 1] + $k2 * $a[$p + 2] + $k3 * $a[$m] + $k4 * $a[$m + 1] + $k5 * $a[$m + 2] + $k6 * $a[$d] + $k7 * $a[$d + 1] + $k8 * $a[$d + 2];
                    }
                }
            }
            foreach ($sum as $q => $v) {
                if ($v < 0) {
                    $sum[$q] = 0.0;
                }
            }
            $out[] = $sum;
        }

        return $out;
    }

    /** Convolução 1 × 1: cada canal de saída é uma soma dos de entrada, de 4 em 4. */
    protected static function pointwise(array $x, array $layer): array
    {
        ['in' => $in, 'out' => $channels, 'w' => $k, 'b' => $bias] = $layer;
        $size = count($x[0]);
        $out = [];
        for ($o = 0; $o < $channels; $o++) {
            $sum = array_fill(0, $size, $bias[$o]);
            for ($c = 0; $c < $in; $c += 4) {
                $i = $o * $in + $c;
                [$k0, $k1, $k2, $k3] = [$k[$i], $k[$i + 1], $k[$i + 2], $k[$i + 3]];
                [$x0, $x1, $x2, $x3] = [$x[$c], $x[$c + 1], $x[$c + 2], $x[$c + 3]];
                for ($p = 0; $p < $size; $p++) {
                    $sum[$p] += $k0 * $x0[$p] + $k1 * $x1[$p] + $k2 * $x2[$p] + $k3 * $x3[$p];
                }
            }
            $out[] = $sum;
        }

        return $out;
    }

    /** Convolução 3 × 3 em cada canal, com a borda zerada e, no fim, só os valores positivos (relu). */
    protected static function depthwise(array $x, int $h, int $w, array $layer, bool $relu): array
    {
        ['w' => $k, 'b' => $bias] = $layer;
        $out = [];
        foreach ($x as $c => $a) {
            [$k0, $k1, $k2, $k3, $k4, $k5, $k6, $k7, $k8] = array_slice($k, $c * 9, 9);
            $b = $bias[$c];
            $o = [];
            for ($y = 0, $p = 0; $y < $h; $y++) {
                $up = $y > 0;
                $down = $y < $h - 1;
                for ($i = 0; $i < $w; $i++, $p++) {
                    $left = $i > 0;
                    $right = $i < $w - 1;
                    $v = $b + $k4 * $a[$p];
                    if ($left) {
                        $v += $k3 * $a[$p - 1];
                    }
                    if ($right) {
                        $v += $k5 * $a[$p + 1];
                    }
                    if ($up) {
                        $v += $k1 * $a[$p - $w] + ($left ? $k0 * $a[$p - $w - 1] : 0) + ($right ? $k2 * $a[$p - $w + 1] : 0);
                    }
                    if ($down) {
                        $v += $k7 * $a[$p + $w] + ($left ? $k6 * $a[$p + $w - 1] : 0) + ($right ? $k8 * $a[$p + $w + 1] : 0);
                    }
                    $o[] = $relu && $v < 0 ? 0.0 : $v;
                }
            }
            $out[] = $o;
        }

        return $out;
    }

    /** Metade do tamanho: o maior de cada quadrado de 2 × 2. */
    protected static function pool(array $x, int $h, int $w): array
    {
        $out = [];
        foreach ($x as $a) {
            $o = [];
            for ($y = 0; $y < $h; $y += 2) {
                for ($p = $y * $w, $end = $p + $w; $p < $end; $p += 2) {
                    $o[] = max($a[$p], $a[$p + 1], $a[$p + $w], $a[$p + $w + 1]);
                }
            }
            $out[] = $o;
        }

        return $out;
    }

    /** Soma à escala fina ($h × $w) a grossa, ampliada ao dobro. */
    protected static function addUpsampled(array $fine, array $coarse, int $h, int $w): array
    {
        $cw = intdiv($w, 2);
        foreach ($fine as $c => $a) {
            $b = $coarse[$c];
            for ($y = 0, $p = 0; $y < $h; $y++) {
                $row = ($y >> 1) * $cw;
                for ($i = 0; $i < $w; $i++, $p++) {
                    $a[$p] += $b[$row + ($i >> 1)];
                }
            }
            $fine[$c] = $a;
        }

        return $fine;
    }

    /** Pesos lidos do arquivo: em cada camada, 3 inteiros (canais de entrada e de saída e lado do filtro), os pesos e os termos constantes, em float32 little-endian. */
    protected static function layers(): array
    {
        if (self::$layers) {
            return self::$layers;
        }
        $bytes = (string) file_get_contents(self::path());
        $layers = [];
        for ($p = 0; $p < strlen($bytes);) {
            ['in' => $in, 'out' => $out, 'k' => $k] = unpack('Vin/Vout/Vk', $bytes, $p);
            $n = $in * $out * $k * $k;
            $values = array_values(unpack('g'.($n + $out), $bytes, $p + 12));
            $layers[] = ['in' => $in, 'out' => $out, 'k' => $k, 'w' => array_slice($values, 0, $n), 'b' => array_slice($values, $n)];
            $p += 12 + 4 * ($n + $out);
        }

        return self::$layers = $layers;
    }
}
