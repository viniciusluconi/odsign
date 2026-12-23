<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { Head, router } from '@inertiajs/vue3';
import { Download, FileText } from '@/icons';
import AppLayout from '@/Layouts/AppLayout.vue';
import UiBackLink from '@/Components/ui/UiBackLink.vue';
import UiButton from '@/Components/ui/UiButton.vue';
import UiBadge from '@/Components/ui/UiBadge.vue';
import UiDataTable from '@/Components/ui/UiDataTable.vue';
import UiModal from '@/Components/ui/UiModal.vue';
import UiPageHeader from '@/Components/ui/UiPageHeader.vue';
import UiTextarea from '@/Components/ui/UiTextarea.vue';
import UiAlert from '@/Components/ui/UiAlert.vue';
import UiPageTabs from '@/Components/ui/UiPageTabs.vue';
import UiProgress from '@/Components/ui/UiProgress.vue';
import UiRowMenu from '@/Components/ui/UiRowMenu.vue';
import UiTooltip from '@/Components/ui/UiTooltip.vue';
import StatCard from '@/Components/StatCard.vue';
import BatchStatus from '@/Components/Batches/BatchStatus.vue';
import BatchPeople from '@/Components/Batches/BatchPeople.vue';
import UiStatus from '@/Components/ui/UiStatus.vue';
import { formatDateTime } from '@/lib/format';
import type { Paginated } from '@/types';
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
    batch: BatchRow & { pending: number; canceled: number; in_progress: number; completed: number; save_contacts: boolean; template_id: string | null; /** Convites do WhatsApp por QR Code que ainda vão sair, aos poucos. */ whatsapp: string | null };
    rows: Paginated<Row>;
    filter: 'all' | 'failed';
}>();

const rowTabs = computed(() => [
    { key: 'all', label: 'Todas', count: props.batch.total },
    { key: 'failed', label: 'Não enviadas', count: props.batch.failed + props.batch.canceled },
]);
/** Outra página ou outra aba das linhas: só elas mudam. */
const showRows = (filter: string | undefined, page = 1) =>
    router.get(route('batches.show', props.batch.id), { ...(filter === 'failed' ? { linhas: 'nao-enviadas' } : {}), ...(page > 1 ? { page } : {}) }, { only: ['batch', 'rows', 'filter'], preserveState: true, preserveScroll: true, replace: true });
/** Linha sem envelope: não enviada em vermelho, cancelada no cinza de rascunho, na fila em névoa (a mesma no celular e no computador). */
const rowTone = (r: Row) => (r.status === 'failed' ? 'danger' : r.status === 'canceled' ? 'rascunho' : 'accent');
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

