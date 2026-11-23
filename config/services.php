<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | Credenciais e ajustes dos serviços externos. As integrações do Superadmin
    | (cifradas no banco) têm prioridade sobre estes valores do .env.
    |
    */

    // Tempo limite (s) das entregas de webhooks de saída; o painel (Integrações › Webhooks) tem prioridade.
    'webhooks' => [
        'timeout' => (int) env('WEBHOOK_TIMEOUT', 10),
    ],

    'clamav' => ['socket' => env('CLAMAV_SOCKET')],

    'github' => [
        'token' => env('GITHUB_TOKEN'),
        // Exige commit e push (código igual ao GitHub) antes de trocar a versão pelo painel.
        'require_sync' => (bool) env('RELEASE_REQUIRE_GIT', true),
    ],

    'anthropic' => [
        'key' => env('ANTHROPIC_API_KEY'),
        'model' => env('ANTHROPIC_MODEL', 'claude-opus-5-5'),
        'effort' => env('ANTHROPIC_EFFORT', 'medium'),
        // "api" (API key) ou "subscription" (assinatura Claude pelo Claude Code CLI, token do `claude setup-token`).
        'mode' => env('ANTHROPIC_MODE', 'api'),
        'oauth_token' => env('CLAUDE_CODE_OAUTH_TOKEN'),
        'claude_bin' => env('CLAUDE_CODE_BIN', 'claude'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'asaas' => [
        'key' => env('ASAAS_API_KEY'),
        'environment' => env('ASAAS_ENVIRONMENT', 'sandbox'),
        'webhook_token' => env('ASAAS_WEBHOOK_TOKEN'),
        'overdue_days' => (int) env('ASAAS_SUSPEND_AFTER_DAYS', 0),
        // Segundos que um envio da contratação online espera o outro da mesma conta (BillingService::checkout).
        'checkout_lock_wait' => 10,
    ],

    // WhatsApp da plataforma (Cloud API da Meta); as credenciais de Superadmin › Integrações › WhatsApp têm prioridade.
    'whatsapp' => [
        'app_id' => env('WHATSAPP_APP_ID'),
        'app_secret' => env('WHATSAPP_APP_SECRET'),
        'waba_id' => env('WHATSAPP_WABA_ID'),
        'phone_number_id' => env('WHATSAPP_PHONE_NUMBER_ID'),
        'token' => env('WHATSAPP_TOKEN'),
        'verify_token' => env('WHATSAPP_VERIFY_TOKEN'),
        'api_version' => env('WHATSAPP_API_VERSION', 'v27.0'),
    ],

    // SMS da plataforma, provedor principal (SMS Mais). long_sms: a conta tem SMS longo contratado (sem ele, até
    // 160 caracteres; textos maiores saem pela Comtele).
    'smsmais' => [
        'token' => env('SMSMAIS_TOKEN'),
        'long_sms' => env('SMSMAIS_LONG_SMS', false),
        'webhook_token' => env('SMSMAIS_WEBHOOK_TOKEN'),
    ],

    // SMS da plataforma, reserva (Comtele). api: v4 (Painel Novo, api.comtele.com.br) ou legacy (Painel Antigo).
    'sms' => [
        'api_key' => env('COMTELE_API_KEY'),
        'api' => env('COMTELE_API', 'v4'),
        'route' => env('COMTELE_ROUTE'),
        'webhook_token' => env('COMTELE_WEBHOOK_TOKEN'),
    ],

    'gotenberg' => [
        'url' => env('GOTENBERG_URL'),
    ],

    // Binários do servidor: nome no PATH ou caminho absoluto (na hospedagem compartilhada ficam na pasta do usuário,
    // fora do PATH do servidor web; docs/hostinger.md). qpdf normaliza os PDFs; LibreOffice converte DOCX sem o
    // Gotenberg; Tesseract é o OCR opcional do documento pessoal.
    'qpdf' => [
        'binary' => env('QPDF_BINARY', 'qpdf'),
    ],

    'libreoffice' => [
        'binary' => env('LIBREOFFICE_BINARY', 'soffice'),
    ],

    'tesseract' => [
        'binary' => env('TESSERACT_BINARY', 'tesseract'),
    ],

];
