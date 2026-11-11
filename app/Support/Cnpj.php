<?php

namespace App\Support;

/** CNPJ: só dígitos, formatação 00.000.000/0000-00 e conferência dos dígitos verificadores. */
final class Cnpj
{
    public static function digits(?string $value): ?string
    {
        $d = preg_replace('/\D/', '', (string) $value);

        return strlen($d) === 14 ? $d : null;
    }

    public static function format(?string $value): string
    {
        $d = self::digits($value);

        return $d ? substr($d, 0, 2).'.'.substr($d, 2, 3).'.'.substr($d, 5, 3).'/'.substr($d, 8, 4).'-'.substr($d, 12) : (string) $value;
    }

    public static function valid(?string $value): bool
    {
        $d = self::digits($value);
        if (! $d || preg_match('/^(\d)\1+$/', $d)) {
            return false;
        }
        foreach ([12, 13] as $t) {
            $sum = 0;
            $weight = $t - 7;
            for ($i = 0; $i < $t; $i++) {
                $sum += (int) $d[$i] * $weight--;
                if ($weight < 2) {
                    $weight = 9;
                }
            }
            $check = $sum % 11 < 2 ? 0 : 11 - $sum % 11;
            if ((int) $d[$t] !== $check) {
                return false;
            }
        }

        return true;
    }
}
