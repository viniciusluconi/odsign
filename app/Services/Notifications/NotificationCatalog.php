<?php

namespace App\Services\Notifications;

use App\Jobs\SendWhatsAppQrMessage;
use App\Models\ShortUrl;
use App\Models\User;
use App\Models\UserNotification;
use App\Models\WhatsappTemplate;
use App\Services\SignupService;
use App\Support\Dates;
use Carbon\Carbon;

/**
 * Tipos da central de notificações (sino do cabeçalho), quem recebe cada um, o padrão das preferências e o texto de
 * cada aviso, montado na hora a partir de `data` (o mesmo aviso agrupado vira "Ana e mais 2 pessoas assinaram").
 *
 * Critério para entrar aqui: algo que a pessoa precisa saber ou fazer e que não viu acontecer na própria tela. Ações da
 * própria pessoa não geram aviso para ela, e o que já chega por e-mail ao destinatário externo não vira notificação
 * (ele não tem acesso ao app). "silent" entra na lista já lido, sem acender o sino (informativo); "locked" não pode ser
 * desligado no app; "email" diz que o aviso também sai por e-mail (o interruptor "Por e-mail" da tela de preferências
 * controla esse e-mail do remetente).
 */
class NotificationCatalog
{
    /** Canais das preferências: no app (sino) e o e-mail que já existia para o remetente. */
    public const CHANNELS = ['app', 'email'];

    /**
     * Na ordem da tela: primeiro o que pede uma ação da pessoa.
     *
     * @var array<string, array{label: string, short: string, description: string}>
     */
    public const CATEGORIES = [
        'action' => ['label' => 'Para você', 'short' => 'Para você', 'description' => 'Documentos da conta que aguardam a sua assinatura ou visualização.'],
        'envelopes' => ['label' => 'Envelopes que você enviou', 'short' => 'Envelopes', 'description' => 'O andamento dos envelopes que você enviou: aberturas, assinaturas, recusas, prazos e convites que não chegaram.'],
        'account' => ['label' => 'Conta e plano', 'short' => 'Conta e plano', 'description' => 'Limites do plano, cotas de WhatsApp e SMS e cobranças. Só para administradores da conta.'],
        'platform' => ['label' => 'Plataforma', 'short' => 'Plataforma', 'description' => 'Avisos da equipe do Superadmin: novas contas, pagamentos e saúde das integrações.'],
    ];

