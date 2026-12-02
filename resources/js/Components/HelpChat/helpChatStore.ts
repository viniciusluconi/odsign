import { reactive } from 'vue';
import { http, HttpError } from '@/lib/http';

/**
 * Estado do chat de ajuda (o mensageiro do canto da tela). Mora fora dos componentes porque o layout é remontado a cada
 * visita do Inertia e a janela, a conversa aberta e o rascunho precisam sobreviver à navegação.
 *
 * - Consulta da conversa aberta: a cada 2 s enquanto o assistente responde (typing) e a cada 10 s parada; nada com a
 *   janela fechada ou a aba oculta (a resposta da equipe chega pelo sino e pelo contador do botão).
 * - Resposta de consulta que saiu antes de um envio é descartada (epoch).
 */

export type HelpView = 'home' | 'messages' | 'help' | 'conversation' | 'article';

export interface HelpConversationSummary {
    id: number;
    title: string;
    status: 'open' | 'closed';
    mode: 'ai' | 'human';
    preview: string | null;
    last_source: 'user' | 'ai' | 'team' | 'system' | null;
    last_message_at: string | null;
    unread: number;
    rating: number | null;
    assignee: string | null;
}

export interface HelpMessage {
    id: number;
    source: 'user' | 'ai' | 'team' | 'system';
    author: string | null;
    body: string;
    created_at: string | null;
    sending?: boolean;
}

export interface HelpArticle {
    slug: string;
    title: string;
    description: string;
    category: string;
    url: string;
}

export interface HelpCategory {
    slug: string;
    title: string;
    description: string;
    count: number;
}

interface HomeData {
    enabled: boolean;
    first_name: string;
    conversations: HelpConversationSummary[];
    help_url: string | null;
    featured: HelpArticle[];
    categories: HelpCategory[];
}

interface Thread {
    conversation: HelpConversationSummary;
    messages: HelpMessage[];
    typing: boolean;
}

export const helpChat = reactive({
    open: false,
    view: 'home' as HelpView,
    /** Para onde o voltar da conversa ou do artigo leva. */
    back: 'home' as HelpView,
    home: null as HomeData | null,
    loadingHome: false,
    conversation: null as HelpConversationSummary | null,
    messages: [] as HelpMessage[],
    typing: false,
    draft: '',
    sending: false,
    error: '' as string,
    query: '',
    category: null as HelpCategory | null,
    articles: [] as HelpArticle[],
    searching: false,
    article: null as { title: string; url: string; markdown: string } | null,
    loadingArticle: false,
});

let timer: number | null = null;
let epoch = 0;

const lastId = () => helpChat.messages.filter((m) => !m.sending).at(-1)?.id ?? 0;

function apply(t: Thread, replace = false) {
    helpChat.conversation = t.conversation;
    helpChat.typing = t.typing;
    if (replace) {
        helpChat.messages = t.messages;
    } else {
        const known = new Set(helpChat.messages.filter((m) => !m.sending).map((m) => m.id));
        helpChat.messages = [...helpChat.messages.filter((m) => !m.sending), ...t.messages.filter((m) => !known.has(m.id))];
    }
    const i = helpChat.home?.conversations.findIndex((c) => c.id === t.conversation.id) ?? -1;
    if (helpChat.home) {
        if (i >= 0) helpChat.home.conversations.splice(i, 1);
        helpChat.home.conversations.unshift({ ...t.conversation, unread: 0 });
    }
}

function schedule() {
    if (timer) window.clearTimeout(timer);
    timer = null;
    if (!helpChat.open || helpChat.view !== 'conversation' || !helpChat.conversation) return;
    timer = window.setTimeout(poll, helpChat.typing || helpChat.sending ? 2000 : 10000);
}

async function poll() {
    if (!helpChat.conversation || document.hidden) return schedule();
    const mine = epoch;
    try {
        const t = await http<Thread>(route('help-chat.show', { conversation: helpChat.conversation.id, depois: lastId() }));
        if (mine === epoch) apply(t);
    } catch {
        // Falha passageira: tenta de novo no próximo ciclo.
    }
    schedule();
}

export async function loadHome() {
    helpChat.loadingHome = true;
    try {
        helpChat.home = await http<HomeData>(route('help-chat.home'));
    } catch (e) {
        helpChat.error = e instanceof HttpError ? e.message : 'Não foi possível abrir a ajuda.';
    } finally {
        helpChat.loadingHome = false;
    }
}

