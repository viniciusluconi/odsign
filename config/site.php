<?php

/*
 * Endereços do ODSign que o app conhece e a chave do site. O site (odsign.com.br) e a central de ajuda, quando ligada, ficam
 * fora deste app e consomem a API pública (routes/api.php: /api/public/site*, /api/openapi.*); o app só aponta para eles nos
 * links e reconhece os domínios na origem do cadastro e na medição.
 */
return [
    'domain' => env('SITE_DOMAIN', 'odsign.com.br'),

    // Central de ajuda, na Hostinger (HelpCenter, docs/site-e-ajuda.md). Vazio desde 22/12/2026: nenhum link do app leva a ela, e a
    // ajuda é o Fale conosco do site. Para ligar, DOCS_DOMAIN=ajuda.odsign.com.br.
    'docs_domain' => env('DOCS_DOMAIN', ''),

    // Verificação pública (routes/verify.php): verificar.odsign.com.br/{sha256}, no QR e no texto dos PDFs, no rodapé da
    // assinatura e nos links do app; os endereços antigos (APP_URL/verificar/{sha256}) redirecionam para lá. Vazio: a
    // verificação fica no próprio APP_URL, em /verificar (instância sem o subdomínio, como a da hospedagem compartilhada).
    'verify_domain' => env('VERIFY_DOMAIN', 'verificar.odsign.com.br'),

    // Domínio curto (ods.li, routes/short.php; docs/modulos/links-curtos.md): os links que o app manda e os que os clientes criam. Vazio, as
    // rotas dele não existem. Só preencha com o DNS, o certificado e o bloco do nginx prontos. Preenchido, o domínio responde; os links do
    // app só saem por ele com o interruptor de Superadmin › Configurações gerais (App\Support\ShortLink::on).
    'short_domain' => env('SHORT_DOMAIN', ''),

    // Chave compartilhada com o site: os pedidos dele à API pública que mudam alguma coisa (contato, links grátis e medição)
    // vêm com ela no cabeçalho X-Site-Key (App\Http\Middleware\SiteApiKey).
    'key' => env('SITE_API_KEY', ''),
];
