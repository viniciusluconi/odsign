<?php

namespace App\Services\Support;

use App\Models\ActivityLog;
use App\Models\Envelope;
use App\Models\EnvelopeProof;
use App\Models\Payment;
use App\Models\Plan;
use App\Models\Recipient;
use App\Models\SmsMessage;
use App\Models\Subscription;
use App\Models\User;
use App\Models\WhatsappMessage;
use App\Services\Auth\PasswordLinks;
use App\Services\Billing\AccountUsage;
use App\Services\Billing\AsaasClient;
use App\Services\Billing\AsaasUncertainException;
use App\Services\Billing\BillingService;
use App\Services\Billing\CouponException;
use App\Services\Billing\PlanCancellation;
use App\Services\Billing\PlanCatalog;
use App\Services\Billing\PlanChange;
use App\Services\EnvelopeService;
use App\Services\FeatureManager;
use App\Services\Proofs\ProofManager;
use App\Support\Dates;
use App\Support\Phone;
use App\Support\TaxId;
use App\Support\Tenant;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use stdClass;

/**
 * Ferramentas do assistente do atendimento no Libredesk (docs/integracoes/atendimento.md). Cada uma age como a pessoa
 * identificada na conversa (AtendeIdentity), na conta dela e com as mesmas regras do app: o que ela não vê ou não pode
 * fazer no app, também não faz por aqui. Plano e cobrança, só o administrador da conta.
 *
 * Ações que mudam plano ou cobrança têm duas etapas: a primeira chamada devolve só a prévia e um código; a segunda, com o
 * mesmo código, faz. O código vale 10 minutos, para esta conversa e estes dados. Fora de propósito: excluir, anular,
 * corrigir envelopes, cupom, estorno, e-mail de login, celular, dados de cartão, senha (só o link para a própria pessoa
 * criar outra), link de assinatura, documentos, fotos e códigos.
 */
class SupportTools
{
    /** Respondem sem identificar a pessoa. */
    public const PUBLIC = ['odsign_planos_disponiveis'];

    /** Ferramentas com dados de envelopes (Dados do Cliente no Acordo): só a partir da data do fim do aviso aos clientes. */
    public const ENVELOPE_TOOLS = ['odsign_buscar_envelopes', 'odsign_ver_envelope', 'odsign_reenviar_convite', 'odsign_reprocessar_prova'];

    /** Intervalo mínimo entre dois reenvios do mesmo envelope, em segundos: cada um pode gastar cota. */
    public const RESEND_COOLDOWN = 600;

    /** Validade da prévia de uma ação em duas etapas. */
    public const PREVIEW_SECONDS = 600;

    protected const STATUSES = ['rascunho' => ['created'], 'em_curso' => ['sent', 'delivered'], 'concluido' => ['completed'], 'recusado' => ['declined'], 'anulado' => ['voided'], 'expirado' => ['expired'], 'correcao' => ['correct']];

    protected const METHODS = ['pix' => 'PIX', 'boleto' => 'BOLETO'];

