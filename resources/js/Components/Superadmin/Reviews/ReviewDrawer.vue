<script setup lang="ts">
import { computed, onBeforeUnmount, ref, watch } from 'vue';
import { router } from '@inertiajs/vue3';
import { Bot, Check, CircleCheck, CircleX, FileCode, Info, Settings, TriangleAlert, X } from '@/icons';
import UiBadge from '@/Components/ui/UiBadge.vue';
import UiButton from '@/Components/ui/UiButton.vue';
import UiDrawer from '@/Components/ui/UiDrawer.vue';
import UiSpinner from '@/Components/ui/UiSpinner.vue';
import UiTooltip from '@/Components/ui/UiTooltip.vue';
import { http } from '@/lib/http';
import { toast } from '@/lib/toast';
import { statusTone, type ReviewStatus } from './reviews';

/**
 * Relatório de uma revisão pela IA (Superadmin › Revisões de IA): situação, resultado, achados, verificações, arquivos
 * alterados, uso e o registro passo a passo, que se atualiza sozinho enquanto roda. No rodapé, a ação da situação:
 * cancelar (em andamento), tirar da fila (na fila) ou revisar de novo (concluída).
 */
export interface ReviewDetail {
    id: number;
    feature_key: string;
    name: string;
    category: string;
    status: ReviewStatus;
    status_label: string;
    position: number | null;
    summary: string | null;
    findings: { title: string; severity: 'alta' | 'media' | 'baixa'; file: string | null; fixed: boolean; detail: string }[];
    changed_files: string[];
    checks: { key: string; label: string; ok: boolean }[];
    log: string | null;
    usage: { input: number; output: number; cache_read: number; cache_write: number; turns: number } | null;
    model: string | null;
    requested_by: string | null;
    cancel_requested: boolean;
    requested_at: string | null;
    started_at: string | null;
    finished_at: string | null;
    available_at_label: string | null;
}

const props = withDefaults(
    defineProps<{
        reviewId: number | null;
        /** Nome do item enquanto a revisão carrega (depois vale o da própria revisão). */
        name?: string;
        /** Por que não dá para revisar de novo agora (null = dá). Sem a prop, o botão não aparece. */
        rerunBlocked?: string | null;
    }>(),
    { name: '', rerunBlocked: undefined },
);
const open = defineModel<boolean>('open', { default: false });
const emit = defineEmits<{ changed: []; rerun: [key: string]; history: [key: string] }>();

const review = ref<ReviewDetail | null>(null);
const failed = ref(false);
let timer: ReturnType<typeof setTimeout> | undefined;
let requestVersion = 0;

async function load() {
    clearTimeout(timer);
    const version = ++requestVersion;
    const id = props.reviewId;
    if (!open.value || !id) return;
    const current = () => version === requestVersion && open.value && props.reviewId === id;
    failed.value = false;
    try {
        const detail = await http<ReviewDetail>(route('superadmin.reviews.show', id));
        if (!current()) return;
        const before = review.value?.status;
        review.value = detail;
        if (before && before !== detail.status) emit('changed');
    } catch {
        if (!current()) return;
        failed.value = true;
    }
    // Em andamento: a cada 4 s (o registro cresce). Na fila: a cada 10 s, até começar.
    if (review.value?.status === 'running') timer = setTimeout(load, 4000);
    else if (review.value?.status === 'queued') timer = setTimeout(load, 10000);
}
watch(
    () => [open.value, props.reviewId],
    () => {
        review.value = null;
        load();
    },
    { immediate: true },
);
onBeforeUnmount(() => {
    requestVersion++;
    clearTimeout(timer);
});