    /**
     * audience: sender (remetente do envelope), recipient (usuário da conta que é destinatário), admin (administradores
     * da conta), user (a própria pessoa, como quem pediu ajuda no painel; não vale para Superadmin) ou team (Superadmins;
     * com module, só quem tem o módulo).
     *
     * @var array<string, array{category: string, label: string, description: string, icon: string, tone: string, audience: string, silent?: bool, email?: bool, locked?: bool, module?: string}>
     */
    public const TYPES = [
        'envelope.action_required' => ['category' => 'action', 'audience' => 'recipient', 'icon' => 'FilePen', 'tone' => 'accent',
            'label' => 'Documento para você assinar', 'description' => 'Quando chega a sua vez de assinar ou visualizar um envelope da conta. O aviso sai das não lidas quando você assina.'],
        'envelope.viewed' => ['category' => 'envelopes', 'audience' => 'sender', 'icon' => 'Eye', 'tone' => 'neutral', 'silent' => true, 'email' => true,
            'label' => 'Destinatário abriu o documento', 'description' => 'A primeira vez que cada destinatário abre o envelope. Informativo: entra na lista já lido, sem acender o sino.'],
        'envelope.signed' => ['category' => 'envelopes', 'audience' => 'sender', 'icon' => 'PenLine', 'tone' => 'accent',
            'label' => 'Destinatário assinou', 'description' => 'Cada assinatura enquanto faltar alguém, com quem ainda falta.'],
        'envelope.completed' => ['category' => 'envelopes', 'audience' => 'sender', 'icon' => 'FileCheck', 'tone' => 'success', 'email' => true,
            'label' => 'Envelope concluído', 'description' => 'Todos assinaram e o documento assinado está pronto para baixar.'],
        'envelope.declined' => ['category' => 'envelopes', 'audience' => 'sender', 'icon' => 'CircleX', 'tone' => 'danger', 'email' => true,
            'label' => 'Destinatário recusou', 'description' => 'A recusa encerra o envelope. O aviso traz o motivo.'],
        'envelope.expiring' => ['category' => 'envelopes', 'audience' => 'sender', 'icon' => 'AlarmClock', 'tone' => 'warning',
            'label' => 'Prazo acabando', 'description' => 'Quando os destinatários recebem o aviso de que o prazo do envelope está acabando.'],
        'envelope.expired' => ['category' => 'envelopes', 'audience' => 'sender', 'icon' => 'Clock', 'tone' => 'warning',
            'label' => 'Envelope expirado', 'description' => 'O prazo acabou sem todas as assinaturas.'],
        'envelope.correction_waiting' => ['category' => 'envelopes', 'audience' => 'sender', 'icon' => 'FilePen', 'tone' => 'warning',
            'label' => 'Correção parada', 'description' => 'Quando um envelope seu fica 2 dias em correção. Enquanto as correções não são enviadas, ninguém consegue assinar.'],
        'envelope.voided' => ['category' => 'envelopes', 'audience' => 'sender', 'icon' => 'Ban', 'tone' => 'danger',
            'label' => 'Envelope anulado por outra pessoa', 'description' => 'Quando um administrador da conta anula um envelope que você enviou.'],
        'envelope.delivery_failed' => ['category' => 'envelopes', 'audience' => 'sender', 'icon' => 'TriangleAlert', 'tone' => 'danger',
            'label' => 'Convite não entregue', 'description' => 'O convite, o lembrete ou o documento concluído não chegou ao destinatário por e-mail, WhatsApp ou SMS (endereço ou número inválido, cota do plano esgotada...).'],
        'envelope.batch_done' => ['category' => 'envelopes', 'audience' => 'sender', 'icon' => 'Send', 'tone' => 'success',
            'label' => 'Envio em massa concluído', 'description' => 'Quando um envio em massa por planilha termina, com quantos envelopes saíram e quantos ficaram de fora.'],
        'plan.limit_warning' => ['category' => 'account', 'audience' => 'admin', 'icon' => 'BarChart3', 'tone' => 'warning',
            'label' => '80% dos envelopes do mês', 'description' => 'Uma vez por mês, quando a conta usa 80% dos envelopes do plano.'],
        'plan.limit_reached' => ['category' => 'account', 'audience' => 'admin', 'icon' => 'BarChart3', 'tone' => 'danger',
            'label' => 'Limite de envelopes atingido', 'description' => 'Uma vez por mês, quando a conta usa todos os envelopes do plano.'],
        'plan.channel_quota' => ['category' => 'account', 'audience' => 'admin', 'icon' => 'MessageSquareText', 'tone' => 'danger',
            'label' => 'Cota de WhatsApp ou SMS esgotada', 'description' => 'Uma vez por mês e canal, quando convites deixam de sair porque a cota do plano acabou.'],
        'billing.plan_activated' => ['category' => 'account', 'audience' => 'admin', 'icon' => 'Package', 'tone' => 'success',
            'label' => 'Plano ativado', 'description' => 'Quando o pagamento da contratação é confirmado e o novo plano passa a valer.'],
        'billing.payment_confirmed' => ['category' => 'account', 'audience' => 'admin', 'icon' => 'Receipt', 'tone' => 'success', 'silent' => true,
            'label' => 'Pagamento confirmado', 'description' => 'Cada cobrança paga. Informativo: entra na lista já lido, sem acender o sino.'],
        'account.app_connected' => ['category' => 'account', 'audience' => 'admin', 'icon' => 'Plug', 'tone' => 'accent',
            'label' => 'Aplicativo conectado', 'description' => 'Quando outro administrador conecta um aplicativo à conta, pelo botão Conectar do próprio aplicativo. A lista fica em Configurações › API e automações › Aplicativos conectados.'],
        'account.app_disconnected' => ['category' => 'account', 'audience' => 'admin', 'icon' => 'Plug', 'tone' => 'warning',
            'label' => 'Aplicativo desconectado', 'description' => 'Quando um aplicativo deixa de ter acesso à conta: desconectado por um administrador, pelo próprio aplicativo ou por segurança.'],
        'account.webhook_failed' => ['category' => 'account', 'audience' => 'admin', 'icon' => 'Plug', 'tone' => 'danger',
            'label' => 'Webhook sem resposta', 'description' => 'Quando um evento não chega ao seu sistema depois de 6 horas de tentativas. No máximo um aviso por dia para cada webhook.'],
        'account.link_blocked' => ['category' => 'account', 'audience' => 'admin', 'icon' => 'Ban', 'tone' => 'danger',
            'label' => 'Link curto bloqueado', 'description' => 'Quando um link curto da conta é bloqueado, pelo Google ou pela nossa equipe, e deixa de abrir.'],
        'account.legal_changed' => ['category' => 'account', 'audience' => 'admin', 'icon' => 'Info', 'tone' => 'accent', 'locked' => true,
            'label' => 'Mudança na Política de privacidade', 'description' => 'Mudanças relevantes na Política de privacidade e no Acordo de tratamento de dados. Aviso obrigatório.'],
        'billing.payment_overdue' => ['category' => 'account', 'audience' => 'admin', 'icon' => 'CreditCard', 'tone' => 'danger', 'email' => true, 'locked' => true,
            'label' => 'Cobrança vencida', 'description' => 'Uma cobrança venceu sem pagamento. Aviso obrigatório no app; o e-mail sai 3 dias antes de os envios da conta pararem e quando eles param.'],
        'billing.usage_declined' => ['category' => 'account', 'audience' => 'admin', 'icon' => 'CreditCard', 'tone' => 'danger', 'email' => true, 'locked' => true,
            'label' => 'Cartão recusado na fatura do uso', 'description' => 'O cartão não foi aceito na fatura do Pague pelo uso ou do excedente. Aviso obrigatório no app, com a data da nova tentativa.'],
        'billing.usage_prices' => ['category' => 'account', 'audience' => 'admin', 'icon' => 'CreditCard', 'tone' => 'warning', 'email' => true, 'locked' => true,
            'label' => 'Novos preços do uso', 'description' => 'Aumento no preço do Pague pelo uso ou do excedente, com 30 dias de antecedência. Aviso obrigatório.'],
        'billing.trial_ending' => ['category' => 'account', 'audience' => 'admin', 'icon' => 'Clock', 'tone' => 'warning', 'email' => true,
            'label' => 'Teste grátis acabando', 'description' => 'Três dias antes do fim do teste grátis do plano, para assinar sem interrupção.'],
        'billing.trial_ended' => ['category' => 'account', 'audience' => 'admin', 'icon' => 'Package', 'tone' => 'warning', 'email' => true,
            'label' => 'Teste grátis encerrado', 'description' => 'O teste grátis terminou sem assinatura: a conta voltou ao plano gratuito (nos dias grátis) ou parou de enviar envelopes até contratar um plano.'],
        'billing.free_ending' => ['category' => 'account', 'audience' => 'admin', 'icon' => 'Clock', 'tone' => 'warning', 'email' => true,
            'label' => 'Dias grátis acabando', 'description' => 'Três dias antes do fim do período grátis do plano de entrada, que vale só no cadastro e não é renovado.'],
        'billing.free_ended' => ['category' => 'account', 'audience' => 'admin', 'icon' => 'Ban', 'tone' => 'danger', 'email' => true,
            'label' => 'Dias grátis encerrados', 'description' => 'O período grátis terminou sem um plano pago: a conta para de enviar envelopes até contratar um plano.'],
        'billing.plan_canceled' => ['category' => 'account', 'audience' => 'admin', 'icon' => 'Ban', 'tone' => 'warning', 'email' => true, 'locked' => true,
            'label' => 'Plano cancelado', 'description' => 'Quando um administrador cancela o plano: a cobrança recorrente para na hora e o plano segue até o fim do período pago. Aviso obrigatório no app; o e-mail serve de comprovante.'],
        'billing.plan_resumed' => ['category' => 'account', 'audience' => 'admin', 'icon' => 'Package', 'tone' => 'success', 'email' => true,
            'label' => 'Cancelamento do plano desfeito', 'description' => 'Quando um administrador desfaz o cancelamento: a renovação automática volta como antes. O e-mail serve de comprovante.'],
        'billing.plan_ending' => ['category' => 'account', 'audience' => 'admin', 'icon' => 'Clock', 'tone' => 'warning', 'email' => true,
            'label' => 'Plano cancelado acabando', 'description' => 'Três dias antes do último dia do plano cancelado, para contratar de novo sem interrupção.'],
        'billing.plan_ended' => ['category' => 'account', 'audience' => 'admin', 'icon' => 'Ban', 'tone' => 'danger', 'email' => true,
            'label' => 'Plano cancelado encerrado', 'description' => 'O período pago do plano cancelado terminou ou o pagamento foi estornado: a conta foi para o plano gratuito (nos dias grátis) ou parou de enviar envelopes até contratar um plano.'],
        'platform.signup' => ['category' => 'platform', 'audience' => 'team', 'module' => 'accounts', 'icon' => 'Building2', 'tone' => 'accent',
            'label' => 'Nova conta pelo cadastro', 'description' => 'Cada conta criada pelo cadastro público.'],
        'platform.checkout_paid' => ['category' => 'platform', 'audience' => 'team', 'module' => 'billing', 'icon' => 'Package', 'tone' => 'success',
            'label' => 'Plano contratado', 'description' => 'Uma conta pagou a contratação online e o plano foi ativado.'],
        'platform.payment_review' => ['category' => 'platform', 'audience' => 'team', 'module' => 'billing', 'icon' => 'Receipt', 'tone' => 'danger',
            'label' => 'Pagamento para conferir', 'description' => 'Um pagamento que não liberou nada na conta: de um pedido ou plano já cancelado, por exemplo. A equipe devolve o valor ou acerta com o cliente.'],
        'platform.usage' => ['category' => 'platform', 'audience' => 'team', 'module' => 'billing', 'icon' => 'TriangleAlert', 'tone' => 'warning',
            'label' => 'Pague pelo uso: algo para conferir', 'description' => 'O fechamento do mês não terminou, a soma não confere com os envios, o Asaas recusou ou não respondeu a uma fatura, ou o cartão falhou em todas as tentativas.'],
        'platform.short_links' => ['category' => 'platform', 'audience' => 'team', 'module' => 'accounts', 'icon' => 'TriangleAlert', 'tone' => 'danger',
            'label' => 'Link curto perigoso', 'description' => 'O Google apontou o destino de um link curto, que foi bloqueado, ou o próprio domínio curto, por onde saem os links do app. E quando os links grátis do site chegam ao teto do dia.'],
        'platform.payment_reversed' => ['category' => 'platform', 'audience' => 'team', 'module' => 'billing', 'icon' => 'Receipt', 'tone' => 'danger',
            'label' => 'Estorno ou contestação', 'description' => 'Um pagamento foi estornado, inteiro ou em parte, ou o cliente contestou a compra no cartão. O estorno total encerra o plano; a contestação, não.'],
        'platform.coupon_exhausted' => ['category' => 'platform', 'audience' => 'team', 'module' => 'plans', 'icon' => 'BadgePercent', 'tone' => 'warning',
            'label' => 'Cupom esgotado', 'description' => 'O pagamento que fechou o limite de usos de um cupom (Planos › Cupons). Quem já usou continua com o desconto.'],
        'platform.plan_canceled' => ['category' => 'platform', 'audience' => 'team', 'module' => 'billing', 'icon' => 'Ban', 'tone' => 'warning',
            'label' => 'Plano cancelado por uma conta', 'description' => 'Cada cancelamento feito pelo cliente em Plano e cobrança, com o último dia do plano.'],
        'platform.plan_resumed' => ['category' => 'platform', 'audience' => 'team', 'module' => 'billing', 'icon' => 'Package', 'tone' => 'success',
            'label' => 'Cancelamento desfeito por uma conta', 'description' => 'Quando uma conta desfaz o cancelamento do plano em Plano e cobrança.'],
        'platform.account_suspended' => ['category' => 'platform', 'audience' => 'team', 'module' => 'billing', 'icon' => 'Ban', 'tone' => 'danger',
            'label' => 'Envios parados por inadimplência', 'description' => 'Uma conta parou de enviar envelopes por cobrança vencida.'],
        'platform.asaas' => ['category' => 'platform', 'audience' => 'team', 'module' => 'integrations', 'icon' => 'TriangleAlert', 'tone' => 'danger',
            'label' => 'Cobrança pelo Asaas com problema', 'description' => 'Avisos de pagamento do Asaas recusados, contas em atraso que ele não confirma ou cancelamentos que esperam a integração ser ligada.'],
        'platform.contact' => ['category' => 'platform', 'audience' => 'team', 'icon' => 'Mail', 'tone' => 'accent',
            'label' => 'Mensagem pelo Fale conosco', 'description' => 'Cada mensagem enviada pelo formulário do site.'],
        'platform.account_deletion' => ['category' => 'platform', 'audience' => 'team', 'module' => 'accounts', 'icon' => 'Trash2', 'tone' => 'danger',
            'label' => 'Pedido de exclusão de conta pelo app', 'description' => 'Quem pediu, no app do celular, para excluir a própria conta (a App Store exige a opção no app). A equipe confirma por e-mail em até 15 dias.'],
        'platform.sms_paused' => ['category' => 'platform', 'audience' => 'team', 'module' => 'integrations', 'icon' => 'MessageSquareText', 'tone' => 'warning',
            'label' => 'Provedor de SMS pausado', 'description' => 'Um provedor de SMS foi pausado por erro ou falta de saldo (no máximo um aviso por hora).'],
        'platform.whatsapp_template' => ['category' => 'platform', 'audience' => 'team', 'module' => 'integrations', 'icon' => 'MessageCircle', 'tone' => 'danger',
            'label' => 'Modelo de WhatsApp reprovado ou pausado', 'description' => 'A Meta rejeitou, pausou ou desativou um modelo de mensagem, mudou a categoria dele ou avisou que vai mudar.'],
        'platform.whatsapp_quality' => ['category' => 'platform', 'audience' => 'team', 'module' => 'integrations', 'icon' => 'TriangleAlert', 'tone' => 'warning',
            'label' => 'Qualidade do número de WhatsApp em queda', 'description' => 'A Meta baixou a classificação de qualidade de um número da plataforma (de alta para média ou baixa). Com a qualidade baixa, a Meta pode limitar os envios.'],
        'platform.whatsapp_qr' => ['category' => 'platform', 'audience' => 'team', 'module' => 'integrations', 'icon' => 'TriangleAlert', 'tone' => 'warning',
            'label' => 'WhatsApp por QR Code com problema', 'description' => 'O número conectado por QR Code caiu ou foi limitado pelo WhatsApp (bloqueio temporário ou cota). Os códigos saem pela reserva e os avisos esperam.'],
        'platform.seal_expiring' => ['category' => 'platform', 'audience' => 'team', 'module' => 'integrations', 'icon' => 'FileKey', 'tone' => 'warning',
            'label' => 'Certificado do selo vencendo', 'description' => 'O certificado ICP-Brasil do selo vence em 30, 7 e 1 dia.'],
        'platform.release_finished' => ['category' => 'platform', 'audience' => 'team', 'module' => 'system', 'icon' => 'Rocket', 'tone' => 'neutral',
            'label' => 'Troca de versão terminada', 'description' => 'A troca de versão que você pediu foi publicada ou falhou.'],
        'platform.proof_failed' => ['category' => 'platform', 'audience' => 'team', 'module' => 'system', 'icon' => 'FileKey', 'tone' => 'danger',
            'label' => 'Prova de envelope com falha', 'description' => 'O carimbo do tempo ou o selo de um envelope concluído falhou de vez (sem mais tentativas). Junta as falhas enquanto o aviso não é lido.'],
        'platform.security' => ['category' => 'platform', 'audience' => 'team', 'module' => 'system', 'icon' => 'TriangleAlert', 'tone' => 'danger', 'locked' => true,
            'label' => 'Segurança e recuperação', 'description' => 'Falhas de acesso repetidas, novas permissões administrativas, entradas no servidor pela CLI e falhas nas proteções da VPS.'],
        'platform.jobs_failed' => ['category' => 'platform', 'audience' => 'team', 'module' => 'system', 'icon' => 'TriangleAlert', 'tone' => 'danger',
            'label' => 'Jobs com falha na fila', 'description' => 'Tarefas da fila que falharam (e-mails, mensagens, webhooks...). Um aviso só, atualizado enquanto não é lido.'],
    ];

