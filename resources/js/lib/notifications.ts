import { onBeforeUnmount, reactive } from 'vue';
import { HttpError, http } from '@/lib/http';
import { toast } from '@/lib/toast';
import { TZ } from '@/lib/format';

/**
 * Central de notificações (sino do cabeçalho): contadores compartilhados, listas do painel e da página e as marcações,
 * todas otimistas (a tela muda na hora e volta se o servidor recusar). "Novas" (unseen) é o contador do sino e zera ao
 * abrir o painel; "não lidas" (unread) continuam até a pessoa abrir o aviso, marcar como lida ou arquivar.
 */

export type NotificationTone = 'neutral' | 'accent' | 'success' | 'warning' | 'danger';
export type NotificationFilter = 'all' | 'unread' | 'archived';

export interface AppNotification {
    id: number;
    type: string;
    category: string;
    category_label: string | null;
    icon: string;
    tone: NotificationTone;
    /** Quem agiu: o começo do título vai em negrito. */
    actor: string | null;
    title: string;
    body: string | null;
    /** Caminho do app (navegação pelo Inertia) ou endereço externo (mailto:). */
    url: string | null;
    external: boolean;
    /** Eventos juntados neste aviso ("Ana e mais 2 pessoas assinaram"). */
    count: number;
    read: boolean;
    seen: boolean;
    archived: boolean;
    created_at: string | null;
}

export interface NotificationSummary {
    unseen: number;
    unread: number;
}

interface FeedResponse {
    items: AppNotification[];
    next: string | null;
    summary: NotificationSummary;
}

interface UpdateResponse {
    ids: number[];
    summary: NotificationSummary;
}

export interface FeedState {
    items: AppNotification[];
    next: string | null;
    filter: NotificationFilter;
    category: string | null;
    loading: boolean;
    loadingMore: boolean;
    loaded: boolean;
    error: boolean;
}

/** Contadores do sino, os mesmos em todas as listas abertas (painel e página). */
export const summary = reactive<NotificationSummary>({ unseen: 0, unread: 0 });

/** Listas abertas agora e como recarregar cada uma: as marcações atualizam todas (o mesmo aviso pode estar no painel e na página). */
const feeds = new Map<FeedState, () => Promise<void>>();

export function applySummary(s: NotificationSummary | null | undefined): void {
    if (!s) return;
    summary.unseen = s.unseen;
    summary.unread = s.unread;
}

/** "9+" no contador. */
export function badgeLabel(n: number): string {
    return n > 9 ? '9+' : String(n);
}

const TITLE_PREFIX = /^\(\d+\+?\)\s/;

/** Título da aba com o contador do sino na frente, como "(3) Envelopes · ODSign". */
export function titleWithCount(title: string): string {
    const clean = title.replace(TITLE_PREFIX, '');
    return summary.unseen > 0 ? `(${badgeLabel(summary.unseen)}) ${clean}` : clean;
}

/** Lista de avisos (painel ou página), registrada enquanto o componente existe. */
export function useNotificationFeed(filter: NotificationFilter = 'all', category: string | null = null, limit = 20) {
    const state = reactive<FeedState>({ items: [], next: null, filter, category, loading: false, loadingMore: false, loaded: false, error: false });
    let seq = 0;

    async function fetchPage(cursor: string | null): Promise<FeedResponse> {
        const params: Record<string, string | number> = { filter: state.filter, limit };
        if (state.category) params.category = state.category;
        if (cursor) params.cursor = cursor;
        return http<FeedResponse>(route('notifications.feed', params));
    }

    /** Recarrega do começo (troca de aba ou de categoria, aviso novo, "Desfazer"). */
    async function load(): Promise<void> {
        const mine = ++seq;
        state.loading = true;
        state.error = false;
        try {
            const data = await fetchPage(null);
            if (mine !== seq) return;
            state.items = data.items;
            state.next = data.next;
            state.loaded = true;
            applySummary(data.summary);
        } catch {
            if (mine === seq) state.error = true;
        } finally {
            if (mine === seq) state.loading = false;
        }
    }

    async function more(): Promise<void> {
        if (!state.next || state.loadingMore) return;
        const mine = seq;
        state.loadingMore = true;
        try {
            const data = await fetchPage(state.next);
            if (mine !== seq) return;
            const known = new Set(state.items.map((n) => n.id));
            state.items.push(...data.items.filter((n) => !known.has(n.id)));
            state.next = data.next;
            applySummary(data.summary);
        } catch {
            toast('Não foi possível carregar mais notificações. Tente de novo.', 'error');
        } finally {
            state.loadingMore = false;
        }
    }

    feeds.set(state, load);
    onBeforeUnmount(() => feeds.delete(state));

    return { state, load, more };
}

// ---------------------------------------------------------------- marcações

type Action = 'read' | 'unread' | 'archive' | 'unarchive';

async function send(action: Action, body: { ids?: number[]; all?: boolean; category?: string | null }): Promise<UpdateResponse> {
    const data = await http<UpdateResponse>(route('notifications.update'), 'POST', { action, ...body, category: body.category ?? undefined });
    applySummary(data.summary);
    return data;
}

function reloadAll(): void {
    feeds.forEach((load) => void load());
}

/** Ação do "Desfazer" do toast: devolve o estado anterior e recarrega as listas. */
function undo(action: Action, ids: number[]): void {
    send(action, { ids })
        .then(reloadAll)
        .catch(() => toast('Não foi possível desfazer. Tente de novo.', 'error'));
}

/** Cópia do estado das listas para voltar atrás se o servidor recusar. */
function snapshot(): () => void {
    const saved = [...feeds.keys()].map((f) => ({ f, items: f.items.map((n) => ({ ...n })) }));
    const counts = { ...summary };
    return () => {
        saved.forEach(({ f, items }) => (f.items = items));
        applySummary(counts);
    };
}

