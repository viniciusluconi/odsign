<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { Bot, ChevronLeft, ExternalLink, Headset, MessagesSquare, PanelRightClose, PanelRightOpen, SendHorizontal, Zap } from '@/icons';
import { http, HttpError } from '@/lib/http';
import { formatDate, formatTime, relativeTime } from '@/lib/format';
import { waDay } from '@/Components/Superadmin/WhatsApp/types';
import { miniMarkdown } from '@/lib/miniMarkdown';
import SearchInput from '@/Components/Superadmin/SearchInput.vue';
import UiBadge from '@/Components/ui/UiBadge.vue';
import UiButton from '@/Components/ui/UiButton.vue';
import UiEmptyState from '@/Components/ui/UiEmptyState.vue';
import UiSpinner from '@/Components/ui/UiSpinner.vue';
import UiTextarea from '@/Components/ui/UiTextarea.vue';
import UiTogglePill from '@/Components/ui/UiTogglePill.vue';
import HelpAvatar from '@/Components/HelpChat/HelpAvatar.vue';

/**
 * Superadmin › Atendimento › App: as conversas do chat de ajuda do app web. A lista (filas Equipe, IA, Encerradas e
 * Todas) à esquerda e a conversa à direita, com o que o assistente fez (ações) e a tela em que a pessoa estava. A equipe
 * responde (e assume), devolve à IA ou encerra. Atualiza a cada 5 s com a conversa aberta e a cada 20 s a lista.
 */
interface Row {
    id: number;
    title: string;
    status: 'open' | 'closed';
    mode: 'ai' | 'human';
    preview: string | null;
    last_source: string | null;
    last_message_at: string | null;
    rating: number | null;
    assignee: string | null;
    user: string | null;
    email: string | null;
    account: string | null;
    unread_team: number;
    handoff: boolean;
}
interface Msg {
    id: number;
    source: 'user' | 'ai' | 'team' | 'system';
    author: string | null;
    body: string;
    created_at: string | null;
    screen: string | null;
    actions: { tool: string; summary: string }[];
}
interface Thread {
    conversation: Row & {
        handoff_reason: string | null;
        session_url: string | null;
        customer: { name: string | null; email: string | null; phone: string | null; role: string | null; account: string | null; account_id: number | null; plan: string | null };
    };
    messages: Msg[];
    typing: boolean;
}

const props = defineProps<{ open?: number | null }>();

const QUEUES = [
    { key: 'equipe', label: 'Com a equipe' },
    { key: 'ia', label: 'Com a IA' },
    { key: 'encerradas', label: 'Encerradas' },
    { key: 'todas', label: 'Todas' },
] as const;
const queue = ref<(typeof QUEUES)[number]['key']>('todas');
const q = ref('');
const rows = ref<Row[]>([]);
const counts = ref({ equipe: 0, ia: 0, unread: 0 });
const enabled = ref(true);
const thread = ref<Thread | null>(null);
const draft = ref('');
const busy = ref(false);
const error = ref('');
const list = ref<HTMLElement | null>(null);
let listTimer: number | null = null;
let threadTimer: number | null = null;

