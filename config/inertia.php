<?php

// Só sobrescreve "pages" (o restante vem do config do pacote via mergeConfigFrom).
// O padrão do pacote é resources/js/pages (minúsculo); aqui as páginas ficam em resources/js/Pages,
// o que quebra o assertInertia()->component() em sistemas de arquivos que diferenciam maiúsculas (Linux).
return [
    // Sem SSR no projeto. Com SSR ligado (padrão do pacote) e Vite em modo dev (public/hot), cada página
    // tentava {hot}/__inertia_ssr e esperava ~30 s pelo timeout, prendendo os workers do servidor PHP.
    'ssr' => [
        'enabled' => (bool) env('INERTIA_SSR_ENABLED', false),
        'runtime' => env('INERTIA_SSR_RUNTIME', 'node'),
        'ensure_runtime_exists' => (bool) env('INERTIA_SSR_ENSURE_RUNTIME_EXISTS', false),
        'url' => env('INERTIA_SSR_URL', 'http://127.0.0.1:13714'),
        'hot_url' => env('INERTIA_SSR_HOT_URL'),
        'timeout' => env('INERTIA_SSR_TIMEOUT'),
        'ensure_bundle_exists' => (bool) env('INERTIA_SSR_ENSURE_BUNDLE_EXISTS', true),
    ],

    'pages' => [
        'ensure_pages_exist' => false,
        'paths' => [resource_path('js/Pages')],
        'extensions' => ['js', 'jsx', 'svelte', 'ts', 'tsx', 'vue'],
    ],
];
