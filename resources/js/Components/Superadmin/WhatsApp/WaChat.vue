<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { usePage } from '@inertiajs/vue3';
import { Bot, CircleHelp, Globe, MessageSquarePlus, MessagesSquare, Settings2, Star } from '@/icons';
import UiAvatar from '@/Components/ui/UiAvatar.vue';
import UiBadge from '@/Components/ui/UiBadge.vue';
import UiCount from '@/Components/ui/UiCount.vue';
import UiButton from '@/Components/ui/UiButton.vue';
import UiDrawer from '@/Components/ui/UiDrawer.vue';
import UiEmptyState from '@/Components/ui/UiEmptyState.vue';
import UiFilterMenu from '@/Components/ui/UiFilterMenu.vue';
import UiIconAvatar from '@/Components/ui/UiIconAvatar.vue';
import UiSpinner from '@/Components/ui/UiSpinner.vue';
import UiTooltip from '@/Components/ui/UiTooltip.vue';
import SearchInput from '@/Components/Superadmin/SearchInput.vue';
import { formatTime } from '@/lib/format';
import { http, HttpError } from '@/lib/http';
import { toast } from '@/lib/toast';
import WaAccountSummary from './WaAccountSummary.vue';
import WaAssistantDrawer from './WaAssistantDrawer.vue';
import WaChatContacts from './WaChatContacts.vue';
import WaChatTemplateDrawer from './WaChatTemplateDrawer.vue';
import WaChatThread from './WaChatThread.vue';
import WaQuickRepliesDrawer from './WaQuickRepliesDrawer.vue';
import { CHANNEL_LABELS, modeBadge, waDay, type WaChannel, type WaChat, type WaChatCounts, type WaChatList, type WaChatQueue, type WaChatRow, type WaChatThread as Thread, type WaQuickReply } from './types';

/**
 * Superadmin › Atendimento: as conversas com quem fala com o número da plataforma, com tudo o que foi enviado
 * (convites, códigos, lembretes, jornadas, respostas da IA e da equipe) e recebido. A lista e a conversa aberta se
 * atualizam sozinhas (a cada 10 s e 4 s, com a aba visível); a equipe assume a conversa da IA e devolve quando terminar.
 * Nova conversa: a agenda (contatos e cadastros com celular) ou um número, começando por um modelo aprovado. As conversas
 * do chat do app (painel Ajuda) e do site entram na mesma lista, com o selo do canal. Triagem em pílulas: Todas ·
 * Aguardando equipe · Comigo · Não lidas (com os contadores e ?fila= no endereço), mais o filtro de canal. Conversa ligada
 * a um usuário: o resumo da conta (WaAccountSummary) numa terceira coluna a partir do 2xl e, abaixo dele, numa gaveta
 * aberta pelo botão Resumo da conta do cabeçalho da conversa.
 */
const props = defineProps<{ chat: WaChat; configured: boolean }>();
const emit = defineEmits<{ counts: [WaChatCounts] }>();

const assistantActive = computed(() => props.chat.assistant.enabled && props.chat.assistant.ready);
const appActive = computed(() => !!props.chat.assistant.app?.enabled && !!props.chat.assistant.app?.ready);
// Site: também para no teto de gasto do dia (a confirmação automática responde até 0h).
const siteActive = computed(() => !!props.chat.assistant.site?.enabled && !!props.chat.assistant.site?.ready && !props.chat.assistant.site?.over_budget);
/** A IA responde nesta conversa (o interruptor do canal dela)? */
const activeFor = (c: { channel?: WaChannel }) => (c.channel === 'app' ? appActive.value : c.channel === 'site' ? siteActive.value : assistantActive.value);
const anyActive = computed(() => assistantActive.value || appActive.value || siteActive.value);
/** Onde a IA responde agora (dica do selo Ligado). */
const activeWhere = computed(() => {
    const where = [assistantActive.value && 'WhatsApp', appActive.value && 'app', siteActive.value && 'site'].filter(Boolean) as string[];
    return where.length === 3 ? 'No WhatsApp, no app e no site' : `Só ${where.map((w) => (w === 'WhatsApp' ? 'no WhatsApp' : `no chat do ${w}`)).join(' e ')}`;
});
const drawer = ref(false);
// Painel da esquerda: a lista de conversas ou a Nova conversa (agenda).
const panel = ref<'list' | 'new'>('list');
const templateOpen = ref(false);
const repliesOpen = ref(false);
const quickReplies = ref<WaQuickReply[]>(props.chat.quick_replies);

