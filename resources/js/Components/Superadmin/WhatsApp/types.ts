/** Tipos da página Superadmin › WhatsApp (espelho do WhatsAppController). */
export interface WaPreviewData {
    header: string | null;
    body: string;
    footer: string | null;
    buttons: { type: string; text: string }[];
}

export interface WaParameter {
    key: string;
    component: 'header' | 'body' | 'button';
    name: string;
    label: string;
    index?: number;
    url?: string;
    /** Botão: "url" (link) ou "copy_code" (copiar código). */
    kind?: 'url' | 'copy_code';
}

export interface WaTemplateForm {
    name: string;
    language: string;
    category: 'UTILITY' | 'AUTHENTICATION';
    header: string;
    body: string;
    footer: string;
    button_text: string;
    security_recommendation: boolean;
    code_expiration_minutes: number;
}

export interface WaTemplate {
    id: number;
    meta_id: string | null;
    name: string;
    language: string;
    language_label: string;
    category: string;
    category_label: string;
    status: string;
    status_label: string;
    quality: string | null;
    quality_label: string | null;
    rejected_reason: string | null;
    status_detail: string | null;
    preview: WaPreviewData;
    parameters: WaParameter[];
    form: WaTemplateForm | null;
    used_by: string[];
    updated_at: string | null;
}

export interface WaAction {
    key: string;
    group: string;
    group_label: string;
    label: string;
    description: string;
    category: 'AUTHENTICATION' | 'UTILITY';
    variables: string[];
    quota: boolean;
    recommended: string | null;
    /** Ação usada quando esta não tem modelo pronto (ex.: reenvio usa o convite). */
    fallback: string | null;
    template_id: number | null;
    active: boolean;
    mapping: Record<string, string>;
    required: boolean | null;
    ready: boolean;
    issues: string[];
    warnings: string[];
    /** Modelo da conta que melhor corresponde à ação (associação automática). */
    suggested: number | null;
    sent_month: number;
    compatible: { id: number; auto: Record<string, string> }[];
}

export interface WaVariable {
    key: string;
    label: string;
    example: string;
    button?: boolean;
}

export interface WaNumber {
    id: string;
    display_phone_number?: string;
    verified_name?: string;
    quality_rating?: string;
    code_verification_status?: string;
    name_status?: string;
    status?: string;
    platform_type?: string;
    account_mode?: string;
    throughput?: { level?: string };
    whatsapp_business_manager_messaging_limit?: string;
    messaging_limit_tier?: string;
    is_official_business_account?: boolean;
    health_status?: { can_send_message?: string };
}

export interface WaSnapshot {
    fetched_at: string | null;
    error: string | null;
    stale?: boolean;
    waba: Record<string, any> | null;
    numbers: WaNumber[];
    subscribed: boolean | null;
    token: { valid: boolean; expires_at?: number | null; type?: string | null; scopes?: string[]; error?: string } | null;
    events?: Record<string, { at: string; value: Record<string, any> }>;
}

export interface WaConnection {
    configured: boolean;
    active: boolean;
    env: boolean;
    last_test_ok: boolean | null;
    last_error: string | null;
    tested_at: string | null;
    waba_id: string | null;
    phone_number_id: string | null;
    app_ready: boolean;
    api_version: string;
    snapshot: WaSnapshot;
    templates_synced_at: string | null;
    webhook: { url: string; verify_token: string | null; last_event_at: string | null; fields: string[] };
}

export interface WaMessage {
    id: number;
    created_at: string | null;
    action: string;
    action_label: string;
    template: string | null;
    to: string;
    who: string | null;
    account: { id: number; name: string } | null;
    status: string;
    status_label: string;
    error: string | null;
    counts_quota: boolean;
    pricing: string | null;
    billable: boolean | null;
    sent_at: string | null;
    delivered_at: string | null;
    read_at: string | null;
}

export interface WaKpis {
    month_total: number;
    delivered: number;
    read: number;
    failed: number;
    skipped: number;
    approved: number;
    pending: number;
    templates: number;
}

export type Tone = 'success' | 'danger' | 'warning' | 'info' | 'neutral' | 'accent';

export const TEMPLATE_TONE: Record<string, Tone> = {
    APPROVED: 'success',
    PENDING: 'warning',
    IN_APPEAL: 'info',
    REJECTED: 'danger',
    PAUSED: 'warning',
    DISABLED: 'danger',
    LIMIT_EXCEEDED: 'danger',
    LOCKED: 'danger',
    PENDING_DELETION: 'neutral',
    DELETED: 'neutral',
    ARCHIVED: 'neutral',
};

export const MESSAGE_TONE: Record<string, Tone> = { queued: 'neutral', accepted: 'info', sent: 'info', delivered: 'success', read: 'success', failed: 'danger', skipped: 'warning' };

export const QUALITY: Record<string, { label: string; tone: Tone }> = {
    GREEN: { label: 'Alta', tone: 'success' },
    YELLOW: { label: 'Média', tone: 'warning' },
    RED: { label: 'Baixa', tone: 'danger' },
    UNKNOWN: { label: 'Sem avaliação', tone: 'neutral' },
    NA: { label: 'Sem avaliação', tone: 'neutral' },
};

/** TIER_250 → "250 pessoas/dia" (limite do portfólio fora da janela de atendimento). */
export function tierLabel(tier: string | null | undefined): string {
    if (!tier) return '—';
    const map: Record<string, string> = { TIER_50: '50', TIER_250: '250', TIER_1K: '1.000', TIER_2K: '2.000', TIER_10K: '10.000', TIER_100K: '100.000', TIER_UNLIMITED: 'Ilimitado', TIER_NOT_SET: 'Não definido' };
    const v = map[tier] ?? tier;
    return /^\d/.test(v) ? `${v} pessoas/dia` : v;
}

export const NUMBER_STATUS: Record<string, { label: string; tone: Tone }> = {
    CONNECTED: { label: 'Conectado', tone: 'success' },
    PENDING: { label: 'Pendente', tone: 'warning' },
    DISCONNECTED: { label: 'Desconectado', tone: 'danger' },
    FLAGGED: { label: 'Sinalizado', tone: 'warning' },
    RESTRICTED: { label: 'Restrito', tone: 'danger' },
    RATE_LIMITED: { label: 'Limitado', tone: 'warning' },
    BANNED: { label: 'Banido', tone: 'danger' },
    MIGRATED: { label: 'Migrado', tone: 'neutral' },
    DELETED: { label: 'Excluído', tone: 'neutral' },
};
