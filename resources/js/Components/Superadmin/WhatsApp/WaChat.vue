<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { usePage } from '@inertiajs/vue3';
import { MessageSquarePlus, MessagesSquare } from '@/icons';
import UiAvatar from '@/Components/ui/UiAvatar.vue';
import UiBadge from '@/Components/ui/UiBadge.vue';
import UiCount from '@/Components/ui/UiCount.vue';
import UiButton from '@/Components/ui/UiButton.vue';
import UiDrawer from '@/Components/ui/UiDrawer.vue';
import UiEmptyState from '@/Components/ui/UiEmptyState.vue';
import UiSpinner from '@/Components/ui/UiSpinner.vue';
import UiTooltip from '@/Components/ui/UiTooltip.vue';
import UiTogglePill from '@/Components/ui/UiTogglePill.vue';
import SearchInput from '@/Components/Superadmin/SearchInput.vue';
import { formatTime } from '@/lib/format';
import { http, HttpError } from '@/lib/http';
import { toast } from '@/lib/toast';
import WaAccountSummary from './WaAccountSummary.vue';
import WaChatContacts from './WaChatContacts.vue';
import WaChatTemplateDrawer from './WaChatTemplateDrawer.vue';
import WaChatThread from './WaChatThread.vue';
import WaQuickRepliesDrawer from './WaQuickRepliesDrawer.vue';
import { modeBadge, waDay, type WaChat, type WaChatCounts, type WaChatList, type WaChatQueue, type WaChatRow, type WaChatThread as Thread, type WaQuickReply } from './types';

/**
 * Superadmin › Atendimento: as conversas com quem fala com o número da plataforma, com tudo o que foi enviado
 * (convites, códigos, lembretes, jornadas, respostas automáticas e da equipe) e recebido. A lista e a conversa aberta
 * se atualizam sozinhas (a cada 10 s e 4 s, com a aba visível); a equipe assume a conversa (as respostas automáticas
 * param) e devolve quando terminar. Nova conversa: a agenda (contatos e cadastros com celular) ou um número, começando
 * por um modelo aprovado. Triagem em pílulas (UiTogglePill): Todas · Aguardando equipe · Comigo · Não lidas (com os
 * contadores e ?fila= no endereço). Conversa ligada
 * a um usuário: o resumo da conta (WaAccountSummary) numa terceira coluna a partir do 2xl, que o botão do cabeçalho da
 * conversa recolhe e abre de novo (a escolha fica neste navegador), e, abaixo dele, numa gaveta aberta pelo botão Resumo
 * da conta do cabeçalho da conversa.
 */
