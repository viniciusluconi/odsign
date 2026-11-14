import { reactive } from 'vue';
import { HttpError, http } from '@/lib/http';

/**
 * Painel Ajuda (chat com o atendimento e central de ajuda): o estado mora aqui, fora dos componentes, porque o layout é
 * remontado a cada visita do Inertia e a conversa, o rascunho e a consulta periódica precisam sobreviver à navegação.
 *
 * - Consulta adaptativa: a cada 2 s esperando a IA ou a equipe (pending, digitando ou enviando), a cada 12 s com o
 *   painel aberto e parado; nada com o painel fechado ou a aba oculta (a resposta da equipe chega pelo sino).
 * - Painéis laterais exclusivos: abrir a Ajuda fecha o sino e vice-versa (evento odsign:panel na janela).
 * - O estado é de uma pessoa: trocar o usuário logado (sair e entrar sem recarregar) zera tudo (bindSupport).
 * - A consulta só roda com o painel montado (HelpPanel liga e desliga) e com o chat disponível para a pessoa.
 * - Resposta de consulta que saiu antes de um envio é descartada (epoch): nunca volta a tela para um estado antigo.
 */

export interface SupportChatMessage {
    id: number;
    from: 'me' | 'ai' | 'team' | 'auto';
    author: string | null;
    text: string;
    at: string | null;
    /** Enviando (ainda sem resposta do servidor). */
    sending?: boolean;
}

export interface SupportThread {
    messages: SupportChatMessage[];
    typing: boolean;
    /** Quem escreve agora: a IA ou alguém da equipe. */
    typing_by: 'ai' | 'team' | null;
    team: boolean;
    closed: boolean;
    awaiting_rating: boolean;
    rating: number | null;
    pending: boolean;
}

/**
 * O que a conversa na tela precisa (ChatThread), igual no app (o estado `support` daqui) e no site e na central de ajuda
 * (o estado `site` de lib/siteSupport.ts).
 */
export interface ChatView {
    /** A conversa já veio do servidor (antes, o carregando). */
    loaded: boolean;
    /** Erro da última ação, acima da caixa de mensagem. */
    error: string;
    messages: SupportChatMessage[];
    typing: boolean;
    typingBy: 'ai' | 'team' | null;
    team: boolean;
    closed: boolean;
    awaitingRating: boolean;
    rating: number | null;
    pending: boolean;
    sending: boolean;
    ratingBusy: boolean;
}

export interface HelpArticle {
    title: string;
    description: string;
    category: string;
    url: string;
}

export type SupportTab = 'chat' | 'docs';

export const PANEL_EVENT = 'odsign:panel';

export const support = reactive({
    /** Usuário dono deste estado (bindSupport zera tudo quando muda). */
    owner: null as number | null,
    /** O chat está disponível para a pessoa (sem ele, a Ajuda mostra só a central de ajuda e nada é consultado). */
    chat: false,
    /** O painel está na tela (HelpPanel montado): sem ele, a consulta para. */
    mounted: false,
    open: false,
    tab: 'chat' as SupportTab,
    loaded: false,
    error: '',
    messages: [] as SupportChatMessage[],
    typing: false,
    typingBy: null as 'ai' | 'team' | null,
    team: false,
    closed: false,
    awaitingRating: false,
    rating: null as number | null,
    pending: false,
    sending: false,
    ratingBusy: false,
    draft: '',
    /** Mensagens que a pessoa ainda não viu (botão Ajuda). */
    unread: 0,
});

let timer: ReturnType<typeof setTimeout> | undefined;
let temp = 0;
/** Muda a cada envio e a cada troca de pessoa: consulta que saiu antes é descartada. */
let epoch = 0;

const lastId = () => support.messages.reduce((max, m) => (m.id > max ? m.id : max), 0);

function apply(t: SupportThread, replace = false) {
    const confirmed = t.messages;
    if (replace) support.messages = confirmed;
    else {
        const ids = new Set(support.messages.filter((m) => m.id > 0).map((m) => m.id));
        support.messages = [...support.messages.filter((m) => m.id > 0), ...confirmed.filter((m) => !ids.has(m.id))];
    }
    support.typing = t.typing;
    support.typingBy = t.typing_by ?? null;
    support.team = t.team;
    support.closed = t.closed;
    support.awaitingRating = t.awaiting_rating;
    support.rating = t.rating;
    support.pending = t.pending;
    if (support.open) support.unread = 0;
}

const message = (e: unknown, fallback: string) => (e instanceof HttpError ? e.message : fallback);

/** Conversa: inteira ($replace, na primeira abertura) ou só o que é novo. */
export async function loadThread(replace = false): Promise<void> {
    if (!support.chat) return;
    const mine = epoch;
    try {
        const t = await http<SupportThread>(route('support.chat.show', { depois: replace ? 0 : lastId(), aberto: support.open ? 1 : 0 }));
        if (mine !== epoch) return; // um envio (ou outra pessoa) mudou a conversa enquanto esta consulta voltava
        apply(t, replace);
        support.loaded = true;
        support.error = '';
    } catch (e) {
        if (mine === epoch) support.error = message(e, 'Não foi possível carregar a conversa. Tente de novo.');
    }
}

