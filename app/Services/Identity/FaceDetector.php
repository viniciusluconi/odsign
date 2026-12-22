<?php

namespace App\Services\Identity;

use GdImage;

/**
 * Detector de rosto de frente (pico, Markuš et al. 2013, "Object Detection with Pixel Intensity Comparisons Organized
 * in Decision Trees"; licença MIT): uma cascata de árvores de decisão que só compara a intensidade de pares de pixels,
 * sem dependências nem modelos grandes. É a mesma cascata (resources/identity/facefinder.bin) e o mesmo algoritmo que a
 * página de assinatura usa ao vivo para orientar a selfie (resources/js/lib/faceDetect.ts); aqui o servidor refaz a
 * detecção sobre a foto recebida, sem confiar no navegador.
 *
 * Não reconhece nem compara pessoas: só diz onde há um rosto de frente na imagem.
 */
final class FaceDetector
{
    /** Pontuação mínima do agrupamento de detecções numa imagem só (a página, com 5 quadros somados, usa mais). */
    public const MIN_SCORE = 8.0;

    /**
     * Pontuação mínima do rosto inclinado (detectTilted), acima da comum porque são várias buscas. Calibrada com conjuntos
     * públicos (LFW, com o rosto girado de 0 a 30°, e Caltech-101 sem as categorias com rosto): docs/modulos/auth-selfie.md.
     */
    public const TILT_MIN_SCORE = 10.0;

    /** Giros da busca do rosto inclinado, em graus; cada um cobre cerca de 12° para cada lado. */
    public const TILTS = [0, -15, 15, -28, 28];

    /** Largura da imagem na busca do rosto inclinado (só rostos do tamanho da moldura). */
    public const TILT_WIDTH = 240;

    protected static ?array $cascade = null;

    public static function path(): string
    {
        return resource_path('identity/facefinder.bin');
    }

    public function available(): bool
    {
        return is_readable(self::path()) && function_exists('imagecreatetruecolor');
    }

    /**
     * Rostos na imagem, do maior para o menor: centro (x, y) e lado do quadrado (size), em pixels da imagem original.
     * $width é a largura usada na busca (a imagem é reduzida antes, para ficar rápido); $minFraction, o menor rosto
     * procurado em fração do menor lado.
     *
     * @return list<array{x: float, y: float, size: float, score: float}>
     */
    public function detect(GdImage $img, int $width = 360, float $minFraction = 0.1, float $minScore = self::MIN_SCORE): array
    {
        $w = imagesx($img);
        $h = imagesy($img);
        $scale = min(1.0, $width / max(1, $w));
        $sw = max(24, (int) round($w * $scale));
        $sh = max(24, (int) round($h * $scale));
        $small = $img;
        if ($sw !== $w || $sh !== $h) {
            $small = imagecreatetruecolor($sw, $sh);
            imagecopyresampled($small, $img, 0, 0, 0, 0, $sw, $sh, $w, $h);
        }
        $pixels = self::gray($small);
        $min = max(20, (int) round(min($sw, $sh) * $minFraction));
        $dets = $this->run($pixels, $sh, $sw, $min, min($sw, $sh));
        $faces = [];
        foreach (self::cluster($dets, 0.2) as [$r, $c, $s, $q]) {
            if ($q >= $minScore) {
                $faces[] = ['x' => $c / $scale, 'y' => $r / $scale, 'size' => $s / $scale, 'score' => round($q, 1)];
            }
        }
        usort($faces, fn ($a, $b) => $b['size'] <=> $a['size']);

        return $faces;
    }