const canceling = ref(false);
function cancel() {
    router.post(route('batches.cancel', props.batch.id), {}, { preserveScroll: true, onStart: () => (canceling.value = true), onFinish: () => (canceling.value = false) });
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
        <div class="ods-page">
            <UiBackLink :href="route('batches.index')" label="Envios em massa" />
            <UiPageHeader :title="batch.name">
                <template #description>
                    <BatchStatus :batch="batch" />
                    <span class="mt-2 block">Iniciado por {{ batch.user ?? '—' }} em {{ formatDateTime(batch.created_at) }}<template v-if="batch.finished_at"> · terminou em {{ formatDateTime(batch.finished_at) }}</template></span>
                </template>
                <!-- Ver envelopes à direita; o relatório ao lado; anular, que não tem Desfazer, no menu ⋮. -->
                <UiButton variant="secondary" external :href="route('batches.report', batch.id)"><Download :size="18" />Relatório (.csv)</UiButton>
                <UiButton variant="primary" :href="route('envelopes.index', { lote: batch.id, date: 'all', sender: 'all' })">Ver envelopes</UiButton>
                <UiRowMenu v-if="batch.in_progress" :items="moreMenu" label="Mais ações do envio em massa" />
            </UiPageHeader>

            <div class="grid grid-cols-2 gap-3 sm:gap-4 md:grid-cols-4">
                <StatCard label="Linhas" :value="batch.total" />
                <StatCard label="Enviados" :value="batch.sent" :detail="batch.completed ? `${batch.completed} já concluídos` : null" />
                <StatCard label="Na fila" :value="batch.pending" />
                <StatCard label="Não enviados" :value="batch.failed + batch.canceled" :tone="batch.failed ? 'danger' : undefined" :detail="batch.canceled ? `${batch.canceled} cancelados` : null" />
            </div>
            <!-- Enquanto envia: o progresso e, ao lado dele, o botão que interrompe o que ainda está na fila. -->
            <div v-if="batch.running" class="mt-4 flex flex-wrap items-center gap-x-6 gap-y-3">
                <div class="min-w-[12rem] flex-1">
                    <UiProgress size="lg" :value="progress" label="Enviando" />
                    <p class="mt-1 text-xs text-on-surface-variant">Enviando pela fila: {{ done }} de {{ batch.total }}. Você pode sair desta página; avisamos no sino quando terminar.</p>
                </div>
                <UiButton variant="secondary-danger" size="sm" :loading="canceling" @click="cancel">Cancelar o que falta</UiButton>
            </div>
            <UiAlert v-if="batch.whatsapp" tone="info" class="mt-4">{{ batch.whatsapp }}</UiAlert>
            <UiAlert v-if="batch.failed" tone="warning" class="mt-4">{{ batch.failed === 1 ? '1 linha não foi enviada' : `${batch.failed} linhas não foram enviadas` }}. O motivo está em cada linha e no relatório; corrija a planilha e envie só essas linhas de novo.</UiAlert>

            <h2 class="ods-section-label mt-6">Linhas da planilha</h2>
            <UiPageTabs v-if="batch.failed || batch.canceled" :model-value="filter" :tabs="rowTabs" label="Filtrar linhas da planilha" @update:model-value="(f) => showRows(f)" />
            <UiDataTable :meta="rows.meta.last_page > 1 ? rows.meta : null" @page="(n) => showRows(filter, n)">
                <table class="ods-table">
                    <thead><tr><th class="w-16">Linha</th><th class="max-md:pr-6 max-sm:pr-4">Pessoas</th><th class="hidden md:table-cell">Situação</th><th class="hidden md:table-cell"><span class="sr-only">Envelope</span></th></tr></thead>
                    <tbody>
                        <tr v-for="r in rows.data" :key="r.id">
                            <td>{{ r.line }}</td>
                            <td class="w-full max-w-0 max-md:pr-6 max-sm:pr-4">
                                <BatchPeople :people="r.people" />
                                <!-- Celular: a situação, o erro e o link do envelope embaixo das pessoas (as colunas ficam escondidas). -->
                                <div class="mt-1 md:hidden">
                                    <div class="flex flex-wrap items-center gap-x-3 gap-y-1">
                                        <UiStatus v-if="r.envelope" :status="r.envelope.status" :label="r.envelope.status_label" />
                                        <UiBadge v-else :tone="rowTone(r)">{{ r.status_label }}</UiBadge>
                                        <UiButton v-if="r.envelope" variant="link" :href="route('envelopes.show', r.envelope.id)">Abrir<span class="sr-only"> o envelope da linha {{ r.line }}</span></UiButton>
                                    </div>
                                    <p v-if="r.error" class="mt-1 text-xs break-words text-danger-600">{{ r.error }}</p>
                                </div>
                            </td>
                            <td class="hidden whitespace-nowrap md:table-cell">
                                <UiStatus v-if="r.envelope" :status="r.envelope.status" :label="r.envelope.status_label" />
                                <UiBadge v-else :tone="rowTone(r)">{{ r.status_label }}</UiBadge>
                                <p v-if="r.error" class="mt-1 w-56 text-xs break-words whitespace-normal text-danger-600 xl:w-96">{{ r.error }}</p>
                            </td>
                            <td class="hidden md:table-cell">
                                <UiButton v-if="r.envelope" variant="link" :href="route('envelopes.show', r.envelope.id)"><FileText :size="18" aria-hidden="true" />Abrir<span class="sr-only"> o envelope da linha {{ r.line }}</span></UiButton>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </UiDataTable>
        </div>

        <UiModal v-model:open="voidOpen" title="Anular os envelopes em curso" size="md">
            <p class="text-sm text-on-surface-variant">{{ batch.in_progress === 1 ? 'O envelope deste envio que ainda está em curso será anulado' : `Os ${batch.in_progress} envelopes deste envio que ainda estão em curso serão anulados` }}, e quem já recebeu o convite é avisado. Os concluídos não mudam. Não dá para desfazer.</p>
            <div class="mt-4"><UiTextarea id="batch-void-reason" v-model="reason" label="Motivo" required maxlength="200" :rows="3" /></div>
            <template #footer>
                <UiButton variant="ghost" @click="voidOpen = false">Cancelar</UiButton>
                <UiTooltip :text="reason.trim() ? null : 'Escreva o motivo da anulação.'">
                    <UiButton variant="danger" class="max-sm:flex-1" :loading="voiding" :disabled="!reason.trim()" @click="voidAll">Anular</UiButton>
                </UiTooltip>
            </template>
        </UiModal>
    </AppLayout>
</template>
