<?php

namespace App\Services\WhatsApp;

use App\Support\ShortLink;

/**
 * Ações da plataforma que podem enviar WhatsApp, as variáveis que cada uma oferece aos modelos e os modelos
 * recomendados (criados com um clique em Superadmin › WhatsApp › Modelos).
 *
 * Variáveis usam o nome do parâmetro nomeado do modelo ({{nome}}); modelos com parâmetros numerados ({{1}})
 * são associados às variáveis na configuração da ação (automaticamente pelo texto, quando dá). O botão com link
 * recebe o token do link pessoal ("link": APP_URL/assinar/{{1}}, o curto APP_URL/s/{{1}} ou o domínio curto ods.li/{{1}}).
 *
 * Para destinatários, só o essencial, como nos serviços de assinatura do mercado: códigos de verificação, convite,
 * lembrete e documento concluído para quem não tem e-mail. O resto vai só por e-mail (cada mensagem custa e enche o
 * celular da pessoa).
 *
 * Relacionamento (docs/estrategia-whatsapp.md): para usuários da plataforma, pelas jornadas de App\Services\Journeys
 * (boas-vindas, primeiro envio, limite do plano, pedido e plano), e para quem conversou pelo chat do site e não se
 * cadastrou (as etapas lead_*). As de marketing não vão para quem pediu para parar (MarketingConsent); nenhuma conta
 * na cota do plano.
 *
 * Atendimento: a resposta da equipe no chat do site vai pelo WhatsApp informado no chat quando a pessoa saiu dele
 * (support_reply, utilidade).
 */
final class WhatsAppActions
{
    /** @var array<string, array{label: string, example: string, button?: bool, media?: bool}> */
    public const VARIABLES = [
        'codigo' => ['label' => 'Código de verificação', 'example' => '483920'],
        'nome' => ['label' => 'Nome da pessoa', 'example' => 'Maria'],
        'remetente' => ['label' => 'Quem enviou', 'example' => 'João Silva'],
        'empresa' => ['label' => 'Empresa (conta)', 'example' => 'Imobiliária Exemplo'],
        'documento' => ['label' => 'Assunto do documento', 'example' => 'Contrato de locação'],
        'prazo' => ['label' => 'Data de expiração', 'example' => '30/11/2026'],
        'link' => ['label' => 'Link pessoal (botão)', 'example' => 'k3J9xQ2mWv', 'button' => true],
        'plano' => ['label' => 'Plano', 'example' => 'Starter'],
        'limite' => ['label' => 'Envelopes do plano', 'example' => '5 envelopes por mês'],
        'perfil' => ['label' => 'Perfil do usuário', 'example' => 'Remetente'],
        'tempo' => ['label' => 'Tempo', 'example' => '3 horas'],
        'usados' => ['label' => 'Envelopes usados no mês', 'example' => '4'],
        'total' => ['label' => 'Envelopes do mês', 'example' => '5'],
        'preco' => ['label' => 'Preço do próximo plano', 'example' => 'R$ 29,90/mês'],
        'proximo' => ['label' => 'Próximo plano', 'example' => 'Team'],
        'proximo_limite' => ['label' => 'Envelopes do próximo plano', 'example' => '40 envelopes por mês'],
        'data' => ['label' => 'Data', 'example' => '01/12'],
        'valor' => ['label' => 'Valor do pedido', 'example' => 'R$ 29,90'],
        'recursos' => ['label' => 'Recursos do plano', 'example' => '40 envelopes por mês, com usuários e WhatsApp ilimitados'],
        'imagem' => ['label' => 'Imagem do cabeçalho', 'example' => 'boas-vindas.png', 'media' => true],
        'rastreio' => ['label' => 'Link de acompanhamento (botão)', 'example' => 'k3J9xQ2mWv0', 'button' => true],
        'resposta' => ['label' => 'Resposta da equipe', 'example' => 'Oi! O plano Team tem 40 envelopes por mês e usuários ilimitados.'],
        'limite_gratis' => ['label' => 'Envelopes do plano grátis', 'example' => '5 envelopes por mês'],
        'preco_inicial' => ['label' => 'Preço mensal do plano pago mais barato', 'example' => 'R$ 29,90'],
        'documentos_ramo' => ['label' => 'Documentos típicos do ramo da conta', 'example' => 'contratos de honorários, procurações e termos de responsabilidade'],
        'parceiro' => ['label' => 'Parceiro que indicou a conta', 'example' => 'Contabilidade Exemplo'],
    ];

