<?php

namespace App\Services\Sms;

use App\Services\Verification\VerificationCodes;

/**
 * Ações da plataforma que podem enviar SMS (as mesmas do WhatsApp, mais o cadastro público e as cobranças), as
 * variáveis de cada uma e o texto padrão. No SMS não há modelo aprovado: o Superadmin edita o texto direto
 * (Superadmin › SMS › Mensagens) e o link vai por extenso (APP_URL/s/{token}).
 */
final class SmsActions
{
    /** @var array<string, array{label: string, example: string}> */
    public const VARIABLES = [
        'app' => ['label' => 'Nome do sistema', 'example' => 'OdSign'],
        'codigo' => ['label' => 'Código de verificação', 'example' => '483920'],
        'minutos' => ['label' => 'Validade do código (minutos)', 'example' => '10'],
        'nome' => ['label' => 'Primeiro nome da pessoa', 'example' => 'Maria'],
        'remetente' => ['label' => 'Quem enviou', 'example' => 'João Silva'],
        'empresa' => ['label' => 'Empresa (conta)', 'example' => 'Imobiliária Exemplo'],
        'documento' => ['label' => 'Assunto do documento', 'example' => 'Contrato de locação'],
        'participante' => ['label' => 'Participante (quem assinou ou recusou)', 'example' => 'Carlos Souza'],
        'prazo' => ['label' => 'Data de expiração', 'example' => '30/11/2026'],
        'link' => ['label' => 'Link pessoal do documento', 'example' => 'https://app.odsign.com.br/s/k3J9xQ2mWvR8tY1uI0oP5aS7dF4gH6jK9lZ2xC3v'],
        'envelope' => ['label' => 'Link do envelope no painel', 'example' => 'https://app.odsign.com.br/envelopes/01a1bf4d-b458-721d-b811-a822d9aaa016'],
        'valor' => ['label' => 'Valor da cobrança', 'example' => 'R$ 29,90'],
        'vencimento' => ['label' => 'Data de vencimento', 'example' => '15/11/2026'],
        'dias' => ['label' => 'Dias para vencer ou de atraso', 'example' => '3'],
        'fatura' => ['label' => 'Link de pagamento', 'example' => 'https://www.asaas.com/i/abc123def456'],
        'plano' => ['label' => 'Plano da conta', 'example' => 'Firma'],
    ];

    public const GROUPS = ['account' => 'Cadastro e acesso', 'signing' => 'Destinatários do documento', 'sender' => 'Avisos ao remetente', 'billing' => 'Cobranças da plataforma'];

    /** Variáveis com segredo: não ficam no histórico (código inteiro, token do link pela metade). */
    public const SECRET = ['codigo', 'link'];

    protected const RECIPIENT_VARS = ['app', 'nome', 'remetente', 'empresa', 'documento', 'prazo', 'link'];

    protected const CODE_VARS = ['app', 'codigo', 'minutos', 'nome'];

    protected const BILLING_VARS = ['app', 'nome', 'empresa', 'valor', 'vencimento', 'dias', 'fatura', 'plano'];

