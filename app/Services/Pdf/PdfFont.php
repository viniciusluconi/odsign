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

    public static function register(TCPDF $pdf): string
    {
        $pdf->AddFont(self::FAMILY, '', resource_path('fonts/tcpdf/odsarial.php'));
        $pdf->AddFont(self::FAMILY, 'B', resource_path('fonts/tcpdf/odsarialb.php'));

        return self::FAMILY;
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
