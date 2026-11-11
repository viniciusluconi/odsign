<?php

namespace App\Support;

/**
 * Codificação e leitura ASN.1 DER mínima, usada pelas provas do envelope (requisição/resposta RFC 3161,
 * assinatura CMS do selo e leitura das extensões ICP-Brasil dos certificados). Sem dependências externas.
 *
 * Um nó lido tem: tag (byte da tag), class (0 universal, 1 aplicação, 2 contexto, 3 privada), constructed,
 * number (número da tag), content (bytes do conteúdo), raw (TLV completo) e offset (posição no buffer).
 */
final class Der
{
    public const OID_SHA256 = '2.16.840.1.101.3.4.2.1';

    public const OID_DATA = '1.2.840.113549.1.7.1';

    public const OID_SIGNED_DATA = '1.2.840.113549.1.7.2';

    public const OID_TST_INFO = '1.2.840.113549.1.9.16.1.4';

    public const OID_CONTENT_TYPE = '1.2.840.113549.1.9.3';

    public const OID_MESSAGE_DIGEST = '1.2.840.113549.1.9.4';

    public const OID_SIGNING_TIME = '1.2.840.113549.1.9.5';

    public const OID_SIGNING_CERT_V2 = '1.2.840.113549.1.9.16.2.47';

    public const OID_RSA = '1.2.840.113549.1.1.1';

    public const OID_SHA256_RSA = '1.2.840.113549.1.1.11';

    public const OID_ECDSA_SHA256 = '1.2.840.10045.4.3.2';

    // ---------------------------------------------------------------- codificação

    public static function tlv(int $tag, string $content): string
    {
        return chr($tag).self::length(strlen($content)).$content;
    }

    public static function length(int $len): string
    {
        if ($len < 0x80) {
            return chr($len);
        }
        $bytes = ltrim(pack('N', $len), "\0");

        return chr(0x80 | strlen($bytes)).$bytes;
    }

    public static function seq(string ...$items): string
    {
        return self::tlv(0x30, implode('', $items));
    }

    /** SET OF em DER: elementos ordenados pela codificação (X.690 11.6). */
    public static function set(string ...$items): string
    {
        sort($items, SORT_STRING);

        return self::tlv(0x31, implode('', $items));
    }

    public static function oid(string $dotted): string
    {
        $parts = array_map('intval', explode('.', $dotted));
        $out = '';
        foreach ([$parts[0] * 40 + $parts[1], ...array_slice($parts, 2)] as $n) {
            $chunk = chr($n & 0x7F);
            while ($n >>= 7) {
                $chunk = chr(0x80 | ($n & 0x7F)).$chunk;
            }
            $out .= $chunk;
        }

        return self::tlv(0x06, $out);
    }

    /** INTEGER a partir dos bytes big-endian sem sinal (acrescenta 0x00 quando o bit alto está ligado). */
    public static function uint(string $bytes): string
    {
        $bytes = ltrim($bytes, "\0");
        if ($bytes === '' || (ord($bytes[0]) & 0x80)) {
            $bytes = "\0".$bytes;
        }

        return self::tlv(0x02, $bytes);
    }

    public static function int(int $n): string
    {
        return self::uint($n === 0 ? "\0" : ltrim(pack('J', $n), "\0"));
    }

    public static function octet(string $bytes): string
    {
        return self::tlv(0x04, $bytes);
    }

    public static function null(): string
    {
        return "\x05\x00";
    }

    public static function bool(bool $v): string
    {
        return self::tlv(0x01, $v ? "\xFF" : "\x00");
    }

    /** [n] EXPLICIT (contexto, construído). */
    public static function explicit(int $n, string $inner): string
    {
        return self::tlv(0xA0 | $n, $inner);
    }

    /** [n] IMPLICIT construído: troca a tag de um SEQUENCE/SET já codificado mantendo o conteúdo. */
    public static function implicit(int $n, string $encoded): string
    {
        return self::tlv(0xA0 | $n, self::read($encoded)['content']);
    }

    public static function algorithm(string $oid, bool $nullParams = true): string
    {
        return self::seq(self::oid($oid), ...($nullParams ? [self::null()] : []));
    }

    // ---------------------------------------------------------------- leitura

