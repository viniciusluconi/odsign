<?php

namespace App\Services\Help;

/**
 * Central de ajuda: o portal do Chatwoot em ajuda.odsign.com.br (08/12/2026, docs/site-e-ajuda.md). Este app só monta os
 * links. A referência interativa da API fica no site.
 */
final class HelpCenter
{
    /** Início da central (https://ajuda...), ou null sem o domínio configurado. */
    public static function url(): ?string
    {
        $domain = trim((string) config('site.docs_domain'));

        return $domain === '' ? null : 'https://'.$domain;
    }

    /** Artigo pelo slug, que no portal não leva a categoria. */
    public static function article(string $slug): ?string
    {
        return self::path('articles/'.$slug);
    }

    public static function category(string $slug): ?string
    {
        return self::path('pt_BR/categories/'.$slug);
    }

    /** Referência interativa da API, no site (o portal do Chatwoot não tem o console). */
    public static function apiReference(string $anchor = ''): string
    {
        return 'https://'.config('site.domain').'/ajuda/api'.($anchor === '' ? '' : '#'.$anchor);
    }

    private static function path(string $path): ?string
    {
        $base = self::url();

        return $base === null ? null : $base.'/hc/'.config('site.docs_portal').'/'.$path;
    }
}