    /** @return list<array{name: string, title: string, description: string, read_only: bool, parameters: array<string, mixed>}> */
    public static function definitions(): array
    {
        $text = fn (string $description, array $more = []) => ['type' => 'string', 'description' => $description] + $more;
        $tool = fn (string $name, string $title, string $description, bool $readOnly, array $properties = [], array $required = []) => [
            'name' => $name, 'title' => $title, 'description' => $description, 'read_only' => $readOnly,
            'parameters' => ['type' => 'object', 'properties' => $properties === [] ? new stdClass : $properties, 'required' => $required, 'additionalProperties' => false],
        ];
        $envelope = ['envelope_id' => $text('Id do envelope, devolvido por odsign_buscar_envelopes.')];
        $confirm = ['codigo_da_previa' => $text('Deixe vazio na primeira chamada, que devolve a prévia. Depois que a pessoa confirmar a prévia na mensagem mais recente dela, chame de novo com o código que a prévia devolveu.')];

        return [
            $tool('odsign_identificar_pessoa', 'Identificar a pessoa',
                'Manda um código de 6 dígitos ao e-mail que a pessoa usa para entrar no ODSign, para confirmar que a conta é dela. Use quando outra ferramenta responder que a identidade não foi confirmada: peça o e-mail, chame esta ferramenta e depois peça o código que chegou. Nunca peça a senha.',
                false, ['email' => $text('E-mail que a pessoa usa para entrar no ODSign.')], ['email']),
            $tool('odsign_confirmar_codigo', 'Confirmar o código',
                'Confere o código de 6 dígitos que a pessoa recebeu por e-mail. Confirmado, as outras ferramentas passam a agir na conta dela nesta conversa.',
                false, ['codigo' => $text('Código de 6 dígitos, como a pessoa escreveu.')], ['codigo']),
            $tool('odsign_esquecer_identidade', 'Esquecer a identificação',
                'Desliga a conversa da conta confirmada, quando a pessoa pede, diz que a conta não é dela ou quer tratar de outra conta.', false),
            $tool('odsign_planos_disponiveis', 'Planos disponíveis',
                'Planos à venda agora, com o id, o preço por mês, os limites do mês (envelopes, usuários, WhatsApp e SMS) e a descrição. Não precisa identificar a pessoa.', true),
            $tool('odsign_resumo_da_conta', 'Resumo da conta',
                'Quem é a pessoa, o perfil dela (administrador, remetente ou visualizador), a conta, o plano, a situação, o teste grátis, o cancelamento, o uso do mês contra os limites, o pedido de plano aguardando pagamento e as funcionalidades fora do plano. Use primeiro em qualquer assunto da conta: acesso, limite, plano, cobrança, bloqueio ou opção que não aparece.', true),
            $tool('odsign_cobrancas', 'Cobranças',
                'As últimas 12 cobranças da conta, com o id, a descrição, o valor, o vencimento, a situação e o link da fatura das que estão em aberto. Só para o administrador da conta.', true),
            $tool('odsign_segunda_via', 'Segunda via da cobrança',
                'Pix copia e cola, linha digitável do boleto e link da fatura de uma cobrança em aberto (pendente ou vencida). Só para o administrador da conta.',
                true, ['cobranca_id' => $text('Id da cobrança, devolvido por odsign_cobrancas.')], ['cobranca_id']),
            $tool('odsign_enviar_link_de_senha', 'Enviar link para criar nova senha',
                'Manda ao e-mail de login da própria pessoa identificada o link para criar uma nova senha (vale 7 dias e só uma vez). Use quando ela esqueceu a senha ou não consegue entrar. Você nunca vê, define nem informa senhas.', false),
            $tool('odsign_alterar_plano', 'Contratar ou mudar de plano',
                'Contrata ou muda o plano da conta, por Pix ou boleto. O plano novo vale quando a primeira cobrança é paga; até lá, o atual continua. No cartão de crédito, devolve o link da página de pagamento do app, onde a própria pessoa digita o cartão. Duas etapas: a primeira chamada devolve a prévia. Só para o administrador da conta.',
                false, [
                    'plano_id' => $text('Id do plano, devolvido por odsign_planos_disponiveis.'),
                    'forma_de_pagamento' => $text('pix, boleto ou cartao.', ['enum' => ['pix', 'boleto', 'cartao']]),
                ] + $confirm, ['plano_id', 'forma_de_pagamento']),
            $tool('odsign_cancelar_plano', 'Cancelar o plano',
                'Cancela a renovação do plano pago: a cobrança recorrente para e o plano segue até o fim do período pago. Duas etapas: a primeira chamada devolve a prévia (até quando vale e o que acontece depois). Só para o administrador da conta.',
                false, $confirm),
            $tool('odsign_desfazer_cancelamento', 'Desfazer o cancelamento',
                'Desfaz o cancelamento do plano, enquanto ele ainda está em vigor: a renovação volta, com o valor e o vencimento de sempre. Duas etapas: a primeira chamada devolve a prévia. Só para o administrador da conta.',
                false, $confirm),
            $tool('odsign_buscar_envelopes', 'Buscar envelopes',
                'Lista até 10 envelopes que a pessoa vê no app, dos mais recentes para os mais antigos, com id, assunto, situação, prazo e quem falta assinar.',
                true, [
                    'busca' => $text('Trecho do assunto ou do nome ou e-mail de um destinatário (opcional).'),
                    'situacao' => $text('Filtra pela situação (opcional).', ['enum' => array_keys(self::STATUSES)]),
                ]),
            $tool('odsign_ver_envelope', 'Ver envelope',
                'Diagnóstico de um envelope: situação, prazo, cada destinatário (forma de envio, autenticação, quando recebeu, viu e assinou), entrega por WhatsApp e SMS com o erro, o que impede o envio de um rascunho, provas e os últimos eventos. Use antes de qualquer ação no envelope.',
                true, $envelope, ['envelope_id']),
            $tool('odsign_reenviar_convite', 'Reenviar convite',
                'Reenvia o convite a quem falta assinar na vez atual. O link que a pessoa já tem continua valendo, e o envio pode contar na cota de WhatsApp ou SMS. Só para quem enviou o envelope ou administra a conta. Peça a confirmação da pessoa antes.',
                false, $envelope, ['envelope_id']),
            $tool('odsign_reprocessar_prova', 'Reprocessar prova',
                'Manda de novo para a fila o carimbo do tempo ou o selo eletrônico, parado ou com falha, de um envelope concluído. Só para quem enviou o envelope ou administra a conta.',
                false, $envelope + ['tipo' => $text('timestamp: carimbo do tempo; seal: selo eletrônico.', ['enum' => ['timestamp', 'seal']])], ['envelope_id', 'tipo']),
        ];
    }