    /** Na lista de quem falta, o próprio remetente aparece como "você". */
    public const YOU = 'você';

    protected const MONTHS = ['janeiro', 'fevereiro', 'março', 'abril', 'maio', 'junho', 'julho', 'agosto', 'setembro', 'outubro', 'novembro', 'dezembro'];

    /** @return array{category: string, label: string, description: string, icon: string, tone: string, audience: string, silent: bool, email: bool, locked: bool, module: string|null} */
    public static function definition(string $type): array
    {
        $d = self::TYPES[$type] ?? throw new \InvalidArgumentException("Tipo de notificação desconhecido: {$type}");

        return $d + ['silent' => false, 'email' => false, 'locked' => false, 'module' => null];
    }

    /** O tipo vale para esta pessoa (papel na conta, Superadmin e módulos do painel)? */
    public static function relevant(User $user, string $type): bool
    {
        $d = self::definition($type);

        return match ($d['audience']) {
            'sender' => $user->canSend(),
            'recipient' => true,
            'user' => ! $user->is_superadmin,
            'admin' => $user->role === 'admin',
            'team' => (bool) $user->is_superadmin && (! $d['module'] || feature('superadmin.'.$d['module'], $user)),
            default => false,
        };
    }

    /** @return list<string> tipos que valem para a pessoa, na ordem do catálogo */
    public static function typesFor(User $user): array
    {
        return array_values(array_filter(array_keys(self::TYPES), fn ($t) => self::relevant($user, $t)));
    }

    /** @return list<string> categorias com algum tipo para a pessoa */
    public static function categoriesFor(User $user): array
    {
        $types = self::typesFor($user);

        return array_values(array_filter(array_keys(self::CATEGORIES), fn ($c) => collect($types)->contains(fn ($t) => self::TYPES[$t]['category'] === $c)));
    }

    /** Preferência da pessoa (o que ela mudou; senão, ligado). Avisos obrigatórios ficam sempre ligados no app. */
    public static function wants(User $user, string $type, string $channel = 'app'): bool
    {
        $d = self::definition($type);
        if ($channel === 'email' && ! $d['email']) {
            return false;
        }
        if ($channel === 'app' && $d['locked']) {
            return true;
        }
        $value = data_get($user->notification_preferences ?? [], $channel.'.'.str_replace('.', ':', $type));

        return $value === null ? true : (bool) $value;
    }

    /** Para o Notifier: o remetente quer este e-mail? (sem usuário, como antes: envia). */
    public static function emailEnabled(?User $user, string $type): bool
    {
        return ! $user || self::wants($user, $type, 'email');
    }

    /**
     * Grava as preferências recebidas da tela (só as diferentes do padrão, que é ligado).
     *
     * @param  array<string, array<string, bool>>  $input  canal → tipo → ligado
     * @return array<string, array<string, bool>>
     */
    public static function normalizePreferences(User $user, array $input): array
    {
        $out = [];
        foreach (self::typesFor($user) as $type) {
            $d = self::definition($type);
            foreach (self::CHANNELS as $channel) {
                if (($channel === 'email' && ! $d['email']) || ($channel === 'app' && $d['locked'])) {
                    continue;
                }
                $value = $input[$channel][$type] ?? null;
                if ($value !== null && ! filter_var($value, FILTER_VALIDATE_BOOL)) {
                    $out[$channel][str_replace('.', ':', $type)] = false;
                }
            }
        }

        return $out;
    }

    // ---------------------------------------------------------------- apresentação

    /** @return array<string, mixed> o aviso como a tela mostra (texto sem HTML: o realce do nome é feito no front) */
    public static function present(UserNotification $n): array
    {
        $d = self::TYPES[$n->type] ?? ['category' => $n->category, 'icon' => 'Info', 'tone' => 'neutral'];
        $text = self::text($n->type, $n->data ?? [], $n->subject_id);

        return [
            'id' => $n->id,
            'type' => $n->type,
            'category' => $n->category,
            'category_label' => self::CATEGORIES[$n->category]['short'] ?? null,
            'icon' => $text['icon'] ?? $d['icon'],
            'tone' => $text['tone'] ?? $d['tone'],
            'actor' => $text['actor'] ?? null,
            'title' => $text['title'],
            'body' => $text['body'] ?? null,
            'url' => $text['url'] ?? null,
            'external' => isset($text['url']) && ! str_starts_with($text['url'], '/'),
            'count' => max(1, (int) ($n->data['count'] ?? 1)),
            'read' => $n->read_at !== null,
            'seen' => $n->seen_at !== null,
            // Só pela compatibilidade com os apps do celular já publicados: não existe mais arquivar.
            'archived' => false,
            'created_at' => $n->created_at?->toIso8601String(),
        ];
    }

