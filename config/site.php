<?php

/*
 * Endereços do ODSign que o app conhece e a chave do site. O site (odsign.com.br) e a central de ajuda ficam fora deste
 * app e consomem a API pública (routes/api.php: /api/public/site*, /api/openapi.*); o app só aponta para eles nos links e
 * reconhece os domínios na origem do cadastro e na medição.
 */
return [
    'domain' => env('SITE_DOMAIN', 'odsign.com.br'),

    // Central de ajuda: o portal do Chatwoot (HelpCenter), com o domínio próprio e o slug dele.
    'docs_domain' => env('DOCS_DOMAIN', 'ajuda.odsign.com.br'),
    'docs_portal' => env('DOCS_PORTAL', 'odsign'),

    // Verificação pública (routes/verify.php): verificar.odsign.com.br/{sha256}, no QR e no texto dos PDFs, no rodapé da
    // assinatura e nos links do app; os endereços antigos (APP_URL/verificar/{sha256}) redirecionam para lá. Vazio: a
    // verificação fica no próprio APP_URL, em /verificar (instância sem o subdomínio, como a da hospedagem compartilhada).
    'verify_domain' => env('VERIFY_DOMAIN', 'verificar.odsign.com.br'),

    // Chave compartilhada com o site: os pedidos dele à API pública que mudam alguma coisa (contato e medição)
    // vêm com ela no cabeçalho X-Site-Key (App\Http\Middleware\SiteApiKey).
    'key' => env('SITE_API_KEY', ''),
];