    /** @return list<string> */
    public static function names(): array
    {
        return array_column(self::definitions(), 'name');
    }

    /**
     * Executa a ferramenta como a pessoa. O que ela não pode fazer vira SupportToolDenied, com o texto para o assistente
     * explicar. $conversation separa as prévias de conversas diferentes.
     *
     * @param  array<string, string>  $input
     * @return array<string, mixed>
     */
    public function run(string $name, ?User $user, array $input, string $conversation): array
    {
        if ($name === 'odsign_planos_disponiveis') {
            return $this->plans();
        }
        if (! $user) {
            throw new SupportToolDenied('Identifique a pessoa antes.');
        }
        $user->loadMissing('account.plan');
        if (in_array($name, self::ENVELOPE_TOOLS, true)) {
            if (! SupportAtende::envelopesAllowed()) {
                throw new SupportToolDenied('A consulta de envelopes pelo chat ainda não está disponível. Oriente a pessoa a ver o envelope no app ('.route('envelopes.index').') ou passe para a equipe.');
            }
            if (! $user->isActive()) {
                throw new SupportToolDenied('O acesso desta pessoa ou da conta está suspenso. Consulte odsign_resumo_da_conta para ver o motivo.');
            }
        }
        Auth::setUser($user);
        Tenant::set($user->account_id);
        try {
            $s = fn (string $key) => trim((string) ($input[$key] ?? ''));
            $preview = $s('codigo_da_previa');

            return match ($name) {
                'odsign_resumo_da_conta' => $this->overview($user),
                'odsign_cobrancas' => $this->payments($this->admin($user)),
                'odsign_segunda_via' => $this->secondCopy($this->admin($user), $s('cobranca_id')),
                'odsign_enviar_link_de_senha' => $this->passwordLink($user),
                'odsign_alterar_plano' => $this->changePlan($this->admin($user), $s('plano_id'), $s('forma_de_pagamento'), $preview, $conversation),
                'odsign_cancelar_plano' => $this->cancelPlan($this->admin($user), $preview, $conversation),
                'odsign_desfazer_cancelamento' => $this->resumePlan($this->admin($user), $preview, $conversation),
                'odsign_buscar_envelopes' => $this->search($user, $s('busca'), $s('situacao')),
                'odsign_ver_envelope' => $this->details($user, $this->find($user, $s('envelope_id'))),
                'odsign_reenviar_convite' => $this->resend($user, $this->find($user, $s('envelope_id'))),
                'odsign_reprocessar_prova' => $this->retryProof($user, $this->find($user, $s('envelope_id')), $s('tipo')),
                default => throw new SupportToolDenied('Ferramenta desconhecida.'),
            };
        } catch (ValidationException $e) {
            throw new SupportToolDenied((string) collect($e->errors())->flatten()->first());
        } finally {
            Tenant::clear();
            Auth::forgetUser();
        }
    }

    // ---------------------------------------------------------------- leitura

    /** @return array<string, mixed> */
    protected function plans(): array
    {
        $plans = Plan::where('active', true)->where('is_public', true)->orderBy('sort_order')->orderBy('price')->get();
        $limit = fn (?int $n) => $n === null ? 'ilimitado' : (string) $n;

        return [
            'planos' => $plans->map(fn (Plan $p) => [
                'id' => (string) $p->id,
                'nome' => $p->name,
                'preco' => (float) $p->price <= 0 ? 'grátis' : PlanCatalog::money($p->effectivePrice()).($p->cycle === 'yearly' ? ' por ano' : ' por mês'),
                'contratavel_online' => $p->selfServiceAvailable(),
                'envelopes_por_mes' => $limit($p->max_envelopes_month),
                'usuarios' => $limit($p->max_users),
                'whatsapp_por_mes' => $limit($p->max_whatsapp_month),
                'sms_por_mes' => $limit($p->max_sms_month),
                'descricao' => $p->description,
                'beneficios' => array_values((array) $p->benefits),
            ])->values()->all(),
            'comparar_no_site' => 'https://odsign.com.br/planos',
        ];
    }