    /**
     * @param  array<string, mixed>  $v
     * @return array{title: string, actor?: string|null, body?: string|null, url?: string|null, icon?: string, tone?: string}
     */
    protected static function text(string $type, array $v, ?string $subjectId): array
    {
        $doc = '“'.self::clip((string) ($v['envelope'] ?? '') ?: 'Sem assunto', 90).'”';
        $envelopeUrl = $subjectId ? self::path('envelopes.show', $subjectId) : null;
        $actors = array_values(array_filter((array) ($v['actors'] ?? (isset($v['actor']) ? [$v['actor']] : []))));
        $many = count($actors) > 1;
        $who = self::people(array_reverse($actors));
        $pending = self::people((array) ($v['pending'] ?? []), 2);
        $asked = $v['asked'] ?? (! empty($v['viewer']) ? 'visualizar' : 'assinar');

        return match ($type) {
            'envelope.action_required' => ! empty($v['self']) ? [
                // O remetente que também assina: a vez dele chegou depois de outra pessoa.
                'title' => "Chegou a sua vez de {$asked} {$doc}",
                'body' => ! empty($v['expires_at']) ? 'Disponível até '.Dates::date((string) $v['expires_at']).'.' : null,
                'url' => $envelopeUrl,
            ] : [
                'actor' => $v['actor'] ?? null,
                'title' => ($v['actor'] ?? 'Alguém').(! empty($v['corrected']) ? " corrigiu {$doc}" : " enviou {$doc}").' para você '.$asked,
                'body' => self::join([
                    ! empty($v['message']) ? 'Mensagem: '.self::sentence(self::clip((string) $v['message'], 140)) : null,
                    ! empty($v['expires_at']) ? 'Disponível até '.Dates::date((string) $v['expires_at']).'.' : null,
                ]),
                'url' => $envelopeUrl,
            ],
            'envelope.viewed' => ['actor' => $who, 'title' => "{$who} ".($many ? 'abriram' : 'abriu')." {$doc}", 'url' => $envelopeUrl],
            'envelope.signed' => [
                'actor' => $who,
                'title' => "{$who} ".(! empty($v['viewer']) ? ($many ? 'concluíram a visualização de' : 'concluiu a visualização de') : ($many ? 'assinaram' : 'assinou'))." {$doc}",
                'body' => self::waiting((array) ($v['pending'] ?? [])),
                'url' => $envelopeUrl,
            ],
            'envelope.completed' => ['title' => "{$doc} foi concluído", 'body' => empty($v['unsigned']) ? 'Todos assinaram. O documento assinado já pode ser baixado.' : 'O documento já pode ser baixado.', 'url' => $envelopeUrl],
            'envelope.declined' => [
                'actor' => $v['actor'] ?? null,
                'title' => ($v['actor'] ?? 'Um destinatário')." recusou {$doc}",
                'body' => 'Motivo: '.self::sentence(self::clip((string) ($v['reason'] ?? '') ?: 'não informado', 160)).' O envelope foi encerrado.',
                'url' => $envelopeUrl,
            ],
            'envelope.expiring' => [
                'title' => "{$doc} expira em ".(Dates::date((string) ($v['expires_at'] ?? '')) ?? 'breve'),
                'body' => self::waiting((array) ($v['pending'] ?? [])),
                'url' => $envelopeUrl,
            ],
            'envelope.expired' => [
                'title' => "{$doc} expirou sem ser concluído",
                'body' => ($pending ? "Não concluíram: {$pending}. " : '').'Para enviar de novo, faça uma cópia do envelope.',
                'url' => $envelopeUrl,
            ],
            'envelope.correction_waiting' => [
                'title' => "A correção de {$doc} ainda não foi enviada",
                'body' => 'Em correção desde '.(Dates::date((string) ($v['since'] ?? '')) ?? '2 dias').'. Até você enviar as correções, ninguém consegue assinar.',
                'url' => $envelopeUrl,
            ],
            'envelope.voided' => [
                'actor' => $v['actor'] ?? null,
                'title' => ($v['actor'] ?? 'Um administrador')." anulou {$doc}",
                'body' => 'Motivo: '.self::sentence(self::clip((string) ($v['reason'] ?? '') ?: 'não informado', 160)),
                'url' => $envelopeUrl,
            ],
            'envelope.delivery_failed' => self::undelivered($v, $doc, $who, $subjectId, $envelopeUrl),
            'envelope.batch_done' => [
                'title' => 'Envio em massa concluído: '.(int) ($v['sent'] ?? 0).' de '.(int) ($v['total'] ?? 0).' '.((int) ($v['total'] ?? 0) === 1 ? 'envelope enviado' : 'envelopes enviados'),
                'body' => (int) ($v['failed'] ?? 0) > 0
                    ? self::clip((string) ($v['name'] ?? ''), 90).': '.(int) $v['failed'].' '.((int) $v['failed'] === 1 ? 'linha não saiu' : 'linhas não saíram').'. Veja o motivo de cada uma.'
                    : self::clip((string) ($v['name'] ?? ''), 90).': todas as linhas saíram.',
                'url' => $subjectId ? self::path('batches.show', $subjectId) : null,
                'tone' => (int) ($v['failed'] ?? 0) > 0 ? 'warning' : 'success',
            ],
            'account.app_connected' => [
                'actor' => $v['by'] ?? null,
                'title' => ($v['by'] ?? 'Um administrador').' conectou o aplicativo '.($v['app'] ?? ''),
                'body' => 'Ele age em nome de quem autorizou, só com as permissões aceitas. Para tirar o acesso, use Desconectar.',
                'url' => self::path('settings.api', ['tab' => 'aplicativos']),
            ],
            'account.webhook_failed' => [
                'title' => 'Um evento não chegou a '.($v['host'] ?? 'um webhook'),
                'body' => 'O '.($v['event'] ?? 'evento').' não foi recebido em 6 horas de tentativas. '.self::sentence((string) ($v['error'] ?? 'Sem resposta do servidor')).' Os próximos eventos continuam saindo.',
                'url' => self::path('settings.api', ['tab' => 'webhooks']),
            ],
            'account.link_blocked' => [
                'title' => 'O link '.($v['link'] ?? 'curto').' foi bloqueado',
                'body' => (($v['by'] ?? null) === ShortUrl::TEAM
                    ? 'A nossa equipe o bloqueou, por denúncia ou por ir contra os Termos de uso, e ele não abre mais.'
                    : 'O Google aponta '.($v['host'] ?? 'o destino').' como perigoso, por golpe ou vírus, e o link não abre mais.').' Se for engano, fale com o suporte.',
                'url' => self::path('links.index'),
            ],
            'account.app_disconnected' => [
                'actor' => $v['by'] ?? null,
                'title' => 'O aplicativo '.($v['app'] ?? '').' foi desconectado',
                'body' => match ($v['reason'] ?? null) {
                    'admin' => ($v['by'] ?? 'Um administrador').' desconectou. Ele não acessa mais a conta.',
                    'client' => 'O próprio aplicativo desfez a conexão. Para voltar a usá-lo, conecte de novo por ele.',
                    'user' => 'Quem autorizou deixou de ser administrador da conta. Um administrador precisa conectar de novo.',
                    default => 'Por segurança, o ODSign desfez a conexão (um acesso repetido foi recusado). Conecte de novo pelo aplicativo.',
                },
                'url' => self::path('settings.api', ['tab' => 'aplicativos']),
            ],
            'account.legal_changed' => [
                'title' => 'Mudança na Política de privacidade',
                'body' => $v['summary'] ?? null,
                'url' => app(SignupService::class)->privacyUrl(),
            ],
            'plan.limit_warning' => [
                'title' => 'A conta usou '.($v['used'] ?? 0).' de '.($v['limit'] ?? 0).' envelopes de '.self::month($v['month'] ?? null),
                'body' => (($left = max(0, (int) ($v['limit'] ?? 0) - (int) ($v['used'] ?? 0))) === 1 ? 'Falta 1 envio' : "Faltam {$left} envios").' neste mês. '.match ($v['next'] ?? null) {
                    'overage' => 'Depois deles, cada envelope custa '.self::money($v['price'] ?? 0).', na fatura do excedente.',
                    'cap' => 'Este é o limite das contas novas, que sai quando a primeira fatura é paga.',
                    'offer' => 'Para continuar enviando, ative o Pague pelo uso, sem mensalidade, ou veja os planos.',
                    default => 'Para enviar mais, veja os planos.',
                },
                'url' => self::path('settings.plan'),
            ],
            'plan.limit_reached' => [
                'title' => 'A conta atingiu o limite de '.($v['limit'] ?? 0).' envelopes de '.self::month($v['month'] ?? null),
                'body' => ($v['next'] ?? null) === 'overage' ? 'Os envios continuam: cada envelope a mais custa '.self::money($v['price'] ?? 0).', na fatura do excedente.'
                    : 'Novos envios voltam no dia 1º de '.self::month($v['month'] ?? null, 1).match ($v['next'] ?? null) {
                        'cap' => ' ou quando a primeira fatura for paga: é o limite das contas novas.',
                        'offer' => ' ou na hora, com o Pague pelo uso ou um plano maior.',
                        default => ' ou na hora com um plano maior.',
                    },
                'url' => self::path('settings.plan'),
            ],
            'plan.channel_quota' => [
                'title' => 'A cota de '.self::channel($v['channel'] ?? '').' do plano acabou em '.self::month($v['month'] ?? null),
                'body' => 'Convites e lembretes pelo '.self::channel($v['channel'] ?? '').' não saem até o dia 1º de '.self::month($v['month'] ?? null, 1).'. Use o e-mail como forma de envio ou contrate um plano maior.',
                'url' => self::path('settings.plan'),
            ],
            'billing.plan_activated' => [
                'title' => 'Plano '.($v['plan'] ?? '').' ativado',
                'body' => match (true) {
                    ! empty($v['until']) => 'O pagamento do pedido cancelado foi confirmado, e o plano vale até '.Dates::date((string) $v['until']).', sem renovação. Para continuar com ele, use Desfazer cancelamento em Plano e cobrança.',
                    ! empty($v['scheduled']) => 'A mudança que a conta marcou começou hoje, com os limites do novo plano.',
                    default => 'O pagamento foi confirmado e os novos limites já valem para a conta.',
                },
                'url' => self::path('settings.plan'),
            ],
            'billing.payment_confirmed' => ['title' => 'Pagamento de '.self::money($v['value'] ?? 0).' confirmado', 'body' => self::clip((string) ($v['description'] ?? ''), 140) ?: null, 'url' => self::path('settings.plan')],
            'billing.usage_declined' => [
                'title' => 'O cartão não foi aceito na fatura de '.self::month($v['month'] ?? null).', de '.self::money($v['total'] ?? 0),
                'body' => (! empty($v['next']) ? 'Vamos tentar de novo em '.Dates::date((string) $v['next']).'. ' : '').'Você pode trocar o cartão ou pagar com Pix.',
                'url' => self::path('settings.plan'),
            ],
            'billing.usage_prices' => [
                'title' => (($v['kind'] ?? null) === 'overage' ? 'O preço do excedente muda em ' : 'Os preços do Pague pelo uso mudam em ').(Dates::date((string) ($v['starts_on'] ?? '')) ?? '—'),
                'body' => 'Os envelopes enviados antes dessa data seguem pelos preços de hoje. Veja os novos em Plano e cobrança.',
                'url' => self::path('settings.plan'),
            ],
            'billing.payment_overdue' => [
                'title' => 'A cobrança de '.self::money($v['value'] ?? 0).' venceu em '.(Dates::date((string) ($v['due_date'] ?? '')) ?? '—'),
                'body' => match (true) {
                    ! empty($v['paused']) => 'O envio de envelopes está parado e volta assim que ela for paga. Os documentos continuam disponíveis.',
                    ! empty($v['until']) => 'Pague até '.Dates::date((string) $v['until']).': no dia seguinte, o envio de envelopes para. Os documentos continuam disponíveis.',
                    default => 'Pague para continuar enviando: depois de alguns dias em atraso, o envio de envelopes para.',
                },
                'url' => self::path('settings.plan'),
            ],
            'billing.trial_ending' => [
                'title' => 'Seu teste grátis do plano '.($v['plan'] ?? '').' vai até '.(Dates::date((string) ($v['until'] ?? '')) ?? '—'),
                'body' => 'Assine para continuar com os recursos do plano sem interrupção. '.(! empty($v['fallback']) ? 'Sem assinatura, a conta volta ao plano '.$v['fallback'].'.' : 'Sem assinatura, o envio de envelopes para até contratar um plano.'),
                'url' => self::path('settings.plan'),
            ],
            'billing.free_ending' => [
                'title' => 'Seus dias grátis vão até '.(Dates::date((string) ($v['until'] ?? '')) ?? '—'),
                'body' => 'O plano '.($v['plan'] ?? 'gratuito').' não é renovado. Contrate um plano para continuar: sem ele, o envio de envelopes para no dia seguinte.',
                'url' => self::path('settings.plan'),
            ],
            'billing.free_ended' => [
                'title' => 'Seus dias grátis terminaram',
                'body' => 'O envio de envelopes está parado. Para voltar a enviar, contrate um plano em Plano e cobrança. Os documentos continuam disponíveis.',
                'url' => self::path('settings.plan'),
            ],
            'billing.plan_canceled' => [
                'actor' => $v['by'] ?? null,
                'title' => 'O plano '.($v['plan'] ?? '').' foi cancelado',
                'body' => (! empty($v['by']) ? $v['by'].' cancelou. ' : '').(! empty($v['usage']) ? 'O que já foi usado sai na fatura do dia 1º.'
                    : 'A cobrança recorrente já foi cancelada e a conta continua com o plano até '.(Dates::date((string) ($v['until'] ?? '')) ?? '—').'.'),
                'url' => self::path('settings.plan'),
            ],
            'billing.plan_resumed' => [
                'actor' => $v['by'] ?? null,
                'title' => 'A renovação do plano '.($v['plan'] ?? '').' voltou',
                'body' => (! empty($v['by']) ? $v['by'].' desfez o cancelamento. ' : '').'A próxima cobrança vence em '.(Dates::date((string) ($v['due'] ?? '')) ?? '—').(! empty($v['via_link']) ? ' e chega com um link para pagar.' : '.'),
                'url' => self::path('settings.plan'),
            ],
            'billing.plan_ending' => [
                'title' => 'Seu plano '.($v['plan'] ?? '').' vai até '.(Dates::date((string) ($v['until'] ?? '')) ?? '—'),
                'body' => 'O plano foi cancelado e não é renovado. '.(! empty($v['fallback']) ? 'Depois, a conta vai para o plano '.$v['fallback'].'.' : 'Depois, o envio de envelopes para até contratar um plano.').' Para continuar com ele, desfaça o cancelamento em Plano e cobrança.',
                'url' => self::path('settings.plan'),
            ],
            'billing.plan_ended' => [
                'title' => 'O plano '.($v['plan'] ?? '').' terminou',
                'body' => (! empty($v['refunded']) ? 'O pagamento foi estornado' : 'O período pago do plano cancelado acabou').(! empty($v['fallback']) ? ' e a conta foi para o plano '.$v['fallback'].'.' : ', e o envio de envelopes está parado até contratar um plano em Plano e cobrança.'),
                'url' => self::path('settings.plan'),
            ],
            'billing.trial_ended' => [
                'title' => 'O teste grátis do plano '.($v['plan'] ?? '').' terminou',
                'body' => ! empty($v['fallback']) ? 'A conta voltou ao plano '.$v['fallback'].'. Assine o '.($v['plan'] ?? 'plano').' quando quiser em Plano e cobrança.' : 'O envio de envelopes está parado até contratar um plano em Plano e cobrança.',
                'url' => self::path('settings.plan'),
            ],
            'platform.signup' => [
                'actor' => $v['account'] ?? null,
                'title' => 'Nova conta: '.($v['account'] ?? '—'),
                'body' => self::join([$v['name'] ?? null, $v['email'] ?? null, ! empty($v['plan']) ? 'plano '.$v['plan'] : null, ! empty($v['origin']) ? 'origem: '.$v['origin'] : null], ' · '),
                'url' => $subjectId ? self::path('superadmin.accounts.show', $subjectId) : null,
            ],
            'platform.checkout_paid' => [
                'actor' => $v['account'] ?? null,
                'title' => ($v['account'] ?? 'Uma conta').' contratou o plano '.($v['plan'] ?? ''),
                'body' => 'Pagamento confirmado'.(isset($v['value']) ? ': '.self::money($v['value']) : '').(! empty($v['coupon']) ? ', com o cupom '.$v['coupon'] : '').'.',
                'url' => $subjectId ? self::path('superadmin.accounts.show', $subjectId) : null,
            ],
            'platform.payment_review' => [
                'actor' => $v['account'] ?? null,
                'title' => ($v['account'] ?? 'Uma conta').' pagou '.self::money($v['value'] ?? 0).' '.($v['of'] ?? ''),
                'body' => 'O pagamento não mudou nada na conta'.(! empty($v['plan']) ? ', que está no plano '.$v['plan'] : '').'. Devolva o valor no Asaas ou acerte com o cliente.',
                'url' => $subjectId ? self::path('superadmin.accounts.show', ['account' => $subjectId, 'tab' => 'billing']) : null,
            ],
            'platform.usage' => self::usage($v),
            'platform.short_links' => match ($v['problem'] ?? null) {
                'domain' => [
                    'title' => 'O Google aponta '.($v['domain'] ?? 'o domínio curto').' como perigoso',
                    'body' => 'Quem abre um link dele pode ver um aviso no navegador. Desligue os links do app pelo domínio curto em Configurações gerais, ache o link que causou isso em Contas e usuários › Links curtos e peça a revisão no Google Search Console.',
                    'url' => self::path('superadmin.settings.general'),
                ],
                'free' => [
                    'title' => 'Os links grátis do site pararam por hoje',
                    'body' => 'Já foram '.($v['limit'] ?? 'muitos').' em 24 horas, o teto de todos juntos. Veja em Contas e usuários › Links curtos se é muita gente usando ou alguém criando em série. Eles voltam sozinhos.',
                    'url' => self::path('superadmin.short-links.index', ['view' => 'site']),
                ],
                default => [
                    'actor' => $v['account'] ?? null,
                    'title' => 'O link '.($v['link'] ?? 'curto').(isset($v['account']) ? ' de '.$v['account'].' foi bloqueado' : ', criado no site, foi bloqueado'),
                    'body' => 'O Google aponta '.($v['host'] ?? 'o destino').' como perigoso. Confira os outros links '.(isset($v['account']) ? 'da conta' : 'criados no site').' em Contas e usuários › Links curtos.',
                    'url' => self::path('superadmin.short-links.index', isset($v['account']) ? [] : ['view' => 'site']),
                ],
            },
            'platform.payment_reversed' => [
                'actor' => $v['account'] ?? null,
                'title' => match ($v['kind'] ?? null) {
                    'disputed' => ($v['account'] ?? 'Uma conta').' contestou no cartão o pagamento de '.self::money($v['value'] ?? 0),
                    'partial' => 'Parte do pagamento de '.self::money($v['value'] ?? 0).' de '.($v['account'] ?? 'uma conta').' foi estornada',
                    default => 'O pagamento de '.self::money($v['value'] ?? 0).' de '.($v['account'] ?? 'uma conta').' foi estornado',
                },
                'body' => match (true) {
                    ($v['kind'] ?? null) === 'disputed' => 'O plano continua valendo. Responda à contestação no Asaas, dentro do prazo, ou acerte com o cliente.',
                    ($v['kind'] ?? null) === 'partial' => 'O plano continua valendo.',
                    ! empty($v['ended']) => 'O plano '.$v['ended'].' terminou, e a cobrança recorrente foi cancelada. Para manter o plano mesmo assim, dê uma cortesia em Cobranças.',
                    default => 'O estorno não mudou o plano da conta.',
                },
                'url' => $subjectId ? self::path('superadmin.accounts.show', ['account' => $subjectId, 'tab' => 'billing']) : null,
            ],
            'platform.coupon_exhausted' => [
                'title' => 'O cupom '.($v['coupon'] ?? '').' esgotou',
                'body' => ((int) ($v['limit'] ?? 0) === 1 ? 'O único uso do limite foi confirmado' : 'Os '.(int) ($v['limit'] ?? 0).' usos do limite foram confirmados')
                    .'; ele não vale mais para novas contratações. Para continuar, aumente o limite em Planos › Cupons.',
                'url' => self::path('superadmin.coupons.index'),
            ],
            'platform.plan_canceled' => [
                'actor' => $v['account'] ?? null,
                'title' => ($v['account'] ?? 'Uma conta').' cancelou o plano '.($v['plan'] ?? ''),
                'body' => 'A renovação foi cancelada; o plano segue até '.(Dates::date((string) ($v['until'] ?? '')) ?? '—').'.',
                'url' => $subjectId ? self::path('superadmin.accounts.show', $subjectId) : null,
            ],
            'platform.plan_resumed' => [
                'actor' => $v['account'] ?? null,
                'title' => ($v['account'] ?? 'Uma conta').' desfez o cancelamento do plano '.($v['plan'] ?? ''),
                'body' => 'A renovação voltou; próxima cobrança em '.(Dates::date((string) ($v['due'] ?? '')) ?? '—').'.',
                'url' => $subjectId ? self::path('superadmin.accounts.show', $subjectId) : null,
            ],
            'platform.account_suspended' => [
                'actor' => $v['account'] ?? null,
                'title' => ($v['account'] ?? 'Uma conta').' está com os envios parados por inadimplência',
                'body' => 'Eles voltam sozinhos quando as cobranças vencidas forem pagas.',
                'url' => $subjectId ? self::path('superadmin.accounts.show', $subjectId) : null,
            ],
            'platform.asaas' => self::asaas($v),
            'platform.account_deletion' => [
                'actor' => $v['actor'] ?? null,
                'title' => ($v['actor'] ?? 'Um usuário').' pediu pelo app a exclusão da conta',
                'body' => self::join([$v['email'] ?? null, $v['account'] ?? null, ! empty($v['reason']) ? '“'.self::clip((string) $v['reason'], 140).'”' : null], ' · '),
                'url' => ! empty($v['account_id']) ? self::path('superadmin.accounts.show', $v['account_id']) : null,
            ],
            'platform.contact' => [
                'actor' => $v['actor'] ?? null,
                'title' => ($v['actor'] ?? 'Alguém').' escreveu pelo Fale conosco: '.($v['subject'] ?? 'mensagem'),
                'body' => self::join([$v['email'] ?? null, ! empty($v['text']) ? '“'.self::clip((string) $v['text'], 140).'”' : null], ' · '),
                'url' => ! empty($v['email']) ? 'mailto:'.rawurlencode((string) $v['email']).'?subject='.rawurlencode('Re: '.($v['subject'] ?? 'Fale conosco')) : null,
            ],
            'platform.sms_paused' => [
                'title' => 'SMS: '.($v['provider'] ?? 'provedor').' pausado',
                'body' => self::clip((string) ($v['reason'] ?? ''), 160) ?: 'Os envios seguem pelo próximo provedor da ordem.',
                'url' => self::path('superadmin.sms.index'),
            ],
            'platform.whatsapp_template' => ! empty($v['category']) ? self::templateCategory($v) : [
                'title' => 'Modelo de WhatsApp “'.($v['name'] ?? '').'” '.mb_strtolower((string) ($v['status_label'] ?? 'alterado')),
                'body' => self::join([! empty($v['reason']) ? 'Motivo: '.self::sentence(self::clip((string) $v['reason'], 140)) : null, 'As ações que usam este modelo deixam de enviar até ele ser aprovado de novo.']),
                'url' => self::path('superadmin.whatsapp.index', ['tab' => 'templates']),
            ],
            'platform.whatsapp_quality' => [
                'title' => 'A qualidade do WhatsApp '.($v['number'] ?? '').' caiu para '.self::quality($v['to'] ?? null),
                'body' => self::join([
                    'Estava '.self::quality($v['from'] ?? null).' na Meta.',
                    ! empty($v['sender']) ? 'É o número que envia códigos, convites e avisos de todas as contas.' : null,
                    ($v['to'] ?? null) === 'RED'
                        ? 'Com a qualidade baixa, a Meta pode limitar os envios deste número: reveja os modelos e as mensagens que as pessoas bloqueiam ou denunciam.'
                        : 'Mensagens bloqueadas ou denunciadas derrubam a qualidade: reveja os modelos antes que ela caia para baixa.',
                ]),
                'url' => self::path('superadmin.whatsapp.index'),
                'tone' => ($v['to'] ?? null) === 'RED' ? 'danger' : 'warning',
            ],
            'platform.whatsapp_qr' => [
                'title' => 'WhatsApp por QR Code com problema',
                'body' => self::clip((string) ($v['text'] ?? ''), 300),
                'url' => self::path('superadmin.whatsapp.index', ['tab' => 'conexao']),
            ],
            'platform.seal_expiring' => [
                'title' => 'O certificado do selo vence em '.(Dates::date((string) ($v['not_after'] ?? '')) ?? '—'),
                'body' => self::join([! empty($v['subject']) ? 'Certificado de '.$v['subject'].'.' : null, 'Instale o novo certificado em Integrações › Selo ICP-Brasil antes do vencimento.']),
                'url' => self::path('superadmin.integrations.index', ['tab' => 'icp_seal']),
            ],
            'platform.release_finished' => [
                'title' => ($v['status'] ?? '') === 'success' ? 'Versão '.($v['version'] ?? '').' publicada' : 'A troca para a versão '.($v['version'] ?? '').' falhou',
                'body' => ($v['status'] ?? '') === 'success' ? 'A nova versão já está no ar.' : 'O app segue na versão anterior. Veja o log da troca em Painel › Versões.',
                'url' => self::path('superadmin.system.dashboard'),
                'tone' => ($v['status'] ?? '') === 'success' ? 'success' : 'danger',
            ],
            'platform.proof_failed' => [
                'title' => (int) ($v['count'] ?? 1) > 1 ? (int) $v['count'].' provas de envelopes falharam' : 'O '.($v['kind'] ?? 'carimbo do tempo').' de um envelope falhou',
                'body' => self::join([
                    ! empty($v['account']) ? 'Última: '.$v['account'].(! empty($v['error']) ? ' — '.self::sentence(self::clip((string) $v['error'], 140)) : '.') : null,
                    // O documento já concluído nunca muda: sem o selo na conclusão, ele fica sem.
                    ! empty($v['final']) ? 'O documento saiu sem ele e não muda mais. Confira o certificado do selo.' : 'Reemita no Painel.',
                ]),
                'url' => ($url = self::path('superadmin.system.dashboard')) ? $url.'#provas' : null,
            ],
            'platform.security' => [
                'title' => ($v['event'] ?? '') === 'boot_ok' ? 'Verificação da VPS concluída' : 'Alerta de segurança',
                'body' => self::join([
                    PlatformAlerts::SECURITY_EVENTS[$v['event'] ?? ''] ?? 'Confira a segurança do serviço.',
                    ! empty($v['user_id']) ? 'Usuário #'.(int) $v['user_id'].'.' : null,
                ]),
                // A CLI: quem e quando estão nas Atividades.
                'url' => self::path(str_starts_with($v['event'] ?? '', 'cli') ? 'superadmin.activity' : 'superadmin.system.dashboard'),
            ],
            'platform.jobs_failed' => [
                'title' => (int) ($v['total'] ?? 1) === 1 ? '1 job com falha na fila' : (int) ($v['total'] ?? 0).' jobs com falha na fila',
                'body' => self::join([
                    ! empty($v['job']) ? 'Último: '.$v['job'].(! empty($v['queue']) ? ' (fila '.$v['queue'].')' : '').'.' : null,
                    'Reprocesse ou descarte no Painel.',
                ]),
                'url' => ($url = self::path('superadmin.system.dashboard')) ? $url.'#jobs' : null,
            ],
            default => ['title' => 'Notificação'],
        };
    }

