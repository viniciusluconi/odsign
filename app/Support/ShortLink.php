<?php

namespace App\Support;

use App\Services\Notifier;

/**
 * Links da assinatura para SMS, WhatsApp e comprovantes, sem domínio curto próprio (removido em 04/12/2026):
 *
 * - assinatura: APP_URL/s/{token}: o próprio token aleatório do link pessoal (11 caracteres, ver Recipient::TOKEN_LENGTH),
 *   sem tabela de encurtador; redireciona para APP_URL/assinar/{token}.
 * - verificação: a verificação pública do contrato final (verificar.odsign.com.br/{sha256}, config('site.verify_domain')).
 *   A tela também aceita o código curto (os primeiros 60 bits do SHA-256 em base62, 11 caracteres) de comprovantes antigos.
 */
final class ShortLink
{
    public const ALPHABET = '0123456789abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ';

    /** Caracteres do código de verificação (62^11 > 2^60). */
    public const VERIFY_LENGTH = 11;

    /** Dígitos hexadecimais do SHA-256 cobertos pelo código de verificação (60 bits). */
    public const VERIFY_HEX = 15;

    /** Link pessoal de assinatura, curto (APP_URL/s/{token}). */
    public static function signing(string $token): string
    {
        return Notifier::url('signing.short', $token);
    }

    /** Link da verificação pública do contrato final (SHA-256 em hexadecimal). */
    public static function verify(string $sha256): string
    {
        return Notifier::url('verify.show', $sha256);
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