    /**
     * Rosto inclinado dentro de uma moldura: a cascata só acha rostos quase na vertical (com a cabeça 20° para o lado, já
     * perde 1 em cada 4), então a imagem é girada e a busca se repete. Devolve o de maior pontuação com o centro perto do
     * centro da moldura e o tamanho dela, na posição da imagem original, ou null; quem chama compara com TILT_MIN_SCORE.
     *
     * @param  array{x: float, y: float, w: float, h: float}  $frame  moldura do rosto, em pixels
     * @return array{x: float, y: float, size: float, score: float, tilt: int}|null
     */
    public function detectTilted(GdImage $img, array $frame): ?array
    {
        $w = imagesx($img);
        $h = imagesy($img);
        $cx = $frame['x'] + $frame['w'] / 2;
        $cy = $frame['y'] + $frame['h'] / 2;
        $scale = min(1.0, self::TILT_WIDTH / $w);
        $small = $scale < 1 ? (imagescale($img, self::TILT_WIDTH, max(24, (int) round($h * $scale))) ?: $img) : $img;
        $scale = imagesx($small) / $w;
        $best = null;
        foreach (self::TILTS as $angle) {
            $turned = $angle ? imagerotate($small, $angle, imagecolorallocate($small, 128, 128, 128)) : $small;
            if (! $turned instanceof GdImage) {
                continue;
            }
            $t = deg2rad($angle);
            foreach ($this->detect($turned, imagesx($turned), 0.25, 0.5) as $f) {
                // Desfaz o giro (em torno do centro da imagem) e a redução.
                $dx = $f['x'] - imagesx($turned) / 2;
                $dy = $f['y'] - imagesy($turned) / 2;
                $x = $w / 2 + ($dx * cos($t) - $dy * sin($t)) / $scale;
                $y = $h / 2 + ($dx * sin($t) + $dy * cos($t)) / $scale;
                $size = $f['size'] / $scale;
                if (abs($x - $cx) > 0.4 * $frame['w'] || abs($y - $cy) > 0.35 * $frame['h'] || $size < 0.5 * $frame['w'] || $size > 1.6 * $frame['w']) {
                    continue;
                }
                if (! $best || $f['score'] > $best['score']) {
                    $best = ['x' => $x, 'y' => $y, 'size' => $size, 'score' => $f['score'], 'tilt' => $angle];
                }
            }
        }

        return $best;
    }

    /**
     * Cinza no mesmo peso da página (0,2 R + 0,7 G + 0,1 B), linha a linha.
     *
     * @return list<int>
     */
    public static function gray(GdImage $img): array
    {
        $w = imagesx($img);
        $h = imagesy($img);
        $out = [];
        for ($y = 0; $y < $h; $y++) {
            for ($x = 0; $x < $w; $x++) {
                $c = imagecolorat($img, $x, $y);
                $out[] = intdiv(2 * (($c >> 16) & 0xFF) + 7 * (($c >> 8) & 0xFF) + ($c & 0xFF), 10);
            }
        }

        return $out;
    }

    /**
     * Varre a imagem em várias escalas (janela crescendo 10% e andando 10% do tamanho a cada passo).
     *
     * @param  list<int>  $pixels
     * @return list<array{0: int, 1: int, 2: float, 3: float}> linha, coluna, tamanho e pontuação
     */
    public function run(array $pixels, int $rows, int $cols, int $minSize, int $maxSize, float $shift = 0.1, float $grow = 1.1): array
    {
        ['depth' => $depth, 'trees' => $trees, 'codes' => $codes, 'preds' => $preds, 'thresh' => $thresh] = self::cascade();
        $pow = 1 << $depth;
        $dets = [];
        for ($s = (float) $minSize; $s <= $maxSize; $s *= $grow) {
            $step = max(1, (int) ($shift * $s));
            $offset = (int) ($s / 2 + 1);
            for ($r = $offset; $r <= $rows - $offset; $r += $step) {
                $r256 = $r * 256;
                for ($c = $offset; $c <= $cols - $offset; $c += $step) {
                    $c256 = $c * 256;
                    $root = 0;
                    $o = 0.0;
                    $ok = true;
                    for ($i = 0; $i < $trees; $i++) {
                        $idx = 1;
                        for ($j = 0; $j < $depth; $j++) {
                            $k = $root + 4 * $idx;
                            $a = $pixels[(((int) ($r256 + $codes[$k] * $s)) >> 8) * $cols + (((int) ($c256 + $codes[$k + 1] * $s)) >> 8)];
                            $b = $pixels[(((int) ($r256 + $codes[$k + 2] * $s)) >> 8) * $cols + (((int) ($c256 + $codes[$k + 3] * $s)) >> 8)];
                            $idx = 2 * $idx + ($a <= $b ? 1 : 0);
                        }
                        $o += $preds[$pow * $i + $idx - $pow];
                        if ($o <= $thresh[$i]) {
                            $ok = false;
                            break;
                        }
                        $root += 4 * $pow;
                    }
                    if ($ok && ($q = $o - $thresh[$trees - 1]) > 0) {
                        $dets[] = [$r, $c, $s, $q];
                    }
                }
            }
        }

        return $dets;
    }

