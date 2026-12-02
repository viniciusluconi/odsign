<?php

namespace App\Support;

use App\Services\Notifier;

/**
 * Links curtos da assinatura no domínio próprio (config('site.short_domain'), ex.: ods.li), para SMS e comprovantes:
 *
 * - assinatura: https://ods.li/{token}: o próprio token aleatório do link pessoal (11 caracteres, ver
 *   Recipient::TOKEN_LENGTH), sem tabela de encurtador; redireciona para APP_URL/assinar/{token}.
 * - verificação: https://ods.li/v/{código}: os primeiros 60 bits do SHA-256 do contrato final em base62
 *   (11 caracteres, determinístico, sem coluna nova); redireciona para a verificação pública
 *   (verificar.odsign.com.br/{código}, config('site.verify_domain')).
 *
 * Sem domínio curto configurado, cai no APP_URL/s/{token} e na verificação pública (verificar.odsign.com.br/{sha256}).
 */
final class ShortLink
{
    public const ALPHABET = '0123456789abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ';

    /** Caracteres do código de verificação (62^11 > 2^60). */
    public const VERIFY_LENGTH = 11;

    /** Dígitos hexadecimais do SHA-256 cobertos pelo código de verificação (60 bits). */
    public const VERIFY_HEX = 15;

    public static function domain(): ?string
    {
        $domain = trim((string) config('site.short_domain'));

        return $domain !== '' ? $domain : null;
    }

    /** Link pessoal de assinatura, o mais curto disponível. */
    public static function signing(string $token): string
    {
        return ($domain = self::domain()) ? "https://{$domain}/{$token}" : Notifier::url('signing.short', $token);
    }

    /** Link da verificação pública do contrato final (SHA-256 em hexadecimal). */
    public static function verify(string $sha256): string
    {
        return ($domain = self::domain()) ? "https://{$domain}/v/".self::verifyCode($sha256) : Notifier::url('verify.show', $sha256);
    }

    /** Código curto da verificação: os 15 primeiros dígitos hexadecimais do hash em base62, com 11 caracteres. */
    public static function verifyCode(string $sha256): string
    {
        $n = (int) hexdec(substr(strtolower($sha256), 0, self::VERIFY_HEX));
        $code = '';
        do {
            $code = self::ALPHABET[$n % 62].$code;
            $n = intdiv($n, 62);
        } while ($n > 0);

        return str_pad($code, self::VERIFY_LENGTH, '0', STR_PAD_LEFT);
    }

    /** Início do SHA-256 (15 dígitos hexadecimais) de um código de verificação; null se o código não é válido. */
    public static function verifyPrefix(string $code): ?string
    {
        if (preg_match('/^[0-9A-Za-z]{'.self::VERIFY_LENGTH.'}$/', $code) !== 1) {
            return null;
        }
        $n = 0;
        foreach (str_split($code) as $char) {
            $digit = strpos(self::ALPHABET, $char);
            if ($n > intdiv(PHP_INT_MAX - $digit, 62)) {
                return null;
            }
            $n = $n * 62 + $digit;
        }

        return $n < (1 << (4 * self::VERIFY_HEX)) ? sprintf('%0'.self::VERIFY_HEX.'x', $n) : null;
    }
}
