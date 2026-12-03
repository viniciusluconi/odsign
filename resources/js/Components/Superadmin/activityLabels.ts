/**
 * Rótulos legíveis do activity_log, compartilhados entre a linha do tempo e o Log de atividades. A frase da tela é
 * "{quem} {rótulo} {alvo} {descrição}". Todo código novo de ActivityLog::record precisa de rótulo aqui (o
 * ActivityLabelsTest varre app/ e falha sem ele) e de um grupo das pílulas do Log (DashboardController::ACTIVITY_TYPES).
 */
export const ACTION_LABELS: Record<string, string> = {
    created: 'criou',
    updated: 'alterou',
    deleted: 'excluiu',
    restored: 'restaurou',
    impersonate_start: 'acessou como',
    impersonate_stop: 'encerrou o acesso como',
    impersonate_expired: 'teve encerrado depois de 60 minutos o acesso como',
    permissions_updated: 'alterou permissões de',
    login: 'entrou no sistema',
    logout: 'saiu do sistema',
    google_linked: 'vinculou o Google em',
    apple_linked: 'vinculou a Apple em',
    google_unlinked: 'desvinculou o Google de',
    two_factor_enabled: 'ativou a verificação em duas etapas de',
    two_factor_disabled: 'desativou a verificação em duas etapas de',
    two_factor_codes: 'gerou novos códigos de recuperação de',
    two_factor_recovery_used: 'entrou com um código de recuperação:',
    user_invited: 'enviou o convite para o',
    password_link_sent: 'enviou o link para criar nova senha ao',
    email_change_requested: 'pediu a troca do e-mail de login de',
    email_changed: 'confirmou a troca do e-mail de login de',
    email_change_canceled: 'cancelou a troca do e-mail de login de',
    marketing_spend_updated: 'registrou o gasto com anúncios:',
    marketing_click_ids: 'mudou a gravação dos identificadores de clique:',
    ad_tracking_changed: 'mudou a medição de anúncios de',
    site_page_published: 'mudou a publicação da página do site',
    feature_toggled: 'alterou a funcionalidade',
    feature_override: 'ajustou funcionalidades de',
    host_hostname: 'alterou o nome do host da VPS para',
    host_dns: 'alterou o DNS da VPS para',
    signup: 'criou a conta pelo cadastro público',
    signup_plan_changed: 'mudou o plano das novas contas do cadastro para',
    'help_chat.reply': 'respondeu no chat de ajuda do app na',
    'help_chat.problem': 'registrou pelo assistente de IA um defeito na',
    whatsapp_takeover: 'assumiu a',
    whatsapp_handback: 'devolveu para a IA a',
    whatsapp_handoff: 'passou para a equipe a',
    whatsapp_verified: 'confirmou a identidade na',
    whatsapp_identity_code: 'enviou o código de identidade na',
    whatsapp_password_link: 'enviou o link de nova senha na',
    whatsapp_nudge: 'enviou o lembrete de inatividade na',
    whatsapp_rating: 'recebeu a nota do atendimento na',
    whatsapp_closed: 'encerrou o atendimento na',
    whatsapp_reopened: 'reabriu o atendimento na',
    whatsapp_contact: 'salvou o contato na',
    support_team_requested: 'pediu para falar com a equipe na',
    support_offers_accepted: 'registrou o aceite de ofertas pelo WhatsApp na',
    support_offers_declined: 'registrou que não quer ofertas pelo WhatsApp na',
    coupon_redeemed: 'registrou o uso de cupom na',
    oauth_connected: 'conectou o',
    oauth_disconnected: 'desconectou o',
    // Cobrança, planos e período grátis (a descrição traz o plano e as datas).
    checkout_started: 'iniciou a contratação online na',
    checkout_uncertain: 'ficou aguardando a conferência do Asaas na contratação da',
    checkout_paid: 'ativou o plano pago na',
    checkout_paid_after_cancel: 'recebeu o pagamento de um pedido já cancelado na',
    plan_canceled: 'cancelou o plano da',
    // Indique e ganhe (a descrição traz quem indicou e a mensalidade grátis).
    referral_signup: 'registrou o cadastro pela indicação na',
    referral_blocked: 'recusou a indicação (mesma pessoa ou empresa) na',
    referral_qualified: 'concedeu o mês grátis da indicação na',
    referral_revoked: 'cancelou o mês grátis da indicação (estorno) na',
    referral_reward_applied: 'aplicou o mês grátis da indicação na',
    plan_resumed: 'desfez o cancelamento do plano da',
    plan_ended: 'encerrou o plano cancelado da',
    trial_started: 'começou o teste grátis na',
    trial_ended: 'encerrou o teste grátis da',
    trial_extended: 'estendeu o teste grátis da',
    free_ended: 'encerrou os dias grátis da',
    free_extended: 'estendeu os dias grátis da',
    suspended_overdue: 'suspendeu por inadimplência a',
    reactivated_paid: 'reativou depois do pagamento a',
    reactivated_plan: 'reativou com um plano a',
    account_deletion_requested: 'pediu pelo app a exclusão da conta:',
    // Plataforma: selo, revisão pela IA, código-fonte, versões, filas e provas.
    seal_certificate_installed: 'instalou no selo o',
    seal_certificate_replaced: 'substituiu no selo o',
    seal_certificate_removed: 'removeu do selo o',
    module_review_started: 'iniciou a revisão pela IA de',
    module_review_queued: 'pôs na fila a revisão pela IA de',
    module_review_canceled: 'cancelou a revisão pela IA de',
    module_review_dequeued: 'tirou da fila a revisão pela IA de',
    module_review_queue_cleared: 'esvaziou a fila das revisões pela IA:',
    git_commit: 'fez commit pelo painel:',
    git_push: 'enviou o código ao GitHub:',
    git_pull: 'trouxe o código do GitHub:',
    system_release: 'pediu a troca de',
    job_retried: 'reprocessou o job com falha',
    job_discarded: 'descartou o job com falha',
    proof_reissued: 'pediu de novo a',
    // Superadmin › E-mail (caixa pela Mail API da Hostinger e endereços bloqueados).
    'mail.send': 'enviou pela caixa de e-mail:',
    'mail.library': 'atualizou na caixa de e-mail:',
    'mail.block': 'bloqueou para e-mails:',
    'mail.release': 'liberou para e-mails:',
    'mail.connect': 'conectou a caixa de e-mail:',
};