    /** @return array<string, mixed> */
    protected function overview(User $user): array
    {
        $account = $user->account;
        $usage = app(AccountUsage::class);
        $status = $usage->status($account);
        $labels = ['envelopes' => 'envelopes_enviados', 'users' => 'usuarios', 'whatsapp' => 'whatsapp', 'sms' => 'sms'];
        $sub = $account->subscription;
        $pending = $account->pendingSubscription?->load('plan');
        $cancellation = app(PlanCancellation::class);

        return [
            'usuario' => [
                'nome' => $user->name,
                'email' => $user->email,
                'perfil' => User::ROLES[$user->role] ?? $user->role,
                'situacao' => $user->status === 'active' ? 'ativo' : 'bloqueado',
                'pode_enviar' => $user->canSend(),
                'verificacao_em_duas_etapas' => (bool) $user->two_factor_confirmed_at,
                'ultimo_acesso' => Dates::dateTime($user->last_login_at),
            ],
            'conta' => [
                'nome' => $account->name,
                'plano' => $account->plan?->name ?? 'sem plano',
                'situacao' => $status['status_label'],
                'valido_ate' => $status['until'] ? Dates::date($status['until']) : null,
                'assinatura' => $sub && $sub->status !== 'canceled' ? [
                    'situacao' => Subscription::STATUS_LABELS[$sub->status] ?? $sub->status,
                    'valor' => PlanCatalog::money($sub->effectiveValue()),
                    'proximo_vencimento' => Dates::date($sub->next_due_date?->toDateString()),
                    'cancelada_vale_ate' => $sub->canceledButActive() ? Dates::date($sub->ends_at?->toDateString()) : null,
                    'teste_gratis_ate' => $sub->status === 'trial' ? Dates::date($sub->trial_ends_at?->toDateString()) : null,
                ] : null,
                'pode_cancelar' => $user->isAdmin() && $cancellation->cancelable($account) !== null,
                'pode_desfazer_cancelamento' => $user->isAdmin() && $cancellation->resumable($account) !== null,
                'pedido_aguardando_pagamento' => $pending ? ['plano' => $pending->plan?->name, 'valor' => PlanCatalog::money($pending->effectiveValue())] : null,
                'uso_do_mes' => collect($usage->usage($account))->mapWithKeys(fn (array $u, string $key) => [$labels[$key] ?? $key => $u['limit'] === null ? "{$u['used']} (ilimitado)" : "{$u['used']} de {$u['limit']}"])->all(),
                'administradores' => $user->isAdmin() ? null : User::where('account_id', $account->id)->where('role', 'admin')->where('status', 'active')->pluck('name')->all(),
            ],
            'funcionalidades_fora_do_plano' => array_keys(array_filter(app(FeatureManager::class)->all($user), fn ($on) => ! $on)),
            'onde_ver_no_app' => ['plano_e_cobranca' => route('settings.plan'), 'meu_perfil' => route('settings.profile')],
        ];
    }

    /** @return array<string, mixed> */
    protected function payments(User $user): array
    {
        return ['cobrancas' => $user->account->payments()->latest('due_date')->limit(12)->get()->map(fn (Payment $p) => [
            'id' => (string) $p->id,
            'descricao' => $p->description,
            'valor' => PlanCatalog::money((float) $p->value),
            'vencimento' => Dates::date($p->due_date?->toDateString()),
            'situacao' => Payment::STATUS_LABELS[$p->status] ?? $p->status,
            'paga_em' => Dates::date($p->paid_at?->toDateString()),
            'link_da_fatura' => $this->open($p) ? $p->invoice_url : null,
        ])->all(), 'onde_ver_no_app' => route('settings.plan')];
    }

