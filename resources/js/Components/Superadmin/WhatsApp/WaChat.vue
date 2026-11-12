<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { Bot, Maximize2, MessagesSquare, Minimize2, Settings2, Star } from '@lucide/vue';
import UiAvatar from '@/Components/ui/UiAvatar.vue';
import UiBadge from '@/Components/ui/UiBadge.vue';
import UiButton from '@/Components/ui/UiButton.vue';
import UiEmptyState from '@/Components/ui/UiEmptyState.vue';
import UiSpinner from '@/Components/ui/UiSpinner.vue';
import SearchInput from '@/Components/Superadmin/SearchInput.vue';
import ViewPills from '@/Components/Superadmin/ViewPills.vue';
import { formatDate, formatTime, todayISO } from '@/lib/format';
import { http, HttpError } from '@/lib/http';
import { toast } from '@/lib/toast';
import WaAssistantDrawer from './WaAssistantDrawer.vue';
import WaChatThread from './WaChatThread.vue';
import { modeBadge, type WaChat, type WaChatCounts, type WaChatList, type WaChatRow, type WaChatThread as Thread } from './types';

/**
 * Superadmin › WhatsApp › Chat: as conversas com quem fala com o número da plataforma, com tudo o que foi enviado
 * (convites, códigos, lembretes, jornadas, respostas da IA e da equipe) e recebido. A lista e a conversa aberta se
 * atualizam sozinhas (a cada 10 s e 4 s, com a aba visível); a equipe assume a conversa da IA e devolve quando terminar.
 */
const props = defineProps<{ chat: WaChat; configured: boolean }>();
const emit = defineEmits<{ counts: [WaChatCounts] }>();

const assistantActive = computed(() => props.chat.assistant.enabled && props.chat.assistant.ready);
const pct = (n: number, d: number) => `${d ? Math.round((n / d) * 100) : 0}%`;
const drawer = ref(false);

// Tela cheia: o chat cobre a área do conteúdo e fica só a barra lateral do Superadmin (no celular, só o chat). Esc sai.
const full = ref(false);
watch(full, (v) => document.documentElement.classList.toggle('overflow-hidden', v));
function onKey(e: KeyboardEvent) {
    if (e.key !== 'Escape' || !full.value || document.querySelector('[role="dialog"][aria-modal="true"], [role="menu"], [role="listbox"]')) return;
    full.value = false;
}

// ---------------------------------------------------------------- lista
const list = ref<WaChatRow[]>(props.chat.conversations);
const more = ref(props.chat.more);
const counts = ref<WaChatCounts>(props.chat.counts);
const view = ref('conversations');
const q = ref('');
const limit = ref(40);
const listing = ref(false);
const views = computed(() => [
    { key: 'conversations', label: 'Conversas' },
    { key: 'waiting', label: 'Aguardando equipe', count: counts.value.waiting || undefined },
    { key: 'mine', label: 'Comigo', count: counts.value.mine || undefined },
    { key: 'ai', label: assistantActive.value ? 'Com a IA' : 'No automático' },
    { key: 'unread', label: 'Não lidas', count: counts.value.unread || undefined },
    { key: 'failed', label: 'Com falha de entrega' },
    { key: 'all', label: 'Todas (com envios sem resposta)' },
]);
watch(counts, (v) => emit('counts', v));

