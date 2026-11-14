<?php

namespace App\Support;

/**
 * Caminho SVG (atributo d) com os arcos elípticos trocados por curvas de Bézier cúbicas, para o DomPDF: a php-svg-lib
 * (1.0.2, a mais nova) descarta o arco cujo deslocamento tem dx = −dy (em Path::drawArc, o teste do arco vazio é
 * `$toX + $toY === 0`), e o desenho sai cortado, como o canto de baixo à direita do símbolo da marca e o do pingo do "i"
 * do logotipo. Cada arco vira curvas de até 90°, como a própria biblioteca faria (SVG 1.1, apêndice F.6), e o caminho
 * sai todo em coordenadas absolutas (M, L, C, Q e Z), com o reflexo de S e T já resolvido.
 */
final class SvgPath
{
    private const NUMBER = '/\G[-+]?(?:\d+\.?\d*|\.\d+)(?:[eE][-+]?\d+)?/';

    /** Bandeiras do arco: um só dígito, que pode vir colado no número seguinte ("a25 25 0 1075 50"). */
    private const FLAG = '/\G[01]/';

    /** Quantos números cada comando leva. */
    private const ARGS = ['m' => 2, 'l' => 2, 'h' => 1, 'v' => 1, 'c' => 6, 's' => 4, 'q' => 4, 't' => 2, 'a' => 7, 'z' => 0];

    /** O caminho sem arcos; sem arco, ou com algo que não dá para ler, devolve o original. */
    public static function withoutArcs(string $d): string
    {
        if (! preg_match('/[Aa]/', $d) || ! preg_match('/^\s*[Mm]/', $d)) {
            return $d;
        }
        preg_match_all('/([MmLlHhVvCcSsQqTtAaZz])([^MmLlHhVvCcSsQqTtAaZz]*)/', $d, $commands, PREG_SET_ORDER);
        $out = '';
        $x = $y = $startX = $startY = 0.0;
        $cubic = $quad = null; // último ponto de controle de C/S e de Q/T, que S e T refletem
        foreach ($commands as [, $command, $args]) {
            $type = strtolower($command);
            $relative = $command === $type;
            $count = self::ARGS[$type];
            $values = self::values($args, $type === 'a');
            if ($values === null || ($count === 0 ? $values !== [] : ($values === [] || count($values) % $count !== 0))) {
                return $d;
            }
            if ($type === 'z') {
                $out .= 'Z';
                [$x, $y, $cubic, $quad] = [$startX, $startY, null, null];

                continue;
            }
            foreach (array_chunk($values, $count) as $i => $v) {
                [$ox, $oy] = $relative ? [$x, $y] : [0.0, 0.0];
                $nextCubic = $nextQuad = null;
                switch ($type) {
                    case 'm':
                    case 'l':
                        [$x, $y] = [$ox + $v[0], $oy + $v[1]];
                        if ($type === 'm' && $i === 0) {
                            [$startX, $startY] = [$x, $y];
                        }
                        $out .= ($type === 'm' && $i === 0 ? 'M' : 'L').self::format($x, $y);
                        break;
                    case 'h':
                        $x = $ox + $v[0];
                        $out .= 'L'.self::format($x, $y);
                        break;
                    case 'v':
                        $y = $oy + $v[0];
                        $out .= 'L'.self::format($x, $y);
                        break;
                    case 'c':
                    case 's':
                        $first = $type === 'c' ? [$ox + $v[0], $oy + $v[1]] : ($cubic ? [2 * $x - $cubic[0], 2 * $y - $cubic[1]] : [$x, $y]);
                        $v = $type === 'c' ? array_slice($v, 2) : $v;
                        $nextCubic = [$ox + $v[0], $oy + $v[1]];
                        [$x, $y] = [$ox + $v[2], $oy + $v[3]];
                        $out .= 'C'.self::format($first[0], $first[1], $nextCubic[0], $nextCubic[1], $x, $y);
                        break;
                    case 'q':
                    case 't':
                        $nextQuad = $type === 'q' ? [$ox + $v[0], $oy + $v[1]] : ($quad ? [2 * $x - $quad[0], 2 * $y - $quad[1]] : [$x, $y]);
                        $v = $type === 'q' ? array_slice($v, 2) : $v;
                        [$x, $y] = [$ox + $v[0], $oy + $v[1]];
                        $out .= 'Q'.self::format($nextQuad[0], $nextQuad[1], $x, $y);
                        break;
                    case 'a':
                        [$toX, $toY] = [$ox + $v[5], $oy + $v[6]];
                        $out .= self::arc($x, $y, $v[0], $v[1], $v[2], $v[3] === 1.0, $v[4] === 1.0, $toX, $toY);
                        [$x, $y] = [$toX, $toY];
                        break;
                }
                [$cubic, $quad] = [$nextCubic, $nextQuad];
            }
        }

        return $out;
    }