    /**
     * Modelo do WhatsApp que a Meta mudou de categoria ou, com "before", avisou que vai mudar ou recusar.
     *
     * @param  array<string, mixed>  $v
     * @return array{title: string, body: string, url: string|null, tone: string}
     */
    protected static function templateCategory(array $v): array
    {
        $category = WhatsappTemplate::CATEGORY_LABELS[$v['category']] ?? $v['category'];
        $model = 'o modelo de WhatsApp “'.($v['name'] ?? '').'”';
        $url = self::path('superadmin.whatsapp.index', ['tab' => 'templates']);

        return ! empty($v['before']) ? [
            'title' => 'A Meta vai '.($v['category'] === 'AUTHENTICATION' ? 'recusar ou ' : '')."reclassificar {$model}",
            'body' => "Para ela, o texto é da categoria {$category}. Mude o texto antes".(! empty($v['at']) ? ' de '.Dates::dateTime((string) $v['at']) : '').', para as ações que usam o modelo não pararem.',
            'url' => $url,
            'tone' => 'warning',
        ] : [
            'title' => "A Meta reclassificou {$model}",
            'body' => "Agora ele é da categoria {$category}. Confira as ações que usam o modelo.",
            'url' => $url,
            'tone' => 'warning',
        ];
    }

    /** Caminho relativo da rota (o front navega pelo Inertia); rota que não existe mais vira aviso sem link. */
    protected static function path(string $name, mixed $parameters = []): ?string
    {
        try {
            return route($name, $parameters, false);
        } catch (\Throwable) {
            return null;
        }
    }

