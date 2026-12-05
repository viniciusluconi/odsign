<?php

namespace App\Http\Controllers;

use App\Services\Marketing\ConversionDestinations;
use App\Services\Marketing\ConversionFeeds;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Arquivo de importação de conversões offline do Google Ads (ConversionFeeds), por HTTPS com usuário e senha (Basic),
 * lido na importação programada. Só com a integração ligada; sem a senha certa, 401, sem dizer se a integração existe.
 */
class ConversionFeedController extends Controller
{
    public function show(Request $request, string $destination, ConversionFeeds $feeds): Response
    {
        $config = ConversionDestinations::config($destination);
        $password = (string) ($config['feed_password'] ?? '');
        if (! $config || $password === '' || $request->getUser() !== ConversionDestinations::FEED_USER || ! hash_equals($password, (string) $request->getPassword())) {
            return response('Autenticação necessária.', 401, ['WWW-Authenticate' => 'Basic realm="ODSign conversoes"', 'Cache-Control' => 'no-store']);
        }

        return response($feeds->csv($destination), 200, ['Content-Type' => 'text/csv; charset=UTF-8', 'Cache-Control' => 'no-store', 'X-Robots-Tag' => 'noindex, nofollow']);
    }
}