    /**
     * Números de um comando, separados por espaço ou vírgula (no arco, o 4º e o 5º de cada grupo de 7 são bandeiras).
     *
     * @return list<float>|null null quando há algo que não é número
     */
    private static function values(string $args, bool $arc): ?array
    {
        $values = [];
        $pos = 0;
        while (($pos += strspn($args, " \t\n\r\f,", $pos)) < strlen($args)) {
            $flag = $arc && in_array(count($values) % 7, [3, 4], true);
            if (! preg_match($flag ? self::FLAG : self::NUMBER, $args, $match, 0, $pos)) {
                return null;
            }
            $values[] = (float) $match[0];
            $pos += strlen($match[0]);
        }

        return $values;
    }

    /** Arco de (x1, y1) a (x2, y2) em curvas de Bézier de até 90° (SVG 1.1, F.6.5 e F.6.6). */
    private static function arc(float $x1, float $y1, float $rx, float $ry, float $rotation, bool $large, bool $sweep, float $x2, float $y2): string
    {
        if ($x1 === $x2 && $y1 === $y2) {
            return ''; // pontos iguais: o arco não existe
        }
        [$rx, $ry] = [abs($rx), abs($ry)];
        if ($rx === 0.0 || $ry === 0.0) {
            return 'L'.self::format($x2, $y2); // raio zero: reta
        }
        $phi = deg2rad($rotation);
        [$cos, $sin] = [cos($phi), sin($phi)];
        // Ponto inicial no sistema da elipse, com a origem no meio da corda
        $dx = ($x1 - $x2) / 2;
        $dy = ($y1 - $y2) / 2;
        $px = $cos * $dx + $sin * $dy;
        $py = $cos * $dy - $sin * $dx;
        // Raios pequenos demais para ligar os pontos crescem na mesma proporção, e a corda vira o diâmetro (centro no meio
        // dela); senão, dos dois centros possíveis, o que dá o arco maior ou menor no sentido pedido
        $lambda = ($px / $rx) ** 2 + ($py / $ry) ** 2;
        if ($lambda > 1) {
            $rx *= sqrt($lambda);
            $ry *= sqrt($lambda);
            $k = 0.0;
        } else {
            $k = sqrt(max(0, (($rx * $ry) ** 2 - ($rx * $py) ** 2 - ($ry * $px) ** 2) / (($rx * $py) ** 2 + ($ry * $px) ** 2)));
            $k = $large === $sweep ? -$k : $k;
        }
        $cxp = $k * $rx * $py / $ry;
        $cyp = -$k * $ry * $px / $rx;
        $cx = $cos * $cxp - $sin * $cyp + ($x1 + $x2) / 2;
        $cy = $sin * $cxp + $cos * $cyp + ($y1 + $y2) / 2;
        // Ângulo inicial e quanto o arco percorre (negativo no sentido anti-horário, sweep 0)
        [$ux, $uy] = [($px - $cxp) / $rx, ($py - $cyp) / $ry];
        [$vx, $vy] = [(-$px - $cxp) / $rx, (-$py - $cyp) / $ry];
        $start = atan2($uy, $ux);
        $delta = atan2($ux * $vy - $uy * $vx, $ux * $vx + $uy * $vy);
        if (! $sweep && $delta > 0) {
            $delta -= 2 * M_PI;
        } elseif ($sweep && $delta < 0) {
            $delta += 2 * M_PI;
        }
        $segments = max(1, (int) ceil(abs($delta) / (M_PI / 2) - 1e-9));
        $step = $delta / $segments;
        $t = 4 / 3 * tan($step / 4);
        $point = fn (float $a): array => [$cx + $rx * $cos * cos($a) - $ry * $sin * sin($a), $cy + $rx * $sin * cos($a) + $ry * $cos * sin($a)];
        $tangent = fn (float $a): array => [-$rx * $cos * sin($a) - $ry * $sin * cos($a), -$rx * $sin * sin($a) + $ry * $cos * cos($a)];
        $out = '';
        [$fromX, $fromY] = [$x1, $y1];
        for ($i = 1; $i <= $segments; $i++) {
            [$toX, $toY] = $i === $segments ? [$x2, $y2] : $point($start + $i * $step);
            [$ax, $ay] = $tangent($start + ($i - 1) * $step);
            [$bx, $by] = $tangent($start + $i * $step);
            $out .= 'C'.self::format($fromX + $t * $ax, $fromY + $t * $ay, $toX - $t * $bx, $toY - $t * $by, $toX, $toY);
            [$fromX, $fromY] = [$toX, $toY];
        }

        return $out;
    }

    /** Números com até 4 casas, sem zeros à direita. */
    private static function format(float ...$values): string
    {
        return implode(' ', array_map(static function (float $v): string {
            $s = rtrim(rtrim(number_format($v, 4, '.', ''), '0'), '.');

            return $s === '-0' ? '0' : $s;
        }, $values));
    }
}