    /** Por que um aviso não chegou (EnvelopeAlerts::problem) e o que o remetente faz. */
    protected const PROBLEMS = [
        'quota' => ['a cota do mês acabou.', 'Corrija a forma de envio para e-mail ou fale com o administrador da conta.'],
        'address' => ['o endereço foi recusado.', 'Confira o e-mail e corrija o destinatário no envelope.'],
        'number' => ['este número não recebe mensagens.', 'Confira o celular e corrija o destinatário no envelope.'],
        'opt_out' => ['a pessoa pediu para não receber mensagens.', 'Corrija a forma de envio ou copie o link de assinatura no envelope e mande a ela.'],
        'undelivered' => ['a mensagem não foi entregue a este número.', 'Confira o celular. Se estiver certo, corrija a forma de envio ou copie o link de assinatura no envelope.'],
        'unconfirmed' => ['não recebemos a confirmação do envio.', 'Se a pessoa não recebeu, reenvie pelo envelope.'],
        'service' => ['não conseguimos enviar agora.', 'Reenvie mais tarde, corrija a forma de envio ou copie o link de assinatura no envelope.'],
    ];

    /**
     * Convite, lembrete ou documento concluído que não chegou, ou que ainda espera para sair (waiting).
     *
     * @param  array<string, mixed>  $v
     * @return array{title: string, actor?: string|null, body: string, url: string|null}
     */
    protected static function undelivered(array $v, string $doc, string $who, ?string $subjectId, ?string $envelopeUrl): array
    {
        $action = (string) ($v['action'] ?? '');
        $who = $who ?: 'um destinatário';
        // Avisos gravados antes de 22/12/2026 só diziam se era a cota.
        $problem = $v['problem'] ?? (empty($v['quota']) ? 'service' : 'quota');
        if ($problem === 'waiting') {
            $stopped = self::stopped($v['channel'] ?? '', ! empty($v['bulk']));

            return ! empty($v['batch'])
                ? ['title' => 'Os convites do envio em massa “'.self::clip((string) $v['batch'], 90).'” ainda não saíram', 'body' => $stopped, 'url' => $subjectId ? self::path('batches.show', $subjectId) : null]
                : ['title' => ($action === 'signing_reminder' ? 'O lembrete' : 'O convite')." de {$doc} ainda não saiu para {$who}",
                    'body' => $stopped.' Se tiver pressa, corrija a forma de envio ou copie o link de assinatura no envelope.', 'url' => $envelopeUrl];
        }
        $done = in_array($action, QueuedNotices::DONE, true);
        [$why, $do] = self::PROBLEMS[$problem] ?? self::PROBLEMS['service'];

        return [
            'actor' => $v['actor'] ?? null,
            'title' => ($done ? "O documento concluído {$doc}" : ($action === 'signing_reminder' ? 'O lembrete' : 'O convite')." de {$doc}").($problem === 'unconfirmed' ? ' pode não ter chegado a ' : ' não chegou a ').$who,
            'body' => 'Por '.self::channel($v['channel'] ?? '').": {$why} ".($done ? 'Baixe o documento no envelope e mande a essa pessoa.' : $do),
            'url' => $envelopeUrl,
        ];
    }

