<?php

namespace App\Http\Controllers;

use App\Services\Storage\DocumentStorage;
use App\Support\Branding;

class BrandingController extends Controller
{
    /** Logotipo público (login, página de assinatura, e-mails). */
    public function logo(DocumentStorage $storage)
    {
        return $this->serve($storage, 'app');
    }

    /** Logotipo próprio do Superadmin (menu do painel). */
    public function superadminLogo(DocumentStorage $storage)
    {
        return $this->serve($storage, 'superadmin');
    }

    /** Favicon do app (aba do navegador). */
    public function favicon(DocumentStorage $storage)
    {
        return $this->serve($storage, 'favicon');
    }

    /** Favicon próprio do Superadmin. */
    public function superadminFavicon(DocumentStorage $storage)
    {
        return $this->serve($storage, 'superadmin_favicon');
    }

    protected function serve(DocumentStorage $storage, string $slot)
    {
        $path = Branding::logoPath($slot);
        try {
            $exists = $path && $storage->disk()->exists($path);
        } catch (\Throwable) {
            $exists = false; // S3 indisponível: sem logotipo (a tela usa o padrão), em vez de erro 500
        }
        abort_unless($exists, 404);

        return response($storage->get($path), 200, [
            'Content-Type' => Branding::logoMime($slot),
            'Cache-Control' => 'public, max-age=31536000, immutable',
            'X-Content-Type-Options' => 'nosniff',
            // SVG aberto diretamente no navegador não executa script nem carrega recursos externos.
            'Content-Security-Policy' => "default-src 'none'; style-src 'unsafe-inline'; sandbox",
        ]);
    }
}