    public const GROUPS = ['account' => 'Conta e acesso', 'signing' => 'Destinatários do documento', 'support' => 'Atendimento', 'relationship' => 'Relacionamento com clientes'];

    /** Mensagens fora das ações (respostas automáticas e as do Chat: equipe, modelo enviado pela equipe e IA). */
    public const OTHER_LABELS = ['relationship_reply' => 'Resposta automática', 'chat_reply' => 'Resposta da equipe', 'chat_template' => 'Modelo enviado pela equipe', 'chat_ai' => 'Resposta da IA'];

    /**
     * Ações que existiram e foram retiradas para não encher o celular de mensagens nem gastar cota com o que o e-mail
     * já cobre (avisos ao remetente, recusa, anulação, expiração, cópia e reenvio com modelo próprio). Só dão nome às
     * mensagens antigas do histórico.
     */
    public const RETIRED = [
        'signing_resend' => 'Reenvio do convite',
        'envelope_expiring' => 'Documento expira em breve',
        'envelope_copy' => 'Cópia do documento concluído',
        'envelope_declined' => 'Documento recusado',
        'envelope_voided' => 'Documento anulado',
        'envelope_expired' => 'Documento expirado',
        'sender_recipient_signed' => 'Participante concluiu a etapa',
        'sender_completed' => 'Envelope concluído (remetente)',
        'sender_declined' => 'Envelope recusado (remetente)',
        'sender_expired' => 'Envelope expirado (remetente)',
    ];

    /** Informações de um envelope para quem recebe (destinatário). */
    protected const RECIPIENT_VARS = ['nome', 'remetente', 'empresa', 'documento', 'prazo', 'link'];

