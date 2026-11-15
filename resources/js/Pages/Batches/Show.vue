<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import { ArrowLeft, Download, FileText, MoreVertical } from '@/icons';
import AppLayout from '@/Layouts/AppLayout.vue';
import UiButton from '@/Components/ui/UiButton.vue';
import UiBadge from '@/Components/ui/UiBadge.vue';
import UiModal from '@/Components/ui/UiModal.vue';
import UiTextarea from '@/Components/ui/UiTextarea.vue';
import UiAlert from '@/Components/ui/UiAlert.vue';
import UiTabs from '@/Components/ui/UiTabs.vue';
import UiDropdown from '@/Components/ui/UiDropdown.vue';
import StatCard from '@/Components/StatCard.vue';
import BatchStatus from '@/Components/Batches/BatchStatus.vue';
import UiStatus from '@/Components/ui/UiStatus.vue';
import { formatDateTime } from '@/lib/format';
import type { BatchRow } from '@/Components/Batches/types';

interface Row {
    id: number;
    line: number;
    status: 'pending' | 'sent' | 'failed' | 'canceled';
    status_label: string;
    error: string | null;
    people: { role: string; name: string; contact: string }[];
    envelope: { id: string; status: string; status_label: string } | null;
}
const props = defineProps<{
    batch: BatchRow & { pending: number; canceled: number; in_progress: number; completed: number; save_contacts: boolean; template_id: string | null };
    rows: Row[];
}>();

const filter = ref('all');
const shown = computed(() => (filter.value === 'failed' ? props.rows.filter((r) => r.status === 'failed') : props.rows));
const rowTabs = computed(() => [
    { key: 'all', label: 'Todas', count: props.rows.length },
    { key: 'failed', label: 'Não enviadas', count: props.batch.failed },
]);
const done = computed(() => props.batch.sent + props.batch.failed + props.batch.canceled);
const progress = computed(() => (props.batch.total ? Math.round((done.value / props.batch.total) * 100) : 0));
const voidOpen = ref(false);
const reason = ref('');
const voiding = ref(false);
/** Anular os em curso não tem Desfazer: fica no menu ⋮, longe dos outros botões (e ainda pede o motivo numa janela). */
const moreMenu = [{ label: 'Anular os em curso', danger: true, action: () => (voidOpen.value = true) }];

// Enquanto envia, a página se atualiza sozinha a cada 3 s.
let timer: ReturnType<typeof setInterval> | undefined;
function poll() {
    clearInterval(timer);
    if (props.batch.running) timer = setInterval(() => router.reload({ only: ['batch', 'rows'] }), 3000);
}
onMounted(poll);
watch(() => props.batch.running, poll);
onBeforeUnmount(() => clearInterval(timer));

function cancel() {
    router.post(route('batches.cancel', props.batch.id), {}, { preserveScroll: true });
}
function voidAll() {
    voiding.value = true;
    router.post(route('batches.void', props.batch.id), { reason: reason.value }, {
        preserveScroll: true,
        onSuccess: () => ((voidOpen.value = false), (reason.value = '')),
        onFinish: () => (voiding.value = false),
    });
}
</script>

