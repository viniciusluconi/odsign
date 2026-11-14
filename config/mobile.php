<?php

/*
 * App do iPhone (docs/modulos/app-ios.md). O Team ID e o Bundle ID também montam o apple-app-site-association (links
 * do app.odsign.com.br que abrem no app). A chave do push (APNs) vem da integração "apns" de Superadmin › Integrações
 * ou, sem ela, daqui.
 */
return [
    'ios' => [
        'bundle_id' => env('IOS_BUNDLE_ID', 'br.com.odsign.app'),
        'team_id' => env('IOS_TEAM_ID', ''),
        // Número do app na App Store (aparece depois do primeiro envio), para o link "Baixar o app".
        'app_store_id' => env('IOS_APP_STORE_ID', ''),
    ],
    'apns' => [
        'key_id' => env('APNS_KEY_ID', ''),
        // Conteúdo do arquivo AuthKey_XXXXXXXXXX.p8 (as quebras de linha podem vir como \n) ou o caminho dele.
        'key' => env('APNS_KEY', ''),
        'key_path' => env('APNS_KEY_PATH', ''),
        'timeout' => (int) env('APNS_TIMEOUT', 10),
    ],
];
