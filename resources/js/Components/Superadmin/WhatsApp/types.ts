import { formatDate, TZ } from '@/lib/format';

/** Tipos da página Superadmin › WhatsApp (espelho do WhatsAppController). */
export interface WaPreviewData {
    header: string | null;
    /** Imagem do cabeçalho (modelos com mídia). */
    image?: string | null;
    body: string;
    footer: string | null;
    buttons: { type: string; text: string }[];
}

/** Botão do editor: link de acompanhamento, link pessoal de assinatura ou resposta rápida. */
export interface WaFormButton {
    type: 'track' | 'link' | 'reply';
    text: string;
}

export interface WaParameter {
    key: string;
    component: 'header' | 'body' | 'button';
    name: string;
    label: string;
    index?: number;
    url?: string;
    /** Botão: "url" (link) ou "copy_code" (copiar código); cabeçalho: "image". */
    kind?: 'url' | 'copy_code' | 'image';
}

export type WaCategory = 'UTILITY' | 'MARKETING' | 'AUTHENTICATION';

export interface WaTemplateForm {
    name: string;
    language: string;
    category: WaCategory;
    header: string;
    header_image: string;
    body: string;
    footer: string;
    buttons: WaFormButton[];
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
    /** Imagem do cabeçalho (não entra no texto). */
    media?: boolean;
}

/** Aba Jornadas (espelho de WhatsAppController::journeys). */
export interface WaJourneyStep {
    key: string;
    label: string;
    kind: 'account' | 'marketing';
    ready: boolean;
    scheduled: number;
    sent: number;
    failed: number;
    control: number;
    skipped: number;
    delivered: number;
    read: number;
    clicked: number;
    replied: number;
    optouts: number;
    cost: number;
    /** Etapa de quem conversou pelo chat do site e não se cadastrou (conversão = cadastro em até 14 dias). */
    lead: boolean;
    conversions: number;
}

export interface WaJourneySend {
    id: number;
    step: string;
    step_label: string;
    /** O usuário ou, nas etapas do chat do site, o nome informado pelo contato. */
    user: string | null;
    /** Contato do chat do site (sem cadastro). */
    lead: boolean;
    account: { id: number; name: string } | null;
    status: string;
    status_label: string;
    reason: string | null;
    due_at: string | null;
    sent_at: string | null;
    clicks: number;
    reply: string | null;
}

export interface WaJourneySettings {
    enabled: boolean;
    budget: number;
    cost_marketing: number;
    cost_utility: number;
    control_pct: number;
    review_url: string;
    support_hours: string;
}

export interface WaJourneyTemplate {
    name: string;
    label: string;
    category: WaCategory;
    /** Situação na Meta (null: ainda não criado). */
    status: string | null;
    status_label: string | null;
    /** Categoria que a Meta deu (pode reclassificar). */
    category_now: string | null;
}

export interface WaJourneys {
    settings: WaJourneySettings;
    templates: WaJourneyTemplate[];
    number: WaNumber | null;
    portfolio_limit: number | 'unlimited' | null;
    budget_used: number;
    /** Usuários que pediram para parar o marketing pelo WhatsApp (de users, os ativos sem Superadmin). */
    stopped: number;
    users: number;
    /** Contatos do chat do site com WhatsApp e, deles, os que responderam "Agora não" ou pediram para parar. */
    leads: number;
    lead_stopped: number;
    steps: WaJourneyStep[];
    recent: WaJourneySend[];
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
    api_version: string;
    snapshot: WaSnapshot;
    templates_synced_at: string | null;
    webhook: { url: string; verify_token: string | null; last_event_at: string | null; fields: string[] };
}

/** Chat: conversa na lista (WhatsAppChat::row). */
export interface WaChatRow {
    id: number;
    title: string;
    phone: string;
    avatar_url: string | null;
    preview: string | null;
    direction: 'in' | 'out' | null;
    last_message_at: string | null;
    unread: number;
    mode: 'ai' | 'human';
    assignee: { id: number; name: string } | null;
    /** Mensagem livre da equipe agora (a janela de 24 h). */
    window_open: boolean;
    verified: boolean;
    account: string | null;
    has_inbound: boolean;
}

/** Chat: conversa aberta (WhatsAppChat::detail). */
export interface WaChatDetail extends WaChatRow {
    name: string | null;
    /** Nome do perfil do WhatsApp, quando é diferente do contato (o "~nome" do WhatsApp). */
    profile_name: string | null;
    /** Nome salvo pela equipe (null: o nome vem do cadastro). */
    contact_name: string | null;
    user: { id: number; name: string; email: string; phone_verified: boolean; superadmin: boolean } | null;
    account_info: { id: number; name: string; plan: string | null; status: string } | null;
    verified_user: { id: number; name: string; email: string; at: string | null } | null;
    window_ends_at: string | null;
    number: string | null;
}

/** Chat: arquivo ou localização de uma mensagem (WhatsAppChat::mediaItem). url null: indisponível (error diz por quê). */
export interface WaChatMedia {
    type: 'image' | 'video' | 'audio' | 'document' | 'sticker' | 'location';
    mime?: string | null;
    name?: string | null;
    size?: number | null;
    voice?: boolean;
    url: string | null;
    error?: string | null;
}

