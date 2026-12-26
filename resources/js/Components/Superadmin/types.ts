/** Tipos compartilhados da área Clientes / Equipe do Superadmin. */
export interface Option {
    id: number;
    name: string;
    /** Pague pelo uso: só o próprio cliente ativa. */
    usage_based?: boolean;
}

export interface CustomerKpis {
    accounts_active: number;
    accounts_suspended: number;
    accounts_new: number;
    users: number;
    users_active_7d: number;
    users_blocked: number;
    envelopes_month: number;
}

export interface CustomerCan {
    accounts: boolean;
    users: boolean;
    team: boolean;
    billing: boolean;
    plans: boolean;
    support: boolean;
    /** Links curtos dos clientes, com o domínio curto no ar. */
    links: boolean;
}

export interface AccountRow {
    id: number;
    name: string;
    document: string | null;
    email: string | null;
    status: string;
    plan: string | null;
    plan_id: number | null;
    users_count: number;
    envelopes_month: number;
    last_activity_at: string | null;
    custom_limits: Record<string, number | null>;
    created_at: string;
    /** Situação (Ativa, Suspensa), o tom e o motivo (da suspensão ou o que pede atenção comercial). */
    situation: AccountSituation;
}

export interface ShortLinkRow {
    id: number;
    link: string;
    label: string;
    url: string;
    custom: boolean;
    /** Null: um dos grátis, criado no site por quem não tem conta. */
    account: { id: number; name: string } | null;
    by: string | null;
    created_at: string | null;
    checked_at: string | null;
    blocked_at: string | null;
    blocked_by: 'google' | 'team' | null;
}

export interface AccountSituation {
    label: string;
    tone: 'success' | 'danger' | 'neutral' | 'warning' | 'info';
    reason: string | null;
}

export interface UserRow {
    id: number;
    name: string;
    email: string;
    phone?: string | null;
    phone_verified?: boolean;
    avatar_url: string | null;
    role: string;
    status: string;
    is_superadmin: boolean;
    account_id: number | null;
    account?: string | null;
    account_suspended?: boolean;
    /** Por que não dá para acessar como a pessoa agora (null: dá). */
    impersonate_refusal?: string | null;
    last_login_at: string | null;
    created_at?: string | null;
}

export interface ActivityItem {
    id: number;
    user: string;
    user_id: number | null;
    avatar_url: string | null;
    action: string;
    target_type: string | null;
    description: string | null;
    changes: Record<string, unknown> | null;
    ip: string | null;
    impersonated: boolean;
    created_at: string;
}

export interface FeatureRow {
    key: string;
    name: string;
    override: boolean | null;
    effective: boolean;
    /** Quem decidiu o valor (FeatureManager::explain): user, account, plan, global, requires ou unknown. */
    level: 'user' | 'account' | 'plan' | 'global' | 'requires' | 'unknown';
    /** Em todos os planos (o plano não liga nem desliga). */
    base: boolean;
    /** level requires: a chave de que esta depende. */
    requires: string | null;
}
