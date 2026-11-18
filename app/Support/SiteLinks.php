<?php

namespace App\Support;

/**
 * Endereços do site (odsign.com.br), que fica fora deste app: links de e-mails, da tela de assinatura, da verificação, do
 * cadastro e do Superadmin. Sem SITE_DOMAIN, null (os chamadores caem no endereço do app ou escondem o link).
 */
final class SiteLinks
{
    public static function url(string $path = '', array $query = []): ?string
    {
        $domain = trim((string) config('site.domain'));
        if ($domain === '') {
            return null;
        }

        return 'https://'.$domain.($path === '' || $path === '/' ? '/' : '/'.ltrim($path, '/')).($query ? '?'.http_build_query($query) : '');
    }

    public static function terms(): ?string
    {
        return self::url('termos-de-uso');
    }

    public static function privacy(): ?string
    {
        return self::url('privacidade');
    }

    /** Fale conosco do site, com o assunto já escolhido (ex.: privacidade). */
    public static function contact(?string $subject = null): ?string
    {
        return self::url('contato', $subject ? ['assunto' => $subject] : []);
    }
}