    /**
     * quota: conta na cota mensal do plano da conta (mensagens de segurança da conta não contam e nunca são barradas).
     * force: sai mesmo com a cota esgotada (o código do signatário de um envelope já enviado não pode travar a assinatura).
     * fallback: ação usada quando esta não está pronta (nenhuma usa hoje; o mecanismo fica para ações futuras).
     * keywords: trechos do nome do modelo usados na associação automática; avoid: trechos que descartam o modelo.
     * kind (relacionamento): account = mensagem da conta (contrato, sem aceite); marketing = menos para quem pediu para parar.
     *
     * @var array<string, array{group: string, label: string, description: string, category: string, variables: list<string>, quota: bool, force?: bool, recommended?: string, fallback?: string, keywords: list<string>, avoid?: list<string>, kind?: string}>
     */
    public const ACTIONS = [
        'phone_verification' => [
            'group' => 'account',
            'label' => 'Confirmação do celular',
            'description' => 'Código para confirmar o celular antes de liberar o app (primeiro acesso e troca de número).',
            'category' => 'AUTHENTICATION',
            'variables' => ['codigo', 'nome'],
            'quota' => false,
            'recommended' => 'odsign_codigo',
            'keywords' => ['codigo', 'code', 'otp', 'verifica'],
        ],
        'password_reset' => [
            'group' => 'account',
            'label' => 'Recuperação de senha',
            'description' => 'Código para criar uma nova senha em "Esqueci minha senha" (alternativa ao link por e-mail).',
            'category' => 'AUTHENTICATION',
            'variables' => ['codigo', 'nome'],
            'quota' => false,
            'recommended' => 'odsign_codigo',
            'keywords' => ['senha', 'password', 'codigo', 'code', 'otp', 'verifica'],
        ],
        'signing_code' => [
            'group' => 'signing',
            'label' => 'Código do signatário',
            'description' => 'Token de assinatura (forma de autenticação "Código pelo WhatsApp", pedido na hora de assinar) e, em envelopes antigos, código para abrir o documento.',
            'category' => 'AUTHENTICATION',
            'variables' => ['codigo', 'nome', 'remetente', 'empresa', 'documento'],
            'quota' => true,
            'force' => true,
            'recommended' => 'odsign_codigo',
            'keywords' => ['codigo', 'code', 'otp', 'verifica'],
        ],
        'signing_invite' => [
            'group' => 'signing',
            'label' => 'Convite com link pessoal',
            'description' => 'Convite para quem recebe pelo WhatsApp, com o botão para abrir o documento. Também no reenvio e na correção (o novo link substitui o anterior).',
            'category' => 'UTILITY',
            'variables' => self::RECIPIENT_VARS,
            'quota' => true,
            'recommended' => 'odsign_convite',
            'keywords' => ['convite', 'invite'],
        ],
        'signing_reminder' => [
            'group' => 'signing',
            'label' => 'Lembrete de assinatura',
            'description' => 'Lembretes automáticos do envelope (até 3) e o aviso de que o prazo está acabando, com o novo link pessoal.',
            'category' => 'UTILITY',
            'variables' => self::RECIPIENT_VARS,
            'quota' => true,
            'recommended' => 'odsign_lembrete',
            'keywords' => ['lembrete', 'reminder'],
        ],
        'envelope_completed' => [
            'group' => 'signing',
            'label' => 'Documento concluído',
            'description' => 'Só para quem recebe pelo celular (sem e-mail), inclusive quem é apenas cópia: o botão baixa a via assinada.',
            'category' => 'UTILITY',
            'variables' => ['nome', 'remetente', 'empresa', 'documento', 'link'],
            'quota' => true,
            'recommended' => 'odsign_concluido',
            'keywords' => ['concluido', 'completed'],
            'avoid' => ['sender', 'remetente', 'primeira_conclusao'],
        ],
        'support_reply' => [
            'group' => 'support',
            'label' => 'Resposta da equipe no chat do site',
            'description' => 'Quando a equipe responde no chat do site e a pessoa não está com ele aberto, a resposta vai para o WhatsApp que ela informou no chat (no máximo um aviso a cada 30 minutos por conversa). Se ela responder, a conversa continua pelo WhatsApp.',
            'category' => 'UTILITY',
            'variables' => ['nome', 'resposta'],
            'quota' => false,
            'recommended' => 'odsign_resposta_atendimento',
            'keywords' => ['resposta_atendimento', 'atendimento'],
        ],
        'welcome' => [
            'group' => 'relationship',
            'label' => 'Boas-vindas',
            'description' => 'Na hora, para todo novo cadastro público: plano, primeiros passos e ajuda. Mensagem da conta (sem aceite de marketing).',
            'category' => 'UTILITY',
            'kind' => 'account',
            'variables' => ['nome', 'plano', 'limite', 'imagem', 'rastreio'],
            'quota' => false,
            'recommended' => 'odsign_boas_vindas',
            'keywords' => ['boas_vindas', 'welcome'],
            'avoid' => ['equipe', 'team'],
        ],
        'welcome_team' => [
            'group' => 'relationship',
            'label' => 'Boas-vindas da equipe',
            'description' => 'No primeiro acesso de um usuário criado por um administrador.',
            'category' => 'UTILITY',
            'kind' => 'account',
            'variables' => ['nome', 'empresa', 'perfil', 'rastreio'],
            'quota' => false,
            'recommended' => 'odsign_boas_vindas_equipe',
            'keywords' => ['boas_vindas_equipe', 'welcome_team'],
        ],
        'first_send' => [
            'group' => 'relationship',
            'label' => 'Dica do primeiro envio',
            'description' => '2 dias depois do cadastro, às 10h, se a conta ainda não enviou nada. Não vai para quem pediu para parar.',
            'category' => 'MARKETING',
            'kind' => 'marketing',
            'variables' => ['nome', 'rastreio'],
            'quota' => false,
            'recommended' => 'odsign_primeiro_envio',
            'keywords' => ['primeiro_envio'],
        ],
        'help_offer' => [
            'group' => 'relationship',
            'label' => 'Oferta de ajuda',
            'description' => '7 dias depois do cadastro sem nenhum envio, ou 60 dias sem envios numa conta que já usou. Não vai para quem pediu para parar.',
            'category' => 'MARKETING',
            'kind' => 'marketing',
            'variables' => ['nome', 'rastreio'],
            'quota' => false,
            'recommended' => 'odsign_ajuda',
            'keywords' => ['ajuda'],
        ],
        'partner_welcome' => [
            'group' => 'relationship',
            'label' => 'Boas-vindas de parceiro',
            'description' => '1 dia depois do cadastro, às 10h, para as contas indicadas por um parceiro (programa de parceiros). Não vai para quem pediu para parar.',
            'category' => 'MARKETING',
            'kind' => 'marketing',
            'variables' => ['nome', 'parceiro', 'documentos_ramo', 'rastreio'],
            'quota' => false,
            'recommended' => 'odsign_parceiro',
            'keywords' => ['parceiro'],
        ],
        'first_completion' => [
            'group' => 'relationship',
            'label' => 'Primeira conclusão',
            'description' => '1 hora depois do primeiro envelope concluído da conta, com a pergunta "Como foi a experiência?". Não vai para quem pediu para parar.',
            'category' => 'MARKETING',
            'kind' => 'marketing',
            'variables' => ['nome', 'tempo'],
            'quota' => false,
            'recommended' => 'odsign_primeira_conclusao',
            'keywords' => ['primeira_conclusao'],
        ],
        'limit_warning' => [
            'group' => 'relationship',
            'label' => '80% do limite do plano',
            'description' => 'Quando a conta chega a 80% dos envelopes do mês e há um plano acima. Para administradores que não pediram para parar.',
            'category' => 'MARKETING',
            'kind' => 'marketing',
            'variables' => ['nome', 'usados', 'total', 'plano', 'preco', 'proximo', 'proximo_limite', 'rastreio'],
            'quota' => false,
            'recommended' => 'odsign_limite_80',
            'keywords' => ['limite_80'],
        ],
        'limit_reached' => [
            'group' => 'relationship',
            'label' => 'Limite do plano atingido',
            'description' => 'Quando a conta usa todos os envelopes do mês e há um plano acima. Para administradores que não pediram para parar.',
            'category' => 'MARKETING',
            'kind' => 'marketing',
            'variables' => ['nome', 'total', 'plano', 'data', 'proximo', 'proximo_limite', 'preco', 'rastreio'],
            'quota' => false,
            'recommended' => 'odsign_limite_atingido',
            'keywords' => ['limite_atingido'],
        ],
        'order_pending' => [
            'group' => 'relationship',
            'label' => 'Pedido aguardando pagamento',
            'description' => '2 horas e 24 horas depois de um pedido de plano por Pix ou boleto sem pagamento. Mensagem da conta.',
            'category' => 'UTILITY',
            'kind' => 'account',
            'variables' => ['nome', 'plano', 'valor', 'rastreio'],
            'quota' => false,
            'recommended' => 'odsign_pedido_pendente',
            'keywords' => ['pedido_pendente'],
        ],
        'card_declined' => [
            'group' => 'relationship',
            'label' => 'Cartão recusado',
            'description' => '15 minutos depois de um cartão recusado na contratação, se o plano ainda não foi contratado. Mensagem da conta.',
            'category' => 'UTILITY',
            'kind' => 'account',
            'variables' => ['nome', 'plano', 'rastreio'],
            'quota' => false,
            'recommended' => 'odsign_cartao_recusado',
            'keywords' => ['cartao_recusado'],
        ],
        'plan_active' => [
            'group' => 'relationship',
            'label' => 'Plano ativado',
            'description' => 'Na confirmação do pagamento que ativa ou troca o plano. Mensagem da conta.',
            'category' => 'UTILITY',
            'kind' => 'account',
            'variables' => ['nome', 'plano', 'recursos', 'rastreio'],
            'quota' => false,
            'recommended' => 'odsign_plano_ativo',
            'keywords' => ['plano_ativo'],
        ],
        'lead_followup' => [
            'group' => 'relationship',
            'label' => 'Contato do site: retorno',
            'description' => '1 dia depois da primeira conversa no chat do site, às 10h, para quem não respondeu "Agora não" às ofertas no chat e não tem cadastro: pergunta se resolveu e convida para criar a conta grátis.',
            'category' => 'MARKETING',
            'kind' => 'marketing',
            'variables' => ['nome', 'rastreio'],
            'quota' => false,
            'recommended' => 'odsign_lead_retorno',
            'keywords' => ['lead_retorno'],
        ],
        'lead_how' => [
            'group' => 'relationship',
            'label' => 'Contato do site: como funciona',
            'description' => '4 dias depois da primeira conversa no chat do site, para quem não pediu para parar e ainda não tem cadastro: o que o ODSign resolve, com o link para a central de ajuda e para criar a conta.',
            'category' => 'MARKETING',
            'kind' => 'marketing',
            'variables' => ['nome', 'rastreio'],
            'quota' => false,
            'recommended' => 'odsign_lead_como_funciona',
            'keywords' => ['lead_como_funciona'],
        ],
        'lead_plans' => [
            'group' => 'relationship',
            'label' => 'Contato do site: planos',
            'description' => '9 dias depois da primeira conversa no chat do site, para quem não pediu para parar e ainda não tem cadastro: o plano grátis e o preço do pago mais barato (de Superadmin › Planos).',
            'category' => 'MARKETING',
            'kind' => 'marketing',
            'variables' => ['nome', 'limite_gratis', 'preco_inicial', 'rastreio'],
            'quota' => false,
            'recommended' => 'odsign_lead_planos',
            'keywords' => ['lead_planos'],
        ],
    ];