// Tela cheia: o chat sempre abre nela, cobrindo a área do conteúdo abaixo do cabeçalho do Superadmin (que continua com
// o sino e o menu do usuário) e ao lado da barra lateral, aberta ou recolhida (--sidebar-w, useSidebar). O botão do
// cabeçalho da conversa e o Esc recolhem.
const full = ref(true);
watch(
    full,
    (v) => {
        document.documentElement.classList.toggle('overflow-hidden', v);
        if (v) window.scrollTo(0, 0); // o cabeçalho rola com a página no computador: volta ao topo para ele aparecer inteiro
    },
    { immediate: true },
);
function onKey(e: KeyboardEvent) {
    if (e.key !== 'Escape' || !full.value || document.querySelector('[role="dialog"][aria-modal="true"], [role="menu"], [role="listbox"]')) return;
    full.value = false;
}

// ---------------------------------------------------------------- lista
const list = ref<WaChatRow[]>(props.chat.conversations);
const more = ref(props.chat.more);
const counts = ref<WaChatCounts>(props.chat.counts);
const q = ref('');
const limit = ref(40);
// Filtro por canal (null: todos).
const channel = ref<WaChannel | null>(null);
// No chip, o nome curto: as filas e o canal cabem em duas linhas na coluna de 340 px.
const CHANNELS: { value: WaChannel | null; label: string; short?: string }[] = [
    { value: null, label: 'Todos os canais', short: 'Canais' },
    { value: 'whatsapp', label: 'WhatsApp' },
    { value: 'app', label: 'Chat do app', short: 'App' },
    { value: 'site', label: 'Chat do site', short: 'Site' },
];
// Triagem (null: todas), refletida em ?fila= para os links do Painel e dos avisos.
const queue = ref<WaChatQueue | null>(props.chat.queue);
const QUEUES = computed<{ key: WaChatQueue | null; label: string; count?: number }[]>(() => [
    { key: null, label: 'Todas' },
    { key: 'aguardando', label: 'Aguardando equipe', count: counts.value.waiting },
    { key: 'comigo', label: 'Comigo', count: counts.value.mine },
    { key: 'nao-lidas', label: 'Não lidas', count: counts.value.unread },
]);
watch(channel, () => ((limit.value = 40), loadList()));
watch(queue, (v) => {
    const url = new URL(window.location.href);
    if (v) url.searchParams.set('fila', v);
    else url.searchParams.delete('fila');
    window.history.replaceState(window.history.state, '', url);
    limit.value = 40;
    loadList();
});
const listing = ref(false);
// O número do item Atendimento do menu acompanha a lista (sem esperar a próxima navegação).
const page = usePage();
watch(counts, (v) => {
    emit('counts', v);
    if (page.props.support_waiting !== undefined && page.props.support_waiting !== null) page.props.support_waiting = v.waiting;
});

async function loadList() {
    listing.value = true;
    try {
        const data = await http<WaChatList>(route('superadmin.whatsapp.chat.index', { q: q.value || undefined, limit: limit.value, canal: channel.value || undefined, fila: queue.value || undefined }));
        list.value = data.conversations;
        more.value = data.more;
        counts.value = data.counts;
    } catch {
        // mantém a última lista; tenta de novo no próximo ciclo
    } finally {
        listing.value = false;
    }
}
let typing: ReturnType<typeof setTimeout> | undefined;
watch(q, () => {
    clearTimeout(typing);
    typing = setTimeout(() => ((limit.value = 40), loadList()), 350);
});
function showMore() {
    limit.value += 40;
    loadList();
}

// ---------------------------------------------------------------- conversa aberta
const thread = ref<Thread | null>(null);
// Resumo da conta abaixo do 2xl (gaveta); fecha ao trocar de conversa.
const summaryOpen = ref(false);
watch(
    () => thread.value?.conversation.id,
    () => (summaryOpen.value = false),
);
const opening = ref<number | null>(null);
const busy = ref<string | null>(null);
const error = ref<string | null>(null);
const loadingOlder = ref(false);

function setUrl(id: number | null) {
    const url = new URL(window.location.href);
    if (id) url.searchParams.set('conversa', String(id));
    else url.searchParams.delete('conversa');
    window.history.replaceState(window.history.state, '', url);
}

