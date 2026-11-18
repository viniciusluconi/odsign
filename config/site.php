<?php

/*
 * Endereços do ODSign que o app conhece e a chave do site. O site (odsign.com.br) e a central de ajuda ficam fora deste
 * app e consomem a API pública (routes/api.php: /api/public/site*, /api/openapi.*); o app só aponta para eles nos links e
 * reconhece os domínios na origem do cadastro, na medição e no chat do atendimento.
 */
return [
    'domain' => env('SITE_DOMAIN', 'odsign.com.br'),
    'docs_domain' => env('DOCS_DOMAIN', 'docs.odsign.com.br'),

    // Domínio curto dos links da assinatura (SMS e comprovantes): ods.li/{token} e ods.li/v/{código}. Vazio: os links
    // usam o APP_URL (/s/{token} e /verificar/{sha256}). Ver App\Support\ShortLink.
    'short_domain' => env('SHORT_DOMAIN', 'ods.li'),

    // Endereço do login (secure.odsign.com.br): entrar, cadastro e recuperação de senha ficam lá e devolvem a pessoa ao
    // app com um código de uso único (routes/secure.php, App\Support\AuthDomain, App\Services\Auth\LoginHandoffs).
    // Vazio: as mesmas telas ficam no APP_URL, como antes (testes, desenvolvimento e para desfazer a mudança).
    'auth_domain' => env('AUTH_DOMAIN', ''),

    // Chave compartilhada com o site: os pedidos dele à API pública que mudam alguma coisa (contato, chat do atendimento
    // e medição) vêm com ela no cabeçalho X-Site-Key (App\Http\Middleware\SiteApiKey).
    'key' => env('SITE_API_KEY', ''),
];
