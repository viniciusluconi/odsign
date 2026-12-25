/**
 * Rótulos legíveis do activity_log, compartilhados entre a linha do tempo e o Log de atividades. A frase da tela é
 * "{quem} {rótulo} {alvo} {descrição}". Todo código novo de ActivityLog::record precisa de rótulo aqui (o
 * ActivityLabelsTest varre app/ e falha sem ele) e de um grupo das pílulas do Log (DashboardController::ACTIVITY_TYPES), e
 * todo modelo com LogsActivity, de um nome em TARGET_LABELS.
 */
export const ACTION_LABELS: Record<string, string> = {
    created: 'criou',
    updated: 'alterou',
    deleted: 'excluiu',
    restored: 'restaurou',
    impersonate_start: 'acessou como',
    envelope_downloaded: 'baixou o',
    impersonate_stop: 'encerrou o acesso como',
    impersonate_expired: 'teve encerrado depois de 60 minutos o acesso como',
    permissions_updated: 'alterou permissões de',
    login: 'entrou no sistema',
    logout: 'saiu do sistema',
    google_linked: 'vinculou o Google em',
    apple_linked: 'vinculou a Apple em',
    google_unlinked: 'desvinculou o Google de',
    app_min_version: 'alterou a versão mínima dos apps:',
    two_factor_enabled: 'ativou a verificação em duas etapas de',
    two_factor_disabled: 'desativou a verificação em duas etapas de',
    two_factor_codes: 'gerou novos códigos de recuperação de',
    two_factor_recovery_used: 'entrou com um código de recuperação:',
    user_moved: 'mudou de conta o',
    sessions_ended: 'encerrou as sessões do',
    user_invited: 'enviou o convite para o',
    password_link_sent: 'enviou o link para criar nova senha ao',
    support_identity: 'confirmou a identidade no chat do atendimento:',
    support_action: 'fez pelo chat do atendimento:',
    email_change_requested: 'pediu a troca do e-mail de login de',
    email_changed: 'confirmou a troca do e-mail de login de',
    email_change_canceled: 'cancelou a troca do e-mail de login de',
    marketing_spend_updated: 'registrou o gasto com anúncios:',
    marketing_click_ids: 'mudou a gravação dos identificadores de clique:',
    ad_tracking_changed: 'mudou a medição de anúncios de',
    site_page_published: 'mudou a publicação da página do site',
    feature_toggled: 'alterou a funcionalidade',
    ai_requested: 'pediu a leitura pela IA do',
    ai_suggested: 'recebeu da IA os destinatários sugeridos para o',
    feature_override: 'ajustou funcionalidades de',
    setting_changed: 'alterou os ajustes:',
    channel_resumed: 'retomou os envios de',
    channel_disconnected: 'desconectou o número do',
    host_hostname: 'alterou o nome do host da VPS para',
    host_dns: 'alterou o DNS da VPS para',
    cli_opened: 'entrou como root na',
    cli_denied: 'errou a senha do root na',
    cli_blocked: 'errou demais a senha do root e ficou 15 minutos sem poder entrar na',
    cli_closed: 'encerrou os terminais da',
    cli_expired: 'teve encerrados os terminais da',
    signup: 'criou a conta pelo cadastro público',
    signup_plan_changed: 'mudou o plano das novas contas do cadastro para',
    coupon_redeemed: 'registrou o uso de cupom na',
    oauth_connected: 'conectou o',
    oauth_disconnected: 'desconectou o',
    // Cobrança, planos e período grátis (a descrição traz o plano e as datas).
    checkout_started: 'iniciou a contratação online na',
    checkout_uncertain: 'ficou aguardando a conferência do Asaas na contratação da',
    checkout_expired: 'cancelou o pedido de plano não pago da',
    checkout_paid: 'ativou o plano pago na',
    checkout_paid_after_cancel: 'recebeu um pagamento para conferir na',
    plan_canceled: 'cancelou o plano da',
    // Indique e ganhe (a descrição traz quem indicou e a mensalidade grátis).
    referral_signup: 'registrou o cadastro pela indicação na',
    referral_blocked: 'recusou a indicação (mesma pessoa ou empresa) na',
    referral_qualified: 'concedeu o mês grátis da indicação na',
    referral_revoked: 'cancelou o mês grátis da indicação (estorno) na',
    referral_reward_applied: 'aplicou o mês grátis da indicação na',
    plan_resumed: 'desfez o cancelamento do plano da',
    plan_ended: 'encerrou o plano cancelado da',
    plan_change_scheduled: 'marcou um plano menor para a',
    plan_change_undone: 'desistiu do plano menor na',
    plan_change_applied: 'começou o plano menor da',
    payment_method_changed: 'trocou a forma de pagamento da',
    plan_refunded: 'encerrou pelo estorno o plano da',
    // Pague pelo uso e excedente (a descrição traz o plano, a fatura e as datas).
    usage_started: 'ativou o Pague pelo uso na',
    usage_scheduled: 'marcou o Pague pelo uso para a',
    usage_canceled: 'cancelou o Pague pelo uso da',
    usage_declined: 'teve o cartão recusado na fatura do uso da',
    usage_forgiven: 'dispensou o uso não cobrado da',
    usage_waived: 'dispensou a fatura do uso da',
    overage_on: 'ligou o excedente na',
    overage_off: 'desligou o excedente na',
    card_saved: 'guardou o cartão da',
    card_removed: 'removeu o cartão da',
    trial_started: 'começou o teste grátis na',
    trial_ended: 'encerrou o teste grátis da',
    trial_extended: 'estendeu o teste grátis da',
    free_ended: 'encerrou os dias grátis da',
    free_extended: 'estendeu os dias grátis da',
    suspended_overdue: 'parou por inadimplência os envios da',
    reactivated_paid: 'reativou depois do pagamento a',
    reactivated_plan: 'reativou com um plano a',
    account_deletion_requested: 'pediu pelo app a exclusão da conta:',
    // Plataforma: selo, revisão pela IA, código-fonte, versões, filas e provas.
    seal_certificate_installed: 'instalou no selo o',
    seal_certificate_replaced: 'substituiu no selo o',
    seal_certificate_removed: 'removeu do selo o',
    short_link_blocked: 'bloqueou o',
    short_link_unblocked: 'desbloqueou o',
    module_review_started: 'iniciou a revisão pela IA de',
    module_review_queued: 'pôs na fila a revisão pela IA de',
    module_review_canceled: 'cancelou a revisão pela IA de',
    module_review_dequeued: 'tirou da fila a revisão pela IA de',
    module_review_queue_cleared: 'esvaziou a fila das revisões pela IA:',
    git_commit: 'fez commit pelo painel:',
    git_push: 'enviou o código ao GitHub:',
    git_pull: 'trouxe o código do GitHub:',
    system_release: 'pediu a troca de',
    system_release_ai: 'escreveu com a IA, na troca de versão:',
    job_retried: 'reprocessou o job com falha',
    job_discarded: 'descartou o job com falha',
    proof_reissued: 'pediu de novo a',
};