/** Troca a conversa da tela mantendo as mensagens anteriores já carregadas (a resposta traz só as últimas). */
function apply(data: Thread) {
    const current = thread.value;
    if (current && current.conversation.id === data.conversation.id && data.items.length) {
        const first = data.items[0].at ?? '';
        const keys = new Set(data.items.map((i) => i.key));
        const older = current.items.filter((i) => (i.at ?? '') < first && !keys.has(i.key));
        data = { ...data, items: [...older, ...data.items], has_more: older.length ? current.has_more : data.has_more };
    }
    thread.value = data;
    counts.value = data.counts;
    const row = list.value.find((r) => r.id === data.conversation.id);
    if (row) Object.assign(row, { ...data.conversation, unread: 0 });
}

let threadVersion = 0;
async function open(id: number) {
    if (thread.value?.conversation.id === id || opening.value === id) return;
    const version = ++threadVersion;
    opening.value = id;
    error.value = null;
    thread.value = null;
    setUrl(null);
    try {
        const data = await http<Thread>(route('superadmin.whatsapp.chat.show', id));
        if (version !== threadVersion) return;
        apply(data);
        setUrl(id);
    } catch (e) {
        if (version === threadVersion) toast(e instanceof HttpError ? e.message : 'Não foi possível abrir a conversa.', 'error');
    } finally {
        if (version === threadVersion) opening.value = null;
    }
}
function close() {
    threadVersion++;
    opening.value = null;
    thread.value = null;
    setUrl(null);
}
/** Conversa aberta pela agenda ou por um modelo enviado: mostra e, se ela já tem mensagens, põe na lista. */
function opened(data: Thread) {
    threadVersion++;
    opening.value = null;
    if (thread.value?.conversation.id !== data.conversation.id) thread.value = null;
    apply(data);
    setUrl(data.conversation.id);
    panel.value = 'list';
    loadList();
}
async function refreshThread() {
    const current = thread.value;
    if (!current || busy.value || loadingOlder.value) return;
    try {
        const data = await http<Thread>(route('superadmin.whatsapp.chat.show', current.conversation.id));
        if (thread.value === current && !busy.value && !loadingOlder.value) apply(data);
    } catch {
        // tenta de novo no próximo ciclo
    }
}
async function older() {
    const t = thread.value;
    if (!t || !t.items.length) return;
    loadingOlder.value = true;
    try {
        const data = await http<Thread>(route('superadmin.whatsapp.chat.show', { conversation: t.conversation.id, before: t.items[0].at }));
        if (thread.value?.conversation.id === t.conversation.id) {
            const keys = new Set(thread.value.items.map((i) => i.key));
            thread.value = { ...thread.value, items: [...data.items.filter((i) => !keys.has(i.key)), ...thread.value.items], has_more: data.has_more };
        }
    } catch (e) {
        toast(e instanceof HttpError ? e.message : 'Não foi possível carregar as mensagens anteriores.', 'error');
    } finally {
        loadingOlder.value = false;
    }
}
type Action = { kind: 'send'; text: string } | { kind: 'media'; file: File; caption: string } | { kind: 'contact'; name: string } | { kind: 'take' } | { kind: 'release' };
async function act(a: Action) {
    const t = thread.value;
    if (!t || busy.value) return;
    const version = threadVersion;
    function applyAction(data: Thread) {
        if (version === threadVersion) apply(data);
    }
    busy.value = a.kind;
    error.value = null;
    try {
        const id = t.conversation.id;
        if (a.kind === 'send') applyAction(await http<Thread>(route('superadmin.whatsapp.chat.send', id), 'POST', { text: a.text }));
        else if (a.kind === 'media') {
            const form = new FormData();
            form.append('file', a.file);
            if (a.caption.trim()) form.append('caption', a.caption.trim());
            applyAction(await http<Thread>(route('superadmin.whatsapp.chat.media', id), 'POST', form));
        } else if (a.kind === 'contact') {
            applyAction(await http<Thread>(route('superadmin.whatsapp.chat.contact', id), 'PUT', { name: a.name }));
            toast(a.name.trim() ? 'Contato salvo.' : 'O contato voltou para o nome do cadastro.');
        } else {
            applyAction(await http<Thread>(route(a.kind === 'take' ? 'superadmin.whatsapp.chat.take' : 'superadmin.whatsapp.chat.release', id), 'POST', {}));
            toast(a.kind === 'take' ? 'Você assumiu a conversa: a IA não responde mais nela.' : activeFor(t.conversation) ? 'Conversa devolvida para a IA.' : 'Conversa devolvida para as respostas automáticas.');
        }
    } catch (e) {
        const message = e instanceof HttpError ? e.message : 'Não foi possível concluir. Tente de novo.';
        if (version === threadVersion && (a.kind === 'send' || a.kind === 'media')) error.value = message;
        else toast(message, 'error');
    } finally {
        busy.value = null;
    }
}
/** "Digitando…" para a pessoa (o WaChatComposer pede no máximo a cada 20 s). */
function showTyping() {
    if (thread.value?.conversation.window_open) http(route('superadmin.whatsapp.chat.typing', thread.value.conversation.id), 'POST', {}).catch(() => undefined);
}