    /** Ações de relacionamento com clientes (jornadas). @return list<string> */
    public static function relationship(): array
    {
        return array_keys(array_filter(self::ACTIONS, fn ($a) => $a['group'] === 'relationship'));
    }

    /** @return array<string, mixed>|null */
    public static function get(string $action): ?array
    {
        return self::ACTIONS[$action] ?? null;
    }

    /** Nome da ação, inclusive das retiradas (histórico antigo). */
    public static function label(string $action): string
    {
        return self::ACTIONS[$action]['label'] ?? self::RETIRED[$action] ?? self::OTHER_LABELS[$action] ?? $action;
    }

    /** Botões com link de acompanhamento: APP_URL/w/{código}{botão} registra o clique e leva ao destino da etapa. */
    public static function trackBase(): string
    {
        return rtrim((string) config('app.url'), '/').'/w/';
    }

    /** Imagens de cabeçalho dos modelos (public/whatsapp/{nome}.png, 1200×628, identidade visual oficial). */
    public static function headerImagePath(string $name): string
    {
        return public_path('whatsapp/'.basename($name).'.png');
    }

    public static function headerImageUrl(string $name): string
    {
        return rtrim((string) config('app.url'), '/').'/whatsapp/'.rawurlencode(basename($name)).'.png';
    }

