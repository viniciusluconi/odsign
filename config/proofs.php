<?php

/*
 * Provas do envelope concluído: carimbo do tempo (RFC 3161) da FreeTSA, com a DigiCert de reserva, sobre o contrato final e selo eletrônico
 * ICP-Brasil do ODSign sobre o comprovante. Ligar/desligar e o certificado ficam em Superadmin › Integrações.
 */
return [
    'openssl' => env('PROOFS_OPENSSL_BIN', 'openssl'),

    'freetsa' => [
        'url' => env('FREETSA_URL', 'https://freetsa.org/tsr'),
        // Raiz e certificado da TSA publicados em freetsa.org/files (cópias no repositório, conferidas pela impressão SHA-256).
        'ca_file' => env('FREETSA_CA_FILE', resource_path('certs/freetsa/cacert.pem')),
        'tsa_cert' => env('FREETSA_TSA_CERT', resource_path('certs/freetsa/tsa.crt')),
        'timeout' => (int) env('FREETSA_TIMEOUT', 15),
        'connect_timeout' => (int) env('FREETSA_CONNECT_TIMEOUT', 5),
        // Limite global por IP de saída: no máximo uma requisição por segundo (inclusive o botão Testar).
        'min_interval_ms' => (int) env('FREETSA_MIN_INTERVAL_MS', 1000),
        'egress_key' => env('FREETSA_EGRESS_KEY', 'default'),
        // Tentativas automáticas (fila) e espera crescente entre elas, em segundos. Depois da última espera da lista, uma
        // tentativa a cada 2 h: 90 cobrem cerca de 7 dias com a FreeTSA fora do ar antes de a prova falhar de vez.
        'tries' => (int) env('FREETSA_TRIES', 90),
        'backoff' => [15, 60, 300, 900, 1800, 3600, 3600, 7200, 7200],
    ],

    // Reserva: pedida na mesma tentativa em que a FreeTSA falha (tentativas e esperas são as da FreeTSA).
    'digicert' => [
        'url' => env('DIGICERT_TSA_URL', 'http://timestamp.digicert.com'),
        // DigiCert Trusted Root G4, conferida com cacerts.digicert.com; o certificado da TSA vem no carimbo.
        'ca_file' => env('DIGICERT_TSA_CA_FILE', resource_path('certs/digicert/cacert.pem')),
        'timeout' => (int) env('DIGICERT_TSA_TIMEOUT', 15),
        'connect_timeout' => (int) env('DIGICERT_TSA_CONNECT_TIMEOUT', 5),
        'min_interval_ms' => 1000,
    ],

    'seal' => [
        // Raízes oficiais da ICP-Brasil (únicas âncoras de confiança em produção).
        'roots_dir' => env('SEAL_ROOTS_DIR', resource_path('certs/icp-brasil')),
        // Raiz de desenvolvimento: aceita só fora de produção (APP_ENV != production), para testar o mecanismo
        // com uma credencial fictícia claramente identificada (php artisan seal:dev-credential).
        'dev_roots_dir' => env('SEAL_DEV_ROOTS_DIR', storage_path('app/seal-dev/roots')),
        // Chave própria do cofre do selo (32 bytes em base64). Vazia: derivada da APP_KEY com contexto próprio.
        'vault_key' => env('SEAL_VAULT_KEY'),
        'operator_cnpj' => env('SEAL_OPERATOR_CNPJ'),
        'http_timeout' => (int) env('SEAL_HTTP_TIMEOUT', 15),
        'crl_cache_minutes' => (int) env('SEAL_CRL_CACHE_MINUTES', 60),
        'tries' => 6,
        'backoff' => [30, 120, 600, 1800, 3600],
        // Política de assinatura ICP-Brasil no CMS (DOC-ICP-15.03). Vazio = PAdES baseline B-B sem política.
        'signature_policy' => env('SEAL_SIGNATURE_POLICY', 'AD_RB_v1_3'),
        // Espaço reservado para a assinatura CMS dentro do PDF (bytes).
        'signature_size' => 24576,
    ],
];
