<script setup lang="ts">
import { Download, Folder, Pencil, SendFilled, Settings2, Trash2 } from '@/icons';
import UiBulkBar from '@/Components/ui/UiBulkBar.vue';
import UiDataTable from '@/Components/ui/UiDataTable.vue';
import UiFilterBar from '@/Components/ui/UiFilterBar.vue';
import EnvelopeFilterFields, { type EnvelopeCriteria } from '@/Components/EnvelopeFilterFields.vue';
import { parseDay } from '@/lib/calendar';
import UiChip from '@/Components/ui/UiChip.vue';
import UiPageHeader from '@/Components/ui/UiPageHeader.vue';
import UiSortHeader from '@/Components/ui/UiSortHeader.vue';
import { computed, ref, watch } from 'vue';
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import UiButton from '@/Components/ui/UiButton.vue';
import UiStatus from '@/Components/ui/UiStatus.vue';
import UiRowMenu from '@/Components/ui/UiRowMenu.vue';
import UiEmptyState from '@/Components/ui/UiEmptyState.vue';
import UiModal from '@/Components/ui/UiModal.vue';
import FolderNameDialog from '@/Components/FolderNameDialog.vue';
import UiCheckbox from '@/Components/ui/UiCheckbox.vue';
import VoidDialog from '@/Components/VoidDialog.vue';
import CorrectDialog from '@/Components/CorrectDialog.vue';
import MoveDialog from '@/Components/MoveDialog.vue';
import { confirmBulkDeleteEnvelopes, confirmDeleteEnvelope, envelopeMenu } from '@/Components/EnvelopeActions';
import ConfirmDialog from '@/Components/ConfirmDialog.vue';
import { useConfirm } from '@/composables/useConfirm';
import UiDateCell from '@/Components/ui/UiDateCell.vue';
import { relativeTime } from '@/lib/format';
import UiTooltip from '@/Components/ui/UiTooltip.vue';
import { useFeature } from '@/composables/useFeature';
import { useBusyAction } from '@/composables/useBusyAction';
import type { EnvelopeRow, Paginated } from '@/types';

const props = defineProps<{
    envelopes: Paginated<EnvelopeRow>;
    filters: { folder: string; q: string; status: string[]; date: string; from?: string | null; to?: string | null; sender: string; sort: string; dir: string; per_page: number; lote?: number | null; category?: string | null };
    /** Nome do envio em massa filtrado (null sem o filtro). */
    batch?: string | null;
    folders: { id: number; name: string }[];
    /** Categorias já usadas na conta (o filtro só aparece com alguma). */
    categories?: string[];
}>();

const page = usePage();
const user = computed(() => page.props.auth.user!);
const { has } = useFeature();
const selected = ref<string[]>([]);
const voidId = ref<string | null>(null);
const voidOpen = ref(false);
const correctId = ref<string | null>(null);
const correctOpen = ref(false);
const moveIds = ref<string[]>([]);
const moveOpen = ref(false);
const canSend = computed(() => has('envelopes.send') && user.value.role !== 'viewer');
/** Ações em lote (excluir, mover para pasta): sem a funcionalidade no plano, nem as caixas de seleção aparecem. */
const bulkEnabled = computed(() => has('bulk_actions'));
const canManage = (e: EnvelopeRow) => user.value.role === 'admin' || e.sender_id === user.value.id;

/** Situações (12/12/2026): no submenu de Envelopes do menu lateral, no lugar das abas; o título diz a escolhida. */
const SITUATIONS: Record<string, string> = { action: 'Aguardando você', drafts: 'Rascunhos', inprogress: 'Em curso', completed: 'Concluídos', expiring: 'Expiram em breve' };
const currentFolder = computed(() => (props.filters.folder.startsWith('f') ? (props.folders.find((f) => `f${f.id}` === props.filters.folder) ?? null) : null));
const title = computed(() => currentFolder.value?.name ?? SITUATIONS[props.filters.folder] ?? 'Envelopes');