    /** Link pessoal de assinatura nos modelos criados pelo app: o token entra no lugar de {{1}}. */
    public static function linkBase(): string
    {
        return rtrim((string) config('app.url'), '/').'/assinar/';
    }

    /** Endereços aceitos para cada variável de botão (os links curtos /s/ e ods.li/ redirecionam para /assinar/). */
    public static function buttonBases(): array
    {
        $app = rtrim((string) config('app.url'), '/');
        $short = ShortLink::domain();

        return ['link' => array_values(array_filter([$app.'/assinar/', $app.'/s/', $short ? "https://{$short}/" : null])), 'rastreio' => [$app.'/w/']];
    }

    /** Variável de botão que combina com a URL do botão do modelo (null: endereço desconhecido). */
    public static function buttonVariable(string $url): ?string
    {
        foreach (self::buttonBases() as $variable => $bases) {
            foreach ($bases as $base) {
                if (str_starts_with($url, $base)) {
                    return $variable;
                }
            }
        }

        return null;
    }

    /**
     * Modelos recomendados (pt_BR). Textos começam e terminam com texto (a Meta recusa variável nas pontas).
     *
     * @return array<string, array<string, mixed>>
     */
    public static function recommended(): array
    {
        $app = (string) config('app.name');
        $footer = 'Link pessoal: não encaminhe esta mensagem.';

        return [
            'odsign_codigo' => [
                'label' => 'Código de verificação',
                'category' => 'AUTHENTICATION',
                'security_recommendation' => true,
                'code_expiration_minutes' => WhatsAppCodes::TTL_MINUTES,
                'button_text' => 'Copiar código',
            ],
            'odsign_convite' => [
                'label' => 'Convite para assinar',
                'category' => 'UTILITY',
                'body' => "Olá, {{nome}}. Você recebeu o documento *{{documento}}*, enviado por {{remetente}}, para assinatura eletrônica no {$app}. Toque no botão abaixo para revisar e assinar.",
                'footer' => $footer,
                'button_text' => 'Revisar e assinar',
            ],
            'odsign_lembrete' => [
                'label' => 'Lembrete de assinatura',
                'category' => 'UTILITY',
                'body' => "Olá, {{nome}}. Lembrete: o documento *{{documento}}*, enviado por {{remetente}}, ainda aguarda a sua assinatura no {$app}. Toque no botão abaixo para revisar e assinar.",
                'footer' => $footer,
                'button_text' => 'Revisar e assinar',
            ],
            'odsign_concluido' => [
                'label' => 'Documento concluído',
                'category' => 'UTILITY',
                'body' => "Olá, {{nome}}. O documento *{{documento}}* foi assinado por todos os participantes no {$app}. Toque no botão abaixo para baixar a via assinada e o certificado de conclusão.",
                'footer' => $footer,
                'button_text' => 'Baixar documento',
            ],
            'odsign_resposta_atendimento' => [
                'label' => 'Resposta da equipe no chat do site',
                'category' => 'UTILITY',
                'body' => "Olá, {{nome}}! A equipe do *{$app}* respondeu a sua mensagem no chat do site:\n\n{{resposta}}\n\nPara continuar a conversa, é só responder por aqui.",
            ],
        ];
    }

