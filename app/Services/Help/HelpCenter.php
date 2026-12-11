<?php

namespace App\Services\Help;

/** Central de ajuda, que fica fora deste app (no site): o app só monta os links dela. */
final class HelpCenter
{
    /** Endereço da central (https://odsign.com.br/ajuda...), ou null sem o domínio configurado. */
    public static function url(string $path = ''): ?string
    {
        $domain = trim((string) config('site.docs_domain'));

        return $domain === '' ? null : 'https://'.$domain.($path === '' ? '' : '/'.ltrim($path, '/'));
    }
}