// Uma escolha explícita de data ou remetente permanece na URL. Sem escolha, valem os padrões da busca e da aba.
const query = computed(() => new URLSearchParams(page.url.split('?')[1] ?? ''));
function appliedCriteria(): EnvelopeCriteria {
    const f = props.filters;
    return {
        q: f.q || '', category: f.category || '', status: [...f.status],
        sender: query.value.has('sender') ? f.sender : '',
        period: { date: query.value.has('date') ? f.date : '', from: f.from || '', to: f.to || '' },
    };
}
const draft = ref(appliedCriteria());
const advanced = ref(appliedCriteria());
const advancedOpen = ref(false);
const senderDefault = computed(() => user.value.role === 'sender' || props.filters.folder === 'drafts' ? 'me' : 'all');
const advancedCount = computed(() => Number(!!props.filters.category) + Number(props.filters.sender !== senderDefault.value));
function periodError(c: EnvelopeCriteria) {
    if (c.period.date !== 'custom') return '';
    if (!parseDay(c.period.from) || !parseDay(c.period.to)) return 'Informe as duas datas.';
    return c.period.from > c.period.to ? 'A data final deve ser igual ou posterior à inicial.' : '';
}
watch(() => [page.url, props.filters], () => { draft.value = appliedCriteria(); });
function openAdvanced() {
    advanced.value = { ...draft.value, status: [...draft.value.status], period: { ...draft.value.period } };
    advancedOpen.value = true;
}
function apply(patch: Record<string, unknown>, criteria = appliedCriteria()) {
    const { period, sender, q, category, status } = criteria;
    const params = {
        folder: props.filters.folder, sort: props.filters.sort, dir: props.filters.dir, per_page: props.filters.per_page,
        ...(props.filters.lote ? { lote: props.filters.lote } : {}), ...(q.trim() ? { q: q.trim() } : {}), ...(category ? { category } : {}),
        ...(status.length ? { status } : {}), ...(sender ? { sender } : {}), ...(period.date ? { date: period.date } : {}),
        ...(period.date === 'custom' ? { from: period.from, to: period.to } : {}), ...patch,
    };
    router.get(route('envelopes.index'), params as Record<string, any>, { preserveState: true, preserveScroll: true, replace: true });
}
function submit(advancedForm = false) {
    const criteria = advancedForm ? advanced.value : draft.value;
    if (periodError(criteria)) return;
    if (advancedForm) {
        draft.value = criteria;
        advancedOpen.value = false;
    }
    apply({}, criteria);
}
watch(() => props.envelopes.data, () => (selected.value = selected.value.filter((id) => props.envelopes.data.some((e) => e.id === id))));

const allChecked = computed({
    get: () => props.envelopes.data.length > 0 && selected.value.length === props.envelopes.data.length,
    set: (v: boolean) => (selected.value = v ? props.envelopes.data.map((e) => e.id) : []),
});
const someChecked = computed(() => !!selected.value.length && !allChecked.value);
function sortBy(col: string) {
    apply({ sort: col, dir: props.filters.sort === col && props.filters.dir === 'desc' ? 'asc' : 'desc' });
}
/** A seta da coluna ordenada (e o aria-sort do cabeçalho), como na lista de contatos. */
const dirOf = (col: string): 'asc' | 'desc' | null => (props.filters.sort === col ? (props.filters.dir === 'asc' ? 'asc' : 'desc') : null);
/**
 * A ação principal da linha, pela situação e pelo que a pessoa pode fazer (quem só recebeu o envelope ou é Visualizador
 * não vê Reenviar nem Editar): Assinar quando é a sua vez, senão abrir o envelope.
 */
