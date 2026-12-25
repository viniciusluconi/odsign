import type { SmsMeasure } from '@/lib/sms';

/** Retrato do saldo guardado a cada consulta. */
export interface SmsSnapshot {
    fetched_at: string | null;
    error: string | null;
    balance: number | null;
    /** Preço do SMS em R$ e SMS que o saldo cobre; na SMS Mais, token de homologação */
    price?: number | null;
    sms?: number | null;
    sandbox?: boolean;
    /** Comtele: o painel da conta, a rota em uso e as da conta (só no Painel Novo) */
    api?: 'v4' | 'v2';
    route?: number | null;
    routes?: { id: number; name: string; product: string; price: number | null; premium: boolean }[];
}

/** Provedor de SMS da plataforma: a SMS Mais, na ordem de envio, ou a Comtele, só dos códigos da conta. */
export interface SmsProvider {
    key: 'smsmais' | 'comtele';
    label: string;
    position: number;
    /** Tipo da integração (rotas de Integrações). */
    integration: string;
    enabled: boolean;
    configured: boolean;
    has_key: boolean;
    source: 'panel' | 'env' | null;
    /** O .env deste servidor tem credenciais deste provedor (valem com a integração desligada no painel). */
    env_available: boolean;
    active: boolean;
    credentials: Record<string, string | boolean | number | null>;
    last_test_ok: boolean | null;
    last_error: string | null;
    tested_at: string | null;
    paused: { until: string; reason: string; status: number | null } | null;
    snapshot: SmsSnapshot;
    max_chars: number | null;
    lookup: boolean;
    month: number;
    webhook: { url: string | null; last_event_at: string | null };
    /** SMS Mais */
    sandbox?: boolean;
    long_sms?: boolean;
}

export interface SmsAction {
    key: string;
    group: string;
    group_label: string;
    label: string;
    description: string;
    variables: string[];
    required: string[];
    quota: boolean;
    fallback: string | null;
    active: boolean;
    /** Só na confirmação do celular: exigir antes de liberar o app. */
    required_option: boolean;
    body: string | null;
    default: string;
    text: string;
    /** Código da conta pela Comtele: sai com um texto só dele (a prévia), e o da ação espera a volta ao Firebase. */
    fixed: boolean;
    preview: string;
    measure: SmsMeasure;
    /** Texto maior que o limite do primeiro provedor (SMS Mais sem SMS longo: 160). */
    length_note: string | null;
    ready: boolean;
    issues: string[];
    sent_month: number;
}

export interface SmsAttempt {
    provider: string;
    at: string | null;
    outcome: 'accepted' | 'rejected' | 'unavailable' | 'uncertain' | 'skipped' | null;
    detail: string | null;
}

export interface SmsMessage {
    id: number;
    created_at: string;
    action: string;
    action_label: string;
    to: string;
    who: string | null;
    account: { id: number; name: string } | null;
    body: string | null;
    segments: number;
    provider: string | null;
    provider_label: string | null;
    /** Saiu pela reserva (outro provedor que não o primeiro tentado). */
    fallback: boolean;
    attempts: SmsAttempt[];
    can_check: boolean;
    status: string;
    status_label: string;
    provider_status: string | null;
    status_detail: string | null;
    error: string | null;
    counts_quota: boolean;
    reply: string | null;
    replied_at: string | null;
    sent_at: string | null;
    delivered_at: string | null;
}

export interface SmsKpis {
    month_total: number;
    month_parts: number;
    delivered: number;
    failed: number;
    skipped: number;
    uncertain: number;
    fallback: number;
    replies: number;
}

export interface SmsVariable {
    key: string;
    label: string;
    example: string;
}

export interface SmsFilters {
    status: string;
    action: string | null;
    provider: string | null;
    q: string;
}

export const SMS_TONE: Record<string, 'success' | 'warning' | 'danger' | 'neutral' | 'info' | 'accent'> = {
    queued: 'neutral',
    uncertain: 'warning',
    accepted: 'info',
    sent: 'info',
    delivered: 'success',
    read: 'success',
    failed: 'danger',
    skipped: 'warning',
    canceled: 'neutral',
};

export const ATTEMPT_LABELS: Record<string, string> = {
    accepted: 'aceitou',
    rejected: 'recusou',
    unavailable: 'fora do ar',
    uncertain: 'sem confirmação',
    skipped: 'pulado',
};

/** Situação resumida de um provedor (badge e detalhe). */
export function providerState(p: SmsProvider): { label: string; tone: 'success' | 'warning' | 'danger' | 'neutral'; detail: string } {
    const otp = p.key === 'comtele';
    if (!p.has_key) return { label: 'Não conectado', tone: 'neutral', detail: 'Informe as credenciais para usar.' };
    if (!p.enabled && otp) return { label: 'Fora de uso', tone: 'neutral', detail: 'Os códigos da conta saem pelo Firebase. Para usar a Comtele, PHONE_OTP_PROVIDER=comtele no .env deste servidor.' };
    if (!p.enabled) return { label: 'Desligado', tone: 'neutral', detail: 'Fora da ordem de envio.' };
    if (!p.configured) return { label: 'Incompleto', tone: 'warning', detail: 'Complete a configuração na aba Conexão.' };
    if (p.paused) return { label: 'Em pausa', tone: 'warning', detail: p.paused.reason };
    if (p.last_test_ok === false || p.snapshot.error) return { label: 'Com erro', tone: 'danger', detail: p.snapshot.error || p.last_error || 'Falha no último teste.' };
    return { label: otp ? 'Em uso' : 'Pronto', tone: 'success', detail: otp ? 'Códigos da conta' : p.position === 1 ? 'Principal' : 'Reserva' };
}

/** Saldo como o provedor informa: em R$ ou, no Painel Antigo da Comtele, em créditos. */
export function providerBalance(p: SmsProvider): string {
    const b = p.snapshot.balance;
    if (b === null || b === undefined) return '—';
    if (p.snapshot.api === 'v2') return `${b.toLocaleString('pt-BR')} créditos`;
    return b.toLocaleString('pt-BR', { style: 'currency', currency: 'BRL' });
}

/** Firebase nos códigos por SMS do site (integração firebase_sms, aba Conexão). */
export interface FirebaseSms {
    type: 'firebase_sms';
    active: boolean;
    /** Configuração completa e ligada. */
    ready: boolean;
    credentials: { api_key?: string | null; project_id?: string | null; app_id?: string | null };
    last_tested_at: string | null;
    last_test_ok: boolean | null;
    last_error: string | null;
}