function failed(e: unknown, restore: () => void): void {
    restore();
    toast(e instanceof HttpError && e.status === 403 ? e.message : 'Não foi possível atualizar as notificações. Tente de novo.', 'error');
}

/** Marca o mesmo aviso em todas as listas abertas. */
function patch(id: number, changes: Partial<AppNotification>): void {
    feeds.forEach((_, feed) => feed.items.forEach((n) => n.id === id && Object.assign(n, changes)));
}

export async function markRead(n: AppNotification): Promise<void> {
    if (n.read) return;
    const restore = snapshot();
    if (!n.archived) summary.unread = Math.max(0, summary.unread - 1);
    patch(n.id, { read: true, seen: true });
    try {
        await send('read', { ids: [n.id] });
    } catch (e) {
        failed(e, restore);
    }
}

export async function toggleRead(n: AppNotification): Promise<void> {
    if (!n.read) return markRead(n);
    const restore = snapshot();
    if (!n.archived) summary.unread++;
    patch(n.id, { read: false });
    try {
        await send('unread', { ids: [n.id] });
    } catch (e) {
        failed(e, restore);
    }
}

/**
 * Arquiva (dá o aviso por resolvido: sai da caixa de entrada e conta como lido) ou devolve à caixa de entrada; com
 * "Desfazer", que também devolve o "não lida" de quem estava assim.
 */
export async function setArchived(n: AppNotification, archived: boolean): Promise<void> {
    const restore = snapshot();
    const wasUnread = !n.read;
    feeds.forEach((_, feed) => {
        if ((feed.filter === 'archived') !== archived) feed.items = feed.items.filter((x) => x.id !== n.id);
        else feed.items.forEach((x) => x.id === n.id && Object.assign(x, archived ? { archived, read: true, seen: true } : { archived }));
    });
    if (archived && wasUnread) summary.unread = Math.max(0, summary.unread - 1);
    try {
        await send(archived ? 'archive' : 'unarchive', { ids: [n.id] });
        toast(archived ? 'Notificação arquivada.' : 'Notificação devolvida à caixa de entrada.', 'success', {
            label: 'Desfazer',
            run: () =>
                archived
                    ? send('unarchive', { ids: [n.id] })
                          .then(() => (wasUnread ? send('unread', { ids: [n.id] }) : undefined))
                          .then(reloadAll)
                          .catch(() => toast('Não foi possível desfazer. Tente de novo.', 'error'))
                    : undo('archive', [n.id]),
        });
    } catch (e) {
        failed(e, restore);
    }
}

/** "Marcar todas como lidas" (na categoria, se houver), com "Desfazer". */
export async function markAllRead(category: string | null = null): Promise<void> {
    if (!summary.unread) return;
    const restore = snapshot();
    feeds.forEach((_, feed) =>
        feed.items.forEach((n) => {
            if (!n.archived && (!category || n.category === category)) Object.assign(n, { read: true, seen: true });
        }),
    );
    if (!category) summary.unread = 0;
    try {
        const { ids } = await send('read', { all: true, category });
        if (ids.length) {
            toast(ids.length === 1 ? '1 notificação marcada como lida.' : `${ids.length} notificações marcadas como lidas.`, 'success', { label: 'Desfazer', run: () => undo('unread', ids) });
        }
    } catch (e) {
        failed(e, restore);
    }
}

/** "Arquivar lidas" (na categoria, se houver), com "Desfazer". */
export async function archiveRead(category: string | null = null): Promise<void> {
    const restore = snapshot();
    feeds.forEach((_, feed) => {
        if (feed.filter !== 'archived') feed.items = feed.items.filter((n) => !n.read || (category !== null && n.category !== category));
    });
    try {
        const { ids } = await send('archive', { all: true, category });
        if (!ids.length) {
            toast('Não há notificações lidas para arquivar.', 'info');
            return;
        }
        toast(ids.length === 1 ? '1 notificação arquivada.' : `${ids.length} notificações arquivadas.`, 'success', { label: 'Desfazer', run: () => undo('unarchive', ids) });
        reloadAll();
    } catch (e) {
        failed(e, restore);
    }
}

/** Abriu o painel ou a página: zera o contador do sino (os avisos continuam não lidos). */
export async function markSeen(): Promise<void> {
    if (!summary.unseen) return;
    summary.unseen = 0;
    try {
        applySummary(await http<NotificationSummary>(route('notifications.seen'), 'POST'));
    } catch {
        // o contador volta na próxima consulta
    }
}

export async function refreshSummary(): Promise<NotificationSummary | null> {
    try {
        const s = await http<NotificationSummary>(route('notifications.summary'));
        applySummary(s);
        return s;
    } catch {
        return null;
    }
}

// ---------------------------------------------------------------- datas

const dayFmt = new Intl.DateTimeFormat('en-CA', { timeZone: TZ, year: 'numeric', month: '2-digit', day: '2-digit' });

function dayNumber(d: Date): number {
    const [y, m, day] = dayFmt.format(d).split('-').map(Number);
    return Date.UTC(y, m - 1, day) / 86_400_000;
}

/** Grupo da lista pelo dia no fuso de exibição: Hoje, Ontem, Últimos 7 dias, Mais antigas. */
export function dateGroup(iso: string | null): string {
    if (!iso) return 'Mais antigas';
    const diff = dayNumber(new Date()) - dayNumber(new Date(iso));
    if (diff <= 0) return 'Hoje';
    if (diff === 1) return 'Ontem';
    if (diff < 7) return 'Últimos 7 dias';
    return 'Mais antigas';
}
