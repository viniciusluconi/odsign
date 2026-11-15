<?php

namespace App\Support;

/**
 * Tira os metadados de fotos enviadas (EXIF com a localização e o aparelho, comentários, textos) sem decodificar a
 * imagem: uma foto de 48 MP decodificada pelo GD passaria de 190 MB de memória. No JPEG fica só a orientação (sem ela,
 * a foto tirada em pé apareceria deitada), num EXIF mínimo; o perfil de cor e o bloco da Adobe continuam. No PNG saem os
 * blocos de texto, data e EXIF. Arquivo que não segue o formato volta como veio.
 */
final class ImageMetadata
{
    public static function strip(string $bytes, string $mime): string
    {
        return match ($mime) {
            'image/jpeg' => self::jpeg($bytes),
            'image/png' => self::png($bytes),
            default => $bytes,
        };
    }

    protected static function jpeg(string $bytes): string
    {
        if (! str_starts_with($bytes, "\xFF\xD8")) {
            return $bytes;
        }
        $out = "\xFF\xD8";
        $orientation = null;
        $pos = 2;
        $len = strlen($bytes);
        while ($pos + 4 <= $len) {
            if ($bytes[$pos] !== "\xFF") {
                return $bytes; // fora do formato: devolve o original
            }
            $marker = ord($bytes[$pos + 1]);
            if ($marker === 0xFF) { // preenchimento
                $pos++;

                continue;
            }
            if ($marker === 0xDA || $marker === 0xD9) { // início da imagem comprimida (ou fim): copia o resto
                break;
            }
            $size = (ord($bytes[$pos + 2]) << 8) | ord($bytes[$pos + 3]);
            if ($size < 2 || $pos + 2 + $size > $len) {
                return $bytes;
            }
            $segment = substr($bytes, $pos, 2 + $size);
            $data = substr($segment, 4);
            $keep = match (true) {
                $marker === 0xE1 => false, // EXIF ou XMP
                $marker === 0xE2 => str_starts_with($data, "ICC_PROFILE\0"), // só o perfil de cor
                $marker === 0xEE => true, // Adobe (conversão de cor)
                $marker >= 0xE3 && $marker <= 0xEF, $marker === 0xFE => false, // demais APPn e comentários
                default => true,
            };
            if ($marker === 0xE1 && str_starts_with($data, "Exif\0\0")) {
                $orientation ??= self::orientation(substr($data, 6));
            }
            if ($keep) {
                $out .= $segment;
            }
            $pos += 2 + $size;
        }
        $rest = substr($bytes, $pos);
        if ($orientation !== null && $orientation !== 1) {
            $out = self::withOrientation($out, $orientation);
        }

        return $out.$rest;
    }

    /** Valor da tag Orientation (0x0112) do IFD0 de um bloco TIFF do EXIF, ou null. */
    protected static function orientation(string $tiff): ?int
    {
        if (strlen($tiff) < 8) {
            return null;
        }
        $little = substr($tiff, 0, 2) === 'II';
        if (! $little && substr($tiff, 0, 2) !== 'MM') {
            return null;
        }
        $u16 = fn (int $at) => $at + 2 <= strlen($tiff) ? unpack($little ? 'v' : 'n', substr($tiff, $at, 2))[1] : null;
        $u32 = fn (int $at) => $at + 4 <= strlen($tiff) ? unpack($little ? 'V' : 'N', substr($tiff, $at, 4))[1] : null;
        $ifd = $u32(4);
        $count = $ifd !== null ? $u16($ifd) : null;
        if ($count === null || $count > 512) {
            return null;
        }
        for ($i = 0; $i < $count; $i++) {
            $entry = $ifd + 2 + $i * 12;
            if ($u16($entry) === 0x0112) {
                $value = $u16($entry + 8);

                return $value !== null && $value >= 1 && $value <= 8 ? $value : null;
            }
        }

        return null;
    }

    /** Põe um EXIF mínimo, só com a orientação, logo depois do início do arquivo (e do JFIF, se houver). */
    protected static function withOrientation(string $head, int $orientation): string
    {
        $tiff = 'MM'."\x00\x2A".pack('N', 8).pack('n', 1).pack('n', 0x0112).pack('n', 3).pack('N', 1).pack('n', $orientation)."\x00\x00".pack('N', 0);
        $data = "Exif\0\0".$tiff;
        $segment = "\xFF\xE1".pack('n', strlen($data) + 2).$data;
        $at = 2;
        if (substr($head, 2, 2) === "\xFF\xE0") {
            $at += 2 + ((ord($head[4]) << 8) | ord($head[5]));
        }

        return substr($head, 0, $at).$segment.substr($head, $at);
    }

    protected static function png(string $bytes): string
    {
        if (! str_starts_with($bytes, "\x89PNG\r\n\x1A\n")) {
            return $bytes;
        }
        $out = substr($bytes, 0, 8);
        $pos = 8;
        $len = strlen($bytes);
        while ($pos + 12 <= $len) {
            $size = unpack('N', substr($bytes, $pos, 4))[1];
            $type = substr($bytes, $pos + 4, 4);
            if ($pos + 12 + $size > $len) {
                return $bytes;
            }
            if (! in_array($type, ['tEXt', 'zTXt', 'iTXt', 'eXIf', 'tIME'], true)) {
                $out .= substr($bytes, $pos, 12 + $size);
            }
            $pos += 12 + $size;
            if ($type === 'IEND') {
                break;
            }
        }

        return $out;
    }
}
