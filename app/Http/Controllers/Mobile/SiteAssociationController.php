<?php

namespace App\Http\Controllers\Mobile;

use App\Http\Controllers\Controller;
use App\Support\MobileApp;
use Illuminate\Http\JsonResponse;

/**
 * /.well-known/apple-app-site-association do app.odsign.com.br: diz ao iPhone quais endereços abrem no app (Universal
 * Links) e libera o preenchimento de senhas. Sem o Team ID (IOS_TEAM_ID), 404.
 */
class SiteAssociationController extends Controller
{
    public function __invoke(): JsonResponse
    {
        $association = MobileApp::siteAssociation();
        abort_unless($association !== null, 404);

        return response()->json($association, 200, ['Cache-Control' => 'public, max-age=3600'], JSON_UNESCAPED_SLASHES);
    }
}