/** Assinar, Reenviar, Duplicar e criar o envelope: o carregamento no botão e um clique só (useBusyAction). */
const { busy, run: post } = useBusyAction();
function primary(e: EnvelopeRow): { label: string; run: () => void; primary?: boolean } {
    const open = { label: 'Abrir', run: () => router.visit(route('envelopes.show', e.id)) };
    // Em correção ninguém assina (waiting_for continua "me"): a ação é continuar a correção.
    if (e.waiting_for === 'me' && e.status !== 'correct') return { label: 'Assinar', run: () => post(e.id, route('envelopes.sign-now', e.id)), primary: true };
    if (e.status === 'created') return canManage(e) ? { label: 'Editar', run: () => router.visit(route('envelopes.prepare', e.id)) } : open;
    // Em correção: volta à tela de correção.
    if (e.status === 'correct') return canManage(e) ? { label: 'Continuar correção', run: () => router.visit(route('envelopes.prepare', e.id)) } : open;
    if (['sent', 'delivered'].includes(e.status)) return canManage(e) ? { label: 'Reenviar', run: () => post(e.id, route('envelopes.resend', e.id), {}, { preserveScroll: true }) } : open;
    if (e.status === 'completed') return { label: 'Baixar', run: () => (window.location.href = route('envelopes.download', [e.id, 'signed'])) };
    return canSend.value ? { label: 'Duplicar', run: () => post(e.id, route('envelopes.duplicate', e.id)) } : open;
}
// Enviar documento: o envio padrão, direto para Preparar (o Aceite via WhatsApp tem item próprio no menu lateral, 12/12/2026).
const start = () => post('start', route('envelopes.store'));
function rowMenu(e: EnvelopeRow) {
    return envelopeMenu(e, {
        canManage: canManage(e),
        canSend: canSend.value,
        templates: has('templates'),
        onVoid: () => ((voidId.value = e.id), (voidOpen.value = true)),
        onCorrect: () => ((correctId.value = e.id), (correctOpen.value = true)),
        onMove: has('folders') ? () => ((moveIds.value = [e.id]), (moveOpen.value = true)) : undefined,
        onDelete: () => ask(confirmDeleteEnvelope(e)),
    });
}
/** Excluir (de vez, sem Desfazer) pede confirmação, individual e em lote; a janela fica ocupada até a resposta. */
const { request: confirmRequest, ask } = useConfirm();
function bulkDelete() {
    const ids = [...selected.value];
    const hasCompleted = props.envelopes.data.some((e) => ids.includes(e.id) && e.status === 'completed');
    ask(confirmBulkDeleteEnvelopes(ids, hasCompleted, () => (selected.value = [])));
}
const exportUrl = computed(() => route('envelopes.export', { ...props.filters }));
/** Limpar mantém a aba e a ordenação, inclusive quando a lista está vazia. */
const clearable = computed(() => !!(props.filters.status.length || props.filters.q || props.filters.category || props.filters.lote || query.value.has('date') || query.value.has('sender')));
function clearFilters() {
    draft.value = { q: '', status: [], category: '', sender: '', period: { date: '', from: '', to: '' } };
    apply({ lote: null }, draft.value);
}
/**
 * Filtro escolhido pela pessoa: o remetente e o "qualquer data" dos números do Início só repetem a situação, e a lista vazia
 * por eles diz o que a situação é, em vez de pedir outro termo (24/12/2026).
 */
const narrowed = computed(() => !!(props.filters.status.length || props.filters.q || props.filters.category || props.filters.lote || (query.value.has('date') && props.filters.date !== 'all') || (query.value.has('sender') && props.filters.sender !== 'me')));
/** Lista vazia: com filtros, o caminho é limpá-los; sem filtros, o texto e o botão de cada aba. */
const empty = computed(() => {
    if (narrowed.value) return { title: 'Nenhum resultado', description: 'Tente outro termo ou limpe os filtros.', send: false };
    if (props.filters.folder === 'action') return { title: 'Nada para você assinar', description: 'Quando alguém enviar um documento para você, ele aparece aqui.', send: false };
    if (props.filters.folder === 'drafts') return { title: 'Nenhum rascunho', description: 'Os envelopes que você começa a preparar e ainda não enviou ficam aqui.', send: canSend.value };
    if (props.filters.folder === 'inprogress') return { title: 'Nenhum envelope em curso', description: 'Os envelopes que ainda esperam a assinatura de alguém ficam aqui.', send: canSend.value };
    if (props.filters.folder === 'expiring') return { title: 'Nenhum prazo perto do fim', description: 'Os envelopes que expiram nos próximos 7 dias ficam aqui.', send: false };
    return { title: 'Nenhum envelope aqui', description: 'Envie um documento para assinatura para começar.', send: canSend.value };
});
const selectedText = computed(() => (selected.value.length === 1 ? '1 envelope selecionado' : `${selected.value.length} envelopes selecionados`));