    /** @return array<string, mixed> */
    protected function secondCopy(User $user, string $id): array
    {
        $p = ctype_digit($id) ? $user->account->payments()->whereKey((int) $id)->first() : null;
        if (! $p) {
            throw new SupportToolDenied('Cobrança não encontrada nesta conta. Use odsign_cobrancas para ver os ids.');
        }
        if (! $this->open($p)) {
            return ['situacao' => Payment::STATUS_LABELS[$p->status] ?? $p->status, 'orientacao' => 'Esta cobrança não está em aberto: não há o que pagar.'];
        }
        $billing = app(BillingService::class);

        return [
            'valor' => PlanCatalog::money((float) $p->value),
            'vencimento' => Dates::date($p->due_date?->toDateString()),
            'situacao' => Payment::STATUS_LABELS[$p->status] ?? $p->status,
            'link_da_fatura' => $p->invoice_url,
            'pix_copia_e_cola' => rescue(fn () => $billing->pixFor($p)['payload'] ?? null, null, false),
            'linha_digitavel_do_boleto' => rescue(fn () => $billing->boletoFor($p)['line'] ?? null, null, false),
            'orientacao' => 'Passe o link, o Pix ou a linha digitável exatamente como estão aqui. A baixa do Pix costuma sair em minutos; a do boleto, em até 3 dias úteis.',
        ];
    }

    // ---------------------------------------------------------------- ações da conta

    /** @return array<string, mixed> */
    protected function passwordLink(User $user): array
    {
        if (! app(PasswordLinks::class)->send($user, $user)) {
            throw new SupportToolDenied('Um link acabou de ser enviado. Peça para a pessoa conferir a caixa de entrada e o spam e, se não chegar, tentar de novo em um minuto.');
        }
        Log::info('Link de senha enviado pelo atendimento.', ['user' => $user->id]);

        return ['feito' => true, 'enviado_para' => $user->email, 'orientacao' => 'Diga que o link chegou nesse e-mail, vale por '.PasswordLinks::DAYS.' dias e só uma vez, e que é só abrir, criar a senha e entrar em '.route('login').'.'];
    }

    /** @return array<string, mixed> */
    protected function changePlan(User $user, string $planId, string $method, string $preview, string $conversation): array
    {
        $plan = ctype_digit($planId) ? Plan::find((int) $planId) : null;
        if (! $plan || ! $plan->selfServiceAvailable()) {
            throw new SupportToolDenied('Este plano não está disponível para contratação online. Use odsign_planos_disponiveis.');
        }
        if (! AsaasClient::fromConfig()->configured()) {
            throw new SupportToolDenied('A contratação online está indisponível no momento. Ofereça passar para a equipe.');
        }
        $account = $user->account;
        $current = $account->subscription;
        if ($current?->canceledButActive()) {
            throw new SupportToolDenied('O plano atual está cancelado e ainda em vigor. Para mudar de plano, desfaça o cancelamento antes (odsign_desfazer_cancelamento) ou espere o fim do período.');
        }
        if (app(PlanChange::class)->available($account, $plan)) {
            return [
                'link_para_confirmar' => route('settings.plan', ['plano' => $plan->id, 'mudar' => 1]),
                'orientacao' => 'O plano '.$plan->name.' é menor que o atual: ele começa no próximo vencimento, sem pagar nada agora. A pessoa confirma nesse link.',
            ];
        }
        if ($method === 'cartao') {
            return [
                'link_para_pagar' => route('settings.plan.payment', ['plano' => $plan->id]),
                'orientacao' => 'No cartão, a própria pessoa digita os dados na página de pagamento do app. Nunca peça nem aceite dados de cartão no chat.',
            ];
        }
        if (! isset(self::METHODS[$method])) {
            throw new SupportToolDenied('Escolha pix, boleto ou cartao.');
        }
        if (! TaxId::valid($account->document)) {
            throw new SupportToolDenied('A conta ainda não tem um CPF ou CNPJ válido, que o Pix e o boleto exigem. Passe o link '.route('settings.plan.payment', ['plano' => $plan->id]).': a pessoa informa o documento e paga por lá.');
        }
        $data = ['plano' => $plan->id, 'forma' => $method, 'valor' => $plan->effectivePrice()];
        if ($preview === '') {
            return $this->preview($conversation, 'odsign_alterar_plano', $user, $data, [
                'plano_atual' => $account->plan?->name,
                'plano_novo' => $plan->name,
                'valor' => PlanCatalog::money($plan->effectivePrice()).($plan->cycle === 'yearly' ? ' por ano' : ' por mês'),
                'forma_de_pagamento' => $method === 'pix' ? 'Pix' : 'boleto',
                'quando_muda' => 'O plano novo vale assim que a primeira cobrança for paga. Até lá, o plano atual continua. Os dias já pagos do plano atual não são descontados.',
                'pedido_anterior' => $account->pendingSubscription ? 'O pedido que aguarda pagamento ('.$account->pendingSubscription->plan?->name.') será substituído por este.' : null,
            ]);
        }
        $this->consume($conversation, 'odsign_alterar_plano', $user, $data, $preview);
        try {
            [$sub] = app(BillingService::class)->checkout($account, $plan, self::METHODS[$method]);
        } catch (AsaasUncertainException) {
            // Sem resposta do Asaas: o pedido fica, e a cobrança aparece em Plano e cobrança assim que ele responder.
            $sub = Subscription::where('account_id', $account->id)->latest('id')->firstOrFail();
        } catch (CouponException|RuntimeException $e) {
            throw new SupportToolDenied($e->getMessage());
        }
        $sub->refresh();
        $billing = app(BillingService::class);
        $payment = $sub->asaas_subscription_id ? $billing->firstPayment($sub) : null;
        ActivityLog::record('support_action', $account, ['plan' => $plan->name, 'method' => $method], 'Pedido do plano '.$plan->name.' por '.($method === 'pix' ? 'Pix' : 'boleto').' feito pelo chat do atendimento');

        return [
            'feito' => true,
            'pedido' => ['plano' => $plan->name, 'valor' => PlanCatalog::money($sub->effectiveValue()), 'vencimento' => Dates::date($payment?->due_date?->toDateString())],
            'link_da_fatura' => $payment?->invoice_url,
            'pix_copia_e_cola' => $payment && $method === 'pix' ? rescue(fn () => $billing->pixFor($payment)['payload'] ?? null, null, false) : null,
            'linha_digitavel_do_boleto' => $payment && $method === 'boleto' ? rescue(fn () => $billing->boletoFor($payment)['line'] ?? null, null, false) : null,
            'acompanhar_no_app' => route('settings.plan'),
            'orientacao' => $payment ? 'Passe o link, o Pix ou a linha digitável exatamente como estão aqui. O plano muda sozinho quando o pagamento for confirmado.' : 'O pedido foi criado e a cobrança aparece em instantes em '.route('settings.plan').'. Não faça outro pedido.',
        ];
    }

