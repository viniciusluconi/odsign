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
    feature_toggled: 'alterou a funcionalidade',
    host_hostname: 'alterou o nome do host da VPS para',
    host_dns: 'alterou o DNS da VPS para',
    signup: 'criou a conta pelo cadastro público',
};

export const TARGET_LABELS: Record<string, string> = { User: 'usuário', Account: 'conta', Envelope: 'envelope', Plan: 'plano', Payment: 'cobrança', Subscription: 'assinatura', Integration: 'integração', Contact: 'contato', Folder: 'pasta' };

export type ActionTone = 'success' | 'danger' | 'warning' | 'info' | 'neutral';

export function actionTone(action: string): ActionTone {
    if (action === 'deleted') return 'danger';
    if (action.startsWith('impersonate')) return 'warning';
    if (action === 'created' || action === 'restored' || action === 'signup') return 'success';
    if (action === 'login') return 'neutral';
    return 'info';
}