async function load() {
    try {
        const r = await http<{ enabled: boolean; counts: typeof counts.value; conversations: Row[] }>(route('superadmin.help-inbox.index', { fila: queue.value, q: q.value || undefined }));
        rows.value = r.conversations;
        counts.value = r.counts;
        enabled.value = r.enabled;
    } catch {
        // tenta de novo no próximo ciclo
    }
}
async function openThread(id: number) {
    error.value = '';
    try {
        thread.value = await http<Thread>(route('superadmin.help-inbox.show', { conversation: id }));
        scrollDown();
        void load();
    } catch (e) {
        error.value = e instanceof HttpError ? e.message : 'Não foi possível abrir a conversa.';
    }
}
async function refreshThread() {
    if (!thread.value || document.hidden) return;
    const last = thread.value.messages.at(-1)?.id ?? 0;
    try {
        const t = await http<Thread>(route('superadmin.help-inbox.show', { conversation: thread.value.conversation.id, depois: last }));
        if (t.conversation.id !== thread.value?.conversation.id) return;
        const known = new Set(thread.value.messages.map((m) => m.id));
        const fresh = t.messages.filter((m) => !known.has(m.id));
        thread.value = { ...t, messages: [...thread.value.messages, ...fresh] };
        if (fresh.length) scrollDown();
    } catch {
        // tenta de novo
    }
}
async function act(action: 'send' | 'take' | 'release' | 'close') {
    if (!thread.value || busy.value) return;
    busy.value = true;
    error.value = '';
    try {
        const id = thread.value.conversation.id;
        const t = action === 'send'
            ? await http<Thread>(route('superadmin.help-inbox.send', { conversation: id }), 'POST', { text: draft.value })
            : await http<Thread>(route(`superadmin.help-inbox.${action}`, { conversation: id }), 'POST');
        thread.value = t;
        if (action === 'send') draft.value = '';
        scrollDown();
        void load();
    } catch (e) {
        error.value = e instanceof HttpError ? e.message : 'Não foi possível concluir.';
    } finally {
        busy.value = false;
    }
}
function scrollDown() {
    requestAnimationFrame(() => list.value?.scrollTo({ top: list.value.scrollHeight }));
}
function onKey(e: KeyboardEvent) {
    if (e.key === 'Enter' && !e.shiftKey && !e.isComposing && draft.value.trim()) {
        e.preventDefault();
        void act('send');
    }
}

const day = (iso: string | null) => (iso ? formatDate(iso, false) : '');
const time = (iso: string | null) => (iso ? formatTime(iso) : '');
const dayChanged = (i: number) => {
    const list = thread.value?.messages ?? [];
    return i === 0 || day(list[i - 1].created_at) !== day(list[i].created_at);
};
/** Começo de uma sequência do mesmo lado e do mesmo autor (como no WhatsApp, só esse balão leva o nome). */
function starts(i: number): boolean {
    const list = thread.value?.messages ?? [];
    const m = list[i];
    const prev = list[i - 1];
    if (!prev || dayChanged(i) || prev.source === 'system') return true;
    return prev.source !== m.source || prev.author !== m.author;
}
// Tela larga (2xl): a coluna do cliente aberta ou recolhida, guardada neste navegador com a mesma chave do canal
// WhatsApp (WaChat), para a escolha valer nos dois canais.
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
const queueCount = (k: string) => (k === 'equipe' ? counts.value.equipe : k === 'ia' ? counts.value.ia : 0);
const c = computed(() => thread.value?.conversation ?? null);
let searchTimer: number | null = null;
watch(queue, load);
watch(q, () => {
    if (searchTimer) window.clearTimeout(searchTimer);
    searchTimer = window.setTimeout(load, 300);
});
onMounted(() => {
    void load();
    if (props.open) void openThread(props.open);
    listTimer = window.setInterval(load, 20000);
    threadTimer = window.setInterval(refreshThread, 5000);
});
onBeforeUnmount(() => {
    if (listTimer) window.clearInterval(listTimer);
    if (threadTimer) window.clearInterval(threadTimer);
});
</script>

