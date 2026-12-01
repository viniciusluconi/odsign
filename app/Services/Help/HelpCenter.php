<?php

namespace App\Services\Help;

/**
 * Central de ajuda, que fica fora deste app (no site): o endereço dos artigos, para os links das jornadas do WhatsApp e
 * a documentação dos aplicativos conectados.
 */
class HelpCenter
{
    /** Endereço da central (https://docs...), ou null sem o domínio configurado. */
    public static function url(string $path = ''): ?string
    {
        $domain = trim((string) config('site.docs_domain'));

        return $domain === '' ? null : 'https://'.$domain.($path === '' ? '' : '/'.ltrim($path, '/'));
    }
}
