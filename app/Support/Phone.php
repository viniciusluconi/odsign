<?php

namespace App\Support;

/**
 * Celular no formato da Cloud API do WhatsApp: só dígitos, com o código do país (E.164 sem o "+").
 * Sem "+" (ou "00") na frente, o número é tratado como brasileiro: DDD + 8 ou 9 dígitos ganham o 55.
 */
final class Phone
{
    /** Dígitos com DDI ou null quando o número não é válido. */
    public static function normalize(?string $input): ?string
    {
        $raw = trim((string) $input);
        if ($raw === '') {
            return null;
        }
        $international = str_starts_with($raw, '+') || str_starts_with($raw, '00');
        $digits = (string) preg_replace('/\D+/', '', $raw);
        if (str_starts_with($raw, '00')) {
            $digits = substr($digits, 2);
        }
        if (! $international) {
            $digits = ltrim($digits, '0'); // 0 + DDD (discagem nacional)
            if (strlen($digits) === 10 || strlen($digits) === 11) {
                $digits = '55'.$digits;
            }
        }
        if (str_starts_with($digits, '55') && strlen($digits) >= 12) {
            $national = substr($digits, 2);
            // DDD de 11 a 99 + 8 dígitos (fixo ou celular antigo) ou 9 dígitos começando com 9 (celular).
            if (! preg_match('/^[1-9][1-9](\d{8}|9\d{8})$/', $national)) {
                return null;
            }

            return $digits;
        }

        // Outro país só com "+" (ou "00") na frente; sem ele, o número tinha de ser brasileiro.
        return $international && preg_match('/^[1-9]\d{7,14}$/', $digits) ? $digits : null;
    }

    /**
     * Número que já passou por normalize() (dígitos com o DDI), para gravar de novo ou enviar. Passar outra vez por lá leria
     * o de outro país como brasileiro (51 9… do Peru viraria 55 51 9…) ou o recusaria.
     */
    public static function stored(?string $value): ?string
    {
        $value = trim((string) $value);

        return preg_match('/^[1-9]\d{7,14}$/', $value) ? $value : self::normalize($value);
    }

    /**
     * Número como vai para a Cloud API: celular brasileiro sem o 9 inicial (55 11 99234-5678 → 55 11 9234-5678),
     * o formato que o WhatsApp usa para contas brasileiras. Outros números seguem como estão.
     */
    public static function whatsapp(?string $digits): string
    {
        $d = (string) preg_replace('/\D+/', '', (string) $digits);

        return preg_match('/^55([1-9][1-9])9(\d{8})$/', $d, $m) ? '55'.$m[1].$m[2] : $d;
    }

    /**
     * Números gravados que podem corresponder a um wa_id recebido da Meta: o próprio e, para celular brasileiro antigo
     * que a Meta devolve sem o 9 (55 11 9234-5678), a versão com o 9 (como o app guarda).
     *
     * @return list<string>
     */
    public static function fromWhatsapp(?string $waId): array
    {
        $d = (string) preg_replace('/\D+/', '', (string) $waId);
        if ($d === '') {
            return [];
        }
        $out = [$d];
        if (preg_match('/^55([1-9][1-9])([2-9]\d{7})$/', $d, $m)) {
            $out[] = '55'.$m[1].'9'.$m[2];
        }

        return array_values(array_unique($out));
    }

    /**
     * Número como o app guarda, a partir do wa_id recebido da Meta: celular brasileiro antigo, que a Meta devolve sem o
     * 9 (55 11 8765-4321), ganha o 9; fixo (começa com 2 a 5) e outros países ficam como vieram.
     */
    public static function fromWaId(?string $waId): string
    {
        $d = (string) preg_replace('/\D+/', '', (string) $waId);

        return preg_match('/^55([1-9][1-9])([6-9]\d{7})$/', $d, $m) ? '55'.$m[1].'9'.$m[2] : $d;
    }

    /** +55 11 98765-4321 (outros países: +DDI e o restante). */
    public static function format(?string $digits): string
    {
        $d = (string) preg_replace('/\D+/', '', (string) $digits);
        if ($d === '') {
            return '';
        }
        if (str_starts_with($d, '55') && in_array(strlen($d), [12, 13], true)) {
            $ddd = substr($d, 2, 2);
            $local = substr($d, 4);

            return '+55 '.$ddd.' '.substr($local, 0, -4).'-'.substr($local, -4);
        }

        return '+'.$d;
    }

    /** Número parcialmente oculto para telas públicas e mensagens: +55 11 •••••-4321. */
    public static function mask(?string $digits): string
    {
        $d = (string) preg_replace('/\D+/', '', (string) $digits);
        if (strlen($d) < 8) {
            return '';
        }
        if (str_starts_with($d, '55') && in_array(strlen($d), [12, 13], true)) {
            return '+55 '.substr($d, 2, 2).' '.str_repeat('•', strlen($d) - 8).'-'.substr($d, -4);
        }

        return '+'.substr($d, 0, 2).' '.str_repeat('•', strlen($d) - 6).substr($d, -4);
    }

    /** Regra de validação para formulários (aceita vazio; use "required" junto quando obrigatório). */
    public static function rule(): \Closure
    {
        return function (string $attribute, mixed $value, \Closure $fail) {
            // Uma lista no lugar do texto já é recusada pela regra string.
            if (is_scalar($value) && trim((string) $value) !== '' && ! self::normalize((string) $value)) {
                $fail('Informe um celular válido com DDD (fora do Brasil, comece com + e o código do país).');
            }
        };
    }
}