<template>
    <div
        class="fixed inset-x-0 top-[calc(var(--header-h)+1px)] bottom-0 z-20 grid grid-cols-1 overflow-hidden bg-surface lg:top-[calc(0.5rem+2px+var(--header-h))] lg:right-[calc(0.5rem+1px)] lg:bottom-[calc(0.5rem+1px)] lg:left-[calc(var(--sidebar-w)+1px)] lg:grid-cols-[340px_1fr] lg:rounded-b-[calc(var(--radius)*1.8-1px)]"
        :class="thread && !summaryHidden ? '2xl:grid-cols-[340px_1fr_300px]' : ''"
    >
        <aside class="min-h-0 flex-col border-outline-variant lg:flex lg:border-r" :class="thread ? 'hidden' : 'flex'" aria-label="Conversas do app">
            <slot name="channel" />
            <div class="flex items-center gap-3 px-4 pt-3">
                <p class="min-w-0 flex-1 font-medium">Chat do app</p>
                <UiBadge v-if="!enabled" tone="warning">IA desligada</UiBadge>
            </div>
            <div class="px-4 pt-3 pb-2">
                <SearchInput v-model="q" pill placeholder="Nome, e-mail, conta" width="w-full" />
                <div class="mt-2 flex flex-wrap items-center gap-2" role="group" aria-label="Filtrar conversas">
                    <UiTogglePill v-for="f in QUEUES" :key="f.key" :pressed="queue === f.key" @click="queue = f.key">
                        {{ f.label }}<span v-if="queueCount(f.key)" class="text-xs font-semibold tabular-nums" :class="f.key === 'equipe' && queue !== f.key ? 'text-warning-600' : ''">{{ queueCount(f.key) }}</span>
                    </UiTogglePill>
                </div>
            </div>
            <ul class="min-h-0 flex-1 overflow-y-auto px-2 pb-2">
                <li v-for="r in rows" :key="r.id">
                    <button
                        type="button"
                        class="flex w-full items-center gap-3 rounded-row px-3 py-3 text-left transition-colors"
                        :class="c?.id === r.id ? 'bg-surface-container-high' : 'hover:bg-surface-container-high/50'"
                        :aria-current="c?.id === r.id ? 'true' : undefined"
                        @click="openThread(r.id)"
                    >
                        <HelpAvatar :kind="r.mode === 'human' ? 'team' : 'ai'" :name="r.user" />
                        <div class="min-w-0 flex-1">
                            <div class="flex items-baseline gap-2">
                                <p class="min-w-0 flex-1 truncate text-sm" :class="r.unread_team ? 'font-semibold' : 'font-medium'">{{ r.user }}</p>
                                <span class="shrink-0 text-xs text-on-surface-variant">{{ relativeTime(r.last_message_at) }}</span>
                            </div>
                            <p class="truncate text-xs text-on-surface-variant">{{ r.account }}</p>
                            <div class="flex items-center gap-2">
                                <p class="min-w-0 flex-1 truncate text-sm text-on-surface-variant">{{ r.preview }}</p>
                                <UiBadge v-if="r.status === 'closed'" tone="neutral">Encerrada</UiBadge>
                                <UiBadge v-else-if="r.mode === 'human'" :tone="r.assignee ? 'accent' : 'warning'">{{ r.assignee ? r.assignee.split(' ')[0] : 'Aguardando' }}</UiBadge>
                                <span v-if="r.unread_team" class="grid min-w-5 place-items-center rounded-full bg-success-600 px-1 text-xs leading-5 font-semibold text-branco">{{ r.unread_team }}</span>
                            </div>
                        </div>
                    </button>
                </li>
                <li v-if="!rows.length" class="px-4 py-10 text-center text-sm text-on-surface-variant">Nenhuma conversa nesta fila.</li>
            </ul>
        </aside>

        <section class="min-h-0 flex-col" :class="thread ? 'flex' : 'hidden lg:flex'" aria-label="Conversa">
            <template v-if="thread && c">
                <header class="flex min-h-16 items-center gap-3 border-b border-outline-variant px-3 py-2">
                    <UiButton icon variant="ghost" class="lg:hidden" aria-label="Voltar às conversas" @click="thread = null"><ChevronLeft :size="24" /></UiButton>
                    <div class="min-w-0 flex-1">
                        <p class="truncate font-medium">{{ c.customer.name }} <span class="font-normal text-on-surface-variant">· {{ c.customer.account }}</span></p>
                        <p class="truncate text-xs text-on-surface-variant">
                            {{ c.mode === 'human' ? (c.assignee ? `Com ${c.assignee}` : 'Aguardando a equipe') : 'Assistente de IA atendendo' }}<template v-if="c.handoff_reason"> · {{ c.handoff_reason }}</template>
                        </p>
                    </div>
                    <div class="flex shrink-0 flex-wrap justify-end gap-2">
                        <UiButton v-if="c.status === 'open' && c.mode === 'ai'" size="sm" variant="secondary" :disabled="busy" @click="act('take')">Assumir</UiButton>
                        <UiButton v-if="c.status === 'open' && c.mode === 'human'" size="sm" variant="secondary" :disabled="busy || !enabled" @click="act('release')"><Bot :size="16" /> Devolver à IA</UiButton>
                        <!-- 2xl: os dados do cliente ficam numa coluna ao lado; o botão (à direita do Assumir) a recolhe e a abre de novo. -->
                        <UiButton
                            icon
                            size="sm"
                            variant="ghost"
                            class="hidden 2xl:inline-flex"
                            :aria-label="summaryHidden ? 'Mostrar os dados do cliente' : 'Recolher os dados do cliente'"
                            :aria-pressed="!summaryHidden"
                            v-tooltip="summaryHidden ? 'Mostrar os dados do cliente' : 'Recolher os dados do cliente'"
                            @click="toggleSummary"
                        ><component :is="summaryHidden ? PanelRightOpen : PanelRightClose" :size="20"
                        /></UiButton>
                        <UiButton v-if="c.status === 'open'" size="sm" variant="ghost" :disabled="busy" @click="act('close')">Encerrar</UiButton>
                    </div>
                </header>
                <!-- Conversa como a do canal WhatsApp (WaChatThread): fundo surface, balões de cantos de 16 px (a pessoa em
                     surface-container-high; a IA e a equipe em primary-container), quem respondeu no começo de cada sequência, hora dentro do
                     balão e as datas e os avisos em pílulas no centro. -->
                <div ref="list" class="min-h-0 flex-1 overflow-y-auto bg-surface px-4 pt-1 pb-3 sm:px-6" aria-live="polite">
                    <template v-for="(m, i) in thread.messages" :key="m.id">
                        <div v-if="dayChanged(i)" class="flex justify-center pt-3 pb-1">
                            <span class="rounded-full bg-surface-container-high px-3 py-1 text-xs leading-4 font-medium text-on-surface-variant">{{ waDay(m.created_at) }}</span>
                        </div>
                        <p v-if="m.source === 'system'" class="flex justify-center" :class="dayChanged(i) ? 'mt-1.5' : 'mt-3'">
                            <span class="max-w-xl rounded-full bg-surface-container-high px-3 py-1 text-center text-xs leading-4 text-on-surface-variant">{{ m.body }} · {{ time(m.created_at) }}</span>
                        </p>
                        <div v-else class="flex" :class="[m.source === 'user' ? 'justify-start' : 'justify-end', dayChanged(i) ? 'mt-1.5' : starts(i) ? 'mt-3' : 'mt-1']">
                            <div
                                class="relative max-w-[85%] rounded-2xl px-3.5 pt-2.5 pb-2 text-sm leading-relaxed md:max-w-[65%]"
                                :class="m.source === 'user' ? 'bg-surface-container-high' : 'bg-primary-container'"
                            >
                                <p v-if="m.source !== 'user' && starts(i)" class="flex items-center gap-1 text-xs font-medium" :class="m.source === 'ai' ? 'text-accent-600' : 'text-on-surface-variant'">
                                    <component :is="m.source === 'ai' ? Bot : Headset" :size="16" class="shrink-0" aria-hidden="true" />{{ m.source === 'ai' ? 'Assistente de IA' : m.author }}
                                </p>
                                <p v-else-if="m.source === 'user' && m.screen && starts(i)" class="text-xs font-medium text-on-surface-variant">Na tela {{ m.screen }}</p>
                                <div class="flow-root break-words text-on-surface">
                                    <!-- eslint-disable-next-line vue/no-v-html -- miniMarkdown escapa o texto antes de formatar. -->
                                    <div class="space-y-2" v-html="miniMarkdown(m.body)" />
                                    <span class="float-right mt-1 -mb-1 ml-2.5 flex h-4 items-center text-xs whitespace-nowrap text-on-surface-variant">{{ time(m.created_at) }}</span>
                                </div>
                                <ul v-if="m.actions.length" class="-mx-3.5 -mb-2 mt-2 divide-y divide-outline-variant border-t border-outline-variant">
                                    <li v-for="(a, k) in m.actions" :key="k" class="flex items-center gap-1.5 px-3.5 py-2 text-xs font-medium text-on-surface-variant"><Zap :size="16" class="shrink-0 text-accent-600" aria-hidden="true" />{{ a.summary }}</li>
                                </ul>
                            </div>
                        </div>
                    </template>
                    <p v-if="thread.typing" class="mt-3 flex justify-center">
                        <span class="rounded-full bg-surface-container-high px-3 py-1 text-xs leading-4 text-on-surface-variant">O assistente está respondendo…</span>
                    </p>
                </div>
                <footer class="bg-surface px-3 pt-1 pb-3 sm:px-4">
                    <!-- Caixa de mensagem como a do canal WhatsApp: o UiTextarea em pílula, com a borda de foco e o halo do app no
                         campo inteiro e o enviar dentro. -->
                    <form @submit.prevent="act('send')">
                        <UiTextarea
                            v-model="draft"
                            pill
                            :rows="1"
                            auto-grow
                            :max-rows="6"
                            maxlength="4000"
                            :error="error || null"
                            :placeholder="c.mode === 'ai' ? 'Responder assume a conversa (a IA para de responder)' : 'Digite uma mensagem'"
                            aria-label="Resposta da equipe"
                            @keydown="onKey"
                        >
                            <template #append>
                                <button
                                    type="submit"
                                    class="flex h-9 w-9 items-center justify-center rounded-full transition-colors duration-100"
                                    :class="draft.trim() ? 'bg-primary text-primary-foreground hover:bg-primary/80' : 'text-on-surface-variant'"
                                    :disabled="!draft.trim() || busy"
                                    aria-label="Enviar resposta"
                                >
                                    <UiSpinner v-if="busy" size="sm" />
                                    <SendHorizontal v-else :size="20" />
                                </button>
                            </template>
                        </UiTextarea>
                    </form>
                </footer>
            </template>
            <UiEmptyState v-else class="m-auto" title="Chat do app" description="Escolha uma conversa para ver o que o assistente respondeu e fez.">
                <template #icon><MessagesSquare :size="28" /></template>
            </UiEmptyState>
        </section>

        <aside v-if="thread && c && !summaryHidden" class="hidden min-h-0 overflow-y-auto border-l border-outline-variant p-4 text-sm 2xl:block" aria-label="Cliente">
            <p class="font-medium">{{ c.customer.name }}</p>
            <p class="text-on-surface-variant">{{ c.customer.email }}</p>
            <p v-if="c.customer.phone" class="text-on-surface-variant">{{ c.customer.phone }}</p>
            <dl class="mt-4 space-y-2">
                <div><dt class="text-xs text-on-surface-variant">Conta</dt><dd>{{ c.customer.account }}</dd></div>
                <div><dt class="text-xs text-on-surface-variant">Perfil</dt><dd>{{ c.customer.role }}</dd></div>
                <div><dt class="text-xs text-on-surface-variant">Plano</dt><dd>{{ c.customer.plan ?? '—' }}</dd></div>
                <div v-if="c.rating"><dt class="text-xs text-on-surface-variant">Nota</dt><dd>{{ c.rating }} de 5</dd></div>
            </dl>
            <div class="mt-4 space-y-2">
                <a v-if="c.customer.account_id" :href="route('superadmin.accounts.show', c.customer.account_id)" class="flex items-center gap-1.5 font-medium text-accent-600 hover:underline">Abrir a conta</a>
                <a v-if="c.session_url" :href="c.session_url" target="_blank" rel="noopener" class="flex items-center gap-1.5 font-medium text-accent-600 hover:underline">Sessão no Console da Anthropic <ExternalLink :size="16" /></a>
            </div>
        </aside>
    </div>
</template>