    /**
     * Junta detecções sobrepostas (interseção sobre união acima de $iou): o grupo fica com a média da posição e do
     * tamanho e a soma das pontuações.
     *
     * @param  list<array{0: int|float, 1: int|float, 2: float, 3: float}>  $dets
     * @return list<array{0: float, 1: float, 2: float, 3: float}>
     */
    public static function cluster(array $dets, float $iou): array
    {
        usort($dets, fn ($a, $b) => $b[3] <=> $a[3]);
        $assigned = array_fill(0, count($dets), false);
        $clusters = [];
        foreach ($dets as $i => $d) {
            if ($assigned[$i]) {
                continue;
            }
            $r = $c = $s = $q = 0.0;
            $n = 0;
            for ($j = $i; $j < count($dets); $j++) {
                if (self::iou($d, $dets[$j]) > $iou) {
                    $assigned[$j] = true;
                    $r += $dets[$j][0];
                    $c += $dets[$j][1];
                    $s += $dets[$j][2];
                    $q += $dets[$j][3];
                    $n++;
                }
            }
            $clusters[] = [$r / $n, $c / $n, $s / $n, $q];
        }

        return $clusters;
    }

    protected static function iou(array $a, array $b): float
    {
        $over = fn ($p1, $s1, $p2, $s2) => max(0, min($p1 + $s1 / 2, $p2 + $s2 / 2) - max($p1 - $s1 / 2, $p2 - $s2 / 2));
        $or = $over($a[0], $a[2], $b[0], $b[2]);
        $oc = $over($a[1], $a[2], $b[1], $b[2]);

        return $or * $oc / ($a[2] * $a[2] + $b[2] * $b[2] - $or * $oc);
    }

    /**
     * Cascata lida do arquivo (formato do pico: 8 bytes de cabeçalho, profundidade e número de árvores em int32, e cada
     * árvore com os testes em int8, as previsões das folhas e o limiar em float32, little-endian).
     *
     * @return array{depth: int, trees: int, codes: list<int>, preds: list<float>, thresh: list<float>}
     */
    protected static function cascade(): array
    {
        if (self::$cascade) {
            return self::$cascade;
        }
        $bytes = (string) file_get_contents(self::path());
        ['depth' => $depth, 'trees' => $trees] = unpack('Vdepth/Vtrees', substr($bytes, 8, 8));
        $pow = 1 << $depth;
        $p = 16;
        $codes = [];
        $preds = [];
        $thresh = [];
        for ($t = 0; $t < $trees; $t++) {
            array_push($codes, 0, 0, 0, 0, ...array_values(unpack('c*', substr($bytes, $p, 4 * $pow - 4))));
            $p += 4 * $pow - 4;
            array_push($preds, ...array_values(unpack('g*', substr($bytes, $p, 4 * $pow))));
            $p += 4 * $pow;
            $thresh[] = unpack('g', substr($bytes, $p, 4))[1];
            $p += 4;
        }

        return self::$cascade = ['depth' => $depth, 'trees' => $trees, 'codes' => $codes, 'preds' => $preds, 'thresh' => $thresh];
    }
}