function waiting(): boolean {
    return support.sending || support.pending || support.typing;
}

/** Próxima consulta: 2 s esperando resposta, 12 s parado; só com o painel aberto na aba visível. */
export function schedule(): void {
    clearTimeout(timer);
    if (!support.open || !support.mounted || !support.chat || support.tab !== 'chat' || document.visibilityState !== 'visible') return;
    timer = setTimeout(
        async () => {
            await loadThread();
            schedule();
        },
        waiting() ? 2_000 : 12_000,
    );
}

/**
 * Mensagem da pessoa, com a tela do app em que ela está. Para falar com a equipe, ela pede na conversa (a IA chama).
 * false: não foi, e o texto volta para a caixa; true também quando a conversa mudou de dono no meio (nada volta).
 */
export async function sendMessage(text: string, screen?: string): Promise<boolean> {
    const body = text.trim();
    if (!body || support.sending || !support.chat) return false;
    epoch++;
    const mine = epoch;
    support.sending = true;
    support.error = '';
    const optimistic: SupportChatMessage = { id: -++temp, from: 'me', author: null, text: body, at: new Date().toISOString(), sending: true };
    support.messages.push(optimistic);
    try {
        const t = await http<SupportThread>(route('support.chat.send'), 'POST', { text: body, intent: 'text', tela: screen ?? null, depois: lastId() });
        if (mine !== epoch) return true;
        support.messages = support.messages.filter((m) => m.id !== optimistic.id);
        apply(t);
        return true;
    } catch (e) {
        if (mine !== epoch) return true;
        // Pelo id: lido do array reativo, o item é o proxy, nunca o objeto original.
        support.messages = support.messages.filter((m) => m.id !== optimistic.id);
        support.error = message(e, 'Não foi possível enviar. Tente de novo.');
        return false;
    } finally {
        support.sending = false;
        schedule();
    }
}

/** Nota de 1 a 5 (os botões que aparecem quando a IA encerra). */
export async function rateService(n: number): Promise<void> {
    if (support.ratingBusy) return;
    support.ratingBusy = true;
    try {
        apply(await http<SupportThread>(route('support.chat.rate'), 'POST', { nota: n }));
    } catch (e) {
        support.error = message(e, 'Não foi possível registrar a nota.');
    } finally {
        support.ratingBusy = false;
    }
}

/** Central de ajuda: busca (sem a consulta, os primeiros passos). */
export async function searchArticles(q: string): Promise<{ available: boolean; home: string | null; articles: HelpArticle[] }> {
    return http(route('support.articles', q.trim() ? { q: q.trim() } : {}));
}

export function openSupport(tab?: SupportTab): void {
    if (tab) support.tab = tab;
    if (!support.chat) support.tab = 'docs';
    if (!support.open) {
        support.open = true;
        window.dispatchEvent(new CustomEvent(PANEL_EVENT, { detail: 'ajuda' }));
    }
    if (support.tab === 'chat' && support.chat) {
        void loadThread(!support.loaded).then(schedule);
    }
}

/**
 * Liga o estado a quem está logado e ao que essa pessoa pode usar (HelpPanel, a cada página). Outra pessoa (sair e
 * entrar sem recarregar a página): tudo volta ao começo, sem nada da conversa anterior. Sem o chat: só a central.
 */
export function bindSupport(owner: number | null, chat: boolean): void {
    if (owner !== support.owner) {
        clearTimeout(timer);
        epoch++;
        Object.assign(support, {
            owner, open: false, tab: 'chat', loaded: false, error: '', messages: [], typing: false, typingBy: null, team: false, closed: false,
            awaitingRating: false, rating: null, pending: false, sending: false, ratingBusy: false, draft: '', unread: 0,
        });
    }
    support.chat = chat;
    if (!chat) {
        clearTimeout(timer);
        if (support.tab === 'chat') support.tab = 'docs';
    }
}

/** O painel entrou na tela (true) ou saiu dela (false): a consulta acompanha. */
export function setSupportMounted(mounted: boolean): void {
    support.mounted = mounted;
    if (!mounted) clearTimeout(timer);
    else if (support.open && support.tab === 'chat' && support.chat) void loadThread().then(schedule);
}

export function closeSupport(): void {
    support.open = false;
    clearTimeout(timer);
}

export function toggleSupport(): void {
    if (support.open) closeSupport();
    else openSupport();
}

// Uma vez por página: outro painel lateral abriu (o sino), a Ajuda fecha; a aba voltou a ficar visível, consulta.
if (typeof window !== 'undefined') {
    window.addEventListener(PANEL_EVENT, (e) => {
        if ((e as CustomEvent<string>).detail !== 'ajuda') closeSupport();
    });
    document.addEventListener('visibilitychange', () => {
        if (document.visibilityState === 'visible' && support.open && support.mounted && support.chat && support.tab === 'chat') void loadThread().then(schedule);
        else clearTimeout(timer);
    });
}