const title = computed(() => `Revisão · ${review.value?.name || props.name}`);
const SEVERITY: Record<string, { label: string; tone: 'danger' | 'warning' | 'neutral' }> = {
    alta: { label: 'Alta', tone: 'danger' },
    media: { label: 'Média', tone: 'warning' },
    baixa: { label: 'Baixa', tone: 'neutral' },
};
const pending = computed(() => review.value?.findings.filter((f) => !f.fixed).length ?? 0);
const tokens = computed(() => {
    const u = review.value?.usage;
    if (!u) return null;
    const f = (n: number) => n.toLocaleString('pt-BR');
    return `${u.turns} passos · ${f(u.input + u.cache_read + u.cache_write)} tokens de entrada (${f(u.cache_read)} do cache) · ${f(u.output)} de saída`;
});

/**
 * Registro no estilo do Claude Code no terminal: cada linha "[HH:MM:SS] texto" vira uma entrada com marcador
 * colorido (● fala da IA, ● ferramenta, ⎿ ✓/✗ resultado, avisos do sistema). Linhas sem horário continuam a anterior.
 */
type LogKind = 'ai' | 'tool' | 'ok' | 'fail' | 'warn' | 'info';
interface LogEntry {
    time: string | null;
    kind: LogKind;
    name: string;
    text: string;
}
const WARN = /recusada|nova tentativa|^API:|^Claude Code: |^A IA parou/;
function classify(line: string): Pick<LogEntry, 'kind' | 'name' | 'text'> {
    if (line.startsWith('IA: ')) return { kind: 'ai', name: '', text: line.slice(4) };
    if (line.startsWith('→ ')) {
        const [name, ...rest] = line.slice(2).split(' ');
        return { kind: 'tool', name, text: rest.join(' ') };
    }
    const result = line.match(/^\s*([✓✗]) (.*)$/s);
    if (result) return { kind: result[1] === '✓' ? 'ok' : 'fail', name: '', text: result[2] };
    return { kind: WARN.test(line) ? 'warn' : 'info', name: '', text: line };
}
const logEntries = computed<LogEntry[]>(() => {
    const out: LogEntry[] = [];
    for (const raw of (review.value?.log ?? '').trimEnd().split('\n')) {
        const m = raw.match(/^\[(\d{2}:\d{2}:\d{2})\] (.*)$/s);
        if (m) out.push({ time: m[1], ...classify(m[2]) });
        else if (out.length) out[out.length - 1].text += '\n' + raw;
        else if (raw.trim()) out.push({ time: null, ...classify(raw) });
    }
    return out;
});
const MARK: Record<LogKind, { icon: typeof Check; class: string }> = {
    ai: { icon: Bot, class: 'text-white' },
    tool: { icon: Settings, class: 'text-success-600' },
    ok: { icon: Check, class: 'text-success-600' },
    fail: { icon: X, class: 'text-danger-600' },
    warn: { icon: TriangleAlert, class: 'text-warning-600' },
    info: { icon: Info, class: 'text-luz' },
};
const isResult = (e: LogEntry) => e.kind === 'ok' || e.kind === 'fail';
const logEl = ref<HTMLElement | null>(null);
watch(
    () => review.value?.log,
    () => requestAnimationFrame(() => logEl.value && (logEl.value.scrollTop = logEl.value.scrollHeight)),
);

const busy = ref(false);
/** Cancela a que roda ou tira da fila a que espera (a mesma rota; o servidor decide pela situação). */
function cancel() {
    if (!review.value || busy.value) return;
    busy.value = true;
    router.post(
        route('superadmin.reviews.cancel', review.value.id),
        {},
        {
            preserveScroll: true,
            onSuccess: () => {
                emit('changed');
                if (review.value?.status === 'queued') open.value = false;
                else load();
            },
            onError: (e) => toast(Object.values(e)[0] ?? 'Não foi possível cancelar.', 'error'),
            onFinish: () => (busy.value = false),
        },
    );
}
const finished = computed(() => !!review.value && !['running', 'queued'].includes(review.value.status));
</script>

