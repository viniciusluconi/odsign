<?php

namespace App\Services\Sms;

use App\Services\CompletionService;
use App\Services\Verification\VerificationCodes;
use App\Services\WhatsApp\WhatsAppActions;
use App\Support\ShortLink;

/**
 * Ações da plataforma que podem enviar SMS (as mesmas do WhatsApp, mais as cobranças), as
 * variáveis de cada uma e o texto padrão. No SMS não há modelo aprovado: o Superadmin edita o texto direto
 * (Superadmin › SMS › Mensagens) e o link vai por extenso, curto (ods.li/s/{token} ou APP_URL/s/{token}, ver ShortLink).
 *
 * Só o essencial (cada SMS custa): códigos, convite, lembrete, documento concluído para quem não tem e-mail e as
 * cobranças da plataforma. Avisos ao remetente, recusa, anulação e expiração vão só por e-mail.
 */
final class SmsActions
{
    /** @var array<string, array{label: string, example: string}> */
    public const VARIABLES = [
        'app' => ['label' => 'Nome do sistema', 'example' => 'ODSign'],
        'codigo' => ['label' => 'Código de verificação', 'example' => '483920'],
        'minutos' => ['label' => 'Validade do código (minutos)', 'example' => '10'],
        'nome' => ['label' => 'Primeiro nome da pessoa', 'example' => 'Maria'],
        'remetente' => ['label' => 'Quem enviou', 'example' => 'João Silva'],
        'empresa' => ['label' => 'Empresa (conta)', 'example' => 'Imobiliária Exemplo'],
        'documento' => ['label' => 'Assunto do documento', 'example' => 'Contrato de locação'],
        'acao' => ['label' => 'O que a pessoa faz (assinar, visualizar, aprovar...)', 'example' => 'assinar'],
        'prazo' => ['label' => 'Data de expiração', 'example' => '30/11/2026'],
        'link' => ['label' => 'Link pessoal do documento', 'example' => 'https://app.odsign.com.br/s/k3J9xQ2mWvR'],
        'valor' => ['label' => 'Valor da cobrança', 'example' => 'R$ 29,90'],
        'vencimento' => ['label' => 'Data de vencimento', 'example' => '15/11/2026'],
        'dias' => ['label' => 'Dias para vencer ou de atraso', 'example' => '3'],
        'fatura' => ['label' => 'Link de pagamento', 'example' => 'https://www.asaas.com/i/abc123def456'],
        'plano' => ['label' => 'Plano da conta', 'example' => 'Team'],
    ];

    public const GROUPS = ['account' => 'Conta e acesso', 'signing' => 'Destinatários do documento', 'billing' => 'Cobranças da plataforma'];

    /**
     * Ações retiradas (as do WhatsApp, o código do cadastro, por e-mail desde 07/12/2026, e o das duas etapas, só pelo app
     * autenticador desde 07/12/2026): só dão nome ao histórico.
     */
    public const RETIRED = WhatsAppActions::RETIRED + ['signup_verification' => 'Código do cadastro', 'two_factor_code' => 'Verificação em duas etapas'];

    /** Variáveis com segredo: não ficam no histórico (código inteiro, token do link pela metade). */
    public const SECRET = ['codigo', 'link'];

    protected const RECIPIENT_VARS = ['app', 'nome', 'remetente', 'empresa', 'documento', 'acao', 'prazo', 'link'];

    protected const CODE_VARS = ['app', 'codigo', 'minutos', 'nome'];

    protected const BILLING_VARS = ['app', 'nome', 'empresa', 'valor', 'vencimento', 'dias', 'fatura', 'plano'];

