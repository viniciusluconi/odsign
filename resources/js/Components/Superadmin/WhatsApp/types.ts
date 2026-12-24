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
    /** Botão: "url" (link), "copy_code" (copiar código) ou "quick_reply" (resposta); cabeçalho: "document" (o PDF). */
    kind?: 'url' | 'copy_code' | 'quick_reply' | 'document';
}

export type WaCategory = 'UTILITY' | 'AUTHENTICATION';

export interface WaTemplateForm {
    name: string;
    language: string;
    category: WaCategory;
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
    category: WaCategory;
    variables: string[];
    quota: boolean;
    recommended: string | null;
    /** Ação usada quando esta não tem modelo pronto (ex.: reenvio usa o convite). */
    fallback: string | null;
    template_id: number | null;
    active: boolean;
    mapping: Record<string, string>;
    required: boolean | null;
    /** Assinatura pelo WhatsApp: ID do Flow de confirmação (CPF e aceite) publicado na Meta; null nas demais ações. */
    flow_id: string | null;
    flow_document_id: string | null;
    /** O modelo leva o PDF no cabeçalho, preenchido pelo app. */
    document: boolean;
    ready: boolean;
    issues: string[];
    warnings: string[];
    /** Modelo da conta que melhor corresponde à ação (associação automática). */
    suggested: number | null;
    sent_month: number;
    /**
     * Texto comum, o mesmo no QR Code e na conversa aberta da Cloud API: a prévia com os dados de exemplo (null: a ação
     * só sai pelo modelo), o texto editável (o editado ou o padrão, com {{variaveis}}) e o padrão para restaurar.
     */
    text_preview: string | null;
    text_template: string | null;
    text_default: string | null;
    text_variables: { key: string; label: string }[];
    /** Variáveis que o texto precisa ter (o código ou o link). */
    text_required: string[];
    /** Valores de exemplo já prontos para o texto (primeiro nome, link por extenso). */
    text_examples: Record<string, string>;
    compatible: { id: number; auto: Record<string, string> }[];
}

/** Texto comum na Cloud API com a conversa aberta (a pessoa escreveu ao número nas últimas 24 h). */
export interface WaSessionText {
    enabled: boolean;
    /** Conversas abertas agora. */
    open: number;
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
    /** Endereços do webhook: o do número (desvio), o da conta (desvio) e o do app. */
    webhook_configuration?: { phone_number?: string; whatsapp_business_account?: string; application?: string };
}

export interface WaSnapshot {
    fetched_at: string | null;
    error: string | null;
    stale?: boolean;
    waba: Record<string, any> | null;
    numbers: WaNumber[];
    subscribed: boolean | null;
    token: { valid: boolean; expires_at?: number | null; type?: string | null; scopes?: string[]; app_name?: string | null; error?: string } | null;
    events?: Record<string, { at: string; value: Record<string, any> }>;
}

/** Portfólio autorizado na tela da Meta, com os números e os usuários do sistema dele. */
export interface WaMetaBusiness {
    id: string;
    name: string;
    numbers: { id: string; number: string; name: string; status: string; account_id: string; account: string }[];
    system_users: { id: string; name: string }[];
}

export interface WaConnection {
    configured: boolean;
    active: boolean;
    env: boolean;
    /** Aba Conexão: credenciais com os segredos mascarados (IntegrationController::presented). */
    credentials: Record<string, string | null>;
    /** O .env deste servidor tem um WhatsApp completo (vale com a integração desligada no painel). */
    env_available: boolean;
    last_test_ok: boolean | null;
    last_error: string | null;
    tested_at: string | null;
    waba_id: string | null;
    phone_number_id: string | null;
    app_ready: boolean;
    /** Conexão pela tela da Meta: aplicativo pronto, se foi por ela a conexão em uso e, na volta, os números a escolher. */
    meta: { ready: boolean; in_use: boolean; redirect_uri: string; choices: WaMetaBusiness[] | null };
    api_version: string;
    snapshot: WaSnapshot;
    templates_synced_at: string | null;
    webhook: { url: string; verify_token: string | null; last_event_at: string | null; fields: string[] };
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

/** Formatação do WhatsApp em HTML seguro (lib/waFormat). */
export { waFormat } from '@/lib/waFormat';

export const QUALITY: Record<string, { label: string; tone: Tone }> = {
    GREEN: { label: 'Alta', tone: 'success' },
    YELLOW: { label: 'Média', tone: 'warning' },
    RED: { label: 'Baixa', tone: 'danger' },
    UNKNOWN: { label: 'Sem avaliação', tone: 'neutral' },
    NA: { label: 'Sem avaliação', tone: 'neutral' },
};

/** TIER_250 → "250 pessoas/dia" (limite de envio do portfólio). */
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

/** WhatsApp por QR Code (WAHA, WhatsAppQrController::presented): o número conectado, o freio e a configuração. */
export interface WaQrConnection {
    /** Em uso no lugar da Cloud API (um método por vez). */
    active: boolean;
    configured: boolean;
    /** Leu o QR Code e não foi desconectado. */
    paired: boolean;
    status: string;
    status_label: string;
    number: string | null;
    name: string | null;
    checked_at: string | null;
    paused_until: string | null;
    pause_reason: string | null;
    capping: { cappingStatus?: string; totalQuota?: number; usedQuota?: number; cycleEnd?: number } | null;
    error: string | null;
    limit_reached: string | null;
    settings: { api_url: string; api_key: string | null; session: string; webhook_url: string | null; hourly_limit: number; daily_limit: number; min_interval: number };
    default_webhook_url: string;
}

export type WaMethod = 'cloud' | 'qr';