<template>
    <UiDrawer v-model:open="open" :title="title" wide>
        <div v-if="!review" class="flex items-center gap-2 text-sm text-ink-700">
            <template v-if="failed">
                <span role="alert">Não foi possível carregar a revisão.</span>
                <UiButton size="sm" @click="load">Tentar de novo</UiButton>
            </template>
            <span v-else role="status" class="flex items-center gap-2"><UiSpinner size="sm" decorative /> Carregando…</span>
        </div>
        <div v-else class="space-y-6 text-sm">
            <div class="flex flex-wrap items-center gap-3">
                <UiBadge :tone="statusTone(review.status)">{{ review.status_label }}</UiBadge>
                <span v-if="review.status === 'running'" class="flex items-center gap-2 text-ink-700"
                    ><UiSpinner size="sm" decorative />{{ review.cancel_requested ? 'Cancelando…' : 'A IA está revisando agora' }}</span
                >
                <span v-else-if="review.status === 'queued'" class="text-ink-700">{{ review.position === 1 ? 'É a próxima: começa sozinha quando a atual terminar.' : `Posição ${review.position} na fila: começa sozinha quando chegar a vez.` }}</span>
                <span v-else-if="review.available_at_label" class="text-ink-700">Nova revisão a partir de {{ review.available_at_label }}</span>
            </div>

            <dl class="grid grid-cols-[auto_1fr] gap-x-4 gap-y-1.5">
                <dt class="text-ink-700">Item</dt>
                <dd class="min-w-0 font-mono text-xs leading-5 break-all">{{ review.feature_key }}</dd>
                <template v-if="review.status === 'queued'">
                    <dt class="text-ink-700">Pedida</dt>
                    <dd>
                        {{ review.requested_at }}<template v-if="review.requested_by"> por {{ review.requested_by }}</template>
                    </dd>
                </template>
                <template v-else>
                    <dt class="text-ink-700">Iniciada</dt>
                    <dd>
                        {{ review.started_at }}<template v-if="review.requested_by"> por {{ review.requested_by }}</template>
                    </dd>
                </template>
                <template v-if="review.finished_at">
                    <dt class="text-ink-700">Concluída</dt>
                    <dd>{{ review.finished_at }}</dd>
                </template>
                <template v-if="review.model">
                    <dt class="text-ink-700">Modelo</dt>
                    <dd class="font-mono text-xs leading-5">{{ review.model }}</dd>
                </template>
                <template v-if="tokens">
                    <dt class="text-ink-700">Uso</dt>
                    <dd>{{ tokens }}</dd>
                </template>
            </dl>
            <UiButton v-if="review.status !== 'queued'" variant="link" class="-mt-3" @click="emit('history', review.feature_key)">Ver todas as revisões deste item</UiButton>

            <section v-if="review.summary">
                <h3 class="mb-1.5 font-semibold">Resultado</h3>
                <p class="whitespace-pre-line">{{ review.summary }}</p>
            </section>

            <section v-if="review.findings.length">
                <h3 class="mb-2 font-semibold">
                    Achados ({{ review.findings.length }}<template v-if="pending"> · {{ pending }} {{ pending === 1 ? 'pendente' : 'pendentes' }}</template>)
                </h3>
                <ul class="divide-y divide-ink-100 rounded-sm border border-ink-100">
                    <li v-for="(f, i) in review.findings" :key="i" class="space-y-1 px-4 py-3">
                        <div class="flex flex-wrap items-center gap-2">
                            <UiBadge :tone="SEVERITY[f.severity]?.tone ?? 'neutral'">{{ SEVERITY[f.severity]?.label ?? f.severity }}</UiBadge>
                            <UiBadge :tone="f.fixed ? 'success' : 'warning'">{{ f.fixed ? 'Corrigido' : 'Pendente' }}</UiBadge>
                            <span class="font-medium">{{ f.title }}</span>
                        </div>
                        <p v-if="f.file" class="font-mono text-xs break-all text-ink-700">{{ f.file }}</p>
                        <p v-if="f.detail" class="whitespace-pre-line text-ink-700">{{ f.detail }}</p>
                    </li>
                </ul>
            </section>

            <section v-if="review.checks.length">
                <h3 class="mb-2 font-semibold">Verificações finais</h3>
                <ul class="space-y-1">
                    <li v-for="c in review.checks" :key="c.key" class="flex items-center gap-2">
                        <component :is="c.ok ? CircleCheck : CircleX" :size="18" class="shrink-0" :class="c.ok ? 'text-success-600' : 'text-danger-600'" aria-hidden="true" />
                        <span>{{ c.label }}<span class="sr-only"> — {{ c.ok ? 'Passou' : 'Falhou' }}</span></span>
                    </li>
                </ul>
            </section>

            <section v-if="review.changed_files.length">
                <h3 class="mb-2 font-semibold">Arquivos alterados ({{ review.changed_files.length }})</h3>
                <ul class="space-y-1">
                    <li v-for="f in review.changed_files" :key="f" class="flex items-center gap-2 font-mono text-xs break-all"><FileCode :size="16" class="shrink-0 text-ink-700" />{{ f }}</li>
                </ul>
                <p class="mt-2 text-xs text-ink-700">Nada foi commitado nem publicado: revise as alterações no git antes de commitar.</p>
            </section>

            <section v-if="review.log">
                <h3 class="mb-2 font-semibold">Registro</h3>
                <div ref="logEl" role="log" aria-label="Registro da revisão" tabindex="0" class="relative max-h-96 overflow-auto rounded-md bg-nanquim px-4 py-3 font-mono text-xs leading-5 text-white">
                    <div v-for="(e, i) in logEntries" :key="i" class="flex gap-2" :class="{ 'mt-2': i > 0 && !isResult(e) }">
                        <span class="w-4 shrink-0"><component :is="MARK[e.kind].icon" v-if="!isResult(e)" :size="16" :class="MARK[e.kind].class" /></span>
                        <div class="min-w-0 flex-1 break-words whitespace-pre-wrap">
                            <template v-if="e.kind === 'tool'">
                                <span class="font-semibold">{{ e.name }}</span><span class="text-white/60">({{ e.text }})</span>
                            </template>
                            <template v-else-if="isResult(e)">
                                <span class="select-none text-white/40" aria-hidden="true">⎿&nbsp;&nbsp;</span><component :is="MARK[e.kind].icon" :size="16" class="inline-block align-text-bottom" :class="MARK[e.kind].class" :aria-label="e.kind === 'ok' ? 'Sucesso' : 'Falha'" />
                                <span :class="e.kind === 'fail' ? 'text-danger-600' : 'text-white/70'">{{ e.text }}</span>
                            </template>
                            <span v-else :class="{ 'text-white/60': e.kind === 'info', 'text-warning-600': e.kind === 'warn' }">{{ e.text }}</span>
                        </div>
                        <span v-if="e.time" class="shrink-0 select-none text-white/60">{{ e.time }}</span>
                    </div>
                    <div v-if="review.status === 'running'" class="mt-2 flex gap-2 text-luz">
                        <span class="w-3 shrink-0 animate-pulse select-none">✻</span>
                        <span>{{ review.cancel_requested ? 'Cancelando…' : 'Revisando…' }}</span>
                    </div>
                </div>
            </section>
            <p v-else-if="review.status === 'queued'" class="text-ink-700">O registro, os achados e o resultado aparecem aqui quando a revisão começar.</p>
        </div>
        <template v-if="review && (review.status === 'queued' || (review.status === 'running' && !review.cancel_requested) || (finished && rerunBlocked !== undefined))" #footer>
            <UiButton v-if="review.status === 'queued'" variant="secondary" :loading="busy" @click="cancel">Tirar da fila</UiButton>
            <UiButton v-else-if="review.status === 'running'" variant="secondary" :loading="busy" @click="cancel">Cancelar revisão</UiButton>
            <template v-else>
                <UiTooltip v-if="rerunBlocked" :text="rerunBlocked">
                    <UiButton variant="primary" disabled>Revisar de novo</UiButton>
                </UiTooltip>
                <UiButton v-else variant="primary" @click="emit('rerun', review.feature_key)">Revisar de novo</UiButton>
            </template>
        </template>
    </UiDrawer>
</template>
