<?php

namespace App\Support;

use GdImage;

/**
 * Imagem enviada por alguém (assinatura, foto do documento, foto do perfil, arquivo do envelope), com as medidas conferidas no
 * cabeçalho antes de abrir: o GD descomprime tudo, e um arquivo de poucos KB pode ter mais pixels do que cabem na memória.
 */
final class Raster
{
    /** Cabem as fotos de 48 e de 50 megapixels dos celulares: cerca de 200 MB no GD, dos 512 de cada processo. */
    public const MAX_PIXELS = 50_000_000;

    /** Maior lado: numa imagem de uma coluna só, cada linha tem um custo próprio de memória. */
    public const MAX_SIDE = 20_000;

    /** Formatos em que a medida do cabeçalho é a da imagem aberta. */
    protected const TYPES = [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP];

    /** Assinatura e rubrica: o arquivo que a página manda (bytes) e o tamanho guardado, o dobro do maior uso nos PDFs. */
    public const SIGNATURE_BYTES = 3 * 1024 * 1024;

    protected const SIGNATURE_BOX = [800, 400];

    /** @param  array<int|string, mixed>|false  $info  resposta do getimagesize */
    public static function fits(array|false $info): bool
    {
        return $info && in_array($info[2], self::TYPES, true) && min($info[0], $info[1]) > 0
            && max($info[0], $info[1]) <= self::MAX_SIDE && $info[0] * $info[1] <= self::MAX_PIXELS;
    }

    /** null: não é imagem, está corrompida ou é grande demais para abrir. */
    public static function open(string $bytes): ?GdImage
    {
        return $bytes !== '' && self::fits(@getimagesizefromstring($bytes)) ? (@imagecreatefromstring($bytes) ?: null) : null;
    }

    /** Reduz para caber em $width × $height (nunca aumenta), com a transparência; com $opaque, sobre o branco da página. */
    public static function shrink(GdImage $img, int $width, int $height, bool $opaque = false): GdImage
    {
        [$w, $h] = [imagesx($img), imagesy($img)];
        $scale = min(1, $width / $w, $height / $h);
        if ($scale >= 1 && ! $opaque) {
            return $img;
        }
        $out = imagecreatetruecolor(max(1, (int) round($w * $scale)), max(1, (int) round($h * $scale)));
        $opaque ? imagefill($out, 0, 0, 0xFFFFFF) : imagealphablending($out, false);
        imagecopyresampled($out, $img, 0, 0, 0, 0, imagesx($out), imagesy($out), $w, $h);

        return $out;
    }

    public static function png(GdImage $img, bool $alpha = true): string
    {
        imagesavealpha($img, $alpha);
        ob_start();
        imagepng($img);

        return (string) ob_get_clean();
    }

    /** Assinatura ou rubrica da página (PNG em base64), reduzida e regravada para guardar. null: a imagem não serve. */
    public static function signature(string $data): ?string
    {
        $bytes = (string) base64_decode((string) preg_replace('#^data:image/\w+;base64,#', '', $data), true);
        $img = strlen($bytes) <= self::SIGNATURE_BYTES ? self::open($bytes) : null;

        return $img ? self::png(self::shrink($img, ...self::SIGNATURE_BOX)) : null;
    }
}
