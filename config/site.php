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

    // Endereço do login (secure.odsign.com.br): entrar, cadastro e recuperação de senha ficam lá e devolvem a pessoa ao
    // app com um código de uso único (routes/secure.php, App\Support\AuthDomain, App\Services\Auth\LoginHandoffs).
    // Vazio: as mesmas telas ficam no APP_URL, como antes (testes, desenvolvimento e para desfazer a mudança).
    'auth_domain' => env('AUTH_DOMAIN', ''),

    'name' => env('SITE_NAME', 'ODSign'),

    // Chave compartilhada com o site (que fica fora deste app): os pedidos dele à API pública que mudam alguma coisa
    // (contato, chat do atendimento e medição) vêm com ela no cabeçalho X-Site-Key (App\Http\Middleware\SiteApiKey).
    'key' => env('SITE_API_KEY', ''),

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
     * Cookies do site e da central de ajuda (App\Support\SiteCookies): o aviso de cookies, as Preferências de cookies e
     * a tabela da Política de privacidade saem daqui, e o teste confere que cada cookie criado pelo código está na lista.
     * - "necessary": sempre ativos, sem consentimento (LGPD, art. 7º, V e IX; Guia orientativo de cookies da ANPD), só
     *   informados. O aviso mostra Entendi e as Preferências.
     * - Qualquer outra categoria (por exemplo "analytics" ou "marketing", com os seus cookies em "items") só roda depois
     *   do consentimento: o aviso passa a ter Aceitar todos e Rejeitar opcionais, lado a lado, e os scripts dela perguntam
     *   a window.odsignCookies.allowed('categoria'). Antes de usar, falta guardar a prova do consentimento no servidor.
     * - Cookie ou categoria nova: suba "version" (a escolha antiga deixa de valer e o aviso volta a aparecer).
     * - scope: "chat" (só nos endereços do atendimento), "site" (todas as páginas do site e da central de ajuda), "local"
     *   (armazenamento local do navegador, localStorage) ou "session" (armazenamento da aba, sessionStorage): os dois
     *   últimos não são cookies nem vão ao servidor, mas entram na mesma lista (Guia orientativo de cookies da ANPD).
     */
    // Perfis oficiais do ODSign (sameAs do JSON-LD da organização): só os da própria marca, separados por vírgula.
    'profiles' => array_values(array_filter(array_map('trim', explode(',', (string) env('SITE_PROFILES', 'https://www.instagram.com/odsign.com.br,https://www.youtube.com/@od-sign'))))),

    'cookies' => [
        'version' => 2,
        'categories' => [
            'necessary' => [
                'label' => 'Necessários',
                'description' => 'Fazem o site e a central de ajuda funcionarem e não podem ser desligados aqui. Não guardam nada para publicidade nem para medir audiência.',
            ],
        ],
        'items' => [
            [
                'name' => 'odsign_atendimento',
                'category' => 'necessary',
                'purpose' => 'Mantém a sua conversa com o atendimento (o chat do site e da central de ajuda), para ela continuar quando você muda de página ou passa do site para a central. Só é criado quando você começa uma conversa, e as páginas não conseguem ler o conteúdo dele.',
                'duration' => '30 dias, renovado a cada mensagem (Sair da conversa apaga)',
                'scope' => 'chat',
            ],
            [
                'name' => 'odsign_cookies',
                'category' => 'necessary',
                'purpose' => 'Guarda a sua escolha sobre cookies, para o aviso não aparecer em toda página.',
                'duration' => '6 meses',
                'scope' => 'site',
            ],
            [
                'name' => 'odsign_chat',
                'category' => 'necessary',
                'purpose' => 'Guarda o começo da sua conversa com o atendimento enquanto ela não começa (a pergunta e o nome; o WhatsApp não fica guardado) e o texto que você ainda não enviou, para nada se perder quando você muda de página.',
                'duration' => 'Até a conversa começar, ou 3 dias (Sair da conversa apaga)',
                'scope' => 'local',
            ],
            [
                'name' => 'odsign_chat_aberto',
                'category' => 'necessary',
                'purpose' => 'Lembra que a janela do chat estava aberta, para ela continuar aberta quando você muda de página no computador.',
                'duration' => 'Até fechar a aba ou minimizar o chat',
                'scope' => 'session',
            ],
        ],
    ],

    /*
     * Comparativo de planos (site e Plano e cobrança do app): só o que muda de um plano para outro. Linha com "limit" =
     * limite do plano (some quando nenhum plano inclui); com "feature" = funcionalidade, só quando os planos diferem nela
     * (a que vale em todos vai para "Incluído em todos os planos", abaixo); com "value" = o mesmo texto em todos. Chaves
     * fora da lista usam o nome do catálogo.
     */
    'comparison' => [
        'Uso' => [
            ['limit' => 'envelopes', 'label' => 'Envelopes por mês', 'help' => 'Cada envio para assinatura conta um envelope, com quantos documentos e destinatários precisar.'],
            ['limit' => 'users', 'label' => 'Usuários', 'help' => 'Pessoas da sua equipe com acesso à conta.'],
            ['limit' => 'whatsapp', 'label' => 'Mensagens de WhatsApp por mês', 'help' => 'Convites, lembretes, avisos e códigos (como o token de assinatura) enviados pelo WhatsApp da plataforma.'],
            ['limit' => 'sms', 'label' => 'SMS por mês', 'help' => 'Convites, lembretes, avisos e códigos (como o token de assinatura) enviados por SMS.'],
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
            ['feature' => 'access_code', 'label' => 'Código de acesso para o signatário', 'help' => 'Uma senha combinada com o signatário antes de abrir o documento.'],
        ],
        'Organização e gestão' => [
            ['feature' => 'folders', 'label' => 'Pastas', 'help' => 'Organize os envelopes como preferir.'],
            ['feature' => 'reports', 'label' => 'Relatórios', 'help' => 'Envios, conclusões, taxa de conclusão e tempo médio até a assinatura.'],
            ['feature' => 'bulk_actions', 'label' => 'Ações em lote', 'help' => 'Mova para pastas, exclua ou restaure vários envelopes de uma vez.'],
        ],
        'Integrações' => [
            ['feature' => 'webhooks', 'label' => 'Webhooks de saída', 'help' => 'Receba eventos (enviado, assinado, concluído...) no seu sistema.'],
        ],
    ],

    /*
     * "Incluído em todos os planos" (site e Plano e cobrança do app). "highlights" são os destaques do topo ("icon" = ícone
     * do site; o app escolhe o dele pela chave); "groups", as listas. Item com "limit" só aparece quando nenhum plano tem esse limite (ex.: usuários
     * ilimitados em todos); com "feature", quando a funcionalidade vale em todos os planos (as de FeatureManager::BASE
     * sempre, se ligadas no global; as outras, só se o Superadmin ligar em todos, com o rótulo e a ajuda do comparativo);
     * sem os dois, vale sempre. Os cartões dos planos nunca repetem o que está aqui.
     */
    'included' => [
        'highlights' => [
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
                ['label' => 'Rubrica em todas as páginas', 'help' => 'A rubrica vai junto com a assinatura, e as iniciais saem no canto de cada página do documento assinado.'],
                ['feature' => 'signer_attachments', 'label' => 'Documentos pedidos a quem assina', 'help' => 'RG, comprovante de residência e outros arquivos enviados antes de assinar, só para quem pediu.'],
                ['feature' => 'templates'],
                ['feature' => 'reminders'],
                ['feature' => 'docx_conversion'],
                ['feature' => 'contacts', 'label' => 'Contatos', 'help' => 'Agenda de destinatários para preencher envios mais rápido.'],
                ['feature' => 'folders'],
                ['feature' => 'reports'],
                ['feature' => 'bulk_actions'],
                ['feature' => 'bulk_send', 'label' => 'Envio em massa por planilha', 'help' => 'Um modelo para muitas pessoas de uma vez: cada linha da planilha vira um envelope.'],
                ['label' => 'API REST', 'help' => 'Crie e acompanhe envelopes a partir dos seus sistemas.'],
                ['feature' => 'webhooks'],
            ],
            'Autenticação de quem assina' => [
                ['label' => 'Link pessoal e token por e-mail', 'help' => 'Quem assina confirma só pelo link pessoal recebido ou com um código de 6 dígitos enviado ao e-mail na hora de assinar.'],
                ['label' => 'Assinatura manuscrita desenhada na tela', 'help' => 'Desenhada com o dedo, o mouse ou uma caneta, vai para a trilha de assinaturas do documento.'],
                ['feature' => 'auth_document', 'label' => 'Documento pessoal pela câmera', 'help' => 'Frente e verso de um documento oficial com foto, fotografados pela câmera do navegador.'],
                ['feature' => 'auth_selfie', 'label' => 'Selfie com documento', 'help' => 'Selfie segurando o documento, com o enquadramento guiado pela câmera frontal.'],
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