// ---------------------------------------------------------------- pasta aberta: renomear e excluir
const renameOpen = ref(false);
function openRename() {
    renameOpen.value = true;
}
/** Excluir pasta: sai de vez, com confirmação; os envelopes não saem de Todos. */
function deleteFolder() {
    const folder = currentFolder.value;
    if (!folder) return;
    ask({
        title: 'Excluir a pasta?',
        details: [{ label: 'Pasta', value: folder.name }],
        body: 'A pasta sai de vez. Os envelopes dela continuam em Todos. Não dá para desfazer.',
        confirm: 'Excluir',
        danger: true,
        run: (close) => router.delete(route('folders.destroy', folder.id), { onFinish: close }),
    });
}
const headerMenu = computed(() => [
    { label: 'Exportar CSV', icon: Download, action: () => (window.location.href = exportUrl.value) },
    ...(currentFolder.value
        ? [{ divider: true, label: '' }, { label: 'Renomear pasta', icon: Pencil, action: openRename }, { label: 'Excluir pasta', icon: Trash2, action: deleteFolder, danger: true }]
        : []),
]);
/** "De" para quem vê envelopes da equipe (administrador e Visualizador): o remetente quando não é você. */
const showSender = computed(() => user.value.role !== 'sender');
</script>

<template>
    <Head :title="title" />
    <AppLayout>
        <div class="flex">
            <section class="min-w-0 flex-1 ods-page">
                <UiPageHeader :title="title">
                    <UiButton v-if="canSend" variant="primary" @click="start"><SendFilled :size="18" aria-hidden="true" />Enviar documento</UiButton>
                    <UiRowMenu :items="headerMenu" label="Mais ações da lista" />
                </UiPageHeader>

                <UiFilterBar as="form" :clearable="clearable" @clear="clearFilters" @submit.prevent="submit()">
                    <EnvelopeFilterFields v-model="draft" :show-sender="showSender" :sender-default="senderDefault" :period-error="periodError(draft)" />
                    <div class="ods-filter-actions">
                        <UiTooltip :text="periodError(draft) || null" class="max-sm:flex-1"><UiButton type="submit" variant="primary" :disabled="!!periodError(draft)">Filtrar</UiButton></UiTooltip>
                        <UiButton variant="secondary" @click="openAdvanced"><Settings2 :size="18" />Mais filtros<span v-if="advancedCount"> ({{ advancedCount }})</span></UiButton>
                    </div>
                    <UiChip v-if="filters.lote" removable @click="router.visit(route('batches.show', filters.lote))" @remove="apply({ lote: null })">Envio em massa: {{ batch ?? `#${filters.lote}` }}</UiChip>
                </UiFilterBar>

                <UiBulkBar v-if="bulkEnabled && selected.length" :label="selectedText" @clear="selected = []">
                    <UiButton v-if="has('folders')" size="sm" variant="secondary" @click="((moveIds = [...selected]), (moveOpen = true))"><Folder :size="18" />Mover para pasta</UiButton>
                    <UiButton size="sm" variant="secondary-danger" @click="bulkDelete"><Trash2 :size="18" />Excluir</UiButton>
                </UiBulkBar>

                <!-- Sem resultados, nem a paginação "0 resultados" (a não ser numa página depois da primeira, para poder voltar). -->
                <UiDataTable :meta="envelopes.data.length || envelopes.meta.current_page > 1 ? envelopes.meta : null" :per-page-options="[5, 10, 25, 50]" @page="(n) => apply({ page: n })" @per-page="(n) => apply({ per_page: n })">
                    <table v-if="envelopes.data.length" class="ods-table">
                        <thead>
                            <tr>
                                <th v-if="bulkEnabled" class="w-10"><UiCheckbox v-model="allChecked" :indeterminate="someChecked" aria-label="Selecionar todos" /></th>
                                <UiSortHeader label="Nome" :direction="dirOf('subject')" @sort="sortBy('subject')" />
                                <UiSortHeader label="Situação" class="hidden md:table-cell" :direction="dirOf('status')" @sort="sortBy('status')" />
                                <UiSortHeader label="Última alteração" class="hidden xl:table-cell" :direction="dirOf('updated_at')" @sort="sortBy('updated_at')" />
                                <th class="sm:w-44"><span class="sr-only">Ações</span></th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="e in envelopes.data" :key="e.id" :data-selected="selected.includes(e.id) || undefined">
                                <td v-if="bulkEnabled"><UiCheckbox v-model="selected" :value="e.id" :aria-label="`Selecionar ${e.subject}`" /></td>
                                <!-- O nome encolhe e corta com "…": a tabela cabe na largura de notebooks com o menu lateral aberto. -->
                                <td class="w-full max-w-0">
                                    <Link :href="route('envelopes.show', e.id)" class="ods-row-link block truncate text-sm font-medium">{{ e.subject }}</Link>
                                    <span class="block truncate text-xs text-on-surface-variant">
                                        <template v-if="showSender && e.sender_id !== user.id && e.sender">De: {{ e.sender }} · </template>Para: {{ e.recipients || '—' }}<span class="xl:hidden"> · {{ relativeTime(e.updated_at) }}</span>
                                    </span>
                                    <!-- Celular: a situação vai abaixo do nome (a coluna fica escondida) e, quando é a sua vez, o botão Assinar. -->
                                    <div class="mt-2 md:hidden">
                                        <UiStatus :status="e.status" :label="e.status_label" :progress="e.progress" :waiting-for="e.waiting_for" :signed-count="e.signed_count" :total-count="e.total_count" :waiting-names="e.waiting_names" />
                                    </div>
                                    <UiButton v-if="primary(e).primary" variant="primary" class="mt-2 sm:hidden" :loading="busy === e.id" @click="primary(e).run()">{{ primary(e).label }}<span class="sr-only"> {{ e.subject }}</span></UiButton>
                                </td>
                                <td class="hidden md:table-cell">
                                    <UiStatus :status="e.status" :label="e.status_label" :progress="e.progress" :waiting-for="e.waiting_for" :signed-count="e.signed_count" :total-count="e.total_count" :waiting-names="e.waiting_names" />
                                </td>
                                <td class="hidden whitespace-nowrap xl:table-cell"><UiDateCell :value="e.updated_at" /></td>
                                <td>
                                    <div class="flex items-center justify-end gap-2">
                                        <span class="hidden sm:inline-flex"><UiButton :variant="primary(e).primary ? 'primary' : 'secondary'" size="md" class="min-w-[110px]" :loading="busy === e.id" @click="primary(e).run()">{{ primary(e).label }}<span class="sr-only"> {{ e.subject }}</span></UiButton></span>
                                        <UiRowMenu :items="rowMenu(e)" :label="`Mais ações para ${e.subject}`" />
                                    </div>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                    <UiEmptyState v-else :title="empty.title" :description="empty.description">
                        <UiButton v-if="narrowed" variant="secondary" @click="clearFilters">Limpar filtros</UiButton>
                        <UiButton v-else-if="empty.send" variant="primary" @click="start"><SendFilled :size="18" aria-hidden="true" />Enviar documento</UiButton>
                    </UiEmptyState>
                </UiDataTable>
            </section>
        </div>

        <UiModal v-model:open="advancedOpen" title="Mais filtros" size="lg">
            <form id="envelope-advanced-filters" class="ods-advanced-fields" @submit.prevent="submit(true)">
                <EnvelopeFilterFields v-model="advanced" advanced :categories="categories" :show-sender="showSender" :sender-default="senderDefault" :period-error="periodError(advanced)" />
            </form>
            <template #footer>
                <UiButton variant="ghost" @click="advancedOpen = false">Cancelar</UiButton>
                <UiTooltip :text="periodError(advanced) || null">
                    <UiButton type="submit" form="envelope-advanced-filters" variant="primary" class="max-sm:flex-1" :disabled="!!periodError(advanced)">Aplicar filtros</UiButton>
                </UiTooltip>
            </template>
        </UiModal>
        <VoidDialog v-model:open="voidOpen" :envelope-id="voidId" />
        <CorrectDialog v-model:open="correctOpen" :envelope-id="correctId" />
        <MoveDialog v-model:open="moveOpen" :ids="moveIds" @done="selected = []" />
        <FolderNameDialog v-if="currentFolder" v-model:open="renameOpen" :folder="currentFolder" />
        <ConfirmDialog v-model:request="confirmRequest" />
    </AppLayout>
</template>
