<?php

namespace App\Services\WhatsApp;

/**
 * Ações da plataforma que podem enviar WhatsApp, as variáveis que cada uma oferece aos modelos e os modelos
 * recomendados (criados com um clique em Superadmin › WhatsApp › Modelos).
 *
 * Variáveis usam o nome do parâmetro nomeado do modelo ({{nome}}); modelos com parâmetros numerados ({{1}})
 * são associados às variáveis na configuração da ação (automaticamente pelo texto, quando dá). Botões com link:
 * "link" recebe o token do link pessoal (APP_URL/assinar/{{1}} ou o curto APP_URL/s/{{1}}) e "envelope" o ID do
 * envelope para o painel do remetente (APP_URL/envelopes/{{1}}).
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
        'participante' => ['label' => 'Participante (quem assinou ou recusou)', 'example' => 'Carlos Souza'],
        'prazo' => ['label' => 'Data de expiração', 'example' => '30/11/2026'],
        'link' => ['label' => 'Link pessoal (botão)', 'example' => 'k3J9xQ2mWv', 'button' => true],
        'envelope' => ['label' => 'Envelope no painel (botão)', 'example' => '01a1bf4d-b458-721d-b811-a822d9aaa016', 'button' => true],
    ];

    public const GROUPS = ['account' => 'Conta e acesso', 'signing' => 'Destinatários do documento', 'sender' => 'Avisos ao remetente'];

    /** Informações de um envelope para quem recebe (destinatário). */
    protected const RECIPIENT_VARS = ['nome', 'remetente', 'empresa', 'documento', 'prazo', 'link'];

    /**
     * quota: conta na cota mensal do plano da conta (mensagens de segurança da conta não contam e nunca são barradas).
     * force: sai mesmo com a cota esgotada (o código do signatário de um envelope já enviado não pode travar a assinatura).
     * fallback: ação usada quando esta não está pronta (ex.: reenvio usa o modelo do convite).
     * keywords: trechos do nome do modelo usados na associação automática; avoid: trechos que descartam o modelo.
     *
     * @var array<string, array{group: string, label: string, description: string, category: string, variables: list<string>, quota: bool, force?: bool, recommended?: string, fallback?: string, keywords: list<string>, avoid?: list<string>}>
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
            'label' => 'Código para abrir o documento',
            'description' => 'Autenticação do signatário: código pedido antes de abrir o documento, quando o remetente exige.',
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
            'description' => 'Enviado junto com o e-mail de convite, com o botão para abrir o documento.',
            'category' => 'UTILITY',
            'variables' => self::RECIPIENT_VARS,
            'quota' => true,
            'recommended' => 'odsign_convite',
            'keywords' => ['convite', 'invite'],
        ],
        'signing_resend' => [
            'group' => 'signing',
            'label' => 'Reenvio do convite',
            'description' => 'Quando o remetente reenvia o envelope (o novo link substitui o anterior). Sem modelo, usa o do convite.',
            'category' => 'UTILITY',
            'variables' => self::RECIPIENT_VARS,
            'quota' => true,
            'fallback' => 'signing_invite',
            'keywords' => ['reenvio', 'resend', 'reenviado'],
        ],
        'signing_reminder' => [
            'group' => 'signing',
            'label' => 'Lembrete de assinatura',
            'description' => 'Lembretes automáticos do envelope, enquanto a pessoa não assina.',
            'category' => 'UTILITY',
            'variables' => self::RECIPIENT_VARS,
            'quota' => true,
            'recommended' => 'odsign_lembrete',
            'keywords' => ['lembrete', 'reminder'],
        ],
        'envelope_expiring' => [
            'group' => 'signing',
            'label' => 'Documento expira em breve',
            'description' => 'Aviso dias antes da expiração do envelope (opção "Avisar dias antes").',
            'category' => 'UTILITY',
            'variables' => self::RECIPIENT_VARS,
            'quota' => true,
            'recommended' => 'odsign_expiracao',
            'keywords' => ['expiracao', 'expiring', 'expira_em', 'vencendo'],
        ],
        'envelope_completed' => [
            'group' => 'signing',
            'label' => 'Documento concluído',
            'description' => 'Aviso aos participantes quando todos assinaram, com o botão para baixar a via assinada.',
            'category' => 'UTILITY',
            'variables' => ['nome', 'remetente', 'empresa', 'documento', 'link'],
            'quota' => true,
            'recommended' => 'odsign_concluido',
            'keywords' => ['concluido', 'completed'],
            'avoid' => ['sender', 'remetente'],
        ],
        'envelope_copy' => [
            'group' => 'signing',
            'label' => 'Cópia do documento concluído',
            'description' => 'Para quem recebe cópia (CC), quando todos assinaram. Sem modelo, usa o de documento concluído.',
            'category' => 'UTILITY',
            'variables' => ['nome', 'remetente', 'empresa', 'documento', 'link'],
            'quota' => true,
            'fallback' => 'envelope_completed',
            'keywords' => ['copia', 'copy'],
        ],
        'envelope_declined' => [
            'group' => 'signing',
            'label' => 'Documento recusado',
            'description' => 'Aviso aos demais participantes já notificados quando alguém recusa.',
            'category' => 'UTILITY',
            'variables' => ['nome', 'remetente', 'empresa', 'documento', 'participante'],
            'quota' => true,
            'keywords' => ['recusado', 'declined', 'recusa'],
            'avoid' => ['sender', 'remetente'],
        ],
        'envelope_voided' => [
            'group' => 'signing',
            'label' => 'Documento anulado',
            'description' => 'Aviso aos participantes já notificados quando o remetente anula o envelope.',
            'category' => 'UTILITY',
            'variables' => ['nome', 'remetente', 'empresa', 'documento'],
            'quota' => true,
            'keywords' => ['anulado', 'voided', 'cancelado'],
        ],
        'envelope_expired' => [
            'group' => 'signing',
            'label' => 'Documento expirado',
            'description' => 'Aviso aos participantes pendentes quando o prazo do envelope termina.',
            'category' => 'UTILITY',
            'variables' => ['nome', 'remetente', 'empresa', 'documento'],
            'quota' => true,
            'keywords' => ['expirado', 'expired'],
            'avoid' => ['sender', 'remetente'],
        ],
        'sender_recipient_signed' => [
            'group' => 'sender',
            'label' => 'Participante concluiu a etapa',
            'description' => 'Ao remetente, quando um participante assina (antes de todos concluírem).',
            'category' => 'UTILITY',
            'variables' => ['nome', 'participante', 'empresa', 'documento', 'envelope'],
            'quota' => true,
            'keywords' => ['recipient_signed', 'participante_assinou', 'assinou'],
        ],
        'sender_completed' => [
            'group' => 'sender',
            'label' => 'Envelope concluído',
            'description' => 'Ao remetente, quando todos assinaram.',
            'category' => 'UTILITY',
            'variables' => ['nome', 'empresa', 'documento', 'envelope'],
            'quota' => true,
            'keywords' => ['completed_sender', 'concluido_remetente'],
        ],
        'sender_declined' => [
            'group' => 'sender',
            'label' => 'Envelope recusado',
            'description' => 'Ao remetente, quando um participante recusa.',
            'category' => 'UTILITY',
            'variables' => ['nome', 'participante', 'empresa', 'documento', 'envelope'],
            'quota' => true,
            'keywords' => ['declined_sender', 'recusado_remetente'],
        ],
        'sender_expired' => [
            'group' => 'sender',
            'label' => 'Envelope expirado',
            'description' => 'Ao remetente, quando o prazo termina antes de todos concluírem.',
            'category' => 'UTILITY',
            'variables' => ['nome', 'empresa', 'documento', 'envelope'],
            'quota' => true,
            'keywords' => ['expired_sender', 'expirado_remetente'],
        ],
    ];

    /** @return array<string, mixed>|null */
    public static function get(string $action): ?array
    {
        return self::ACTIONS[$action] ?? null;
    }

    /** Link pessoal de assinatura nos modelos criados pelo app: o token entra no lugar de {{1}}. */
    public static function linkBase(): string
    {
        return rtrim((string) config('app.url'), '/').'/assinar/';
    }

    /** Endereços aceitos para cada variável de botão (o link curto /s/ redireciona para /assinar/). */
    public static function buttonBases(): array
    {
        $app = rtrim((string) config('app.url'), '/');

        return ['link' => [$app.'/assinar/', $app.'/s/'], 'envelope' => [$app.'/envelopes/']];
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
            'odsign_expiracao' => [
                'label' => 'Documento expira em breve',
                'category' => 'UTILITY',
                'body' => "Olá, {{nome}}. O documento *{{documento}}*, enviado por {{remetente}}, expira em {{prazo}}. Assine antes do prazo para não perder o acesso no {$app}.",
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
        ];
    }
}
