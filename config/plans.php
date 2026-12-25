<?php

/*
 * Apresentação dos planos (Configurações › Plano e cobrança, a API pública /api/public/plans e /api/public/site, que o
 * site usa nos cartões e no comparativo). Preços, limites e funcionalidades NÃO ficam aqui: vêm de Superadmin › Planos
 * (App\Services\Billing\PlanCatalog).
 */
return [
    /*
     * Comparativo de planos (Plano e cobrança do app e o site, pela API pública): só o que muda de um plano para outro. Linha com "limit" =
     * limite do plano (some quando nenhum plano inclui); com "feature" = funcionalidade, só quando os planos diferem nela
     * (a que vale em todos vai para "Incluído em todos os planos", abaixo); com "value" = o mesmo texto em todos. Chaves
     * fora da lista usam o nome do catálogo.
     */
    'comparison' => [
        'Uso' => [
            ['limit' => 'envelopes', 'label' => 'Envelopes por mês', 'help' => 'Cada envio para assinatura conta um envelope, com quantos documentos e destinatários precisar.'],
            ['limit' => 'users', 'label' => 'Usuários', 'help' => 'Pessoas da sua equipe com acesso à conta.'],
            ['limit' => 'whatsapp', 'label' => 'Mensagens de WhatsApp por mês', 'help' => 'Convites, lembretes, avisos e códigos (como o de assinatura) enviados pelo WhatsApp da plataforma.'],
            ['limit' => 'sms', 'label' => 'SMS por mês', 'help' => 'Convites, lembretes, avisos e códigos (como o de assinatura) enviados por SMS.'],
            ['limit' => 'short_links', 'label' => 'Links curtos por mês', 'help' => 'Encurte qualquer endereço em ods.li, com o link pronto para copiar.'],
            ['limit' => 'custom_links', 'label' => 'Finais personalizados', 'help' => 'Links curtos com o final que você escolher, como ods.li/suaempresa, ao mesmo tempo.'],
            ['value' => 'Ilimitado', 'label' => 'Armazenamento', 'help' => 'Guarde todos os documentos assinados, sem limite de espaço.'],
        ],
        'Envio e assinatura' => [
            ['feature' => 'templates', 'label' => 'Modelos reutilizáveis', 'help' => 'Documentos, papéis e configurações prontos para reenviar em segundos.'],
            ['feature' => 'bulk_send', 'label' => 'Envio em massa por planilha', 'help' => 'Um modelo para muitas pessoas de uma vez: cada linha da planilha vira um envelope.'],
            ['feature' => 'signer_attachments', 'label' => 'Documentos pedidos a quem assina', 'help' => 'RG, comprovante de residência e outros arquivos enviados antes de assinar, só para quem pediu.'],
            ['feature' => 'reminders', 'label' => 'Lembretes automáticos e validade', 'help' => 'Avisos para quem ainda não assinou e prazo para o envelope expirar.'],
            ['feature' => 'docx_conversion', 'label' => 'Conversão de Word (DOCX) em PDF', 'help' => 'Envie o arquivo do Word e o ODSign converte para PDF.'],
        ],
        'Segurança' => [
            ['feature' => 'auth_document', 'label' => 'Documento pessoal pela câmera', 'help' => 'Frente e verso de um documento oficial com foto, fotografados pela câmera do navegador.'],
            ['feature' => 'auth_selfie', 'label' => 'Selfie com documento', 'help' => 'Selfie segurando o documento, com o enquadramento guiado pela câmera frontal.'],
            ['feature' => 'access_code', 'label' => 'Código de acesso para o signatário', 'help' => 'Uma senha combinada com o signatário antes de abrir o documento.'],
        ],
        'Organização e gestão' => [
            ['feature' => 'folders', 'label' => 'Pastas', 'help' => 'Organize os envelopes como preferir.'],
            ['feature' => 'reports', 'label' => 'Relatórios', 'help' => 'Envios, conclusões, taxa de conclusão e tempo médio até a assinatura.'],
            ['feature' => 'bulk_actions', 'label' => 'Ações em lote', 'help' => 'Mova para pastas ou exclua vários envelopes de uma vez.'],
        ],
        'Integrações' => [
            ['feature' => 'webhooks', 'label' => 'Webhooks de saída', 'help' => 'Receba eventos (enviado, assinado, concluído...) no seu sistema.'],
        ],
    ],

    /*
     * "Incluído em todos os planos" (Plano e cobrança do app e o site, pela API pública). "highlights" são os destaques do topo ("icon" = ícone
     * do site; o app escolhe o dele pela chave); "groups", as listas. Item com "limit" só aparece quando nenhum plano tem esse limite (ex.: usuários
     * ilimitados em todos); com "feature", quando a funcionalidade vale em todos os planos (as de FeatureManager::BASE
     * sempre, se ligadas no global; as outras, só se o Superadmin ligar em todos, com o rótulo e a ajuda do comparativo);
     * sem os dois, vale sempre. Os cartões dos planos nunca repetem o que está aqui.
     */
    'included' => [
        'highlights' => [
            // Preencher com IA (11/12/2026): só aparece quando a funcionalidade estiver ligada em todos os planos (de base:
            // segue o padrão global), no mesmo dia em que a IA for ligada.
            ['feature' => 'envelopes.ai_recipients', 'label' => 'Preencher com IA', 'help' => 'Anexe o documento e a IA preenche quem assina, com nome, CPF, celular e e-mail. Você confere tudo antes de enviar.', 'icon' => 'sparkles'],
            ['limit' => 'users', 'label' => 'Usuários ilimitados', 'help' => 'Toda a equipe na mesma conta, sem pagar por usuário.', 'icon' => 'users'],
            ['limit' => 'whatsapp', 'label' => 'WhatsApp ilimitado', 'help' => 'Convites, lembretes e códigos de assinatura pelo WhatsApp da plataforma, sem cota mensal.', 'icon' => 'message-circle'],
            ['limit' => 'envelopes', 'label' => 'Envelopes ilimitados', 'help' => 'Envie quantos documentos precisar, todo mês.', 'icon' => 'send'],
            ['limit' => 'sms', 'label' => 'SMS ilimitado', 'help' => 'Convites, lembretes e códigos de assinatura por SMS, sem cota mensal.', 'icon' => 'smartphone'],
            ['key' => 'storage', 'label' => 'Armazenamento ilimitado', 'help' => 'Todos os documentos assinados guardados, sem limite de espaço.', 'icon' => 'hard-drive'],
        ],
        'groups' => [
            'Envio e gestão' => [
                ['feature' => 'envelopes.send', 'label' => 'Envio de documentos para assinatura', 'help' => 'Vários documentos e destinatários por envelope, com ou sem ordem de assinatura.'],
                ['label' => 'Assinatura pelo computador ou celular', 'help' => 'Quem assina não precisa de conta nem de aplicativo.'],
                ['label' => 'Papel na assinatura e testemunhas', 'help' => 'Parte, testemunha, fiador, locador e outros papéis na trilha de assinaturas, ou aprovar e acusar o recebimento.'],
                ['label' => 'Rubrica em todas as páginas', 'help' => 'A rubrica vai junto com a assinatura, e o primeiro nome sai na margem lateral de cada página do documento assinado.'],
                ['feature' => 'signer_attachments', 'label' => 'Documentos pedidos a quem assina', 'help' => 'RG, comprovante de residência e outros arquivos enviados antes de assinar, só para quem pediu.'],
                ['feature' => 'templates'],
                ['feature' => 'reminders'],
                ['feature' => 'docx_conversion'],
                ['feature' => 'contacts', 'label' => 'Contatos', 'help' => 'Agenda de destinatários para preencher envios mais rápido.'],
                ['feature' => 'short_links', 'label' => 'Links curtos', 'help' => 'Encurte qualquer endereço em ods.li. A quantidade por mês é a do plano, e um deles pode ter o final que você escolher.'],
                ['feature' => 'folders'],
                ['feature' => 'reports'],
                ['feature' => 'bulk_actions'],
                ['feature' => 'bulk_send', 'label' => 'Envio em massa por planilha', 'help' => 'Um modelo para muitas pessoas de uma vez: cada linha da planilha vira um envelope.'],
                ['label' => 'API REST', 'help' => 'Crie e acompanhe envelopes a partir dos seus sistemas.'],
                ['feature' => 'webhooks'],
            ],
            'Autenticação de quem assina' => [
                ['label' => 'Link pessoal e código por e-mail', 'help' => 'Quem assina confirma só pelo link pessoal recebido ou com um código de 6 dígitos enviado ao e-mail na hora de assinar.'],
                ['label' => 'Assinatura desenhada na tela', 'help' => 'Desenhada com o dedo, o mouse ou uma caneta, vai para a trilha de assinaturas do documento.'],
                ['feature' => 'auth_document'],
                ['feature' => 'auth_selfie'],
                ['feature' => 'access_code'],
            ],
            'Validade e segurança' => [
                ['label' => 'Trilha de assinaturas e comprovante de conclusão', 'help' => 'IP, data e hora, e-mail e hash SHA-256 de cada etapa, no fim do documento assinado.'],
                ['label' => 'Selo ICP-Brasil no documento concluído', 'help' => 'Quando todas as partes assinam, a plataforma assina o documento com o certificado ICP-Brasil dela, que garante a integridade das assinaturas.'],
                ['label' => 'Verificação pública por código', 'help' => 'Qualquer pessoa confere se o documento é autêntico.'],
            ],
        ],
    ],
];
