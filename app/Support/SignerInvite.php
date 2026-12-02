<?php

namespace App\Support;

use App\Models\User;
use App\Services\SignupService;

/**
 * Convite discreto para quem acabou de assinar conhecer o ODSign (bloco 2 da divulgação, 02/12/2026): na tela depois de
 * assinar e no e-mail de documento concluído, nunca pelo WhatsApp ou SMS. Só com o site e o cadastro público ligados e
 * para quem não tem conta; a origem vai na UTM (SignupOrigin), sem cookie.
 */
final class SignerInvite
{
    public const PAGE = 'pagina-de-assinatura';

    public const EMAIL = 'email-concluido';

    /** Endereço do cadastro com a origem, ou null quando o convite não vale (sem site, cadastro desligado ou já cliente). */
    public static function url(string $medium, ?string $email = null): ?string
    {
        $domain = trim((string) config('site.domain'));
        if ($domain === '' || ! app(SignupService::class)->available()) {
            return null;
        }
        if ($email !== null && User::query()->where('email', mb_strtolower(trim($email)))->exists()) {
            return null;
        }

        return 'https://'.$domain.'/cadastro?'.http_build_query(['utm_source' => 'assinatura', 'utm_medium' => $medium, 'utm_campaign' => 'convite']);
    }
}
