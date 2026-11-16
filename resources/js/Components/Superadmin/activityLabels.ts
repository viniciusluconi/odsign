/** Rótulos legíveis do activity_log, compartilhados entre a linha do tempo e o Log de atividades. */
export const ACTION_LABELS: Record<string, string> = {
    created: 'criou',
    updated: 'alterou',
    deleted: 'excluiu',
    restored: 'restaurou',
    impersonate_start: 'acessou como',
    impersonate_stop: 'encerrou o acesso como',
    permissions_updated: 'alterou permissões de',
    login: 'entrou no sistema',
    google_linked: 'vinculou o Google em',
    google_unlinked: 'desvinculou o Google de',
    feature_toggled: 'alterou a funcionalidade',
    host_hostname: 'alterou o nome do host da VPS para',
    host_dns: 'alterou o DNS da VPS para',
    signup: 'criou a conta pelo cadastro público',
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
    support_offers_accepted: 'registrou o aceite de ofertas pelo WhatsApp na',
    support_offers_declined: 'registrou que não quer ofertas pelo WhatsApp na',
    coupon_redeemed: 'registrou o uso de cupom na',
    oauth_connected: 'conectou o',
    oauth_disconnected: 'desconectou o',
};

export const TARGET_LABELS: Record<string, string> = { User: 'usuário', Account: 'conta', Envelope: 'envelope', Plan: 'plano', Coupon: 'cupom', Payment: 'cobrança', Subscription: 'assinatura', Integration: 'integração', Contact: 'contato', Folder: 'pasta', SupportConversation: 'conversa do WhatsApp com', ApiToken: 'token da API', Webhook: 'webhook', OauthConnection: 'aplicativo', OauthClient: 'aplicativo OAuth' };

export type ActionTone = 'success' | 'danger' | 'warning' | 'info' | 'neutral';

export function actionTone(action: string): ActionTone {
    if (action === 'deleted') return 'danger';
    if (action.startsWith('impersonate')) return 'warning';
    if (action === 'created' || action === 'restored' || action === 'signup' || action === 'oauth_connected') return 'success';
    if (action === 'oauth_disconnected') return 'warning';
    if (action === 'login') return 'neutral';
    return 'info';
}