export function openMessenger(view: HelpView = 'home') {
    helpChat.open = true;
    helpChat.view = view;
    if (!helpChat.home) void loadHome();
    schedule();
}

export function closeMessenger() {
    helpChat.open = false;
    schedule();
}

export function go(view: HelpView) {
    helpChat.view = view;
    helpChat.error = '';
    if (view === 'home' || view === 'messages') void loadHome();
    schedule();
}

export function newConversation() {
    epoch++;
    helpChat.back = helpChat.view === 'conversation' ? 'home' : helpChat.view;
    helpChat.conversation = null;
    helpChat.messages = [];
    helpChat.typing = false;
    helpChat.view = 'conversation';
    schedule();
}

export async function openConversation(id: number) {
    epoch++;
    helpChat.back = helpChat.view === 'conversation' ? 'messages' : helpChat.view;
    helpChat.view = 'conversation';
    helpChat.messages = [];
    helpChat.conversation = helpChat.home?.conversations.find((c) => c.id === id) ?? null;
    try {
        apply(await http<Thread>(route('help-chat.show', { conversation: id })), true);
    } catch (e) {
        helpChat.error = e instanceof HttpError ? e.message : 'Não foi possível abrir a conversa.';
    }
    schedule();
}

export async function send(screen: string | null) {
    const text = helpChat.draft.trim();
    if (!text || helpChat.sending) return;
    epoch++;
    helpChat.sending = true;
    helpChat.error = '';
    helpChat.draft = '';
    helpChat.messages.push({ id: -Date.now(), source: 'user', author: null, body: text, created_at: new Date().toISOString(), sending: true });
    try {
        const t = helpChat.conversation
            ? await http<Thread>(route('help-chat.send', { conversation: helpChat.conversation.id }), 'POST', { text, tela: screen, depois: lastId() })
            : await http<Thread>(route('help-chat.start'), 'POST', { text, tela: screen });
        apply(t, !helpChat.conversation || helpChat.messages.every((m) => m.sending));
    } catch (e) {
        helpChat.messages = helpChat.messages.filter((m) => !m.sending);
        helpChat.draft = text;
        helpChat.error = e instanceof HttpError ? e.message : 'Não foi possível enviar. Tente de novo.';
    } finally {
        helpChat.sending = false;
        schedule();
    }
}

export async function rate(n: number) {
    if (!helpChat.conversation) return;
    const r = await http<{ conversation: HelpConversationSummary }>(route('help-chat.rate', { conversation: helpChat.conversation.id }), 'POST', { nota: n });
    helpChat.conversation = r.conversation;
}

export async function closeConversation() {
    if (!helpChat.conversation) return;
    const r = await http<{ conversation: HelpConversationSummary }>(route('help-chat.close', { conversation: helpChat.conversation.id }), 'POST');
    helpChat.conversation = r.conversation;
}

let searchTimer: number | null = null;
export function search(q: string) {
    helpChat.query = q;
    helpChat.category = null;
    if (searchTimer) window.clearTimeout(searchTimer);
    if (!q.trim()) {
        helpChat.articles = [];
        return;
    }
    searchTimer = window.setTimeout(async () => {
        helpChat.searching = true;
        try {
            helpChat.articles = (await http<{ articles: HelpArticle[] }>(route('help-chat.articles', { q }))).articles;
        } finally {
            helpChat.searching = false;
        }
    }, 250);
}

export async function openCategory(c: HelpCategory) {
    helpChat.category = c;
    helpChat.query = '';
    helpChat.searching = true;
    try {
        helpChat.articles = (await http<{ articles: HelpArticle[] }>(route('help-chat.articles', { categoria: c.slug }))).articles;
    } finally {
        helpChat.searching = false;
    }
}

export async function openArticle(slug: string) {
    helpChat.back = helpChat.view === 'article' ? 'help' : helpChat.view;
    helpChat.view = 'article';
    helpChat.article = null;
    helpChat.loadingArticle = true;
    try {
        helpChat.article = await http<{ title: string; url: string; markdown: string }>(route('help-chat.article', { slug }));
    } catch {
        helpChat.error = 'Não foi possível abrir o artigo.';
    } finally {
        helpChat.loadingArticle = false;
    }
}

document.addEventListener('visibilitychange', () => {
    if (!document.hidden) schedule();
});
