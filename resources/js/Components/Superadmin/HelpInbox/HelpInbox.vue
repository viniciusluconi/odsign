<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { ArrowUp, Bot, ChevronLeft, ExternalLink, MessagesSquare, Zap } from '@/icons';
import { http, HttpError } from '@/lib/http';
import { formatDateTime, relativeTime } from '@/lib/format';
import { miniMarkdown } from '@/lib/miniMarkdown';
import SearchInput from '@/Components/Superadmin/SearchInput.vue';
import UiBadge from '@/Components/ui/UiBadge.vue';
import UiButton from '@/Components/ui/UiButton.vue';
import UiEmptyState from '@/Components/ui/UiEmptyState.vue';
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
        class="fixed inset-x-0 top-[calc(var(--header-h)+1px)] bottom-0 z-20 grid grid-cols-1 overflow-hidden bg-surface lg:top-[calc(0.5rem+2px+var(--header-h))] lg:right-[calc(0.5rem+1px)] lg:bottom-[calc(0.5rem+1px)] lg:left-[calc(var(--sidebar-w)+1px)] lg:grid-cols-[340px_1fr] lg:rounded-b-[calc(var(--radius)*1.8-1px)] 2xl:grid-cols-[340px_1fr_300px]"
    >
        <aside class="min-h-0 flex-col border-ink-100 lg:flex lg:border-r" :class="thread ? 'hidden' : 'flex'" aria-label="Conversas do app">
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
                        :class="c?.id === r.id ? 'bg-muted' : 'hover:bg-muted/50'"
                        :aria-current="c?.id === r.id ? 'true' : undefined"
                        @click="openThread(r.id)"
                    >
                        <HelpAvatar :kind="r.mode === 'human' ? 'team' : 'ai'" :name="r.user" />
                        <div class="min-w-0 flex-1">
                            <div class="flex items-baseline gap-2">
                                <p class="min-w-0 flex-1 truncate text-sm" :class="r.unread_team ? 'font-semibold' : 'font-medium'">{{ r.user }}</p>
                                <span class="shrink-0 text-xs text-ink-500">{{ relativeTime(r.last_message_at) }}</span>
                            </div>
                            <p class="truncate text-xs text-ink-700">{{ r.account }}</p>
                            <div class="flex items-center gap-2">
                                <p class="min-w-0 flex-1 truncate text-sm text-ink-700">{{ r.preview }}</p>
                                <UiBadge v-if="r.status === 'closed'" tone="neutral">Encerrada</UiBadge>
                                <UiBadge v-else-if="r.mode === 'human'" :tone="r.assignee ? 'accent' : 'warning'">{{ r.assignee ? r.assignee.split(' ')[0] : 'Aguardando' }}</UiBadge>
                                <span v-if="r.unread_team" class="grid min-w-5 place-items-center rounded-full bg-success-600 px-1 text-[11px] leading-5 font-semibold text-branco">{{ r.unread_team }}</span>
                            </div>
                        </div>
                    </button>
                </li>
                <li v-if="!rows.length" class="px-4 py-10 text-center text-sm text-ink-700">Nenhuma conversa nesta fila.</li>
            </ul>
        </aside>

        <section class="min-h-0 flex-col" :class="thread ? 'flex' : 'hidden lg:flex'" aria-label="Conversa">
            <template v-if="thread && c">
                <header class="flex min-h-16 items-center gap-3 border-b border-ink-100 px-3 py-2">
                    <UiButton icon variant="ghost" class="lg:hidden" aria-label="Voltar às conversas" @click="thread = null"><ChevronLeft :size="24" /></UiButton>
                    <div class="min-w-0 flex-1">
                        <p class="truncate font-medium">{{ c.customer.name }} <span class="font-normal text-ink-700">· {{ c.customer.account }}</span></p>
                        <p class="truncate text-xs text-ink-700">
                            {{ c.mode === 'human' ? (c.assignee ? `Com ${c.assignee}` : 'Aguardando a equipe') : 'Assistente de IA atendendo' }}<template v-if="c.handoff_reason"> · {{ c.handoff_reason }}</template>
                        </p>
                    </div>
                    <div class="flex shrink-0 flex-wrap justify-end gap-2">
                        <UiButton v-if="c.status === 'open' && c.mode === 'ai'" size="sm" variant="secondary" :disabled="busy" @click="act('take')">Assumir</UiButton>
                        <UiButton v-if="c.status === 'open' && c.mode === 'human'" size="sm" variant="secondary" :disabled="busy || !enabled" @click="act('release')"><Bot :size="16" /> Devolver à IA</UiButton>
                        <UiButton v-if="c.status === 'open'" size="sm" variant="ghost" :disabled="busy" @click="act('close')">Encerrar</UiButton>
                    </div>
                </header>
                <div ref="list" class="min-h-0 flex-1 space-y-3 overflow-y-auto bg-surface-muted px-4 py-4">
                    <template v-for="m in thread.messages" :key="m.id">
                        <p v-if="m.source === 'system'" class="mx-auto max-w-[80%] text-center text-xs text-ink-700">{{ m.body }}</p>
                        <div v-else class="flex" :class="m.source === 'user' ? 'justify-start' : 'justify-end'">
                            <div class="max-w-[80%]">
                                <!-- eslint-disable vue/no-v-html -- miniMarkdown escapa o texto antes de formatar. -->
                                <div
                                    class="space-y-2 rounded-2xl px-4 py-2.5 text-sm leading-relaxed break-words"
                                    :class="m.source === 'user' ? 'rounded-bl-md bg-surface text-ink-900 ring-1 ring-panel-edge' : m.source === 'team' ? 'rounded-br-md bg-ultramar text-branco [&_a]:text-branco' : 'rounded-br-md bg-accent-100 text-ink-900'"
                                    v-html="miniMarkdown(m.body)"
                                />
                                <!-- eslint-enable vue/no-v-html -->
                                <ul v-if="m.actions.length" class="mt-1 space-y-1">
                                    <li v-for="(a, i) in m.actions" :key="i" class="flex items-center gap-1.5 text-xs text-ink-700"><Zap :size="16" class="shrink-0" /> {{ a.summary }}</li>
                                </ul>
                                <p class="mt-1 text-[11px] text-ink-500" :class="m.source === 'user' ? '' : 'text-right'">
                                    {{ m.source === 'ai' ? 'Assistente de IA' : m.author }} · {{ formatDateTime(m.created_at) }}<template v-if="m.screen"> · {{ m.screen }}</template>
                                </p>
                            </div>
                        </div>
                    </template>
                    <p v-if="thread.typing" class="text-right text-xs text-ink-700">O assistente está respondendo…</p>
                </div>
                <div class="border-t border-ink-100 p-3">
                    <p v-if="error" class="mb-2 text-xs text-danger-ink" role="alert">{{ error }}</p>
                    <form class="flex items-end gap-2 rounded-2xl border border-control-edge bg-surface py-1.5 pr-1.5 pl-4" @submit.prevent="act('send')">
                        <label for="help-inbox-reply" class="sr-only">Resposta da equipe</label>
                        <textarea
                            id="help-inbox-reply"
                            v-model="draft"
                            rows="2"
                            maxlength="4000"
                            :placeholder="c.mode === 'ai' ? 'Responder assume a conversa (a IA para de responder)…' : 'Escreva a resposta…'"
                            class="max-h-40 min-h-12 flex-1 resize-y bg-transparent py-2 text-sm outline-none placeholder:text-ink-500"
                            @keydown="onKey"
                        />
                        <button type="submit" class="grid size-9 shrink-0 place-items-center rounded-full bg-ultramar text-branco disabled:opacity-30" :disabled="!draft.trim() || busy" aria-label="Enviar resposta">
                            <ArrowUp :size="20" />
                        </button>
                    </form>
                </div>
            </template>
            <UiEmptyState v-else class="m-auto" title="Chat do app" description="Escolha uma conversa para ver o que o assistente respondeu e fez.">
                <template #icon><MessagesSquare :size="28" /></template>
            </UiEmptyState>
        </section>

        <aside v-if="thread && c" class="hidden min-h-0 overflow-y-auto border-l border-ink-100 p-4 text-sm 2xl:block" aria-label="Cliente">
            <p class="font-medium">{{ c.customer.name }}</p>
            <p class="text-ink-700">{{ c.customer.email }}</p>
            <p v-if="c.customer.phone" class="text-ink-700">{{ c.customer.phone }}</p>
            <dl class="mt-4 space-y-2">
                <div><dt class="text-xs text-ink-500">Conta</dt><dd>{{ c.customer.account }}</dd></div>
                <div><dt class="text-xs text-ink-500">Perfil</dt><dd>{{ c.customer.role }}</dd></div>
                <div><dt class="text-xs text-ink-500">Plano</dt><dd>{{ c.customer.plan ?? '—' }}</dd></div>
                <div v-if="c.rating"><dt class="text-xs text-ink-500">Nota</dt><dd>{{ c.rating }} de 5</dd></div>
            </dl>
            <div class="mt-4 space-y-2">
                <a v-if="c.customer.account_id" :href="route('superadmin.accounts.show', c.customer.account_id)" class="flex items-center gap-1.5 font-medium text-accent-600 hover:underline">Abrir a conta</a>
                <a v-if="c.session_url" :href="c.session_url" target="_blank" rel="noopener" class="flex items-center gap-1.5 font-medium text-accent-600 hover:underline">Sessão no Console da Anthropic <ExternalLink :size="16" /></a>
            </div>
        </aside>
    </div>
</template>
