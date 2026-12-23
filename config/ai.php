<?php

/*
 * Preencher com IA (11/12/2026, docs/integracoes/anthropic.md): leitura do documento pela IA da Anthropic para sugerir quem
 * assina. A chave da API e o modelo ficam em Superadmin › Integrações › Anthropic (cifrados); aqui só os limites e a
 * tabela de preços usada na estimativa de custo de cada leitura.
 */
return [
    // Modelo padrão (o Haiku, ~20 vezes mais barato que o Sonnet); a integração pode trocar. O Sonnet só se o Haiku não
    // passar no teste com documentos reais (php artisan ai:test-recipients).
    'default_model' => 'claude-haiku-5-5',

    // Esforço do modelo (output_config.effort): medium é o padrão do Haiku 5.5; o teste com documentos reais decide.
    'effort' => env('AI_EFFORT', 'medium'),

    // Tempo máximo de uma leitura, em segundos: passou disso, a tela cai no preenchimento manual.
    'timeout' => (int) env('AI_TIMEOUT', 60),

    // Documentos longos: acima de max_pages, vão só as primeiras head_pages e as últimas tail_pages (qualificação e
    // assinaturas), para segurar o custo e o tempo.
    'max_pages' => 20,
    'head_pages' => 5,
    'tail_pages' => 5,

    // Tamanho máximo do PDF enviado (a API aceita até 32 MB por pedido, já em base64).
    'max_bytes' => 20 * 1024 * 1024,

    // Leituras por mês: esta proporção do limite de envelopes do plano, arredondada para cima (decisão de 11/12/2026).
    'readings_per_envelope' => 1.5,

    // Leitura sem resposta há mais que isto (minutos) conta como falha (worker reiniciado no meio, por exemplo).
    'stale_minutes' => 5,

    // Faíscas do modal Alterar versão (docs/superadmin.md): o modelo é próprio, e o da integração segue só na leitura dos
    // documentos. A chave é a mesma da integração.
    'release_notes' => [
        'model' => 'claude-sonnet-5-6',
        'effort' => 'medium',
        'timeout' => 50,
    ],

    // Preços de tabela da Anthropic, em US$ por milhão de tokens (entrada, saída), só para a estimativa gravada.
    'prices' => [
        'claude-haiku-5-5' => [0.10, 0.50],
        'claude-sonnet-5-5' => [2.00, 10.00],
        'claude-opus-5-5' => [4.00, 20.00],
    ],
];