// ---------------------------------------------------------------- atualização automática
let listTimer: ReturnType<typeof setInterval> | undefined;
let threadTimer: ReturnType<typeof setInterval> | undefined;
onMounted(() => {
    window.addEventListener('keydown', onKey);
    listTimer = setInterval(() => !document.hidden && loadList(), 10000);
    threadTimer = setInterval(() => !document.hidden && refreshThread(), 4000);
    if (props.chat.open) open(props.chat.open);
});
onBeforeUnmount(() => {
    threadVersion++;
    thread.value = null;
    window.removeEventListener('keydown', onKey);
    document.documentElement.classList.remove('overflow-hidden');
    clearInterval(listTimer);
    clearInterval(threadTimer);
    clearTimeout(typing);
});

const EMPTY_QUEUE: Record<WaChatQueue, string> = {
    aguardando: 'Nenhuma conversa esperando alguém da equipe assumir.',
    comigo: 'Nenhuma conversa com você agora. As que você assumir aparecem aqui.',
    'nao-lidas': 'Nenhuma mensagem nova para ler.',
};
const emptyText = computed(() => {
    if (queue.value && !q.value) return EMPTY_QUEUE[queue.value];
    return props.configured || appActive.value || siteActive.value
        ? 'Quando alguém escrever para o número da plataforma, pelo painel Ajuda do app ou pelo chat do site, a conversa aparece aqui.'
        : 'Conecte o WhatsApp em Superadmin › WhatsApp › Conexão para receber e responder mensagens.';
});

// Como na lista do WhatsApp: a hora para hoje; antes, "Ontem", o dia da semana ou a data.
function when(iso: string | null) {
    const day = waDay(iso);
    return day === 'Hoje' && iso ? formatTime(iso) : day;
}
</script>

