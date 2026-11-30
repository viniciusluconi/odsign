<?php

namespace App\Http\Controllers\Mobile;

use App\Http\Controllers\Controller;
use App\Support\MobileApp;
use Illuminate\Http\JsonResponse;

/**
 * /.well-known/assetlinks.json do app.odsign.com.br: diz ao Android que o app ODSign (pacote e certificado) pode abrir os
 * endereços de envelope e da central de notificações (App Links). Sem o certificado (ANDROID_CERT_SHA256), 404.
 */
class AssetLinksController extends Controller
{
    public function __invoke(): JsonResponse
    {
        $links = MobileApp::assetLinks();
        abort_unless($links !== null, 404);

        return response()->json($links, 200, ['Cache-Control' => 'public, max-age=3600'], JSON_UNESCAPED_SLASHES);
    }
}
