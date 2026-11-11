<?php

/*
 * Site público e central de ajuda (mesmo app Laravel, rotas por domínio em routes/site.php e routes/docs.php).
 * Preços, limites e textos dos planos NÃO ficam aqui: vêm de Superadmin › Planos (App\Services\Site\PlanCatalog).
 */
return [
    // Desligado: os domínios do site e da ajuda deixam de responder (as rotas não são registradas).
    'enabled' => (bool) env('SITE_ENABLED', true),

    'domain' => env('SITE_DOMAIN', 'odsign.com.br'),
    'docs_domain' => env('DOCS_DOMAIN', 'docs.odsign.com.br'),

    'name' => env('SITE_NAME', 'OdSign'),

    /*
     * Como cada funcionalidade (feature flag) aparece no comparativo de planos. Chaves fora da lista usam o nome do
     * catálogo. "always" = recurso de todos os planos, sem chave de funcionalidade (não depende do Superadmin).
     */
    'comparison' => [
        'Envio e assinatura' => [
            ['limit' => 'envelopes', 'label' => 'Envelopes por mês', 'help' => 'Cada envio para assinatura conta um envelope, com quantos documentos e destinatários precisar.'],
            ['limit' => 'users', 'label' => 'Usuários', 'help' => 'Pessoas da sua equipe com acesso à conta.'],
            ['feature' => 'envelopes.send', 'label' => 'Envio de documentos para assinatura', 'help' => 'PDF ou Word, vários documentos e destinatários por envelope, com ordem de assinatura.'],
            ['always' => true, 'label' => 'Assinatura pelo computador ou celular', 'help' => 'Quem assina não precisa de conta nem de aplicativo.'],
            ['feature' => 'templates', 'label' => 'Modelos reutilizáveis', 'help' => 'Documentos, papéis e campos prontos para reenviar em segundos.'],
            ['feature' => 'reminders', 'label' => 'Lembretes automáticos e validade', 'help' => 'Avisos para quem ainda não assinou e prazo para o envelope expirar.'],
            ['feature' => 'docx_conversion', 'label' => 'Conversão de Word (DOCX) em PDF', 'help' => 'Envie o arquivo do Word e o OdSign converte para PDF.'],
        ],
        'WhatsApp e SMS' => [
            ['limit' => 'whatsapp', 'label' => 'Mensagens de WhatsApp por mês', 'help' => 'Convites, lembretes, avisos e códigos enviados pelo WhatsApp da plataforma.'],
            ['limit' => 'sms', 'label' => 'SMS por mês', 'help' => 'Convites, lembretes, avisos e códigos enviados por SMS.'],
        ],
        'Segurança e validade' => [
            ['always' => true, 'label' => 'Certificado de conclusão com trilha de auditoria', 'help' => 'IP, data e hora, e-mail e hash SHA-256 de cada etapa.'],
            ['always' => true, 'label' => 'Verificação pública por código', 'help' => 'Qualquer pessoa confere se o documento é autêntico.'],
            ['feature' => 'access_code', 'label' => 'Código de acesso para o signatário', 'help' => 'Uma senha combinada com o signatário antes de abrir o documento.'],
        ],
        'Organização e gestão' => [
            ['always' => true, 'label' => 'Armazenamento ilimitado', 'help' => 'Guarde todos os documentos assinados, sem limite de espaço.'],
            ['feature' => 'folders', 'label' => 'Pastas', 'help' => 'Organize os envelopes como preferir.'],
            ['feature' => 'contacts', 'label' => 'Contatos', 'help' => 'Agenda de destinatários para preencher envios mais rápido.'],
            ['feature' => 'reports', 'label' => 'Relatórios', 'help' => 'Envios, conclusões, taxa de conclusão e tempo médio até a assinatura.'],
            ['feature' => 'bulk_actions', 'label' => 'Ações em lote', 'help' => 'Mova para pastas, exclua ou restaure vários envelopes de uma vez.'],
        ],
        'Integrações' => [
            ['always' => true, 'label' => 'API REST', 'help' => 'Crie e acompanhe envelopes a partir dos seus sistemas.'],
            ['feature' => 'webhooks', 'label' => 'Webhooks de saída', 'help' => 'Receba eventos (enviado, assinado, concluído...) no seu sistema.'],
        ],
    ],
];
