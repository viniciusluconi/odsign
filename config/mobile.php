<?php

/*
 * Apps do celular: iPhone (docs/modulos/app-ios.md) e Android (docs/modulos/app-android.md). O Team ID e o Bundle ID
 * montam o apple-app-site-association; o pacote e o certificado do Android, o assetlinks.json (links do
 * app.odsign.com.br que abrem no app). As chaves do push vêm das integrações "apns" e "fcm" de Superadmin › Integrações
 * ou, sem elas, daqui. Sem credenciais, nada sai.
 */
return [
    'ios' => [
        'bundle_id' => env('IOS_BUNDLE_ID', 'br.com.odsign.app'),
        'team_id' => env('IOS_TEAM_ID', ''),
        // Número do app na App Store (aparece depois do primeiro envio), para o link "Baixar o app".
        'app_store_id' => env('IOS_APP_STORE_ID', ''),
    ],
    'android' => [
        'package' => env('ANDROID_PACKAGE', 'br.com.odsign.app'),
        // SHA-256 dos certificados que assinam o app (o da assinatura de apps da Play Store e o de upload), separados
        // por vírgula, no formato AA:BB:...; sem eles, não há assetlinks.json.
        'cert_sha256' => env('ANDROID_CERT_SHA256', ''),
    ],
    'fcm' => [
        // Conta de serviço do projeto do Firebase (JSON colado ou em base64) ou o caminho do arquivo.
        'project_id' => env('FCM_PROJECT_ID', ''),
        'service_account' => env('FCM_SERVICE_ACCOUNT', ''),
        'service_account_path' => env('FCM_SERVICE_ACCOUNT_PATH', ''),
        'timeout' => (int) env('FCM_TIMEOUT', 10),
    ],
    'apns' => [
        'key_id' => env('APNS_KEY_ID', ''),
        // Conteúdo do arquivo AuthKey_XXXXXXXXXX.p8 (as quebras de linha podem vir como \n) ou o caminho dele.
        'key' => env('APNS_KEY', ''),
        'key_path' => env('APNS_KEY_PATH', ''),
        'timeout' => (int) env('APNS_TIMEOUT', 10),
    ],
];
