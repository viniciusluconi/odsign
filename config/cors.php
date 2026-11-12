<?php

/*
 * CORS da API (/api/*). Autenticação só por token Bearer, sem cookies (supports_credentials = false): qualquer origem
 * pode chamar, como em outras APIs públicas, e a referência interativa da central de ajuda (docs.odsign.com.br/api)
 * testa as chamadas direto do navegador. Os cabeçalhos expostos deixam o navegador ler o limite de uso e o nome do
 * arquivo baixado.
 */
return [
    'paths' => ['api/*'],

    'allowed_methods' => ['*'],

    'allowed_origins' => ['*'],

    'allowed_origins_patterns' => [],

    'allowed_headers' => ['*'],

    'exposed_headers' => ['X-RateLimit-Limit', 'X-RateLimit-Remaining', 'X-RateLimit-Reset', 'Retry-After', 'Content-Disposition'],

    'max_age' => 600,

    'supports_credentials' => false,
];