/** Códigos montados com uma parte variável (ex.: 'system_'.$action): o rótulo vale para o prefixo. */
export const ACTION_PREFIXES: Record<string, string> = {
    system_: 'executou no sistema:',
};

/** Rótulo do código (exato, depois o prefixo); sem rótulo, o próprio código. */
export function actionLabel(action: string): string {
    if (ACTION_LABELS[action]) return ACTION_LABELS[action];
    const prefix = Object.keys(ACTION_PREFIXES).find((p) => action.startsWith(p));
    return prefix ? ACTION_PREFIXES[prefix] : action;
}

/** Sem o alvo e a descrição na frase (entrar e sair: o alvo é a própria pessoa). */
export const hidesTarget = (action: string) => action === 'login' || action === 'logout';

export const TARGET_LABELS: Record<string, string> = {
    User: 'usuário',
    Account: 'conta',
    Envelope: 'envelope',
    Plan: 'plano',
    Coupon: 'cupom',
    UsagePrice: 'tabela de preços do uso',
    UsageInvoice: 'fatura do uso',
    Payment: 'cobrança',
    Subscription: 'assinatura',
    Integration: 'integração',
    Contact: 'contato',
    ShortUrl: 'link curto',
    Folder: 'pasta',
    ApiToken: 'token da API',
    Webhook: 'webhook',
    OauthConnection: 'aplicativo',
    OauthClient: 'aplicativo OAuth',
    SealCertificate: 'certificado',
    AppRelease: 'versão',
    EnvelopeProof: 'prova do envelope',
    FeatureOverride: 'ajuste de funcionalidade',
    Partner: 'parceiro',
    WhatsappAction: 'mensagem do WhatsApp',
    WhatsappTemplate: 'modelo do WhatsApp',
    SmsAction: 'mensagem de SMS',
};

/** O alvo antes da descrição ("conta Empresa X"), menos quando ela já começa por ele ("Cobrança #12"). */
export function targetWord(type?: string | null, description?: string | null): string {
    const word = type ? (TARGET_LABELS[type] ?? type) : '';
    return description?.toLowerCase().startsWith(word.toLowerCase()) ? '' : word;
}

export type ActionTone = 'success' | 'danger' | 'warning' | 'info' | 'neutral';

export function actionTone(action: string): ActionTone {
    if (action === 'deleted' || action === 'suspended_overdue' || action === 'checkout_paid_after_cancel' || action === 'seal_certificate_removed') return 'danger';
    if (action === 'cli_denied' || action === 'cli_blocked') return 'danger';
    if (action.startsWith('impersonate') || action === 'cli_opened') return 'warning';
    if (['created', 'restored', 'signup', 'oauth_connected', 'checkout_paid', 'reactivated_paid', 'reactivated_plan', 'trial_started'].includes(action)) return 'success';
    if (['oauth_disconnected', 'plan_canceled', 'usage_canceled', 'usage_declined', 'checkout_uncertain', 'free_ended', 'trial_ended', 'plan_ended', 'plan_refunded', 'account_deletion_requested'].includes(action)) return 'warning';
    if (action === 'login' || action === 'logout') return 'neutral';
    return 'info';
}