    /**
     * Cobrança pelo Asaas com problema (PlatformAlerts::asaas): o que parou e o que a equipe faz.
     *
     * @param  array<string, mixed>  $v
     * @return array{actor: string|null, title: string, body: string, url: string|null}
     */
    protected static function asaas(array $v): array
    {
        $many = (int) ($v['total'] ?? 1) > 1;
        $account = $many ? null : ($v['account'] ?? null);
        $status = $v['status'] ?? null;
        [$title, $body] = match ($v['problem'] ?? null) {
            'webhook' => ['O Asaas não consegue avisar os pagamentos', 'Um aviso de pagamento foi recusado: '.(! empty($v['off'])
                ? 'a integração está desligada ou sem o token do webhook, e nenhum pagamento entra. Depois de ligar, reative a fila de webhooks no painel do Asaas se ela tiver parado.'
                : 'o token do webhook daqui é diferente do que está no Asaas. Deixe os dois iguais e, no painel do Asaas, reative a fila de webhooks se ela tiver parado.')],
            'unconfirmed' => [
                $many ? (int) $v['total'].' contas em atraso sem confirmação do Asaas' : ($account ?? 'Uma conta').' está em atraso, e o Asaas não confirma',
                'Desde '.(Dates::date((string) ($v['since'] ?? '')) ?? '—').' não dá para saber se '.($many ? 'elas pagaram, e nada muda nelas' : 'a conta pagou, e nada muda nela').' até ele responder. '.match (true) {
                    $status === null => 'A integração está desligada: ligue em Integrações › Asaas.',
                    in_array($status, [401, 403], true) => 'A chave da API foi recusada: confira em Integrações › Asaas.',
                    $status === 404 => 'A cobrança não existe lá: se ela não é devida, cancele em Cobranças.',
                    default => 'Ele não está respondendo: use Testar conexão em Integrações › Asaas.',
                },
            ],
            'cancel' => [($account ?? 'Uma conta').' tentou cancelar o plano, e o Asaas não respondeu', 'A tela pediu para tentar de novo, mas a renovação pode ter parado lá. Confira a assinatura no painel do Asaas: inativa, ela não cobra mais, e o plano segue valendo aqui.'],
            'removals' => ['Cancelamentos esperando o Asaas', 'A integração está desligada, e o que foi cancelado aqui continua cobrando lá. Ligue em Integrações › Asaas: os cancelamentos saem sozinhos em até uma hora.'],
            default => ['Cobrança pelo Asaas com problema', 'Confira em Integrações › Asaas.'],
        };

        return ['actor' => $account, 'title' => $title, 'body' => $body, 'url' => self::path('superadmin.integrations.index', ['tab' => 'asaas'])];
    }

