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

    // Domínio curto dos links da assinatura (SMS e comprovantes): ods.li/{token} e ods.li/v/{código}. Vazio: os links
    // usam o APP_URL (/s/{token} e /verificar/{sha256}). Independe de SITE_ENABLED. Ver App\Support\ShortLink.
    'short_domain' => env('SHORT_DOMAIN', 'ods.li'),

    'name' => env('SITE_NAME', 'OdSign'),

    /*
     * Prestador do serviço nos Termos de uso, na Política de privacidade, no Acordo de tratamento de dados e no rodapé
     * do site (App\Support\LegalInfo). Sem razão social/CNPJ, valem os do certificado do selo ICP-Brasil ativo.
     * O encarregado (DPO) precisa ter nome e e-mail divulgados (LGPD art. 41 e Res. CD/ANPD 18/2024); sem eles, a
     * página aponta para o Fale conosco com o assunto "Privacidade e proteção de dados".
     */
    'legal' => [
        'company' => env('LEGAL_COMPANY', ''),
        'cnpj' => env('LEGAL_CNPJ', ''),
        'address' => env('LEGAL_ADDRESS', ''),
        'dpo_name' => env('LEGAL_DPO_NAME', ''),
        'dpo_email' => env('LEGAL_DPO_EMAIL', ''),
    ],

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
            ['feature' => 'templates', 'label' => 'Modelos reutilizáveis', 'help' => 'Documentos, papéis e configurações prontos para reenviar em segundos.'],
            ['feature' => 'reminders', 'label' => 'Lembretes automáticos e validade', 'help' => 'Avisos para quem ainda não assinou e prazo para o envelope expirar.'],
            ['feature' => 'docx_conversion', 'label' => 'Conversão de Word (DOCX) em PDF', 'help' => 'Envie o arquivo do Word e o OdSign converte para PDF.'],
        ],
        'WhatsApp e SMS' => [
            ['limit' => 'whatsapp', 'label' => 'Mensagens de WhatsApp por mês', 'help' => 'Convites, lembretes, avisos e códigos (como o token de assinatura) enviados pelo WhatsApp da plataforma.'],
            ['limit' => 'sms', 'label' => 'SMS por mês', 'help' => 'Convites, lembretes, avisos e códigos (como o token de assinatura) enviados por SMS.'],
        ],
        'Segurança e validade' => [
            ['always' => true, 'label' => 'Trilha de assinaturas e comprovante de conclusão', 'help' => 'IP, data e hora, e-mail e hash SHA-256 de cada etapa, no fim do documento assinado.'],
            ['always' => true, 'label' => 'Verificação pública por código', 'help' => 'Qualquer pessoa confere se o documento é autêntico.'],
            ['always' => true, 'label' => 'Link pessoal e token por e-mail', 'help' => 'Quem assina confirma só pelo link pessoal recebido ou com um código de 6 dígitos enviado ao e-mail na hora de assinar.'],
            ['always' => true, 'label' => 'Assinatura manuscrita desenhada na tela', 'help' => 'Quem assina desenha a assinatura com o dedo, o mouse ou uma caneta; ela vai para a trilha de assinaturas do documento.'],
            ['feature' => 'auth_document', 'label' => 'Autenticação por documento pessoal', 'help' => 'O signatário fotografa a frente e o verso de um documento oficial com foto pela câmera do navegador.'],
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
