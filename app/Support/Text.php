<?php

namespace App\Support;

use Normalizer;

/** Texto como a pessoa o vê. */
final class Text
{
    /**
     * Acento separado da letra (nome de arquivo do macOS, texto colado de um PDF) numa letra só: "a" + "~" vira "ã". Separado, ele
     * aparece como um quadradinho na trilha, porque a Arial não tem o acento sozinho, e a busca não acha o nome.
     */
    public static function nfc(?string $text): ?string
    {
        return $text === null || $text === '' ? $text : (Normalizer::normalize($text, Normalizer::FORM_C) ?: $text);
    }
}