    /** @return array<string, mixed> */
    protected function cancelPlan(User $user, string $preview, string $conversation): array
    {
        $account = $user->account;
        $cancellation = app(PlanCancellation::class);
        $sub = $cancellation->cancelable($account) ?? throw new SupportToolDenied('Não há um plano pago com renovação para cancelar.');
        if ($preview === '') {
            $ends = PlanCancellation::endsAt($sub);

            return $this->preview($conversation, 'odsign_cancelar_plano', $user, ['sub' => $sub->id], [
                'plano' => $sub->plan?->name,
                'vale_ate' => Dates::date($ends),
                'mensalidade_em_aberto' => PlanCancellation::unpaid($sub) ? 'Há mensalidade vencida: o plano vale só até hoje.' : null,
                'depois' => 'A cobrança recorrente para agora e nada mais é cobrado. Depois do último dia, a conta vai para o plano gratuito, se ainda tiver direito, ou para de enviar envelopes até contratar outro plano. Dá para desfazer até o último dia.',
            ]);
        }
        $this->consume($conversation, 'odsign_cancelar_plano', $user, ['sub' => $sub->id], $preview);
        try {
            $sub = $cancellation->cancel($account, $user);
        } catch (RuntimeException $e) {
            throw new SupportToolDenied($e->getMessage());
        }
        Log::info('Plano cancelado pelo atendimento.', ['account' => $account->id, 'user' => $user->id]);

        return ['feito' => true, 'plano' => $sub->plan?->name, 'vale_ate' => Dates::date($sub->ends_at?->toDateString()), 'depois' => $cancellation->fallbackPlan($sub)?->name ?? 'envios parados até contratar um plano'];
    }

    /** @return array<string, mixed> */
    protected function resumePlan(User $user, string $preview, string $conversation): array
    {
        $account = $user->account;
        $cancellation = app(PlanCancellation::class);
        $sub = $cancellation->resumable($account) ?? throw new SupportToolDenied('Não há um cancelamento para desfazer.');
        if ($preview === '') {
            return $this->preview($conversation, 'odsign_desfazer_cancelamento', $user, ['sub' => $sub->id], [
                'plano' => $sub->plan?->name,
                'valor' => PlanCatalog::money($sub->effectiveValue()),
                'proxima_cobranca' => Dates::date(PlanCancellation::resumeDue($sub)),
            ]);
        }
        $this->consume($conversation, 'odsign_desfazer_cancelamento', $user, ['sub' => $sub->id], $preview);
        try {
            [$sub, $viaLink] = $cancellation->resume($account, $user);
        } catch (RuntimeException $e) {
            throw new SupportToolDenied($e->getMessage());
        }

        return ['feito' => true, 'plano' => $sub->plan?->name, 'proxima_cobranca' => Dates::date($sub->next_due_date?->toDateString()), 'a_proxima_chega_com_link_para_pagar' => $viaLink];
    }

