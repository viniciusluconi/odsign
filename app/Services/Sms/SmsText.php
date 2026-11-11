<?php

namespace App\Services\Sms;

use Illuminate\Support\Str;

/**
 * Texto do SMS: variáveis {{nome}}, remoção de acentos e contagem de partes.
 *
 * Um SMS tem 160 caracteres no alfabeto GSM-7 (153 por parte quando passa disso, e a Comtele cobra um crédito
 * por parte). Letras acentuadas do português (ã, á, ç, ê...) não estão no GSM-7: com elas a mensagem vira
 * Unicode e cada parte cai para 70 caracteres (67 quando dividida). Por isso o padrão é tirar os acentos.
 */
final class SmsText
{
    /** Alfabeto GSM-7 básico (1 posição) e a extensão (2 posições: escape + caractere). */
    protected const GSM_BASIC = "@£\$¥èéùìòÇ\nØø\rÅåΔ_ΦΓΛΩΠΨΣΘΞÆæßÉ !\"#¤%&'()*+,-./0123456789:;<=>?¡ABCDEFGHIJKLMNOPQRSTUVWXYZÄÖÑÜ§¿abcdefghijklmnopqrstuvwxyzäöñüà";

    protected const GSM_EXTENDED = "^{}\\[~]|€\f";

    /** Troca {{variavel}} pelos valores (variável sem valor vira vazio) e arruma espaços duplicados. */
    public static function render(string $template, array $values): string
    {
        $text = (string) preg_replace_callback('/\{\{\s*([a-z_]+)\s*\}\}/i', fn ($m) => (string) ($values[strtolower($m[1])] ?? ''), $template);
        $text = (string) preg_replace('/[ \t]{2,}/', ' ', $text);

        return trim((string) preg_replace('/ +([,.!?;:])/', '$1', $text));
    }

    /** Variáveis usadas no texto ({{nome}} → nome). @return list<string> */
    public static function variables(string $template): array
    {
        preg_match_all('/\{\{\s*([a-z_]+)\s*\}\}/i', $template, $m);

        return array_values(array_unique(array_map('strtolower', $m[1])));
    }

    /** Sem acentos e com aspas, travessões e reticências trocados pelos equivalentes do GSM-7. */
    public static function ascii(string $text): string
    {
        $text = strtr($text, ['“' => '"', '”' => '"', '‘' => "'", '’' => "'", '–' => '-', '—' => '-', '…' => '...', '•' => '*', "\u{00A0}" => ' ', 'º' => 'o', 'ª' => 'a', '°' => 'o']);
        $out = '';
        foreach (mb_str_split($text) as $ch) {
            if (strlen($ch) === 1) {
                $out .= $ch === '`' ? "'" : $ch; // ASCII (a crase solta é o único caractere fora do GSM-7)

                continue;
            }
            $plain = Str::ascii($ch);
            // Letra acentuada vira a letra sem acento (inclusive é/à, que existem no GSM-7, para o texto ficar uniforme).
            $out .= preg_match('/^\p{L}$/u', $ch) && $plain !== '' ? $plain : (self::isGsm($ch) ? $ch : $plain);
        }

        return $out;
    }

    public static function isGsm(string $char): bool
    {
        return $char !== '' && (mb_strpos(self::GSM_BASIC, $char) !== false || mb_strpos(self::GSM_EXTENDED, $char) !== false);
    }

    /**
     * Tamanho em caracteres e partes cobradas.
     *
     * @return array{chars: int, segments: int, unicode: bool, per_segment: int}
     */
    public static function measure(string $text): array
    {
        $chars = mb_str_split($text);
        $unicode = false;
        $units = 0;
        foreach ($chars as $ch) {
            if (mb_strpos(self::GSM_EXTENDED, $ch) !== false) {
                $units += 2;
            } elseif (mb_strpos(self::GSM_BASIC, $ch) !== false) {
                $units++;
            } else {
                $unicode = true;
            }
        }
        if ($unicode) {
            // UCS-2: emojis e alguns símbolos ocupam duas posições (pares substitutos).
            $units = (int) (strlen((string) mb_convert_encoding($text, 'UTF-16BE', 'UTF-8')) / 2);
        }
        [$single, $multi] = $unicode ? [70, 67] : [160, 153];
        $segments = $units === 0 ? 0 : ($units <= $single ? 1 : (int) ceil($units / $multi));

        return ['chars' => $units, 'segments' => $segments, 'unicode' => $unicode, 'per_segment' => $segments > 1 ? $multi : $single];
    }
}