async function loadList() {
    listing.value = true;
    try {
        const data = await http<WaChatList>(route('superadmin.whatsapp.chat.index', { view: view.value, q: q.value || undefined, limit: limit.value }));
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
watch(view, () => ((limit.value = 40), loadList()));
function showMore() {
    limit.value += 40;
    loadList();
}

// ---------------------------------------------------------------- conversa aberta
const thread = ref<Thread | null>(null);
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

async function open(id: number) {
    if (thread.value?.conversation.id === id) return;
    opening.value = id;
    error.value = null;
    try {
        thread.value = null;
        apply(await http<Thread>(route('superadmin.whatsapp.chat.show', id)));
        setUrl(id);
    } catch (e) {
        toast(e instanceof HttpError ? e.message : 'Não foi possível abrir a conversa.', 'error');
    } finally {
        opening.value = null;
    }
}
function close() {
    thread.value = null;
    setUrl(null);
}
async function refreshThread() {
    if (!thread.value || busy.value || loadingOlder.value) return;
    try {
        apply(await http<Thread>(route('superadmin.whatsapp.chat.show', thread.value.conversation.id)));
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
    } finally {
        loadingOlder.value = false;
    }
}
async function act(kind: 'send' | 'take' | 'release', text?: string) {
    const t = thread.value;
    if (!t) return;
    busy.value = kind;
    error.value = null;
    try {
        const url = ({ send: 'superadmin.whatsapp.chat.send', take: 'superadmin.whatsapp.chat.take', release: 'superadmin.whatsapp.chat.release' } as const)[kind];
        apply(await http<Thread>(route(url, t.conversation.id), 'POST', kind === 'send' ? { text } : {}));
        if (kind !== 'send') toast(kind === 'take' ? 'Você assumiu a conversa: a IA não responde mais nela.' : assistantActive.value ? 'Conversa devolvida para a IA.' : 'Conversa devolvida para as respostas automáticas.');
    } catch (e) {
        const message = e instanceof HttpError ? e.message : 'Não foi possível concluir. Tente de novo.';
        if (kind === 'send') error.value = message;
        else toast(message, 'error');
    } finally {
        busy.value = null;
    }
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
    window.removeEventListener('keydown', onKey);
    document.documentElement.classList.remove('overflow-hidden');
    clearInterval(listTimer);
    clearInterval(threadTimer);
    clearTimeout(typing);
});

const today = todayISO().split('-').reverse().join('/');
const when = (iso: string | null) => (!iso ? '' : formatDate(iso, false) === today ? formatTime(iso) : formatDate(iso, false).slice(0, 5));
</script>

<template>
    <div class="space-y-4">
        <div class="flex flex-wrap items-center gap-3 rounded-lg border border-ink-100 bg-white px-4 py-3">
            <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-full bg-accent-100 text-accent-600"><Bot :size="20" /></span>
            <div class="min-w-[12rem] flex-1">
                <p class="flex flex-wrap items-center gap-2 font-medium">
                    Assistente de IA
                    <UiBadge :tone="assistantActive ? 'success' : chat.assistant.enabled ? 'warning' : 'neutral'">{{ assistantActive ? 'Ligado' : chat.assistant.enabled ? 'Ligado, sem responder' : 'Desligado' }}</UiBadge>
                </p>
                <p class="text-sm text-ink-700">
                    <template v-if="assistantActive">Resolve as conversas com a IA do começo ao fim, com o conhecimento do app e da central de ajuda, e pede uma nota ao encerrar.</template>
                    <template v-else-if="chat.assistant.enabled">{{ chat.assistant.issues[0] }}</template>
                    <template v-else>Ligue para a IA responder na hora. Desligado, saem as respostas automáticas e a equipe responde por aqui.</template>
                </p>
                <!-- Últimos 30 dias: notas, atendimentos resolvidos pela IA e quem voltou em até 24 h. -->
                <p v-if="chat.stats.closed || chat.stats.ratings" class="mt-1 flex flex-wrap gap-x-4 gap-y-1 text-xs text-ink-700">
                    <span v-if="chat.stats.rating_avg !== null" class="inline-flex items-center gap-1">
                        <Star :size="13" class="text-warning-600" aria-hidden="true" />Nota média {{ chat.stats.rating_avg.toLocaleString('pt-BR') }} ({{ chat.stats.ratings }} nota(s), {{ pct(chat.stats.rating_good, chat.stats.ratings) }} com 4 ou 5)
                    </span>
                    <span v-if="chat.stats.closed">{{ chat.stats.closed }} atendimento(s) encerrado(s), {{ pct(chat.stats.resolved_by_ai, chat.stats.closed) }} resolvidos pela IA</span>
                    <span v-if="chat.stats.reopened_24h">{{ chat.stats.reopened_24h }} voltaram em até 24 h</span>
                    <span class="text-ink-500">últimos 30 dias</span>
                </p>
            </div>
            <UiButton size="sm" @click="drawer = true"><Settings2 :size="16" />Configurar</UiButton>
        </div>

        <!-- Tela cheia: fixo da borda da barra lateral (w-64 do SuperadminLayout) até a direita, na altura toda. -->
        <div
            class="grid grid-cols-1 overflow-hidden bg-white lg:grid-cols-[340px_1fr]"
            :class="full ? 'fixed inset-y-0 right-0 left-0 z-40 lg:left-64' : 'h-[72vh] min-h-[560px] rounded-lg border border-ink-100'"
        >
            <aside class="min-h-0 flex-col border-ink-100 lg:flex lg:border-r" :class="thread ? 'hidden' : 'flex'" aria-label="Conversas">
                <div class="space-y-2 border-b border-ink-100 p-3">
                    <div class="flex items-center gap-2">
                        <div class="min-w-0 flex-1"><SearchInput v-model="q" placeholder="Nome, celular, e-mail ou conta" width="w-full" /></div>
                        <UiButton icon size="sm" variant="ghost" :aria-label="full ? 'Sair da tela cheia' : 'Tela cheia'" v-tooltip="full ? 'Sair da tela cheia (Esc)' : 'Tela cheia'" @click="full = !full">
                            <component :is="full ? Minimize2 : Maximize2" :size="18" />
                        </UiButton>
                    </div>
                    <ViewPills v-model="view" :views="views" label="Mostrar" />
                </div>
                <ul class="min-h-0 flex-1 overflow-y-auto">
                    <li v-for="c in list" :key="c.id">
                        <button
                            type="button"
                            class="flex w-full items-start gap-3 border-b border-ink-100 px-3 py-3 text-left"
                            :class="thread?.conversation.id === c.id ? 'bg-accent-100' : 'hover:bg-ink-050'"
                            :aria-current="thread?.conversation.id === c.id ? 'true' : undefined"
                            @click="open(c.id)"
                        >
                            <UiAvatar :name="c.title" :src="c.avatar_url" :color-index="c.id" />
                            <span class="min-w-0 flex-1">
                                <span class="flex items-center gap-2">
                                    <span class="truncate font-medium" :class="c.unread ? 'text-ink-900' : ''">{{ c.title }}</span>
                                    <span class="ml-auto shrink-0 text-xs" :class="c.unread ? 'font-medium text-accent-600' : 'text-ink-700'">{{ when(c.last_message_at) }}</span>
                                </span>
                                <span class="mt-0.5 flex items-center gap-2">
                                    <span class="truncate text-sm text-ink-700">{{ c.preview || c.phone }}</span>
                                    <span v-if="c.unread" class="ml-auto flex h-5 min-w-5 shrink-0 items-center justify-center rounded-full bg-accent-600 px-1.5 text-xs font-medium text-white">{{ c.unread }}</span>
                                    <UiSpinner v-else-if="opening === c.id" size="sm" class="ml-auto" />
                                </span>
                                <span class="mt-1 flex items-center gap-1.5">
                                    <UiBadge v-if="c.has_inbound && c.closed" tone="neutral">Encerrado</UiBadge>
                                    <UiBadge v-else-if="c.has_inbound" :tone="modeBadge(c, assistantActive, chat.me).tone">{{ modeBadge(c, assistantActive, chat.me).label }}</UiBadge>
                                    <span v-if="c.rating" class="inline-flex shrink-0 items-center gap-0.5 text-xs text-ink-700"><Star :size="12" class="text-warning-600" aria-hidden="true" />{{ c.rating }}</span>
                                    <span class="truncate text-xs text-ink-500">{{ c.account ?? c.phone }}</span>
                                </span>
                            </span>
                        </button>
                    </li>
                    <li v-if="more" class="p-3 text-center"><UiButton size="sm" variant="ghost" :loading="listing" @click="showMore">Mostrar mais</UiButton></li>
                </ul>
                <UiEmptyState
                    v-if="!list.length"
                    class="flex-1"
                    :title="q || view !== 'conversations' ? 'Nenhuma conversa aqui' : 'Nenhuma conversa ainda'"
                    :description="configured ? 'Quando alguém escrever para o número da plataforma, a conversa aparece aqui. Envios sem resposta (convites, códigos) ficam em Todas.' : 'Conecte o WhatsApp em Integrações para receber e responder mensagens.'"
                >
                    <template #icon><MessagesSquare :size="28" /></template>
                </UiEmptyState>
            </aside>

            <WaChatThread
                v-if="thread"
                :thread="thread"
                :assistant-active="assistantActive"
                :me="chat.me"
                :busy="busy"
                :error="error"
                :loading-older="loadingOlder"
                :full="full"
                @back="close"
                @send="(t) => act('send', t)"
                @take="act('take')"
                @release="act('release')"
                @older="older"
                @fullscreen="full = !full"
            />
            <div v-else class="hidden items-center justify-center bg-surface-muted lg:flex">
                <UiSpinner v-if="opening" />
                <UiEmptyState v-else title="Escolha uma conversa" description="Aqui ficam as mensagens trocadas com a pessoa, quem está atendendo e a resposta da equipe.">
                    <template #icon><MessagesSquare :size="28" /></template>
                </UiEmptyState>
            </div>
        </div>

        <WaAssistantDrawer v-model:open="drawer" :assistant="chat.assistant" :support-hours="chat.support_hours" />
    </div>
</template>