    // ---------------------------------------------------------------- envelopes

    /** @return array<string, mixed> */
    protected function search(User $user, string $search, string $status): array
    {
        $list = $this->visible($user)->with('recipients')
            ->when(isset(self::STATUSES[$status]), fn (Builder $q) => $q->whereIn('status', self::STATUSES[$status]))
            ->when($search !== '', fn (Builder $q) => $q->matching($search))
            ->latest('updated_at')->limit(10)->get();

        return ['envelopes' => $list->map(fn (Envelope $e) => [
            'id' => $e->id,
            'assunto' => $e->subject ?: '(sem assunto)',
            'situacao' => $e->statusLabel(),
            'enviado_em' => Dates::dateTime($e->sent_at),
            'prazo' => Dates::date($e->expires_at),
            'falta_assinar' => $e->isInProgress() ? $e->recipients->filter(fn (Recipient $r) => $this->pending($e, $r))->pluck('name')->values()->all() : [],
            'link_no_app' => route('envelopes.show', $e->id),
        ])->all()];
    }

    /** @return array<string, mixed> */
    protected function details(User $user, Envelope $e): array
    {
        $e->load(['recipients', 'sender', 'proofs']);
        $ids = $e->recipients->pluck('id');
        $whatsapp = WhatsappMessage::whereIn('recipient_id', $ids)->latest('id')->get()->groupBy('recipient_id');
        $sms = SmsMessage::whereIn('recipient_id', $ids)->latest('id')->get()->groupBy('recipient_id');
        $delivery = fn (WhatsappMessage|SmsMessage $m) => ($m::STATUS_LABELS[$m->status] ?? $m->status).' em '.Dates::dateTime($m->created_at).($m->error ? ' ('.mb_substr($m->error, 0, 160).')' : '');

        return [
            'id' => $e->id,
            'assunto' => $e->subject ?: '(sem assunto)',
            'situacao' => $e->statusLabel(),
            'remetente' => $e->sender?->name,
            'a_pessoa_gerencia' => $this->manages($user, $e),
            'enviado_em' => Dates::dateTime($e->sent_at),
            'prazo' => Dates::dateTime($e->expires_at),
            'concluido_em' => Dates::dateTime($e->completed_at),
            'motivo_da_anulacao' => $e->void_reason,
            'impede_o_envio' => $e->isDraft() && $this->manages($user, $e) ? array_values(app(EnvelopeService::class)->sendErrors($e)) : [],
            'destinatarios' => $e->recipients->map(fn (Recipient $r) => [
                'nome' => $r->name,
                'email' => $r->email,
                'celular' => $r->phone ? Phone::mask($r->phone) : null,
                'papel' => Recipient::TYPES[$r->type] ?? $r->type,
                'situacao' => Recipient::STATUS_LABELS[$r->status] ?? $r->status,
                'na_vez_de_assinar' => $e->isInProgress() && $this->pending($e, $r),
                'forma_de_envio' => $r->channelLabel(),
                'autenticacao' => $r->authLabel(),
                'convite_enviado_em' => Dates::dateTime($r->sent_at),
                'visualizou_em' => Dates::dateTime($r->delivered_at),
                'assinou_em' => Dates::dateTime($r->signed_at),
                'motivo_da_recusa' => $r->decline_reason,
                'entregas_whatsapp' => ($whatsapp[$r->id] ?? collect())->take(3)->map($delivery)->values()->all(),
                'entregas_sms' => ($sms[$r->id] ?? collect())->take(3)->map($delivery)->values()->all(),
            ])->values()->all(),
            'provas' => $e->proofs->map(fn (EnvelopeProof $p) => ['tipo' => $p->kind, 'situacao' => $p->status])->values()->all(),
            'ultimos_eventos' => $e->auditEvents()->reorder()->latest('id')->limit(10)->get()->map(fn ($a) => Dates::dateTime($a->created_at).': '.$a->description)->all(),
            'link_no_app' => route('envelopes.show', $e->id),
        ];
    }

