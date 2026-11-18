<?php

// Só sobrescreve "pages" (o restante vem do config do pacote via mergeConfigFrom).
// O padrão do pacote é resources/js/pages (minúsculo); aqui as páginas ficam em resources/js/Pages,
// o que quebra o assertInertia()->component() em sistemas de arquivos que diferenciam maiúsculas (Linux).
return [
    // Sem SSR no projeto. Com SSR ligado (padrão do pacote) e Vite em modo dev (public/hot), cada página
    // tentava {hot}/__inertia_ssr e esperava ~30 s pelo timeout, prendendo os workers do servidor PHP.
    'ssr' => [
        'enabled' => false,
    ],

    'pages' => [
        'ensure_pages_exist' => false,
        'paths' => [resource_path('js/Pages')],
        'extensions' => ['js', 'jsx', 'svelte', 'ts', 'tsx', 'vue'],
    ],
];
