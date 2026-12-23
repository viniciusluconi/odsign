<?php

namespace App\Services\Pdf;

use TCPDF;

/**
 * Fonte do que o ODSign desenha nas páginas do documento (carimbo, rubricas, assinatura e texto dos campos) desde
 * 02/12/2026: a Arial (resources/fonts/tcpdf, gerada dos TTF de resources/fonts; licença assumida pelo dono), regular e
 * negrito, em subconjunto no PDF. A família se chama "odsarial" porque a TCPDF troca "arial" pela Helvetica embutida,
 * que não é incorporada. As fontes do próprio arquivo enviado não mudam.
 * A TCPDF ignora o que já foi registrado, então registrar antes de cada uso não custa nada.
 */
class PdfFont
{
    public const FAMILY = 'odsarial';

    /** Ms Madi (SIL OFL 1.1), só no nome das rubricas. */
    public const RUBRIC = 'odsmsmadi';

    /** Maior letra da rubrica, em pontos: nome curto não fica maior que os outros. */
    protected const RUBRIC_MAX = 14;

    public static function register(TCPDF $pdf): string
    {
        $pdf->AddFont(self::FAMILY, '', resource_path('fonts/tcpdf/odsarial.php'));
        $pdf->AddFont(self::FAMILY, 'B', resource_path('fonts/tcpdf/odsarialb.php'));
        $pdf->AddFont(self::RUBRIC, '', resource_path('fonts/tcpdf/odsmsmadi.php'));

        return self::FAMILY;
    }

    /** @var array<string, array{size: float, x: float, y: float}|null> */
    protected static array $rubrics = [];

    /**
     * Como o nome da rubrica cabe em $w × $h pontos, na Ms Madi: o tamanho da letra e onde começa a linha de base, pela tinta de
     * verdade (as voltas da letra cursiva passam da largura e da altura nominais). Null: a Ms Madi não tem alguma letra do nome,
     * e ele sai na Arial.
     *
     * @return array{size: float, x: float, y: float}|null
     */
    public static function rubric(string $text, float $w, float $h): ?array
    {
        return self::$rubrics["{$w}|{$h}|{$text}"] ??= self::measure($text, $w, $h);
    }

    /** @return array{size: float, x: float, y: float}|null */
    protected static function measure(string $text, float $w, float $h): ?array
    {
        $cw = [];
        include resource_path('fonts/tcpdf/odsmsmadi.php');
        foreach (mb_str_split($text) as $char) {
            if (! isset($cw[mb_ord($char)])) {
                return null;
            }
        }
        // 750 pt a 96 px/pol.: 1.000 px por letra.
        $box = function_exists('imagettfbbox') ? @imagettfbbox(750, 0, resource_path('fonts/web/ms-madi/MsMadi-Regular.ttf'), $text) : false;
        if (! $box) {
            return null;
        }
        [$left, $right, $top, $bottom] = [min($box[0], $box[6]) / 1000, max($box[2], $box[4]) / 1000, min($box[5], $box[7]) / 1000, max($box[1], $box[3]) / 1000];
        // A TCPDF não junta os pares de letras (kerning): vale a maior das duas larguras.
        $right = max($right, array_sum(array_map(fn ($c) => $cw[mb_ord($c)], mb_str_split($text))) / 1000);
        if ($right <= $left || $bottom <= $top) {
            return null;
        }
        $size = floor(min($w / ($right - $left), $h / ($bottom - $top), self::RUBRIC_MAX) * 100) / 100;

        return ['size' => $size, 'x' => round(-$left * $size, 2), 'y' => round(($h - ($bottom - $top) * $size) / 2 - $top * $size, 2)];
    }

    /** @var array<int, true>|null letras que a Arial regular e a negrito desenham (código Unicode) */
    protected static ?array $letters = null;

    /** @return array<int, true> */
    protected static function letters(): array
    {
        $of = function (string $style): array {
            $cw = [];
            include resource_path("fonts/tcpdf/odsarial{$style}.php");

            return $cw;
        };

        return self::$letters ??= array_map(fn () => true, array_diff_key(array_intersect_key($of(''), $of('b')), [0 => 0]));
    }

    /**
     * O texto sem o que a Arial não desenha (emoji, ideograma), que sairia como um quadradinho (23/12/2026). Os espaços de outros
     * tipos viram o comum, e os sinais invisíveis saem. Só no PDF: o nome guardado e o das telas não mudam.
     */
    public static function drawable(string $text): string
    {
        if (! preg_match_all('/[^\x00-\x7F]/u', $text, $found)) {
            return $text;
        }
        $swap = [];
        foreach (array_unique($found[0]) as $char) {
            if (preg_match('/[\p{Zs}\x{2028}\x{2029}]/u', $char)) {
                $swap[$char] = $char === "\u{A0}" ? $char : ' ';
            } elseif (! isset(self::letters()[mb_ord($char, 'UTF-8')]) || preg_match('/\p{Cf}/u', $char)) {
                $swap[$char] = '';
            }
        }

        return $swap ? strtr($text, $swap) : $text;
    }

    /** As letras que saem no PDF, como o interior de uma classe de expressão regular do JavaScript: Preparar avisa do que fica de fora. */
    public static function pattern(): string
    {
        $codes = array_keys(self::letters());
        sort($codes);
        $runs = [];
        foreach ($codes as $code) {
            $last = array_key_last($runs);
            if ($last !== null && $runs[$last][1] === $code - 1) {
                $runs[$last][1] = $code;
            } else {
                $runs[] = [$code, $code];
            }
        }

        return implode('', array_map(fn (array $run) => sprintf($run[0] === $run[1] ? '\\u{%x}' : '\\u{%x}-\\u{%x}', ...$run), $runs));
    }
}
