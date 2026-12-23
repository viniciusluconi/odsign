<?php

namespace App\Services\Help;

use App\Support\SiteLinks;

/**
 * Central de ajuda, na Hostinger, em ajuda.odsign.com.br (docs/site-e-ajuda.md), com os links do app desligados desde 22/12/2026.
 * Este app só monta os links: sem DOCS_DOMAIN, os guias somem e a ajuda é o Fale conosco do site. A
 * referência interativa da API fica no site e não depende da central.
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

    /** Onde a pessoa pede ajuda: a central ou, com ela desligada, o Fale conosco do site. */
    public static function support(): ?string
    {
        return self::url() ?? SiteLinks::contact();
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
