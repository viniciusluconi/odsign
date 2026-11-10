<?php

namespace App\Support;

use App\Models\User;
use App\Services\Storage\DocumentStorage;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;

/**
 * Foto de perfil do usuário. A imagem enviada (JPEG, PNG ou WebP) é recortada no centro, reduzida para um quadrado de
 * SIZE px e regravada como JPEG — o que descarta metadados (EXIF/GPS) e qualquer conteúdo que não seja pixel.
 */
class Avatar
{
    public const SIZE = 256;

    public const MAX_KB = 5120;

    /** Gera a imagem quadrada; null se o arquivo não for uma imagem suportada. */
    public static function process(UploadedFile $file): ?string
    {
        $info = @getimagesize($file->getRealPath());
        if (! $info || ! in_array($info[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP], true)) {
            return null;
        }
        [$w, $h] = $info;
        // Evita estourar a memória com imagens gigantes (o GD descomprime tudo).
        if ($w < 1 || $h < 1 || $w * $h > 40_000_000) {
            return null;
        }
        $src = @imagecreatefromstring((string) file_get_contents($file->getRealPath()));
        if (! $src) {
            return null;
        }
        $src = self::orient($src, $file, $info[2]);
        $w = imagesx($src);
        $h = imagesy($src);
        $side = min($w, $h);
        $dst = imagecreatetruecolor(self::SIZE, self::SIZE);
        imagefill($dst, 0, 0, imagecolorallocate($dst, 255, 255, 255)); // fundo branco para PNG/WebP transparente
        imagecopyresampled($dst, $src, 0, 0, intdiv($w - $side, 2), intdiv($h - $side, 2), self::SIZE, self::SIZE, $side, $side);
        ob_start();
        imagejpeg($dst, null, 88);
        $jpeg = (string) ob_get_clean();
        imagedestroy($src);
        imagedestroy($dst);

        return $jpeg;
    }

    /** Fotos de celular vêm deitadas com a rotação só no EXIF: aplica a orientação antes de descartar os metadados. */
    protected static function orient(\GdImage $img, UploadedFile $file, int $type): \GdImage
    {
        if ($type !== IMAGETYPE_JPEG || ! function_exists('exif_read_data')) {
            return $img;
        }
        $orientation = (int) (@exif_read_data($file->getRealPath())['Orientation'] ?? 1);
        $rotated = match ($orientation) {
            3 => imagerotate($img, 180, 0),
            6 => imagerotate($img, -90, 0),
            8 => imagerotate($img, 90, 0),
            default => null,
        };

        return $rotated ?: $img;
    }

    public static function store(User $user, string $jpeg): void
    {
        $storage = app(DocumentStorage::class);
        $path = $storage->put("users/{$user->id}/avatar-".Str::lower(Str::random(16)).'.jpg', $jpeg);
        self::remove($user);
        $user->forceFill(['avatar_path' => $path])->save();
    }

    public static function remove(User $user): void
    {
        if ($old = $user->avatar_path) {
            try {
                app(DocumentStorage::class)->delete($old);
            } catch (\Throwable) {
                // arquivo antigo já ausente
            }
        }
        $user->forceFill(['avatar_path' => null])->save();
    }

    /** URL com versão (o nome do arquivo muda a cada envio, invalidando o cache do navegador). */
    public static function url(User $user): ?string
    {
        return $user->avatar_path ? route('avatar.show', ['user' => $user->id, 'v' => pathinfo($user->avatar_path, PATHINFO_FILENAME)]) : null;
    }
}