/** Códigos montados com uma parte variável (ex.: 'system_'.$action): o rótulo vale para o prefixo. */
export const ACTION_PREFIXES: Record<string, string> = {
    system_: 'executou no sistema:',
    // Ações em lote na caixa ('mail.'.$action: inbox, spam, delete; trash nos registros antigos).
    'mail.': 'mexeu na caixa de e-mail:',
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
    Payment: 'cobrança',
    Subscription: 'assinatura',
    Integration: 'integração',
    Contact: 'contato',
    Folder: 'pasta',
    SupportConversation: 'conversa do WhatsApp com',
    ApiToken: 'token da API',
    Webhook: 'webhook',
    OauthConnection: 'aplicativo',
    OauthClient: 'aplicativo OAuth',
    SealCertificate: 'certificado',
    AppRelease: 'versão',
    EnvelopeProof: 'prova do envelope',
    FeatureOverride: 'ajuste de funcionalidade',
};

export type ActionTone = 'success' | 'danger' | 'warning' | 'info' | 'neutral';

export function actionTone(action: string): ActionTone {
    if (action === 'deleted' || action === 'suspended_overdue' || action === 'checkout_paid_after_cancel' || action === 'seal_certificate_removed') return 'danger';
    if (action.startsWith('impersonate')) return 'warning';
    if (['created', 'restored', 'signup', 'oauth_connected', 'checkout_paid', 'reactivated_paid', 'reactivated_plan', 'trial_started'].includes(action)) return 'success';
    if (['oauth_disconnected', 'plan_canceled', 'checkout_uncertain', 'free_ended', 'trial_ended', 'plan_ended', 'account_deletion_requested'].includes(action)) return 'warning';
    if (action === 'login' || action === 'logout') return 'neutral';
    return 'info';
}