/** Chat: item da conversa (WhatsAppChat::items): recebida, enviada ou registro de atendimento. */
export interface WaChatItem {
    key: string;
    kind: 'in' | 'out' | 'event';
    at: string | null;
    text: string | null;
    id?: number;
    type?: string;
    type_label?: string | null;
    intent?: string | null;
    source?: 'ai' | 'team' | 'auto' | 'template';
    label?: string;
    template?: string | null;
    /** Conta que enviou (convites, lembretes e avisos de envelope). */
    account?: string | null;
    /** Aviso de envelope (convite, lembrete, código de assinatura, concluído). */
    envelope_notice?: boolean;
    counts_quota?: boolean;
    buttons?: string[];
    media?: WaChatMedia | null;
    status?: string;
    status_label?: string;
    error?: string | null;
    action?: string;
}

export interface WaChatCounts {
    waiting: number;
    mine: number;
    unread: number;
}

export interface WaChatList {
    conversations: WaChatRow[];
    more: boolean;
    counts: WaChatCounts;
}

/**
 * Resumo da conta ao lado da conversa (WhatsAppChat::summary), pelos módulos de quem vê: a conta e o uso só com Contas,
 * a cobrança vencida só com Cobranças. Null: a conversa não é de nenhum usuário.
 */
export interface WaChatSummary {
    user: {
        id: number;
        name: string;
        email: string;
        last_login_at: string | null;
        /** session: logado no app; verified: código no e-mail; hint: só o mesmo celular (não confirmado). */
        identity: 'session' | 'verified' | 'hint';
        can_impersonate: boolean;
    };
    /** status: a situação do plano (AccountUsage::status: active, trial, free, free_ended, canceled, overdue, awaiting_plan, suspended) ou deleted. */
    account: { id: number; name: string; active: boolean; plan: string | null; status: string; status_label: string; envelopes: { used: number; limit: number | null } } | null;
    /** oldest_due: data pura (aaaa-mm-dd) da cobrança vencida mais antiga; days: há quantos dias venceu. */
    billing: { account_id: number; overdue_count: number; overdue_total: number; oldest_due: string | null; days: number | null } | null;
}

export interface WaChatThread {
    conversation: WaChatDetail;
    counts: WaChatCounts;
    summary: WaChatSummary | null;
    items: WaChatItem[];
    has_more: boolean;
}

/** Chat: contato da agenda da Nova conversa (WhatsAppChat::contacts), um por número. */
export interface WaChatContact {
    number: string;
    phone: string;
    name: string;
    detail: string;
    source: 'manual' | 'user' | 'signup' | 'recipient' | 'whatsapp';
    conversation_id: number | null;
    avatar_url: string | null;
}

export interface WaChatContacts {
    contacts: WaChatContact[];
    more: boolean;
    /** Número digitado na busca que não está na agenda. */
    typed: { number: string; phone: string } | null;
}

/** Chat: modelo aprovado que a equipe envia (WhatsAppChat::templates), com os campos já preenchidos. */
export interface WaChatTemplate {
    id: number;
    name: string;
    language: string;
    category: string;
    category_label: string;
    /** Texto com os {{…}} do modelo (a prévia troca pelo que a equipe digita). */
    preview: WaPreviewData;
    fields: { key: string; name: string; component: 'header' | 'body' | 'button'; label: string; hint: string; value: string }[];
    /** Motivo para não enviar a este número (marketing para quem pediu para parar ou só aparece como signatário). */
    blocked: string | null;
}

/** Resposta rápida (atalho "/" na caixa de mensagem). */
export interface WaQuickReply {
    shortcut: string;
    text: string;
}

/** Arquivos que a Meta aceita, por tipo (WhatsAppChat::mediaRules). */
export type WaMediaType = 'image' | 'video' | 'audio' | 'document';
export type WaMediaRules = Record<WaMediaType, { label: string; max: number; accept: string }>;

/** Quem atende a conversa, para o selo da lista e do cabeçalho. */
export function modeBadge(c: Pick<WaChatRow, 'mode' | 'assignee'>, me: number): { label: string; tone: Tone } {
    if (c.mode === 'ai') return { label: 'Automático', tone: 'neutral' };
    if (!c.assignee) return { label: 'Aguardando equipe', tone: 'warning' };
    return c.assignee.id === me ? { label: 'Com você', tone: 'success' } : { label: c.assignee.name, tone: 'info' };
}

/** Filas da triagem do Atendimento (?fila=, WhatsAppChat::QUEUES). */
export type WaChatQueue = 'aguardando' | 'comigo' | 'nao-lidas';

/** Superadmin › Atendimento (WhatsAppChatController::screen). */
export interface WaChat extends WaChatList {
    support_hours: string;
    open: number | null;
    /** Fila do link (?fila=); null: todas. */
    queue: WaChatQueue | null;
    me: number;
    quick_replies: WaQuickReply[];
    media: WaMediaRules;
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

/** Formatação do WhatsApp em HTML seguro (lib/chatFormat). */
export { waFormat } from '@/lib/chatFormat';

const WEEKDAY = new Intl.DateTimeFormat('pt-BR', { timeZone: TZ, weekday: 'long' });

/** Dia como o WhatsApp mostra no Chat: "Hoje", "Ontem", o dia da semana até 6 dias atrás e, antes disso, a data (GMT-3). */
export function waDay(iso: string | null | undefined): string {
    if (!iso) return '';
    const date = formatDate(iso, false);
    const ago = Array.from({ length: 7 }, (_, n) => formatDate(new Date(Date.now() - n * 86400000).toISOString(), false)).indexOf(date);
    if (ago === 0) return 'Hoje';
    if (ago === 1) return 'Ontem';
    if (ago > 1) {
        const weekday = WEEKDAY.format(new Date(iso));
        return weekday.charAt(0).toUpperCase() + weekday.slice(1);
    }
    return date;
}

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
