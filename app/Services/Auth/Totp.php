<?php

namespace App\Services\Auth;

/**
 * Códigos de uso único por tempo (TOTP, RFC 6238): SHA-1, 6 dígitos e intervalos de 30 s, o padrão que os apps
 * autenticadores (Google Authenticator, Microsoft Authenticator, 1Password, Authy) leem pelo QR Code otpauth://.
 */
final class Totp
{
    public const DIGITS = 6;

    public const PERIOD = 30;

    /** Intervalos aceitos antes e depois do atual (relógio do celular um pouco adiantado ou atrasado). */
    public const WINDOW = 1;

    private const ALPHABET = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';

    /** Segredo novo em Base32 (160 bits, o tamanho recomendado para o SHA-1). */
    public static function secret(): string
    {
        return self::base32Encode(random_bytes(20));
    }

    /**
     * Confere o código e devolve o intervalo em que ele vale, ou null. $after é o último intervalo já usado: o mesmo
     * código (ou um anterior) não entra de novo.
     */
    public static function verify(string $secret, string $code, ?int $after = null, ?int $time = null): ?int
    {
        $code = preg_replace('/\D/', '', $code) ?? '';
        if (strlen($code) !== self::DIGITS) {
            return null;
        }
        $key = self::base32Decode($secret);
        if ($key === '') {
            return null;
        }
        $current = intdiv($time ?? time(), self::PERIOD);
        for ($step = $current - self::WINDOW; $step <= $current + self::WINDOW; $step++) {
            if ($after !== null && $step <= $after) {
                continue;
            }
            if (hash_equals(self::at($key, $step), $code)) {
                return $step;
            }
        }

        return null;
    }

    /** Código de um intervalo (usado nos testes e no verify). */
    public static function code(string $secret, ?int $time = null): string
    {
        return self::at(self::base32Decode($secret), intdiv($time ?? time(), self::PERIOD));
    }

    /** Endereço otpauth:// do QR Code: o app mostra "ODSign (e-mail)". */
    public static function uri(string $secret, string $issuer, string $account): string
    {
        return 'otpauth://totp/'.rawurlencode($issuer).':'.rawurlencode($account)
            .'?'.http_build_query(['secret' => $secret, 'issuer' => $issuer, 'algorithm' => 'SHA1', 'digits' => self::DIGITS, 'period' => self::PERIOD], '', '&', PHP_QUERY_RFC3986);
    }

    private static function at(string $key, int $step): string
    {
        $hash = hash_hmac('sha1', pack('J', $step), $key, true);
        $offset = ord($hash[19]) & 0x0F;
        $value = ((ord($hash[$offset]) & 0x7F) << 24) | (ord($hash[$offset + 1]) << 16) | (ord($hash[$offset + 2]) << 8) | ord($hash[$offset + 3]);

        return str_pad((string) ($value % (10 ** self::DIGITS)), self::DIGITS, '0', STR_PAD_LEFT);
    }

    private static function base32Encode(string $bytes): string
    {
        $bits = '';
        foreach (str_split($bytes) as $char) {
            $bits .= str_pad(decbin(ord($char)), 8, '0', STR_PAD_LEFT);
        }
        $out = '';
        foreach (str_split($bits, 5) as $chunk) {
            $out .= self::ALPHABET[bindec(str_pad($chunk, 5, '0'))];
        }

        return $out;
    }

    private static function base32Decode(string $secret): string
    {
        $secret = strtoupper(preg_replace('/[\s=-]/', '', $secret) ?? '');
        $bits = '';
        foreach (str_split($secret) as $char) {
            $index = strpos(self::ALPHABET, $char);
            if ($index === false) {
                return '';
            }
            $bits .= str_pad(decbin($index), 5, '0', STR_PAD_LEFT);
        }
        $out = '';
        foreach (str_split($bits, 8) as $byte) {
            if (strlen($byte) === 8) {
                $out .= chr((int) bindec($byte));
            }
        }

        return $out;
    }
}