const props = defineProps<{ chat: WaChat; configured: boolean }>();
const emit = defineEmits<{ counts: [WaChatCounts] }>();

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
// Triagem (null: todas), refletida em ?fila= para os links do Painel e dos avisos.
const queue = ref<WaChatQueue | null>(props.chat.queue);
const QUEUES = computed<{ key: WaChatQueue | null; label: string; count?: number }[]>(() => [
    { key: null, label: 'Todas' },
    { key: 'aguardando', label: 'Aguardando equipe', count: counts.value.waiting },
    { key: 'comigo', label: 'Comigo', count: counts.value.mine },
    { key: 'nao-lidas', label: 'Não lidas', count: counts.value.unread },
]);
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
        const data = await http<WaChatList>(route('superadmin.whatsapp.chat.index', { q: q.value || undefined, limit: limit.value, fila: queue.value || undefined }));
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
// Tela larga (2xl): a coluna do resumo aberta ou recolhida, guardada neste navegador como o menu recolhido.
const SUMMARY_KEY = 'odsign.chat-resumo-recolhido';
const summaryHidden = ref(readSummaryHidden());
function readSummaryHidden(): boolean {
    try {
        return window.localStorage.getItem(SUMMARY_KEY) === '1';
    } catch {
        return false;
    }
}
function toggleSummary() {
    summaryHidden.value = !summaryHidden.value;
    try {
        window.localStorage.setItem(SUMMARY_KEY, summaryHidden.value ? '1' : '0');
    } catch {
        // sem armazenamento (janela anônima ou bloqueado): vale só nesta página
    }
}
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
            toast(a.kind === 'take' ? 'Você assumiu a conversa: as respostas automáticas param nela.' : 'Conversa devolvida para as respostas automáticas.');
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
    return props.configured
        ? 'Quando alguém escrever para o número da plataforma, a conversa aparece aqui.'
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
        <!-- Tela cheia (layout inset, 01/12/2026): dentro do painel do conteúdo, da linha de baixo do cabeçalho (8 px de
             margem + 1 px de borda + o cabeçalho e a linha dele) até a base, e da borda do menu lateral (aberto ou recolhido)
             até a direita, com o canto de baixo do painel; no celular, abaixo do cabeçalho, na largura toda. -->
        <div
            class="grid grid-cols-1 overflow-hidden bg-surface lg:grid-cols-[340px_1fr]"
            :class="[full ? 'fixed inset-x-0 bottom-0 top-[calc(var(--header-h)+1px)] z-20 lg:top-[calc(0.5rem+2px+var(--header-h))] lg:right-[calc(0.5rem+1px)] lg:bottom-[calc(0.5rem+1px)] lg:left-[calc(var(--sidebar-w)+1px)] lg:rounded-b-[calc(var(--radius)*1.8-1px)]' : 'h-[72vh] min-h-[560px] rounded-lg border border-outline-variant', thread?.summary && !summaryHidden ? '2xl:grid-cols-[340px_1fr_300px]' : '']"
        >
            <aside class="min-h-0 flex-col border-outline-variant lg:flex lg:border-r" :class="thread ? 'hidden' : 'flex'" aria-label="Conversas">
                <WaChatContacts v-if="panel === 'new'" @back="panel = 'list'" @open="(id) => ((panel = 'list'), open(id))" @opened="opened" />
                <!-- Lista no formato do WhatsApp para computador: título e Nova conversa no topo, busca em pílula, sem
                     divisórias, conversa aberta destacada em cinza. -->
                <template v-else>
                <slot name="channel" />
                <div class="flex items-center gap-3 px-4 pt-3">
                    <p class="min-w-0 flex-1 font-medium">Conversas</p>
                    <div class="-mr-2 flex shrink-0">
                        <!-- Desabilitado não recebe o mouse nem o foco: o motivo vai no UiTooltip (o v-tooltip só serve ao habilitado). -->
                        <UiTooltip v-if="!configured" text="Conecte o WhatsApp em Superadmin › WhatsApp › Conexão para iniciar conversas.">
                            <UiButton icon variant="ghost" aria-label="Nova conversa" disabled><MessageSquarePlus :size="24" /></UiButton>
                        </UiTooltip>
                        <UiButton v-else icon variant="ghost" aria-label="Nova conversa" v-tooltip="'Nova conversa'" @click="panel = 'new'"><MessageSquarePlus :size="24" /></UiButton>
                    </div>
                </div>
                <div class="px-4 pt-3 pb-2">
                    <SearchInput v-model="q" pill placeholder="Nome, celular, e-mail" width="w-full" />
                    <!-- Triagem: as filas em pílulas, com os contadores. -->
                    <div class="mt-2 flex flex-wrap items-center gap-2" role="group" aria-label="Filtrar conversas">
                        <UiTogglePill v-for="f in QUEUES" :key="f.label" :pressed="queue === f.key" @click="queue = f.key">
                            {{ f.label }}<span v-if="f.count" class="text-xs font-semibold tabular-nums" :class="f.key === 'aguardando' && queue !== f.key ? 'text-warning-600' : ''">{{ f.count }}</span>
                        </UiTogglePill>
                    </div>
                </div>
                <ul class="min-h-0 flex-1 overflow-y-auto px-2 pb-2">
                    <li v-for="c in list" :key="c.id">
                        <button
                            type="button"
                            class="flex w-full items-center gap-3 rounded-row px-3 py-3 text-left transition-colors"
                            :class="thread?.conversation.id === c.id ? 'bg-surface-container-high' : 'hover:bg-surface-container-high/50'"
                            :aria-current="thread?.conversation.id === c.id ? 'true' : undefined"
                            @click="open(c.id)"
                        >
                            <UiAvatar class="shrink-0" :name="c.title" :src="c.avatar_url" :color-index="c.id" />
                            <span class="min-w-0 flex-1">
                                <span class="flex items-baseline gap-2">
                                    <span class="truncate text-sm font-medium text-on-surface">{{ c.title }}</span>
                                    <span class="ml-auto shrink-0 text-xs" :class="c.unread ? 'font-medium text-selo' : 'text-on-surface-variant'">{{ when(c.last_message_at) }}</span>
                                </span>
                                <span class="mt-0.5 flex items-center gap-2">
                                    <span class="truncate text-sm text-on-surface-variant">{{ c.preview || c.phone }}</span>
                                    <UiCount v-if="c.unread" class="ml-auto" tone="selo" :value="c.unread" :label="c.unread === 1 ? 'mensagem não lida' : 'mensagens não lidas'" />
                                    <UiSpinner v-else-if="opening === c.id" size="sm" class="ml-auto" />
                                </span>
                                <span class="mt-1 flex items-center gap-1.5">
                                    <!-- shrink-0: o nome da conta, ao lado, é que encurta; a pílula não quebra em duas linhas. -->
                                    <UiBadge v-if="c.has_inbound" :tone="modeBadge(c, chat.me).tone" class="shrink-0">{{ modeBadge(c, chat.me).label }}</UiBadge>
                                    <span class="truncate text-xs text-on-surface-variant">{{ c.account ?? c.phone }}</span>
                                </span>
                            </span>
                        </button>
                    </li>
                    <li v-if="more" class="p-3 text-center"><UiButton size="sm" variant="ghost" :loading="listing" @click="showMore">Mostrar mais</UiButton></li>
                </ul>
                <UiEmptyState
                    v-if="!list.length"
                    class="flex-1"
                    :title="q || queue ? 'Nenhuma conversa aqui' : 'Nenhuma conversa ainda'"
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
                :summary-shown="!summaryHidden"
                @summary="summaryOpen = true"
                @summary-toggle="toggleSummary"
            />
            <!-- Tela larga: o resumo da conta numa terceira coluna, ao lado da conversa. -->
            <aside v-if="thread.summary && !summaryHidden" class="hidden min-h-0 overflow-y-auto border-l border-outline-variant bg-surface p-4 2xl:block" aria-label="Resumo da conta">
                <h2 class="mb-4 text-base font-medium">Resumo da conta</h2>
                <WaAccountSummary :summary="thread.summary" />
            </aside>
            </template>
            <div v-else class="hidden items-center justify-center bg-surface lg:flex">
                <UiSpinner v-if="opening" />
                <UiEmptyState v-else title="Escolha uma conversa" description="Aqui ficam as mensagens trocadas com a pessoa, quem está atendendo e a resposta da equipe.">
                    <template #icon><MessagesSquare :size="28" /></template>
                </UiEmptyState>
            </div>
        </div>

        <UiDrawer v-if="thread?.summary" v-model:open="summaryOpen" title="Resumo da conta">
            <WaAccountSummary :summary="thread.summary" />
        </UiDrawer>
        <WaChatTemplateDrawer v-if="thread" v-model:open="templateOpen" :conversation="thread.conversation" @sent="opened" />
        <WaQuickRepliesDrawer v-model:open="repliesOpen" :replies="quickReplies" @saved="(r) => (quickReplies = r)" />
    </div>
</template>
