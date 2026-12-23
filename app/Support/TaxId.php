<?php

namespace App\Support;

/**
 * CPF ou CNPJ digitado pelo signatário antes de assinar: normalização (sem pontuação, letras maiúsculas), conferência
 * dos dígitos verificadores, formatação e versão parcialmente oculta. Aceita o CNPJ alfanumérico (IN RFB 2.229/2024,
 * emitido desde julho de 2026: 12 posições com letras ou números e 2 dígitos verificadores numéricos), cujo cálculo
 * usa o código ASCII de cada caractere menos 48 e vale também para o CNPJ só com números.
 *
 * O mesmo critério está na página (resources/js/lib/taxId.ts).
 */
final class TaxId
{
    /** Só os caracteres que contam: números e, no CNPJ, letras maiúsculas. */
    public static function normalize(?string $value): string
    {
        return (string) preg_replace('/[^0-9A-Z]/', '', strtoupper((string) $value));
    }

    /** 'cpf', 'cnpj' ou null (tamanho que não é de nenhum dos dois). */
    public static function kind(?string $value): ?string
    {
        $v = self::normalize($value);

        return match (true) {
            (bool) preg_match('/^\d{11}$/', $v) => 'cpf',
            (bool) preg_match('/^[0-9A-Z]{12}\d{2}$/', $v) => 'cnpj',
            default => null,
        };
    }

    public static function valid(?string $value): bool
    {
        $v = self::normalize($value);

        return match (self::kind($v)) {
            'cpf' => self::validCpf($v),
            'cnpj' => self::validCnpj($v),
            default => false,
        };
    }

    /** Regra de validação para formulários (aceita vazio; use "required" junto quando obrigatório). */
    public static function rule(): \Closure
    {
        return function (string $attribute, mixed $value, \Closure $fail) {
            if (is_string($value) && trim($value) !== '' && ! self::valid($value)) {
                $fail(match (self::kind($value)) {
                    'cpf' => 'CPF inválido. Confira os números.',
                    'cnpj' => 'CNPJ inválido. Confira os números.',
                    default => 'Informe o CPF com 11 números ou o CNPJ com 14 caracteres.',
                });
            }
        };
    }

    /** "CPF" ou "CNPJ". */
    public static function label(?string $value): string
    {
        return self::kind($value) === 'cnpj' ? 'CNPJ' : 'CPF';
    }

    /** 000.000.000-00 ou 00.000.000/0000-00 (o valor como veio quando não é CPF nem CNPJ). */
    public static function format(?string $value): string
    {
        $v = self::normalize($value);

        return match (self::kind($v)) {
            'cpf' => substr($v, 0, 3).'.'.substr($v, 3, 3).'.'.substr($v, 6, 3).'-'.substr($v, 9),
            'cnpj' => substr($v, 0, 2).'.'.substr($v, 2, 3).'.'.substr($v, 5, 3).'/'.substr($v, 8, 4).'-'.substr($v, 12),
            default => (string) $value,
        };
    }

    /** Parcialmente oculto para o log e a verificação pública: •••.456.789-•• ou 12.345.•••/••••-95. */
    public static function mask(?string $value): string
    {
        $v = self::normalize($value);

        return match (self::kind($v)) {
            'cpf' => '•••.'.substr($v, 3, 3).'.'.substr($v, 6, 3).'-••',
            'cnpj' => substr($v, 0, 2).'.'.substr($v, 2, 3).'.•••/••••-'.substr($v, 12),
            default => '',
        };
    }

    protected static function validCpf(string $d): bool
    {
        if (preg_match('/^(\d)\1{10}$/', $d)) {
            return false;
        }
        for ($t = 9; $t < 11; $t++) {
            $sum = 0;
            for ($i = 0; $i < $t; $i++) {
                $sum += (int) $d[$i] * ($t + 1 - $i);
            }
            if ((int) $d[$t] !== ((10 * $sum) % 11) % 10) {
                return false;
            }
        }

        return true;
    }

    protected static function validCnpj(string $v): bool
    {
        if (preg_match('/^(\d)\1{13}$/', $v)) {
            return false;
        }
        foreach ([12, 13] as $t) {
            $sum = 0;
            $weight = $t - 7;
            for ($i = 0; $i < $t; $i++) {
                $sum += (ord($v[$i]) - 48) * $weight--;
                if ($weight < 2) {
                    $weight = 9;
                }
            }
            $check = $sum % 11 < 2 ? 0 : 11 - $sum % 11;
            if ((int) $v[$t] !== $check) {
                return false;
            }
        }

        return true;
    }
}