<template>
    <Head :title="batch.name" />
    <AppLayout>
        <div class="mx-auto max-w-6xl px-4 py-6 sm:px-8 lg:py-8">
            <Link :href="route('batches.index')" class="mb-4 inline-flex items-center gap-1 text-sm text-ink-700 hover:text-ink-900"><ArrowLeft :size="18" />Envios em massa</Link>
            <div class="flex flex-wrap items-start justify-between gap-4">
                <div class="min-w-[12rem] flex-1">
                    <BatchStatus :batch="batch" />
                    <h1 class="mt-2 text-2xl leading-8 font-semibold break-words">{{ batch.name }}</h1>
                    <p class="mt-1 text-sm text-ink-700">Iniciado por {{ batch.user ?? '—' }} em {{ formatDateTime(batch.created_at) }}<template v-if="batch.finished_at"> · terminou em {{ formatDateTime(batch.finished_at) }}</template></p>
                </div>
                <!-- Ver envelopes à direita; o relatório ao lado; anular, que não tem Desfazer, no menu ⋮. -->
                <div class="flex flex-wrap items-center gap-2">
                    <UiButton variant="secondary" external :href="route('batches.report', batch.id)"><Download :size="20" />Relatório (.csv)</UiButton>
                    <UiButton variant="primary" :href="route('envelopes.index', { lote: batch.id, date: 'all', sender: 'all' })">Ver envelopes</UiButton>
                    <UiDropdown v-if="batch.in_progress" :items="moreMenu" label="Mais ações do envio em massa">
                        <UiButton variant="secondary" icon aria-label="Mais ações do envio em massa"><MoreVertical :size="24" /></UiButton>
                    </UiDropdown>
                </div>
            </div>

            <div class="mt-6 grid grid-cols-2 gap-3 md:grid-cols-4">
                <StatCard label="Linhas" :value="batch.total" />
                <StatCard label="Enviados" :value="batch.sent" tone="accent" :detail="batch.completed ? `${batch.completed} já concluídos` : null" />
                <StatCard label="Na fila" :value="batch.pending" :tone="batch.pending ? 'default' : 'muted'" />
                <StatCard label="Não enviados" :value="batch.failed + batch.canceled" :tone="batch.failed ? 'danger' : 'muted'" :detail="batch.canceled ? `${batch.canceled} cancelados` : null" />
            </div>
            <!-- Enquanto envia: o progresso e, ao lado dele, o botão que interrompe o que ainda está na fila. -->
            <div v-if="batch.running" class="mt-4 flex flex-wrap items-center gap-x-6 gap-y-3">
                <div class="min-w-[12rem] flex-1" role="progressbar" :aria-valuenow="progress" aria-valuemin="0" aria-valuemax="100" :aria-label="`Enviando: ${progress}%`">
                    <div class="h-2 overflow-hidden rounded-full bg-ink-050"><div class="h-full rounded-full bg-accent-600 transition-all duration-500" :style="{ width: `${progress}%` }" /></div>
                    <p class="mt-1 text-xs text-ink-700">Enviando pela fila: {{ done }} de {{ batch.total }}. Você pode sair desta página; avisamos no sino quando terminar.</p>
                </div>
                <UiButton variant="secondary-danger" size="sm" @click="cancel">Cancelar o que falta</UiButton>
            </div>
            <UiAlert v-if="batch.failed" tone="warning" class="mt-4">{{ batch.failed === 1 ? '1 linha não foi enviada' : `${batch.failed} linhas não foram enviadas` }}. O motivo está em cada linha e no relatório; corrija a planilha e envie só essas linhas de novo.</UiAlert>

            <h2 class="mt-8 text-base font-semibold">Linhas da planilha</h2>
            <UiTabs v-if="batch.failed" v-model="filter" class="mt-3" :tabs="rowTabs" />
            <div class="relative mt-3 overflow-x-auto">
                <table class="ods-table">
                    <thead><tr><th class="w-16">Linha</th><th>Pessoas</th><th class="hidden md:table-cell">Situação</th><th class="hidden md:table-cell"><span class="sr-only">Envelope</span></th></tr></thead>
                    <tbody>
                        <tr v-for="r in shown" :key="r.id">
                            <td class="tabular-nums">{{ r.line }}</td>
                            <td class="w-full max-w-0 md:w-auto md:max-w-none">
                                <p v-for="p in r.people" :key="p.role" class="truncate text-sm" v-tooltip.truncated="`${p.role}: ${p.name} (${p.contact})`"><span class="text-ink-700">{{ p.role }}:</span> {{ p.name }}<span v-if="p.contact" class="text-ink-700"> · {{ p.contact }}</span></p>
                                <!-- Celular: a situação, o erro e o link do envelope embaixo das pessoas (as colunas ficam escondidas). -->
                                <div class="mt-1 md:hidden">
                                    <div class="flex flex-wrap items-center gap-x-3 gap-y-1">
                                        <UiStatus v-if="r.envelope" :status="r.envelope.status" :label="r.envelope.status_label" />
                                        <UiBadge v-else :tone="r.status === 'failed' ? 'danger' : r.status === 'canceled' ? 'rascunho' : 'accent'">{{ r.status_label }}</UiBadge>
                                        <Link v-if="r.envelope" :href="route('envelopes.show', r.envelope.id)" class="text-sm text-accent-600 hover:underline">Abrir</Link>
                                    </div>
                                    <p v-if="r.error" class="mt-1 text-xs text-danger-600">{{ r.error }}</p>
                                </div>
                            </td>
                            <td class="hidden md:table-cell">
                                <UiStatus v-if="r.envelope" :status="r.envelope.status" :label="r.envelope.status_label" />
                                <UiBadge v-else :tone="r.status === 'failed' ? 'danger' : r.status === 'canceled' ? 'rascunho' : 'accent'">{{ r.status_label }}</UiBadge>
                                <p v-if="r.error" class="mt-1 max-w-sm text-xs text-danger-600">{{ r.error }}</p>
                            </td>
                            <td class="hidden md:table-cell">
                                <Link v-if="r.envelope" :href="route('envelopes.show', r.envelope.id)" class="inline-flex items-center gap-1 text-sm text-accent-600 hover:underline"><FileText :size="18" aria-hidden="true" />Abrir</Link>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>

        <UiModal v-model:open="voidOpen" title="Anular os envelopes em curso" size="md">
            <p class="text-sm text-ink-700">{{ batch.in_progress === 1 ? 'O envelope deste envio que ainda está em curso será anulado' : `Os ${batch.in_progress} envelopes deste envio que ainda estão em curso serão anulados` }}, e quem já recebeu o convite é avisado. Os concluídos não mudam. Não dá para desfazer.</p>
            <div class="mt-4"><UiTextarea id="batch-void-reason" v-model="reason" label="Motivo" required maxlength="200" :rows="3" /></div>
            <template #footer>
                <UiButton variant="ghost" @click="voidOpen = false">Cancelar</UiButton>
                <UiButton variant="danger" :loading="voiding" :disabled="!reason.trim()" @click="voidAll">Anular</UiButton>
            </template>
        </UiModal>
    </AppLayout>
</template>