    /** @return array{tag:int, class:int, constructed:bool, number:int, content:string, raw:string, offset:int, end:int} */
    public static function read(string $der, int $offset = 0): array
    {
        $len = strlen($der);
        if ($offset + 2 > $len) {
            throw new \UnexpectedValueException('DER truncado.');
        }
        $tag = ord($der[$offset]);
        $pos = $offset + 1;
        $number = $tag & 0x1F;
        if ($number === 0x1F) {
            $number = 0;
            do {
                if ($pos >= $len) {
                    throw new \UnexpectedValueException('DER truncado (tag).');
                }
                $b = ord($der[$pos++]);
                $number = ($number << 7) | ($b & 0x7F);
            } while ($b & 0x80);
        }
        $first = ord($der[$pos++]);
        if ($first < 0x80) {
            $size = $first;
        } else {
            $n = $first & 0x7F;
            if ($n === 0 || $n > 4 || $pos + $n > $len) {
                throw new \UnexpectedValueException('DER com comprimento inválido.');
            }
            $size = 0;
            for ($i = 0; $i < $n; $i++) {
                $size = ($size << 8) | ord($der[$pos++]);
            }
        }
        if ($pos + $size > $len) {
            throw new \UnexpectedValueException('DER truncado (conteúdo).');
        }

        return [
            'tag' => $tag,
            'class' => $tag >> 6,
            'constructed' => (bool) ($tag & 0x20),
            'number' => $number,
            'content' => substr($der, $pos, $size),
            'raw' => substr($der, $offset, $pos - $offset + $size),
            'offset' => $offset,
            'end' => $pos + $size,
        ];
    }

    /** Filhos de um conteúdo construído. @return list<array> */
    public static function children(string $content): array
    {
        $out = [];
        $pos = 0;
        $len = strlen($content);
        while ($pos < $len) {
            $node = self::read($content, $pos);
            $out[] = $node;
            $pos = $node['end'];
        }

        return $out;
    }

    /** Lê o TLV inteiro e confirma que não sobram bytes (aceita zeros de preenchimento quando $allowPadding). */
    public static function parse(string $der, bool $allowPadding = false): array
    {
        $node = self::read($der);
        $rest = substr($der, $node['end']);
        if ($rest !== '' && ! ($allowPadding && trim($rest, "\0") === '')) {
            throw new \UnexpectedValueException('DER com bytes sobrando.');
        }

        return $node;
    }

    public static function decodeOid(string $content): string
    {
        if ($content === '') {
            throw new \UnexpectedValueException('OID vazio.');
        }
        $ids = [];
        $n = 0;
        for ($i = 0, $len = strlen($content); $i < $len; $i++) {
            $b = ord($content[$i]);
            $n = ($n << 7) | ($b & 0x7F);
            if (! ($b & 0x80)) {
                $ids[] = $n;
                $n = 0;
            }
        }
        $first = array_shift($ids);
        $parts = [...($first >= 80 ? [2, $first - 80] : [intdiv($first, 40), $first % 40]), ...$ids];

        return implode('.', $parts);
    }

    /** INTEGER como hexadecimal minúsculo sem zeros à esquerda (positivo). */
    public static function intHex(string $content): string
    {
        $hex = ltrim(bin2hex($content), '0');

        return $hex === '' ? '0' : $hex;
    }

    public static function intValue(string $content): int
    {
        return (int) hexdec(self::intHex($content));
    }

    /** Texto de um nó de string ASN.1 (UTF8, Printable, IA5, BMP, Visible, Teletex). */
    public static function string(array $node): string
    {
        return match ($node['tag']) {
            0x1E => (string) mb_convert_encoding($node['content'], 'UTF-8', 'UTF-16BE'),
            default => $node['content'],
        };
    }

    /** GeneralizedTime (YYYYMMDDHHMMSS[.fff]Z) → DateTimeImmutable UTC com frações preservadas. */
    public static function generalizedTime(string $content): \DateTimeImmutable
    {
        if (! preg_match('/^(\d{14})(?:[.,](\d{1,6})\d*)?Z$/', $content, $m)) {
            throw new \UnexpectedValueException('GeneralizedTime inválido.');
        }
        $dt = \DateTimeImmutable::createFromFormat('YmdHis.u', $m[1].'.'.str_pad($m[2] ?? '0', 6, '0'), new \DateTimeZone('UTC'));
        if (! $dt) {
            throw new \UnexpectedValueException('GeneralizedTime inválido.');
        }

        return $dt;
    }

    public static function pemToDer(string $pem): string
    {
        if (! preg_match('/-----BEGIN [A-Z0-9 ]+-----(.+?)-----END [A-Z0-9 ]+-----/s', $pem, $m)) {
            return $pem; // já é DER
        }

        return (string) base64_decode(preg_replace('/\s+/', '', $m[1]), true);
    }

    public static function derToPem(string $der, string $label = 'CERTIFICATE'): string
    {
        return "-----BEGIN {$label}-----\n".chunk_split(base64_encode($der), 64, "\n")."-----END {$label}-----\n";
    }

    /** Todos os blocos PEM de um texto, como DER. @return list<string> */
    public static function pemBlocks(string $pem, string $label = 'CERTIFICATE'): array
    {
        preg_match_all('/-----BEGIN '.preg_quote($label, '/').'-----(.+?)-----END '.preg_quote($label, '/').'-----/s', $pem, $m);

        return array_values(array_filter(array_map(fn ($b) => (string) base64_decode(preg_replace('/\s+/', '', $b), true), $m[1])));
    }
}