    /**
     * quota: conta na cota mensal de SMS do plano (códigos de acesso, cadastro e cobranças não contam e nunca são barrados).
     * force: sai mesmo com a cota esgotada (o código do signatário de um envelope já enviado não pode travar a assinatura).
     * fallback: ação usada quando esta não está pronta (ex.: reenvio usa o texto do convite).
     * required: variáveis que o texto precisa ter (sem o código ou o link a mensagem não serve para nada).
     *
     * @var array<string, array{group: string, label: string, description: string, variables: list<string>, quota: bool, force?: bool, fallback?: string, required?: list<string>, default: string}>
     */
    public const ACTIONS = [
        'signup_verification' => [
            'group' => 'account',
            'label' => 'Código do cadastro',
            'description' => 'Código para confirmar o celular no cadastro público (Experimente grátis). A conta só é criada depois dele.',
            'variables' => self::CODE_VARS,
            'quota' => false,
            'required' => ['codigo'],
            'default' => '{{app}}: seu código de confirmação é {{codigo}}. Ele vale por {{minutos}} minutos. Não compartilhe este código com ninguém.',
        ],
        'phone_verification' => [
            'group' => 'account',
            'label' => 'Confirmação do celular',
            'description' => 'Código para confirmar o celular antes de liberar o app (primeiro acesso e troca de número), como alternativa ao WhatsApp.',
            'variables' => self::CODE_VARS,
            'quota' => false,
            'required' => ['codigo'],
            'default' => '{{app}}: seu código para confirmar o celular é {{codigo}}. Ele vale por {{minutos}} minutos. Não compartilhe este código.',
        ],
        'password_reset' => [
            'group' => 'account',
            'label' => 'Recuperação de senha',
            'description' => 'Código para criar uma nova senha em "Esqueci minha senha" (alternativa ao link por e-mail).',
            'variables' => self::CODE_VARS,
            'quota' => false,
            'required' => ['codigo'],
            'default' => '{{app}}: seu código para criar uma nova senha é {{codigo}}. Ele vale por {{minutos}} minutos. Se não foi você, ignore esta mensagem.',
        ],
        'signing_code' => [
            'group' => 'signing',
            'label' => 'Código para abrir o documento',
            'description' => 'Autenticação do signatário: código pedido antes de abrir o documento, quando o remetente exige.',
            'variables' => ['app', 'codigo', 'minutos', 'nome', 'remetente', 'empresa', 'documento'],
            'quota' => true,
            'force' => true,
            'required' => ['codigo'],
            'default' => '{{app}}: o código para abrir o documento "{{documento}}" é {{codigo}}. Ele vale por {{minutos}} minutos. Não compartilhe.',
        ],
        'signing_invite' => [
            'group' => 'signing',
            'label' => 'Convite com link pessoal',
            'description' => 'Convite para assinar, com o link pessoal por extenso (forma de envio SMS).',
            'variables' => self::RECIPIENT_VARS,
            'quota' => true,
            'required' => ['link'],
            'default' => '{{app}}: Olá, {{nome}}. {{remetente}} enviou o documento "{{documento}}" para você assinar: {{link}}',
        ],
        'signing_resend' => [
            'group' => 'signing',
            'label' => 'Reenvio do convite',
            'description' => 'Quando o remetente reenvia o envelope (o novo link substitui o anterior). Desligado, usa o texto do convite.',
            'variables' => self::RECIPIENT_VARS,
            'quota' => true,
            'fallback' => 'signing_invite',
            'required' => ['link'],
            'default' => '{{app}}: {{nome}}, {{remetente}} reenviou o documento "{{documento}}". Use o novo link para assinar: {{link}}',
        ],
        'signing_reminder' => [
            'group' => 'signing',
            'label' => 'Lembrete de assinatura',
            'description' => 'Lembretes automáticos do envelope, enquanto a pessoa não assina.',
            'variables' => self::RECIPIENT_VARS,
            'quota' => true,
            'required' => ['link'],
            'default' => '{{app}}: lembrete, {{nome}}: o documento "{{documento}}", de {{remetente}}, aguarda sua assinatura: {{link}}',
        ],
        'envelope_expiring' => [
            'group' => 'signing',
            'label' => 'Documento expira em breve',
            'description' => 'Aviso dias antes da expiração do envelope (opção "Avisar dias antes").',
            'variables' => self::RECIPIENT_VARS,
            'quota' => true,
            'required' => ['link'],
            'default' => '{{app}}: {{nome}}, o documento "{{documento}}" expira em {{prazo}}. Assine antes do prazo: {{link}}',
        ],
        'envelope_completed' => [
            'group' => 'signing',
            'label' => 'Documento concluído',
            'description' => 'Aviso aos participantes quando todos assinaram, com o link para baixar a via assinada.',
            'variables' => ['app', 'nome', 'remetente', 'empresa', 'documento', 'link'],
            'quota' => true,
            'required' => ['link'],
            'default' => '{{app}}: o documento "{{documento}}" foi assinado por todos. Baixe a via assinada e o certificado: {{link}}',
        ],
        'envelope_copy' => [
            'group' => 'signing',
            'label' => 'Cópia do documento concluído',
            'description' => 'Para quem recebe cópia, quando todos assinaram. Desligado, usa o texto de documento concluído.',
            'variables' => ['app', 'nome', 'remetente', 'empresa', 'documento', 'link'],
            'quota' => true,
            'fallback' => 'envelope_completed',
            'required' => ['link'],
            'default' => '{{app}}: {{nome}}, você recebeu uma cópia do documento "{{documento}}", concluído por todos: {{link}}',
        ],
        'envelope_declined' => [
            'group' => 'signing',
            'label' => 'Documento recusado',
            'description' => 'Aviso aos demais participantes já notificados quando alguém recusa.',
            'variables' => ['app', 'nome', 'remetente', 'empresa', 'documento', 'participante'],
            'quota' => true,
            'default' => '{{app}}: {{participante}} recusou o documento "{{documento}}", enviado por {{remetente}}. Nenhuma ação é necessária.',
        ],
        'envelope_voided' => [
            'group' => 'signing',
            'label' => 'Documento anulado',
            'description' => 'Aviso aos participantes já notificados quando o remetente anula o envelope.',
            'variables' => ['app', 'nome', 'remetente', 'empresa', 'documento'],
            'quota' => true,
            'default' => '{{app}}: o documento "{{documento}}", enviado por {{remetente}}, foi anulado. O link de assinatura não vale mais.',
        ],
        'envelope_expired' => [
            'group' => 'signing',
            'label' => 'Documento expirado',
            'description' => 'Aviso aos participantes pendentes quando o prazo do envelope termina.',
            'variables' => ['app', 'nome', 'remetente', 'empresa', 'documento'],
            'quota' => true,
            'default' => '{{app}}: o prazo do documento "{{documento}}", enviado por {{remetente}}, terminou. Ele não pode mais ser assinado.',
        ],
        'sender_recipient_signed' => [
            'group' => 'sender',
            'label' => 'Participante concluiu a etapa',
            'description' => 'Ao remetente (celular confirmado), quando um participante assina antes de todos concluírem.',
            'variables' => ['app', 'nome', 'participante', 'empresa', 'documento', 'envelope'],
            'quota' => true,
            'default' => '{{app}}: {{participante}} assinou o documento "{{documento}}". Acompanhe: {{envelope}}',
        ],
        'sender_completed' => [
            'group' => 'sender',
            'label' => 'Envelope concluído',
            'description' => 'Ao remetente (celular confirmado), quando todos assinaram.',
            'variables' => ['app', 'nome', 'empresa', 'documento', 'envelope'],
            'quota' => true,
            'default' => '{{app}}: o documento "{{documento}}" foi concluído por todos os participantes. Veja: {{envelope}}',
        ],
        'sender_declined' => [
            'group' => 'sender',
            'label' => 'Envelope recusado',
            'description' => 'Ao remetente (celular confirmado), quando um participante recusa.',
            'variables' => ['app', 'nome', 'participante', 'empresa', 'documento', 'envelope'],
            'quota' => true,
            'default' => '{{app}}: {{participante}} recusou o documento "{{documento}}". Veja o motivo: {{envelope}}',
        ],
        'sender_expired' => [
            'group' => 'sender',
            'label' => 'Envelope expirado',
            'description' => 'Ao remetente (celular confirmado), quando o prazo termina antes de todos concluírem.',
            'variables' => ['app', 'nome', 'empresa', 'documento', 'envelope'],
            'quota' => true,
            'default' => '{{app}}: o documento "{{documento}}" expirou antes de todos concluírem. Veja: {{envelope}}',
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
            'default' => '{{app}}: {{nome}}, a fatura de {{valor}} venceu em {{vencimento}} e segue em aberto. Regularize para evitar a suspensão: {{fatura}}',
        ],
    ];

    /** @return array<string, mixed>|null */
    public static function get(string $action): ?array
    {
        return self::ACTIONS[$action] ?? null;
    }

    /** Valores de exemplo para a prévia e o teste do Superadmin. @return array<string, string> */
    public static function examples(): array
    {
        $out = array_map(fn ($v) => $v['example'], self::VARIABLES);
        $app = rtrim((string) config('app.url'), '/');
        $out['app'] = (string) config('app.name');
        $out['minutos'] = (string) VerificationCodes::TTL_MINUTES;
        $out['link'] = $app.'/s/k3J9xQ2mWvR8tY1uI0oP5aS7dF4gH6jK9lZ2xC3v';
        $out['envelope'] = $app.'/envelopes/01a1bf4d-b458-721d-b811-a822d9aaa016';

        return $out;
    }
}
