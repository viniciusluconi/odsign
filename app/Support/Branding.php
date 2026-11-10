<?php

namespace App\Support;

use App\Models\Setting;
use App\Services\Notifier;
use App\Services\Storage\DocumentStorage;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;

/**
 * Logotipos e favicons do sistema (configurados no superadmin). Ficam no disco de documentos e são servidos por rota pública.
 * Slots: 'app' (logotipo do menu do app, login, assinatura, e-mails, certificado), 'superadmin' (logotipo do menu do
 * Superadmin; opcional — sem ele o Superadmin usa o do app), 'favicon' (ícone da aba do app; sem ele, /favicon.svg) e
 * 'superadmin_favicon' (ícone da aba no Superadmin; opcional — sem ele usa o favicon do app).
 */
class Branding
{
    public const MIMES = ['png' => 'image/png', 'svg' => 'image/svg+xml', 'ico' => 'image/x-icon'];

    /** Tipos aceitos por slot: favicons também aceitam ICO. */
    public const TYPES = ['app' => ['png', 'svg'], 'superadmin' => ['png', 'svg'], 'favicon' => ['png', 'svg', 'ico'], 'superadmin_favicon' => ['png', 'svg', 'ico']];

    public const DEFAULT_FAVICON = '/favicon.svg';

    /** slot => [chave em settings, prefixo do arquivo, rota pública] */
    public const SLOTS = [
        'app' => ['app.logo_path', 'logo', 'branding.logo'],
        'superadmin' => ['app.superadmin_logo_path', 'superadmin-logo', 'branding.superadmin_logo'],
        'favicon' => ['app.favicon_path', 'favicon', 'branding.favicon'],
        'superadmin_favicon' => ['app.superadmin_favicon_path', 'superadmin-favicon', 'branding.superadmin_favicon'],
    ];

    public static function logoPath(string $slot = 'app'): ?string
    {
        $path = Setting::get(self::SLOTS[$slot][0]);

        return is_string($path) && isset(self::MIMES[pathinfo($path, PATHINFO_EXTENSION)]) ? $path : null;
    }

    public static function logoMime(string $slot = 'app'): ?string
    {
        $path = self::logoPath($slot);

        return $path ? self::MIMES[pathinfo($path, PATHINFO_EXTENSION)] : null;
    }

    /** URL pública com versão no nome do arquivo (troca de logo invalida o cache do navegador). */
    public static function logoUrl(string $slot = 'app'): ?string
    {
        $path = self::logoPath($slot);

        return $path ? route(self::SLOTS[$slot][2], ['v' => pathinfo($path, PATHINFO_FILENAME)]) : null;
    }

    /** Logotipo exibido no Superadmin: o próprio, se houver; senão o do app. */
    public static function superadminLogoUrl(): ?string
    {
        return self::logoUrl('superadmin') ?? self::logoUrl();
    }

    /** Favicon do app: o enviado ou o padrão do sistema. */
    public static function faviconUrl(): string
    {
        return self::logoUrl('favicon') ?? self::DEFAULT_FAVICON;
    }

    /** Favicon exibido no Superadmin: o próprio, se houver; senão o do app. */
    public static function superadminFaviconUrl(): string
    {
        return self::logoUrl('superadmin_favicon') ?? self::faviconUrl();
    }

    /** Somente PNG: a maioria dos clientes de e-mail não exibe SVG. URL a partir do APP_URL, como os demais links dos e-mails. */
    public static function emailLogoUrl(): ?string
    {
        $path = self::logoPath();

        return $path && self::logoMime() === 'image/png'
            ? Notifier::url(self::SLOTS['app'][2], ['v' => pathinfo($path, PATHINFO_FILENAME)])
            : null;
    }

    /** Data URI para o certificado em PDF (DomPDF). */
    public static function logoDataUri(): ?string
    {
        $path = self::logoPath();
        if (! $path) {
            return null;
        }
        try {
            return 'data:'.self::logoMime().';base64,'.base64_encode(app(DocumentStorage::class)->get($path));
        } catch (\Throwable) {
            return null;
        }
    }

    /** Detecta o tipo pelo conteúdo (não confia na extensão/MIME enviados). Retorna 'png', 'svg', 'ico' ou null. */
    public static function detect(UploadedFile $file): ?string
    {
        $contents = (string) file_get_contents($file->getRealPath());
        if (str_starts_with($contents, "\x89PNG\r\n\x1a\n")) {
            return 'png';
        }
        // ICONDIR: reservado 0, tipo 1 (ícone), ao menos uma imagem
        if (strlen($contents) >= 6 && str_starts_with($contents, "\x00\x00\x01\x00") && unpack('v', substr($contents, 4, 2))[1] > 0) {
            return 'ico';
        }
        $head = ltrim(preg_replace('/^\xEF\xBB\xBF/', '', $contents));
        if (preg_match('/^(<\?xml[^>]*>\s*)?(<!--.*?-->\s*)*(<!DOCTYPE[^>]*>\s*)?<svg[\s>]/is', $head)) {
            return 'svg';
        }

        return null;
    }

    /** SVG com script, handlers de evento, links javascript: ou conteúdo externo embutido é recusado. */
    public static function svgIsSafe(string $svg): bool
    {
        return ! preg_match('/<\s*(script|foreignObject|iframe|embed|object)\b|\son[a-z]+\s*=|javascript:|<!ENTITY/i', $svg);
    }

    public static function storeLogo(UploadedFile $file, string $ext, string $slot = 'app'): string
    {
        $storage = app(DocumentStorage::class);
        $path = $storage->put('branding/'.self::SLOTS[$slot][1].'-'.Str::lower(Str::random(16)).'.'.$ext, (string) file_get_contents($file->getRealPath()));
        self::removeLogo($slot);
        Setting::put(self::SLOTS[$slot][0], $path);

        return $path;
    }

    public static function removeLogo(string $slot = 'app'): void
    {
        if ($old = self::logoPath($slot)) {
            try {
                app(DocumentStorage::class)->delete($old);
            } catch (\Throwable) {
                // arquivo antigo já ausente
            }
        }
        Setting::put(self::SLOTS[$slot][0], null);
    }
}
