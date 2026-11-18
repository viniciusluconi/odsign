import type { Component } from 'vue';
import {
    Accessibility,
    Blocks,
    Clock,
    CreditCard,
    GitBranch,
    HardDrive,
    LayoutGrid,
    LogIn,
    Mail,
    MessageCircle,
    MessageSquareText,
    Palette,
    PenLine,
    ShieldCheck,
    Stamp,
    ToggleRight,
    Webhook,
} from '@/icons';

/**
 * Tipos e apresentação comuns de Superadmin › Revisões de IA (página, fila, tabelas e gaveta): um só mapa de situação →
 * cor e um só ícone por categoria e por item, para as telas não divergirem.
 */
export type ReviewStatus = 'queued' | 'running' | 'integro' | 'nao_integro' | 'error' | 'canceled';
export type Tone = 'success' | 'danger' | 'warning' | 'info' | 'neutral';

export interface ReviewCategory {
    key: string;
    label: string;
    description: string;
}

/** Item do catálogo (o que pode ser revisado). */
export interface ReviewItem {
    key: string;
    name: string;
    description: string | null;
    category: string;
    doc: string;
}

/** Última revisão de um item (a que rodou ou está rodando; as da fila ficam em `queue`). */
export interface ReviewSummary {
    id: number;
    status: ReviewStatus;
    status_label: string;
    last_review_at: string | null;
    last_review_iso: string | null;
    available_at: string | null;
    available_at_label: string | null;
    findings: number;
    pending: number;
    /** Pendentes de gravidade alta ou média (as que pedem atenção). */
    pending_major: number;
}

export interface QueueEntry {
    id: number;
    key: string;
    status: 'running' | 'queued';
    position: number;
    started_at: string | null;
    requested_at: string | null;
    requested_by: string | null;
    cancel_requested: boolean;
}

export interface HistoryRow {
    id: number;
    key: string;
    category: string;
    status: ReviewStatus;
    status_label: string;
    started_at: string | null;
    finished_at: string | null;
    minutes: number | null;
    requested_by: string | null;
    findings: number;
    pending: number;
    pending_major: number;
    changed_files: number;
}

export interface Paginated<T> {
    data: T[];
    meta: { current_page: number; last_page: number; total: number; per_page: number };
}

export const STATUS_TONE: Record<ReviewStatus, Tone> = {
    queued: 'neutral',
    running: 'info',
    integro: 'success',
    nao_integro: 'danger',
    error: 'danger',
    canceled: 'neutral',
};

export const statusTone = (status: string): Tone => STATUS_TONE[status as ReviewStatus] ?? 'neutral';

/**
 * A última revisão pede atenção: não íntegra, com erro ou com achado alto ou médio sem correção. Pendência baixa (observação
 * que a IA deixou num item íntegro) aparece nos achados, sem alerta.
 */
export const needsAttention = (r: ReviewSummary | null | undefined): boolean => !!r && (r.status === 'nao_integro' || r.status === 'error' || r.pending_major > 0);

/** Íntegro na última revisão, sem pendência alta ou média. */
export const isIntact = (r: ReviewSummary | null | undefined): boolean => !!r && r.status === 'integro' && !r.pending_major;

/** "2 pendentes" ou, só com as de gravidade baixa, "2 pendentes (baixa)". */
export const pendingText = (pending: number, major: number): string => `${pending} ${pending === 1 ? 'pendente' : 'pendentes'}${major ? '' : ' (baixa)'}`;

export const CATEGORY_ICON: Record<string, Component> = {
    interface: Palette,
    app: ToggleRight,
    superadmin: ShieldCheck,
    others: Blocks,
    integrations: Webhook,
};

/** Ícone próprio de alguns itens (áreas da interface e integrações); os outros usam o da categoria. */
const ITEM_ICON: Record<string, Component> = {
    'ui.components': Blocks,
    'ui.superadmin': ShieldCheck,
    'ui.app': LayoutGrid,
    'ui.signing': PenLine,
    'ui.access': Accessibility,
    'integration.asaas': CreditCard,
    'integration.s3': HardDrive,
    'integration.mail': Mail,
    'integration.webhooks': Webhook,
    'integration.github': GitBranch,
    'integration.whatsapp': MessageCircle,
    'integration.sms': MessageSquareText,
    'integration.freetsa': Clock,
    'integration.icp_seal': Stamp,
    'integration.google': LogIn,
};

export const itemIcon = (key: string, category: string): Component => ITEM_ICON[key] ?? CATEGORY_ICON[category] ?? Blocks;

/** "12 min", "1 h 05 min". */
export function duration(minutes: number | null | undefined): string {
    if (!minutes) return '—';
    if (minutes < 60) return `${minutes} min`;
    const h = Math.floor(minutes / 60);
    const m = minutes % 60;
    return m ? `${h} h ${String(m).padStart(2, '0')} min` : `${h} h`;
}

/** "cerca de 1 h 30 min" para n revisões com a duração média. */
export const estimate = (n: number, average: number): string => `cerca de ${duration(Math.max(1, Math.round((n * average) / 5) * 5))}`;
