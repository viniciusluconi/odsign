<?php

namespace App\Services\WhatsApp;

use App\Support\ShortLink;

/**
 * Ações da plataforma que podem enviar WhatsApp, as variáveis que cada uma oferece aos modelos e os modelos
 * recomendados (criados com um clique em Superadmin › WhatsApp › Modelos).
 *
 * Variáveis usam o nome do parâmetro nomeado do modelo ({{nome}}); modelos com parâmetros numerados ({{1}})
 * são associados às variáveis na configuração da ação (automaticamente pelo texto, quando dá). O botão com link
 * recebe o token do link pessoal ("link": APP_URL/assinar/{{1}}, o curto APP_URL/s/{{1}} ou o do domínio curto, ods.li/s/{{1}}).
 *
 * Para destinatários, só o essencial, como nos serviços de assinatura do mercado: códigos de verificação, convite,
 * lembrete e documento concluído para quem não tem e-mail. O resto vai só por e-mail (cada mensagem custa e enche o
 * celular da pessoa).
 */
final class WhatsAppActions
{
    /** @var array<string, array{label: string, example: string, button?: bool}> */
    public const VARIABLES = [
        'codigo' => ['label' => 'Código de verificação', 'example' => '483920'],
        'nome' => ['label' => 'Nome da pessoa', 'example' => 'Maria'],
        'remetente' => ['label' => 'Quem enviou', 'example' => 'João Silva'],
        'empresa' => ['label' => 'Empresa (conta)', 'example' => 'Imobiliária Exemplo'],
        'documento' => ['label' => 'Assunto do documento', 'example' => 'Contrato de locação'],
        'prazo' => ['label' => 'Data de expiração', 'example' => '30/11/2026'],
        'link' => ['label' => 'Link pessoal (botão)', 'example' => 'k3J9xQ2mWv', 'button' => true],
        'verificacao' => ['label' => 'Código de verificação do documento', 'example' => '4F2A9C1E7B3D'],
    ];

    /**
     * Mensagens de sessão da assinatura pelo WhatsApp (fora de modelo, dentro da janela de 24 h aberta pelo clique):
     * não têm modelo nem configuração, só dão nome às mensagens do histórico.
     */
    public const SESSION = [
        'signing_whatsapp_flow' => 'Confirmação da assinatura (CPF e aceite)',
        'signing_whatsapp_reply' => 'Resposta à assinatura pelo WhatsApp',
        'signing_whatsapp_document' => 'Documento assinado (na conversa aberta)',
    ];

    /** Botões de resposta rápida da assinatura pelo WhatsApp, na ordem do modelo, com o payload que a Meta devolve no clique. */
    public const SIGNING_REPLIES = ['sign' => 'odsign_assinar', 'decline' => 'odsign_recusar'];

