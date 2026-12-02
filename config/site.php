<?php

/*
 * Endereços do ODSign que o app conhece e a chave do site. O site (odsign.com.br) e a central de ajuda ficam fora deste
 * app e consomem a API pública (routes/api.php: /api/public/site*, /api/openapi.*); o app só aponta para eles nos links e
 * reconhece os domínios na origem do cadastro, na medição e no chat do atendimento.
 */
return [
    'domain' => env('SITE_DOMAIN', 'odsign.com.br'),
    'docs_domain' => env('DOCS_DOMAIN', 'docs.odsign.com.br'),

    // Verificação pública (routes/verify.php): verificar.odsign.com.br/{sha256}, no QR e no texto dos PDFs, no rodapé da
    // assinatura e nos links do app; os endereços antigos (APP_URL/verificar/{sha256}) redirecionam para lá. Vazio: a
    // verificação fica no próprio APP_URL, em /verificar (instância sem o subdomínio, como a da hospedagem compartilhada).
    'verify_domain' => env('VERIFY_DOMAIN', 'verificar.odsign.com.br'),

    // Domínio curto dos links da assinatura (SMS e comprovantes): ods.li/{token} e ods.li/v/{código}. Vazio: os links
    // usam o APP_URL (/s/{token}) e a verificação pública (verificar.odsign.com.br/{sha256}). Ver App\Support\ShortLink.
    'short_domain' => env('SHORT_DOMAIN', 'ods.li'),

    // Chave compartilhada com o site: os pedidos dele à API pública que mudam alguma coisa (contato, chat do atendimento
    // e medição) vêm com ela no cabeçalho X-Site-Key (App\Http\Middleware\SiteApiKey).
    'key' => env('SITE_API_KEY', ''),
];