    /**
     * quota: conta na cota mensal de SMS do plano (códigos de acesso e cobranças não contam e nunca são barrados).
     * force: sai mesmo com a cota esgotada (o código do signatário de um envelope já enviado não pode travar a assinatura).
     * fallback: ação usada quando esta não está pronta (nenhuma usa hoje; o mecanismo fica para ações futuras).
     * required: variáveis que o texto precisa ter (sem o código ou o link a mensagem não serve para nada).
     *
     * @var array<string, array{group: string, label: string, description: string, variables: list<string>, quota: bool, force?: bool, fallback?: string, required?: list<string>, default: string}>
     */
    public const ACTIONS = [
        'phone_verification' => [
            'group' => 'account',
            'label' => 'Confirmação do celular',
            'description' => 'Código para confirmar o celular (convite do Início, Meu perfil, troca de número e, se for obrigatória, primeiro acesso), como alternativa ao WhatsApp. Só para celular do Brasil.',
            'variables' => self::CODE_VARS,
            'quota' => false,
            'required' => ['codigo'],
            'default' => PhoneOtpService::TEXT,
        ],
        'password_reset' => [
            'group' => 'account',
            'label' => 'Recuperação de senha',
            'description' => 'Código para criar uma nova senha em "Esqueci minha senha" (alternativa ao link por e-mail).',
            'variables' => self::CODE_VARS,
            'quota' => false,
            'required' => ['codigo'],
            'default' => PhoneOtpService::TEXT,
        ],
        'login_code' => [
            'group' => 'account',
            'label' => 'Código para entrar',
            'description' => 'Código para entrar sem a senha (com o celular ou por Receber código por SMS, no login) e para confirmar a primeira entrada com o Google numa conta já usada.',
            'variables' => self::CODE_VARS,
            'quota' => false,
            'required' => ['codigo'],
            'default' => PhoneOtpService::TEXT,
        ],
        'signing_code' => [
            'group' => 'signing',
            'label' => 'Código do signatário',
            'description' => 'Código de assinatura (forma de autenticação "Código por SMS", pedido na hora de assinar) e, em envelopes antigos, código para abrir o documento.',
            'variables' => ['app', 'codigo', 'minutos', 'nome', 'remetente', 'empresa', 'documento'],
            'quota' => true,
            'force' => true,
            'required' => ['codigo'],
            // Sem o assunto do documento: o texto cabe sempre em 160 caracteres (um assunto longo faria o código não sair).
            'default' => '{{app}}: seu código de verificação para assinar é {{codigo}}. Ele vale por {{minutos}} minutos. Não compartilhe este código.',
        ],
        'signing_invite' => [
            'group' => 'signing',
            'label' => 'Convite com link pessoal',
            'description' => 'Convite para assinar, com o link pessoal por extenso (forma de envio SMS). Também no reenvio e na correção (o link que a pessoa já tem continua valendo).',
            'variables' => self::RECIPIENT_VARS,
            'quota' => true,
            'required' => ['link'],
            'default' => '{{app}}: Olá, {{nome}}. {{remetente}} enviou o documento "{{documento}}" para você {{acao}}: {{link}}',
        ],
        'signing_reminder' => [
            'group' => 'signing',
            'label' => 'Lembrete de assinatura',
            'description' => 'Lembretes automáticos do envelope (até 3) e o aviso de que o prazo está acabando, com o link pessoal.',
            'variables' => self::RECIPIENT_VARS,
            'quota' => true,
            'required' => ['link'],
            'default' => '{{app}}: lembrete, {{nome}}: o documento "{{documento}}", de {{remetente}}, aguarda você {{acao}}: {{link}}',
        ],
        'envelope_completed' => [
            'group' => 'signing',
            'label' => 'Documento concluído',
            'description' => 'Só para quem recebe por SMS (sem e-mail), inclusive quem é apenas cópia: link para baixar a via assinada.',
            'variables' => ['app', 'nome', 'remetente', 'empresa', 'documento', 'link'],
            'quota' => true,
            'required' => ['link'],
            'default' => '{{app}}: o documento "{{documento}}" foi concluído. Baixe em até '.CompletionService::LINK_DAYS.' dias: {{link}}',
        ],
        'billing_reminder' => [
            'group' => 'billing',
            'label' => 'Lembrete de vencimento',
            'description' => 'Dias antes do vencimento da mensalidade (Superadmin › Cobranças › Lembretes por SMS). Não vai para assinaturas no cartão de crédito, cobradas automaticamente.',
            'variables' => self::BILLING_VARS,
            'quota' => false,
            'default' => '{{app}}: {{nome}}, sua fatura de {{valor}} vence em {{vencimento}}. Pague pelo link: {{fatura}}',
        ],
        'billing_overdue' => [
            'group' => 'billing',
            'label' => 'Cobrança em atraso',
            'description' => 'Nos dias de atraso escolhidos em Superadmin › Cobranças › Lembretes por SMS, enquanto a fatura não é paga.',
            'variables' => self::BILLING_VARS,
            'quota' => false,
            'default' => '{{app}}: {{nome}}, a fatura de {{valor}} venceu em {{vencimento}} e segue em aberto. Regularize para continuar enviando: {{fatura}}',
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
        return self::ACTIONS[$action]['label'] ?? self::RETIRED[$action] ?? $action;
    }

    /** Minutos que o código da ação vale. */
    public static function minutes(?string $action): string
    {
        return (string) ($action !== null && PhoneOtpService::sends($action) ? PhoneOtpService::TTL_MINUTES : VerificationCodes::TTL_MINUTES);
    }

    /** Valores de exemplo para a prévia e o teste do Superadmin (a validade do código é a da ação). @return array<string, string> */
    public static function examples(?string $action = null): array
    {
        $out = array_map(fn ($v) => $v['example'], self::VARIABLES);
        $out['app'] = (string) config('app.name');
        $out['minutos'] = self::minutes($action);
        $out['link'] = ShortLink::signing('k3J9xQ2mWvR');

        return $out;
    }
}