<template>
    <div class="space-y-4">
        <!-- Tela cheia: da linha de baixo do cabeçalho (h-16) até o fim da tela e da borda da barra lateral (aberta ou
             recolhida) até a direita; o cabeçalho com o sino e o menu do usuário continua aparecendo. -->
        <div
            class="grid grid-cols-1 overflow-hidden bg-surface lg:grid-cols-[340px_1fr]"
            :class="[full ? 'fixed top-(--header-h) right-0 bottom-0 left-0 z-20 lg:left-[calc(max(var(--frame-gutter),(100%_-_var(--frame-width))/2)_+_var(--sidebar-w)_+_var(--column-gap))]' : 'h-[72vh] min-h-[560px] rounded-lg border border-ink-100', thread?.summary ? '2xl:grid-cols-[340px_1fr_300px]' : '']"
        >
            <aside class="min-h-0 flex-col border-ink-100 lg:flex lg:border-r" :class="thread ? 'hidden' : 'flex'" aria-label="Conversas">
                <WaChatContacts v-if="panel === 'new'" @back="panel = 'list'" @open="(id) => ((panel = 'list'), open(id))" @opened="opened" />
                <!-- Lista no formato do WhatsApp para computador: assistente e ajustes no topo, busca em pílula, sem divisórias,
                     conversa aberta destacada em cinza. -->
                <template v-else>
                <div class="flex items-center gap-3 px-4 pt-3">
                    <UiIconAvatar :icon="Bot" tone="accent" />
                    <!-- O selo não quebra em duas linhas: com a coluna estreita (340 px), desce inteiro para baixo do título. -->
                    <p class="flex min-w-0 flex-1 flex-wrap items-center gap-x-2 gap-y-1 font-medium">
                        Assistente de IA
                        <UiBadge v-if="anyActive" tone="success" class="whitespace-nowrap" v-tooltip="activeWhere">Ligado</UiBadge>
                        <UiBadge
                            v-else-if="chat.assistant.enabled || chat.assistant.app?.enabled || chat.assistant.site?.enabled"
                            v-tooltip="chat.assistant.issues[0] ?? chat.assistant.app?.issues[0] ?? chat.assistant.site?.issues[0] ?? (chat.assistant.site?.over_budget ? 'Teto de gasto do dia atingido no chat do site' : undefined)"
                            tone="warning"
                            class="whitespace-nowrap"
                            >Ligado, sem responder</UiBadge
                        >
                        <UiBadge v-else tone="neutral" class="whitespace-nowrap">Desligado</UiBadge>
                    </p>
                    <div class="-mr-2 flex shrink-0">
                        <!-- Desabilitado não recebe o mouse nem o foco: o motivo vai no UiTooltip (o v-tooltip só serve ao habilitado). -->
                        <UiTooltip v-if="!configured" text="Conecte o WhatsApp em Superadmin › WhatsApp › Conexão para iniciar conversas.">
                            <UiButton icon variant="ghost" aria-label="Nova conversa" disabled><MessageSquarePlus :size="24" /></UiButton>
                        </UiTooltip>
                        <UiButton v-else icon variant="ghost" aria-label="Nova conversa" v-tooltip="'Nova conversa'" @click="panel = 'new'"><MessageSquarePlus :size="24" /></UiButton>
                        <UiButton icon variant="ghost" aria-label="Configurar o assistente de IA" v-tooltip="'Configurar'" @click="drawer = true"><Settings2 :size="24" /></UiButton>
                    </div>
                </div>
                <div class="px-4 pt-3 pb-2">
                    <SearchInput v-model="q" pill placeholder="Nome, celular, e-mail" width="w-full" />
                    <!-- Triagem: as filas em pílulas, com os contadores, e o canal no fim da linha. -->
                    <div class="mt-2 flex flex-wrap items-center gap-2" role="group" aria-label="Filtrar conversas">
                        <button
                            v-for="f in QUEUES"
                            :key="f.label"
                            type="button"
                            class="inline-flex h-8 items-center gap-1.5 rounded-full px-3 text-sm whitespace-nowrap transition-colors"
                            :class="queue === f.key ? 'bg-accent-100 font-medium text-accent-600' : 'bg-ink-050 text-ink-700 hover:bg-ink-100'"
                            :aria-pressed="queue === f.key"
                            @click="queue = f.key"
                        >
                            {{ f.label }}<span v-if="f.count" class="text-xs font-semibold tabular-nums" :class="f.key === 'aguardando' && queue !== f.key ? 'text-warning-600' : ''">{{ f.count }}</span>
                        </button>
                        <UiFilterMenu v-model="channel" label="Canal" pill :options="CHANNELS" placeholder="Canais" />
                    </div>
                </div>
                <ul class="min-h-0 flex-1 overflow-y-auto px-2 pb-2">
                    <li v-for="c in list" :key="c.id">
                        <button
                            type="button"
                            class="flex w-full items-center gap-3 rounded-lg px-2 py-2.5 text-left"
                            :class="thread?.conversation.id === c.id ? 'bg-ink-050' : 'hover:bg-ink-050/60'"
                            :aria-current="thread?.conversation.id === c.id ? 'true' : undefined"
                            @click="open(c.id)"
                        >
                            <span class="relative shrink-0">
                                <UiAvatar :name="c.title" :src="c.avatar_url" :color-index="c.id" />
                                <!-- Selo do canal no avatar (o UiAvatar esconde o que passa da borda): só nas do app, que são a exceção. -->
                                <span v-if="c.channel === 'app' || c.channel === 'site'" class="absolute -right-1 -bottom-1 flex h-5 w-5 items-center justify-center rounded-full bg-surface text-accent-600 ring-1 ring-ink-100" aria-hidden="true"
                                    ><component :is="c.channel === 'site' ? Globe : CircleHelp" :size="16"
                                /></span>
                            </span>
                            <span class="min-w-0 flex-1">
                                <span class="flex items-baseline gap-2">
                                    <span class="truncate text-sm font-semibold text-ink-900">{{ c.title }}</span>
                                    <span class="ml-auto shrink-0 text-xs" :class="c.unread ? 'font-medium text-selo' : 'text-ink-700'">{{ when(c.last_message_at) }}</span>
                                </span>
                                <span class="mt-0.5 flex items-center gap-2">
                                    <span class="truncate text-sm text-ink-700">{{ c.preview || c.phone }}</span>
                                    <UiCount v-if="c.unread" class="ml-auto" tone="selo" :value="c.unread" :label="c.unread === 1 ? 'mensagem não lida' : 'mensagens não lidas'" />
                                    <UiSpinner v-else-if="opening === c.id" size="sm" class="ml-auto" />
                                </span>
                                <span class="mt-1 flex items-center gap-1.5">
                                    <!-- shrink-0: o nome da conta, ao lado, é que encurta; a pílula não quebra em duas linhas. -->
                                    <UiBadge v-if="c.has_inbound && c.closed" tone="neutral" class="shrink-0">Encerrado</UiBadge>
                                    <UiBadge v-else-if="c.has_inbound" :tone="modeBadge(c, activeFor(c), chat.me).tone" class="shrink-0">{{ modeBadge(c, activeFor(c), chat.me).label }}</UiBadge>
                                    <span v-if="c.rating" class="inline-flex shrink-0 items-center gap-0.5 text-xs text-ink-700"><Star :size="16" class="shrink-0 text-warning-600" aria-hidden="true" />{{ c.rating }}</span>
                                    <span class="truncate text-xs text-ink-500"><template v-if="c.channel !== 'whatsapp'">{{ CHANNEL_LABELS[c.channel] }} · </template>{{ c.account ?? c.phone }}</span>
                                </span>
                            </span>
                        </button>
                    </li>
                    <li v-if="more" class="p-3 text-center"><UiButton size="sm" variant="ghost" :loading="listing" @click="showMore">Mostrar mais</UiButton></li>
                </ul>
                <UiEmptyState
                    v-if="!list.length"
                    class="flex-1"
                    :title="q || channel || queue ? 'Nenhuma conversa aqui' : 'Nenhuma conversa ainda'"
                    :description="emptyText"
                >
                    <template #icon><MessagesSquare :size="28" /></template>
                </UiEmptyState>
                </template>
            </aside>

            <!-- Conversa aberta: ela e, na tela larga, o resumo da conta, juntos no mesmo v-if, para o v-else do "Escolha uma
                 conversa" ser sempre da conversa (com o resumo no meio, o aviso entrava como uma célula a mais da grade,
                 numa segunda linha, e cortava a conversa ao meio). -->
            <template v-if="thread">
            <WaChatThread
                :thread="thread"
                :assistant-active="activeFor(thread.conversation)"
                :me="chat.me"
                :busy="busy"
                :error="error"
                :loading-older="loadingOlder"
                :full="full"
                :replies="quickReplies"
                :media="chat.media"
                @back="close"
                @send="(text) => act({ kind: 'send', text })"
                @media="(m) => act({ kind: 'media', ...m })"
                @contact="(name) => act({ kind: 'contact', name })"
                @template="templateOpen = true"
                @replies="repliesOpen = true"
                @typing="showTyping"
                @take="act({ kind: 'take' })"
                @release="act({ kind: 'release' })"
                @older="older"
                @fullscreen="full = !full"
                @summary="summaryOpen = true"
            />
            <!-- Tela larga: o resumo da conta numa terceira coluna, ao lado da conversa. -->
            <aside v-if="thread.summary" class="hidden min-h-0 overflow-y-auto border-l border-ink-100 bg-surface p-4 2xl:block" aria-label="Resumo da conta">
                <h2 class="mb-4 text-base font-semibold">Resumo da conta</h2>
                <WaAccountSummary :summary="thread.summary" />
            </aside>
            </template>
            <div v-else class="hidden items-center justify-center bg-ink-050 lg:flex">
                <UiSpinner v-if="opening" />
                <UiEmptyState v-else title="Escolha uma conversa" description="Aqui ficam as mensagens trocadas com a pessoa, quem está atendendo e a resposta da equipe.">
                    <template #icon><MessagesSquare :size="28" /></template>
                </UiEmptyState>
            </div>
        </div>

        <WaAssistantDrawer v-model:open="drawer" :assistant="chat.assistant" :stats="chat.stats" :support-hours="chat.support_hours" />
        <UiDrawer v-if="thread?.summary" v-model:open="summaryOpen" title="Resumo da conta">
            <WaAccountSummary :summary="thread.summary" />
        </UiDrawer>
        <WaChatTemplateDrawer v-if="thread" v-model:open="templateOpen" :conversation="thread.conversation" @sent="opened" />
        <WaQuickRepliesDrawer v-model:open="repliesOpen" :replies="quickReplies" @saved="(r) => (quickReplies = r)" />
    </div>
</template>