    /** @return array<string, mixed> */
    protected function resend(User $user, Envelope $e): array
    {
        $this->mustManage($user, $e);
        $key = 'support-resend:'.$e->id;
        if (RateLimiter::tooManyAttempts($key, 1)) {
            throw new SupportToolDenied('O convite deste envelope acabou de ser reenviado. Espere '.(int) ceil(RateLimiter::availableIn($key) / 60).' min para reenviar de novo.');
        }
        $held = app(EnvelopeService::class)->resend($e)['held'];
        RateLimiter::hit($key, self::RESEND_COOLDOWN);
        Log::info('Convite reenviado pelo atendimento.', ['envelope' => $e->id, 'user' => $user->id]);

        return ['feito' => true, 'orientacao' => ($held ?? 'Convite reenviado a quem falta assinar na vez atual.').' O link do convite anterior continua valendo.'];
    }

    /** @return array<string, mixed> */
    protected function retryProof(User $user, Envelope $e, string $kind): array
    {
        $this->mustManage($user, $e);
        $proof = $e->proofs()->where('kind', $kind)->first() ?? throw new SupportToolDenied('Este envelope não tem essa prova.');
        if (! app(ProofManager::class)->retry($proof)) {
            return ['feito' => false, 'orientacao' => 'Esta prova já foi emitida; não há o que refazer.'];
        }
        Log::info('Prova reprocessada pelo atendimento.', ['envelope' => $e->id, 'user' => $user->id, 'kind' => $kind]);

        return ['feito' => true, 'orientacao' => 'A prova voltou para a fila e costuma sair em alguns minutos.'];
    }

    // ---------------------------------------------------------------- apoio

    protected function admin(User $user): User
    {
        if (! $user->isAdmin()) {
            throw new SupportToolDenied('Plano e cobrança são só para o administrador da conta. Diga quem são os administradores (odsign_resumo_da_conta mostra) para a pessoa falar com eles.');
        }

        return $user;
    }

    protected function open(Payment $p): bool
    {
        return in_array($p->status, ['pending', 'overdue'], true);
    }

    /**
     * Guarda a prévia de uma ação em duas etapas e devolve o código que a segunda chamada precisa mandar.
     *
     * @param  array<string, mixed>  $data
     * @param  array<string, mixed>  $details
     * @return array<string, mixed>
     */
    protected function preview(string $conversation, string $action, User $user, array $data, array $details): array
    {
        $code = strtoupper(bin2hex(random_bytes(3)));
        Cache::put($this->previewKey($conversation, $action, $user, $data), $code, self::PREVIEW_SECONDS);

        return [
            'previa' => array_filter($details, fn ($v) => $v !== null),
            'codigo_da_previa' => $code,
            'orientacao' => 'Nada foi feito ainda. Mostre a prévia à pessoa, pergunte se ela confirma e encerre a mensagem. Só quando ela confirmar, chame de novo com os mesmos dados e este codigo_da_previa (vale 10 minutos). Não mostre o código à pessoa.',
        ];
    }

    /** @param  array<string, mixed>  $data */
    protected function consume(string $conversation, string $action, User $user, array $data, string $code): void
    {
        $key = $this->previewKey($conversation, $action, $user, $data);
        $stored = Cache::get($key);
        if (! is_string($stored) || ! hash_equals($stored, strtoupper($code))) {
            throw new SupportToolDenied('Código da prévia inválido ou vencido, ou os dados mudaram. Chame de novo sem codigo_da_previa para gerar outra prévia e mostre à pessoa.');
        }
        Cache::forget($key);
    }

    /** @param  array<string, mixed>  $data */
    protected function previewKey(string $conversation, string $action, User $user, array $data): string
    {
        return 'atende-preview:'.hash('sha256', implode('|', [$conversation, $action, $user->id, json_encode($data)]));
    }

    protected function visible(User $user): Builder
    {
        return Envelope::where('account_id', $user->account_id)->envelopes()->visibleFor($user);
    }

    protected function find(User $user, string $id): Envelope
    {
        $e = preg_match('/^[0-9a-f]{8}(-[0-9a-f]{4}){3}-[0-9a-f]{12}$/i', $id) ? $this->visible($user)->whereKey($id)->first() : null;

        return $e ?? throw new SupportToolDenied('Envelope não encontrado entre os que esta pessoa vê.');
    }

    protected function pending(Envelope $e, Recipient $r): bool
    {
        return $r->needsAction() && ! $r->isDone() && $r->routing_order === $e->current_routing_order;
    }

    protected function manages(User $user, Envelope $e): bool
    {
        return $user->isAdmin() || $e->sender_id === $user->id;
    }

    protected function mustManage(User $user, Envelope $e): void
    {
        if (! $this->manages($user, $e)) {
            throw new SupportToolDenied('Só quem enviou o envelope ou um administrador da conta pode fazer isso.');
        }
    }
}