    /**
     * Modelos das jornadas de relacionamento, com os textos aprovados em docs/estrategia-whatsapp.md: frases curtas,
     * sem rodapé, sem pedir para salvar o número e com a marca em negrito (*ODSign*, o único negrito). Botões de link
     * passam pelo acompanhamento (APP_URL/w/{{1}}); nos de marketing, "Parar promoções" tira a pessoa das ofertas.
     * Criados pelo botão próprio da aba Jornadas (não pelo "Criar modelos recomendados" dos avisos de assinatura).
     *
     * @return array<string, array<string, mixed>>
     */
    public static function relationshipTemplates(): array
    {
        $track = fn (string $text) => ['type' => 'track', 'text' => $text];
        $reply = fn (string $text) => ['type' => 'reply', 'text' => $text];
        $stop = $reply('Parar promoções');

        return [
            'odsign_boas_vindas' => [
                'label' => 'Boas-vindas',
                'category' => 'UTILITY',
                'header_image' => 'boas-vindas',
                'body' => "Olá, {{nome}}! Boas-vindas ao *ODSign*. Sua conta está pronta: plano {{plano}}, com {{limite}}.\n\nPara enviar seu primeiro documento:\n1. Toque em \"Enviar para assinatura\" e escolha o PDF\n2. Informe quem vai assinar\n3. Confira e envie\n\nDúvidas? Responda esta mensagem.",
                'buttons' => [$track('Abrir o ODSign'), $track('Central de ajuda')],
            ],
            'odsign_boas_vindas_equipe' => [
                'label' => 'Boas-vindas da equipe',
                'category' => 'UTILITY',
                'body' => "Olá, {{nome}}! Boas-vindas ao *ODSign*. Agora você faz parte da conta {{empresa}}, com o perfil {{perfil}}.\n\nDúvidas? Responda esta mensagem.",
                'buttons' => [$track('Abrir o ODSign'), $track('Central de ajuda')],
            ],
            'odsign_primeiro_envio' => [
                'label' => 'Dica do primeiro envio',
                'category' => 'MARKETING',
                'body' => "Oi, {{nome}}! Que tal enviar seu primeiro documento pelo *ODSign*?\n\nContratos, propostas, termos e recibos: envie o PDF, indique quem assina e acompanhe cada assinatura.\n\nDica: faça um teste enviando para você mesmo.",
                'buttons' => [$track('Enviar documento'), $reply('Quero ajuda'), $stop],
            ],
            'odsign_parceiro' => [
                'label' => 'Boas-vindas de parceiro',
                'category' => 'MARKETING',
                'body' => "Oi, {{nome}}! Que bom ter você no *ODSign*, por indicação de {{parceiro}}.\n\nComece pelos documentos do dia a dia, como {{documentos_ramo}}: envie o PDF, indique quem assina e acompanhe cada assinatura.",
                'buttons' => [$track('Enviar documento'), $reply('Quero ajuda'), $stop],
            ],
            'odsign_ajuda' => [
                'label' => 'Oferta de ajuda',
                'category' => 'MARKETING',
                'body' => "Oi, {{nome}}! Precisa de ajuda com o *ODSign*?\n\nResponda esta mensagem com a sua dúvida. Nossa equipe atende em dias úteis, das 9h às 18h.",
                'buttons' => [$track('Central de ajuda'), $reply('Falar com alguém'), $stop],
            ],
            'odsign_primeira_conclusao' => [
                'label' => 'Primeira conclusão',
                'category' => 'MARKETING',
                'body' => "Oi, {{nome}}! Seu primeiro documento no *ODSign* foi assinado por todos em {{tempo}} ✅\n\nComo foi a experiência?",
                'buttons' => [$reply('Gostei muito'), $reply('Foi ok'), $reply('Tive dificuldade')],
            ],
            'odsign_limite_80' => [
                'label' => '80% do limite do plano',
                'category' => 'MARKETING',
                'body' => "Oi, {{nome}}! Sua conta no *ODSign* já usou {{usados}} de {{total}} envelopes do mês no plano {{plano}}.\n\nPor {{preco}}, o plano {{proximo}} tem {{proximo_limite}} e você continua enviando.",
                'buttons' => [$track('Ver planos'), $stop],
            ],
            'odsign_limite_atingido' => [
                'label' => 'Limite do plano atingido',
                'category' => 'MARKETING',
                'body' => "Oi, {{nome}}! Sua conta no *ODSign* usou os {{total}} envelopes do mês no plano {{plano}}. Novos envios a partir de {{data}}.\n\nPara enviar agora, o plano {{proximo}} libera {{proximo_limite}}, por {{preco}}, assim que o pagamento é confirmado.",
                'buttons' => [$track('Mudar de plano'), $reply('Falar com alguém'), $stop],
            ],
            'odsign_pedido_pendente' => [
                'label' => 'Pedido aguardando pagamento',
                'category' => 'UTILITY',
                'body' => "Olá, {{nome}}! Seu pedido do plano {{plano}} no *ODSign*, de {{valor}}, aguarda pagamento.\n\nO plano é ativado assim que o pagamento for confirmado. No Pix, a confirmação costuma ser imediata.",
                'buttons' => [$track('Concluir pagamento')],
            ],
            'odsign_cartao_recusado' => [
                'label' => 'Cartão recusado',
                'category' => 'UTILITY',
                'body' => "Olá, {{nome}}! O pagamento no cartão para o plano {{plano}} do *ODSign* não foi aprovado.\n\nTente outro cartão ou pague por Pix ou boleto.",
                'buttons' => [$track('Tentar de novo')],
            ],
            'odsign_plano_ativo' => [
                'label' => 'Plano ativado',
                'category' => 'UTILITY',
                'body' => "Olá, {{nome}}! Pagamento confirmado: o plano {{plano}} já está ativo no *ODSign*.\n\nAgora você tem {{recursos}}. Obrigado pela confiança!",
                'buttons' => [$track('Abrir o ODSign')],
            ],
            // Quem conversou pelo chat do site, não pediu para parar e não se cadastrou (docs/estrategia-whatsapp.md, seção 12).
            'odsign_lead_retorno' => [
                'label' => 'Contato do site: retorno',
                'category' => 'MARKETING',
                'body' => "Oi, {{nome}}! Aqui é do *ODSign*. Você conversou com a gente no chat do site: conseguiu resolver o que precisava?\n\nSe quiser testar, criar a conta é grátis e leva um minuto.",
                'buttons' => [$track('Criar conta grátis'), $reply('Tenho uma dúvida'), $stop],
            ],
            'odsign_lead_como_funciona' => [
                'label' => 'Contato do site: como funciona',
                'category' => 'MARKETING',
                'body' => "Oi, {{nome}}! Com o *ODSign*, você manda contratos e documentos para assinar por e-mail, WhatsApp ou SMS, e quem assina não precisa de conta nem de aplicativo.\n\nCada assinatura fica registrada na trilha do documento, com data, hora e IP.",
                'buttons' => [$track('Ver como funciona'), $track('Criar conta grátis'), $stop],
            ],
            'odsign_lead_planos' => [
                'label' => 'Contato do site: planos',
                'category' => 'MARKETING',
                'body' => 'Oi, {{nome}}! No *ODSign*, você começa grátis, com {{limite_gratis}}, e muda de plano quando precisar. Os planos pagos começam em {{preco_inicial}} por mês.',
                'buttons' => [$track('Ver planos'), $track('Criar conta grátis'), $stop],
            ],
        ];
    }
}