    /** O canal parado, com o aviso esperando na fila (os de um envio em massa pelo QR Code esperam bem mais: SendWhatsAppQrMessage). */
    protected static function stopped(string $channel, bool $bulk = false): string
    {
        return 'O envio por '.self::channel($channel).' está parado. '.($bulk ? 'Os convites saem sozinhos, aos poucos, quando ele voltar.' : 'A mensagem sai sozinha se ele voltar em até '.SendWhatsAppQrMessage::WAIT_HOURS.' horas.');
    }

    /**
     * Resposta de Lembrar e de Reenviar quando o canal não envia agora: a quem o aviso não chegou, por quê e o que fazer, como no
     * sino.
     *
     * @param  array<string, array<string, list<string>>>  $held  canal => motivo (QueuedNotices::obstacle) => nomes
     * @param  string|null  $resent  o assunto, quando o convite saiu para mais alguém
     */
    public static function held(array $held, bool $reminder = false, ?string $resent = null): string
    {
        $out = [];
        foreach ($held as $channel => $problems) {
            foreach ($problems as $problem => $names) {
                $start = $resent !== null && ! $out ? "\"{$resent}\" foi reenviado, mas" : ($reminder ? 'O lembrete' : 'O convite');
                $out[] = $start.($problem === 'waiting' ? ' ainda' : '').' não saiu para '.self::people($names, 2).'. '
                    .($problem === 'waiting' ? self::stopped($channel) : 'Por '.self::channel($channel).': '.implode(' ', self::PROBLEMS[$problem]));
            }
        }

        return implode(' ', $out);
    }

    /** "Ana", "Ana e João", "Ana, João e mais 2 pessoas". */
    public static function people(array $names, int $show = 1): string
    {
        $names = array_values(array_unique(array_filter(array_map(fn ($n) => trim((string) $n), $names))));
        $count = count($names);
        if ($count === 0) {
            return '';
        }
        if ($count === 1) {
            return $names[0];
        }
        if ($count === 2) {
            return $names[0].' e '.$names[1];
        }
        $rest = $count - $show;

        return implode(', ', array_slice($names, 0, $show)).' e mais '.$rest.' '.($rest === 1 ? 'pessoa' : 'pessoas');
    }

    /** "Aguardando Ana." / "Aguardando você e Ana." / "Agora é a sua vez." (o remetente na lista vira "você"). */
    protected static function waiting(array $pending): ?string
    {
        $names = array_values(array_unique(array_filter(array_map(fn ($n) => trim((string) $n), $pending))));
        if (! $names) {
            return null;
        }
        if ($names === [self::YOU]) {
            return 'Agora é a sua vez.';
        }
        // "você" primeiro: o que a pessoa precisa fazer vem antes.
        usort($names, fn ($a, $b) => ($b === self::YOU) <=> ($a === self::YOU));

        return 'Aguardando '.self::people($names, 2).'.';
    }

    /** Frase com um ponto final só (o motivo digitado pode já terminar com ponto). */
    protected static function sentence(string $text): string
    {
        $text = rtrim($text);

        return preg_match('/[.!?…]$/u', $text) ? $text : $text.'.';
    }

    /** Classificação de qualidade da Meta como as telas mostram (alta, média, baixa). */
    protected static function quality(?string $rating): string
    {
        return match (strtoupper((string) $rating)) {
            'GREEN' => 'alta',
            'YELLOW' => 'média',
            'RED' => 'baixa',
            default => 'sem avaliação',
        };
    }

    protected static function channel(string $channel): string
    {
        return ['sms' => 'SMS', 'email' => 'e-mail'][$channel] ?? 'WhatsApp';
    }

    /** Nome do mês de "aaaa-mm" (+ $add meses). */
    /** @param  array<string, mixed>  $v @return array{title: string, body: string, url: string|null, actor?: string|null} */
    protected static function usage(array $v): array
    {
        $account = $v['account'] ?? 'Uma conta';
        $invoice = 'a fatura de '.self::month($v['month'] ?? null).', de '.self::money($v['total'] ?? 0);
        [$title, $body] = match ($v['problem'] ?? null) {
            'close' => ['O fechamento do Pague pelo uso falhou em '.(int) ($v['total'] ?? 0).' conta(s)', 'As outras foram fechadas. As que falharam são tentadas de novo amanhã às 0h05: veja o motivo nos registros do servidor.'],
            'mismatch' => ["{$account}: a fatura não confere com os envios", 'Em '.self::month($v['month'] ?? null).', a conta enviou '.(int) ($v['sent'] ?? 0).' envelopes e tem '.(int) ($v['recorded'] ?? 0).' registrados para cobrar. A fatura saiu pelos registrados.'],
            'off' => ['Faturas do uso esperando o Asaas', 'A integração está desligada, e nenhuma fatura é cobrada. Ligue em Integrações › Asaas: elas saem sozinhas em até uma hora.'],
            'refused' => ["O Asaas não aceitou {$invoice}, da conta {$account}", self::sentence(self::clip((string) ($v['error'] ?? '') ?: 'Sem o motivo', 180)).' Uma nova tentativa sai em 6 horas.'],
            'unanswered' => ["O Asaas não responde sobre {$invoice}, da conta {$account}", 'Nada é cobrado em dobro: a cobrança é conferida antes de cada nova tentativa.'],
            'declined' => ["{$account}: o cartão falhou em todas as tentativas", 'Segue em aberto '.$invoice.'. O cliente foi avisado e pode pagar com Pix ou trocar o cartão.'],
            default => ['Pague pelo uso com problema', 'Confira em Cobranças.'],
        };

        return ['actor' => $v['account'] ?? null, 'title' => $title, 'body' => $body, 'url' => self::path('superadmin.billing.index')];
    }

    protected static function month(?string $ym, int $add = 0): string
    {
        try {
            $d = Carbon::createFromFormat('!Y-m', (string) $ym)->addMonthsNoOverflow($add);
        } catch (\Throwable) {
            $d = now()->addMonthsNoOverflow($add);
        }

        return self::MONTHS[$d->month - 1];
    }

    protected static function money(mixed $value): string
    {
        return 'R$ '.number_format((float) $value, 2, ',', '.');
    }

    protected static function clip(string $text, int $max): string
    {
        $text = trim(preg_replace('/\s+/u', ' ', $text) ?? '');

        return mb_strlen($text) > $max ? rtrim(mb_substr($text, 0, $max - 1)).'…' : $text;
    }

    /** @param  array<int, string|null>  $parts */
    protected static function join(array $parts, string $glue = ' '): ?string
    {
        $parts = array_filter($parts, fn ($p) => $p !== null && $p !== '');

        return $parts ? implode($glue, $parts) : null;
    }
}