    public const GROUPS = ['account' => 'Conta e acesso', 'signing' => 'Destinatários do documento'];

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
     * document: o modelo leva o PDF no cabeçalho (preenchido pelo app, sem associação); replies: os botões de resposta
     * rápida, na ordem do modelo (SIGNING_REPLIES).
     *
     * @var array<string, array{group: string, label: string, description: string, category: string, variables: list<string>, quota: bool, force?: bool, recommended?: string, fallback?: string, keywords: list<string>, avoid?: list<string>, document?: bool, replies?: list<string>}>
     */
    public const ACTIONS = [
        'phone_verification' => [
            'group' => 'account',
            'label' => 'Confirmação do celular',
            'description' => 'Código para confirmar o celular: pelo convite do Início, em Meu perfil, na troca de número e, se for obrigatória, no primeiro acesso.',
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
        // Verificação em duas etapas pelo WhatsApp (11/12/2026, App\Services\Auth\TwoFactor): o código do login de quem
        // escolheu o WhatsApp no lugar do app autenticador. Nasce desligada (sem configuração) e só é oferecida com a
        // funcionalidade two_factor.whatsapp.
        'two_factor_code' => [
            'group' => 'account',
            'label' => 'Verificação em duas etapas',
            'description' => 'Código para entrar de quem escolheu o WhatsApp na verificação em duas etapas (também para ativar, trocar a forma, desativar e gerar códigos de recuperação).',
            'category' => 'AUTHENTICATION',
            'variables' => ['codigo', 'nome'],
            'quota' => false,
            'recommended' => 'odsign_codigo',
            'keywords' => ['codigo', 'code', 'otp', 'verifica'],
        ],
        // Entrar com o celular (24/12/2026, App\Services\Auth\PhoneLogin): só é oferecida com a funcionalidade login.phone.
        'login_code' => [
            'group' => 'account',
            'label' => 'Código para entrar',
            'description' => 'Código para entrar com o celular confirmado, sem a senha.',
            'category' => 'AUTHENTICATION',
            'variables' => ['codigo', 'nome'],
            'quota' => false,
            'recommended' => 'odsign_codigo',
            'keywords' => ['codigo', 'code', 'otp', 'verifica'],
        ],
        'signing_code' => [
            'group' => 'signing',
            'label' => 'Código do signatário',
            'description' => 'Código de assinatura (forma de autenticação "Código pelo WhatsApp", pedido na hora de assinar) e, em envelopes antigos, código para abrir o documento.',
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
            'description' => 'Convite para quem recebe pelo WhatsApp, com o botão para abrir o documento. Também no reenvio e na correção (o link que a pessoa já tem continua valendo).',
            'category' => 'UTILITY',
            'variables' => self::RECIPIENT_VARS,
            'quota' => true,
            'recommended' => 'odsign_convite_v2',
            'keywords' => ['convite', 'invite'],
        ],
        'signing_reminder' => [
            'group' => 'signing',
            'label' => 'Lembrete de assinatura',
            'description' => 'Lembretes automáticos do envelope (até 3) e o aviso de que o prazo está acabando, com o link pessoal.',
            'category' => 'UTILITY',
            'variables' => self::RECIPIENT_VARS,
            'quota' => true,
            'recommended' => 'odsign_lembrete_v2',
            'keywords' => ['lembrete', 'reminder'],
        ],
        'envelope_completed' => [
            'group' => 'signing',
            'label' => 'Documento concluído',
            'description' => 'Só para quem recebe pelo celular (sem e-mail), inclusive quem é apenas cópia: o botão baixa a via assinada.',
            'category' => 'UTILITY',
            'variables' => ['nome', 'remetente', 'empresa', 'documento', 'link'],
            'quota' => true,
            'recommended' => 'odsign_concluido_v3',
            'keywords' => ['concluido', 'completed'],
            'avoid' => ['sender', 'remetente'],
        ],
        // Assinatura feita toda pelo WhatsApp (11/12/2026): o PDF na conversa, Assinar abre a confirmação com o CPF (Flow
        // publicado na Meta, ID nas opções da ação) e o documento assinado volta na conversa.
        'signing_whatsapp' => [
            'group' => 'signing',
            'label' => 'Assinatura pelo WhatsApp',
            'description' => 'Pedido de assinatura com o PDF anexado e os botões Assinar e Recusar (forma de autenticação "Assinatura pelo WhatsApp"), também no lembrete e no reenvio. Assinar abre a confirmação com o CPF: informe o ID do Flow publicado na Meta.',
            'category' => 'UTILITY',
            // `verificacao` só para o modelo aprovado antes de 23/12/2026 (odsign_assinar), que ainda leva o código do documento.
            'variables' => ['nome', 'remetente', 'empresa', 'documento', 'prazo', 'verificacao'],
            'quota' => true,
            'document' => true,
            'replies' => ['sign', 'decline'],
            'recommended' => 'odsign_assinar_v3',
            'keywords' => ['assinar'],
        ],
        'signing_whatsapp_signed' => [
            'group' => 'signing',
            'label' => 'Documento assinado pelo WhatsApp',
            'description' => 'O documento assinado, em PDF, na conversa de quem assinou pelo WhatsApp, quando todos concluírem (sem a ação, vai o aviso de documento concluído com o link).',
            'category' => 'UTILITY',
            'variables' => ['nome', 'remetente', 'empresa', 'documento', 'verificacao'],
            'quota' => true,
            'document' => true,
            'recommended' => 'odsign_assinado',
            'keywords' => ['assinado'],
        ],
    ];

    /** @return array<string, mixed>|null */
    public static function get(string $action): ?array
    {
        return self::ACTIONS[$action] ?? null;
    }

    /** Nome da ação, inclusive das retiradas (histórico antigo). */
    public static function label(string $action): string
    {
        return self::ACTIONS[$action]['label'] ?? self::SESSION[$action] ?? self::RETIRED[$action] ?? $action;
    }

    /** Link pessoal de assinatura nos modelos criados pelo app: o token entra no lugar de {{1}}. */
    public static function linkBase(): string
    {
        return ShortLink::on() ? ShortLink::signingBase() : rtrim((string) config('app.url'), '/').'/assinar/';
    }

    /**
     * Endereços aceitos para cada variável de botão (os curtos redirecionam para /assinar/). Os do app valem sempre, porque a Meta guarda o
     * botão como foi aprovado; o do domínio curto, com ele no ar.
     */
    public static function buttonBases(): array
    {
        $app = rtrim((string) config('app.url'), '/');

        return ['link' => [$app.'/assinar/', $app.'/s/', ...(ShortLink::domain() !== null ? [ShortLink::signingBase()] : [])]];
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
     * Os modelos com o botão no domínio curto (ods.li), pelo nome do que tem o mesmo texto e o botão no endereço do app: o botão faz parte do que a
     * Meta aprova, então endereço novo é modelo novo, e o de antes segue enviando até a troca em Mensagens.
     */
    public const SHORT_NAMES = ['odsign_convite_v2' => 'odsign_convite_v3', 'odsign_lembrete_v2' => 'odsign_lembrete_v3', 'odsign_concluido_v3' => 'odsign_concluido_v4'];

    /** Nome do modelo recomendado para a ação, com o botão no endereço por onde os links saem agora. */
    public static function recommendedFor(string $action): ?string
    {
        $name = self::ACTIONS[$action]['recommended'] ?? null;

        return $name !== null && ShortLink::on() ? (self::SHORT_NAMES[$name] ?? $name) : $name;
    }

    /**
     * Modelos recomendados (pt_BR), com o nome de agora: o do botão no domínio curto, quando os links saem por ele.
     *
     * @return array<string, array<string, mixed>>
     */
    public static function recommended(): array
    {
        $short = ShortLink::on();

        return collect(self::texts())->mapWithKeys(fn (array $r, string $name) => [$short ? (self::SHORT_NAMES[$name] ?? $name) : $name => $r])->all();
    }

    /** O texto de um modelo criado pelo app, com qualquer um dos dois botões. @return array<string, mixed>|null */
    public static function textOf(?string $name): ?array
    {
        return self::texts()[array_search($name, self::SHORT_NAMES, true) ?: (string) $name] ?? null;
    }

    /**
     * Textos começam e terminam com texto (a Meta recusa variável nas pontas). Texto novo de um modelo já criado vai num nome novo (_v2): o
     * aprovado segue enviando até a Meta aprovar o outro e a equipe trocar em Mensagens, porque o modelo editado volta para a análise e para
     * de sair.
     *
     * @return array<string, array<string, mixed>>
     */
    protected static function texts(): array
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
            'odsign_convite_v2' => [
                'label' => 'Convite para assinar',
                'category' => 'UTILITY',
                'body' => "Olá, {{nome}}. Você recebeu o documento *{{documento}}*, enviado por {{remetente}}, para assinar digitalmente.\n\nPara assinar, toque no botão abaixo.",
                'footer' => $footer,
                'button_text' => 'Revisar e assinar',
            ],
            'odsign_lembrete_v2' => [
                'label' => 'Lembrete de assinatura',
                'category' => 'UTILITY',
                'body' => "*Lembrete:* o documento *{{documento}}*, enviado por {{remetente}}, ainda aguarda a sua assinatura.\n\nPara assinar, toque no botão abaixo.",
                'footer' => $footer,
                'button_text' => 'Revisar e assinar',
            ],
            'odsign_concluido_v3' => [
                'label' => 'Documento concluído',
                'category' => 'UTILITY',
                'body' => "O documento *{{documento}}*, enviado por {{remetente}}, foi finalizado.\n\nPara baixar a via assinada, toque no botão abaixo.",
                'footer' => $footer,
                'button_text' => 'Baixar documento',
            ],
            // Assinatura pelo WhatsApp: texto seco e específico do envelope, com as palavras do convite, que a Meta aprovou como
            // Utilidade. Sem código, CPF, "confirmar com" nem lei: a Meta recusou o _v2, que os tinha (INCORRECT_CATEGORY,
            // 23/12/2026), por parecer verificação de identidade. O CPF, o aceite e a MP 2.200-2/2001 estão na janela que o
            // botão Assinar abre (Flow), que é onde a pessoa assina.
            'odsign_assinar_v3' => [
                'label' => 'Assinatura pelo WhatsApp',
                'category' => 'UTILITY',
                'header_type' => 'document',
                'body' => "Olá, {{nome}}. Você recebeu o documento *{{documento}}*, enviado por {{remetente}}, para assinatura eletrônica no *{$app}*. O arquivo está em anexo. Prazo: {{prazo}}. No celular, toque em Assinar para revisar e assinar, ou em Recusar para não assinar.",
                'footer' => $app,
                'quick_replies' => ['Assinar', 'Recusar'],
            ],
            // Sem "código" no texto: a Meta recusou este modelo como Utilidade (INCORRECT_CATEGORY, 11/12/2026) por ler o
            // código de verificação do documento como código de acesso (categoria Autenticação). O código segue no PDF.
            'odsign_assinado' => [
                'label' => 'Documento assinado pelo WhatsApp',
                'category' => 'UTILITY',
                'header_type' => 'document',
                'body' => "Olá, {{nome}}. O documento *{{documento}}*, enviado por {{remetente}}, foi assinado por todos os participantes no *{$app}*. Segue em anexo a via assinada, com a trilha de assinaturas. Para conferir a autenticidade, acesse verificar.odsign.com.br.",
                'footer' => $app,
            ],
        ];
    }
}
