<?php

namespace App\Services\Help;

/**
 * Central de ajuda: a central "odsign" do Libredesk deste servidor, em ajuda.odsign.com.br (11/12/2026,
 * docs/site-e-ajuda.md). Este app só monta os links. A referência interativa da API fica no site.
 */
final class HelpCenter
{
    public const LOCALE = 'pt-BR';

    /** Início da central (https://ajuda...), ou null sem o domínio configurado. */
    public static function url(): ?string
    {
        $domain = trim((string) config('site.docs_domain'));

        return $domain === '' ? null : 'https://'.$domain;
    }

    /** Artigo pelo slug, que na central não leva a categoria. */
    public static function article(string $slug): ?string
    {
        return self::path('articles/'.$slug);
    }

    public static function collection(string $slug): ?string
    {
        return self::path('collections/'.$slug);
    }

    /** Referência interativa da API, no site (a central não tem o console). */
    public static function apiReference(string $anchor = ''): string
    {
        return 'https://'.config('site.domain').'/ajuda/api'.($anchor === '' ? '' : '#'.$anchor);
    }

    private static function path(string $path): ?string
    {
        $base = self::url();

        return $base === null ? null : $base.'/'.self::LOCALE.'/'.$path;
    }
}
