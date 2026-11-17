<script setup lang="ts">
import UiDataTable from '@/Components/ui/UiDataTable.vue';
import UiFilterBar from '@/Components/ui/UiFilterBar.vue';
import UiFilterMenu from '@/Components/ui/UiFilterMenu.vue';
import UiChip from '@/Components/ui/UiChip.vue';
import UiPageHeader from '@/Components/ui/UiPageHeader.vue';
import UiSortHeader from '@/Components/ui/UiSortHeader.vue';
import UiPills from '@/Components/ui/UiPills.vue';
import { computed, ref, watch } from 'vue';
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { MoreVertical } from '@/icons';
import AppLayout from '@/Layouts/AppLayout.vue';
import UiSearchInput from '@/Components/ui/UiSearchInput.vue';
import UiButton from '@/Components/ui/UiButton.vue';
import UiStatus from '@/Components/ui/UiStatus.vue';
import UiDropdown from '@/Components/ui/UiDropdown.vue';
import UiEmptyState from '@/Components/ui/UiEmptyState.vue';
import UiModal from '@/Components/ui/UiModal.vue';
import UiInput from '@/Components/ui/UiInput.vue';
import UiCheckbox from '@/Components/ui/UiCheckbox.vue';
import VoidDialog from '@/Components/VoidDialog.vue';
import CorrectDialog from '@/Components/CorrectDialog.vue';
import MoveDialog from '@/Components/MoveDialog.vue';
import { envelopeMenu } from '@/Components/EnvelopeActions';
import { formatDate, relativeTime } from '@/lib/format';
import { useFeature } from '@/composables/useFeature';
import type { EnvelopeRow, Paginated } from '@/types';

const props = defineProps<{
    envelopes: Paginated<EnvelopeRow>;
    filters: { folder: string; q: string; status: string[]; date: string; sender: string; sort: string; dir: string; per_page: number; lote?: number | null; category?: string | null };
    /** Nome do envio em massa filtrado (null sem o filtro). */
    batch?: string | null;
    folders: { id: number; name: string }[];
    /** Categorias já usadas na conta (o filtro só aparece com alguma). */
    categories?: string[];
}>();

const page = usePage();
const user = computed(() => page.props.auth.user!);
const counts = computed(() => page.props.envelopeCounts);
const { has } = useFeature();
const q = ref(props.filters.q);
const selected = ref<string[]>([]);
const voidId = ref<string | null>(null);
const voidOpen = ref(false);
const correctId = ref<string | null>(null);
const correctOpen = ref(false);
const moveIds = ref<string[]>([]);
const moveOpen = ref(false);
const canSend = computed(() => has('envelopes.send') && user.value.role !== 'viewer');
/** Ações em lote (excluir, restaurar, mover para pasta): sem a funcionalidade no plano, nem as caixas de seleção aparecem. */
const bulkEnabled = computed(() => has('bulk_actions'));
const canManage = (e: EnvelopeRow) => user.value.role === 'admin' || e.sender_id === user.value.id;

/** Situações em pílulas no topo da lista (antes ficavam no menu lateral), com os contadores do menu, como em Modelos. */
const views = computed(() =>
    [
        { key: 'all', label: 'Todos' },
        { key: 'action', label: 'Aguardando você', count: counts.value?.action || undefined },
        { key: 'drafts', label: 'Rascunhos', count: counts.value?.drafts || undefined },
        { key: 'inprogress', label: 'Em curso' },
        { key: 'completed', label: 'Concluídos' },
        { key: 'expiring', label: 'Expiram em breve' },
        { key: 'deleted', label: 'Lixeira' },
    ].map((v) => ({ ...v, href: route('envelopes.index', v.key === 'all' ? {} : { folder: v.key }) })),
);
const currentFolder = computed(() => (props.filters.folder.startsWith('f') ? (props.folders.find((f) => `f${f.id}` === props.filters.folder) ?? null) : null));
const title = computed(() => currentFolder.value?.name ?? 'Envelopes');

/**
 * Período e remetente: enquanto a pessoa não escolhe, o servidor decide (6 meses, ou qualquer data com texto na busca;
 * os rascunhos são os seus), então eles não vão no endereço.
 */
const initial = new URLSearchParams(window.location.search);
const dateChosen = ref(initial.has('date'));
const senderChosen = ref(initial.has('sender'));
function apply(patch: Record<string, unknown>) {
    if ('date' in patch) dateChosen.value = true;
    if ('sender' in patch) senderChosen.value = true;
    const params: Record<string, unknown> = { ...props.filters, ...patch, page: patch.page ?? 1 };
    if (!dateChosen.value) delete params.date;
    if (!senderChosen.value) delete params.sender;
    router.get(route('envelopes.index'), params as Record<string, any>, { preserveState: true, preserveScroll: true, replace: true });
}
let t: ReturnType<typeof setTimeout> | undefined;
watch(q, (v) => {
    clearTimeout(t);
    t = setTimeout(() => apply({ q: v }), 350);
});
watch(() => props.envelopes.data, () => (selected.value = selected.value.filter((id) => props.envelopes.data.some((e) => e.id === id))));

const allChecked = computed({
    get: () => props.envelopes.data.length > 0 && selected.value.length === props.envelopes.data.length,
    set: (v: boolean) => (selected.value = v ? props.envelopes.data.map((e) => e.id) : []),
});
const dateLabels: Record<string, string> = { '24h': 'Últimas 24 horas', '7d': 'Últimos 7 dias', '30d': 'Últimos 30 dias', '6m': 'Últimos 6 meses', '12m': 'Últimos 12 meses', all: 'Qualquer data' };
const statusOptions = [
    { key: 'inprogress', label: 'Em curso' },
    { key: 'completed', label: 'Concluído' },
    { key: 'declined', label: 'Recusado' },
    { key: 'voided', label: 'Anulado' },
    { key: 'expired', label: 'Expirado' },
    { key: 'created', label: 'Rascunho' },
];
function sortBy(col: string) {
    apply({ sort: col, dir: props.filters.sort === col && props.filters.dir === 'desc' ? 'asc' : 'desc' });
}
/**
 * A ação principal da linha, pela situação e pelo que a pessoa pode fazer (quem só recebeu o envelope ou é Visualizador
 * não vê Reenviar nem Editar): Assinar quando é a sua vez, senão abrir o envelope.
 */
function primary(e: EnvelopeRow): { label: string; run: () => void; primary?: boolean } {
    const open = { label: 'Abrir', run: () => router.visit(route('envelopes.show', e.id)) };
    if (e.deleted) return canManage(e) ? { label: 'Restaurar', run: () => router.post(route('envelopes.restore', e.id), {}, { preserveScroll: true }) } : open;
    if (e.waiting_for === 'me') return { label: 'Assinar', run: () => router.post(route('envelopes.sign-now', e.id)), primary: true };
    if (e.status === 'created') return canManage(e) ? { label: 'Editar', run: () => router.visit(route('envelopes.prepare', e.id)) } : open;
    // Em correção: volta à tela de correção.
    if (e.status === 'correct') return canManage(e) ? { label: 'Corrigir', run: () => router.visit(route('envelopes.prepare', e.id)) } : open;
    if (['sent', 'delivered'].includes(e.status)) return canManage(e) ? { label: 'Reenviar', run: () => router.post(route('envelopes.resend', e.id), {}, { preserveScroll: true }) } : open;
    if (e.status === 'completed') return { label: 'Baixar', run: () => (window.location.href = route('envelopes.download', [e.id, 'signed'])) };
    return canSend.value ? { label: 'Duplicar', run: () => router.post(route('envelopes.duplicate', e.id)) } : open;
}
function rowMenu(e: EnvelopeRow) {
    return envelopeMenu(e, {
        canManage: canManage(e),
        canSend: canSend.value,
        templates: has('templates'),
        onVoid: () => ((voidId.value = e.id), (voidOpen.value = true)),
        onCorrect: () => ((correctId.value = e.id), (correctOpen.value = true)),
        onMove: has('folders') ? () => ((moveIds.value = [e.id]), (moveOpen.value = true)) : undefined,
    });
}
function bulk(action: 'delete' | 'restore') {
    router.post(route('envelopes.bulk'), { action, ids: selected.value }, { preserveScroll: true, onSuccess: () => (selected.value = []) });
}
const exportUrl = computed(() => route('envelopes.export', { ...props.filters }));
/** "Limpar filtros" volta a busca, a situação e a data ao padrão (o envio em massa sai no X do próprio filtro). */
const clearable = computed(() => !!(props.filters.status.length || props.filters.q || props.filters.category || (dateChosen.value && props.filters.date !== '6m')));
const filtered = computed(() => clearable.value || !!props.filters.lote);
function clearFilters() {
    q.value = '';
    dateChosen.value = false;
    const params: Record<string, unknown> = { folder: props.filters.folder, per_page: props.filters.per_page };
    if (senderChosen.value) params.sender = props.filters.sender;
    router.get(route('envelopes.index'), params as Record<string, any>, { preserveState: true, preserveScroll: true, replace: true });
}
/** Lista vazia: com filtros, o caminho é limpá-los; sem filtros, o texto e o botão de cada aba. */
const empty = computed(() => {
    if (filtered.value) return { title: 'Nenhum resultado', description: 'Tente outro termo ou limpe os filtros.', send: false };
    if (props.filters.folder === 'deleted') return { title: 'A lixeira está vazia', description: 'Os envelopes excluídos ficam aqui e podem ser restaurados.', send: false };
    if (props.filters.folder === 'action') return { title: 'Nada para você assinar', description: 'Quando alguém enviar um documento para você, ele aparece aqui.', send: false };
    if (props.filters.folder === 'drafts') return { title: 'Nenhum rascunho', description: 'Os envelopes que você começa a preparar e ainda não enviou ficam aqui.', send: canSend.value };
    return { title: 'Nenhum envelope aqui', description: 'Envie um documento para assinatura para começar.', send: canSend.value };
});
const selectedText = computed(() => (selected.value.length === 1 ? '1 selecionado' : `${selected.value.length} selecionados`));

// ---------------------------------------------------------------- pasta aberta: renomear e excluir
const renameOpen = ref(false);
const folderName = ref('');
function openRename() {
    folderName.value = currentFolder.value?.name ?? '';
    renameOpen.value = true;
}
function rename() {
    if (!currentFolder.value) return;
    router.put(route('folders.update', currentFolder.value.id), { name: folderName.value }, { preserveScroll: true, onSuccess: () => (renameOpen.value = false) });
}
/** Excluir pasta: vale na hora e o aviso traz o Desfazer (os envelopes não saem de Todos). */
function deleteFolder() {
    router.delete(route('folders.destroy', props.filters.folder.slice(1)));
}
const headerMenu = computed(() => [
    { label: 'Exportar CSV', action: () => (window.location.href = exportUrl.value) },
    ...(currentFolder.value
        ? [{ divider: true, label: '' }, { label: 'Renomear pasta', action: openRename }, { label: 'Excluir pasta', action: deleteFolder, danger: true }]
        : []),
]);
/** "De" para quem vê envelopes da equipe (administrador e Visualizador): o remetente quando não é você. */
const showSender = computed(() => user.value.role !== 'sender');
</script>

<template>
    <Head :title="title" />
    <AppLayout>
        <div class="flex min-h-[calc(100vh-112px)]">
            <section class="min-w-0 flex-1 px-4 py-6 sm:px-8 lg:px-12 lg:py-8">
                <UiPageHeader :title="title">
                    <UiButton v-if="canSend" variant="primary" @click="router.post(route('envelopes.store'))">Enviar para assinatura</UiButton>
                    <UiDropdown :items="headerMenu" label="Mais ações da lista">
                        <UiButton variant="secondary" icon aria-label="Mais ações da lista"><MoreVertical :size="24" /></UiButton>
                    </UiDropdown>
                </UiPageHeader>

                <UiPills class="mt-6" :items="views" :active="filters.folder" label="Situações dos envelopes" />

                <UiFilterBar class="mt-4">
                    <UiSearchInput v-model="q" class="w-full sm:w-72" placeholder="Pesquisar envelopes" />
                    <UiFilterMenu label="Data" placeholder="Qualquer data" :model-value="filters.date" :options="Object.entries(dateLabels).map(([value, label]) => ({ value, label }))" @update:model-value="(v) => apply({ date: v })" />
                    <UiFilterMenu
                        v-if="user.role !== 'sender'"
                        label="Remetente"
                        :model-value="filters.sender === 'me' ? 'me' : 'all'"
                        :options="[
                            { value: 'me', label: 'Enviados por mim' },
                            { value: 'all', label: 'Todos os remetentes' },
                        ]"
                        @update:model-value="(v) => apply({ sender: v })"
                    />
                    <UiFilterMenu label="Situação" variant="outline" multiple :model-value="filters.status" :options="statusOptions.map((s) => ({ value: s.key, label: s.label }))" @update:model-value="(v) => apply({ status: v })" />
                    <UiFilterMenu
                        v-if="categories?.length"
                        label="Categoria"
                        variant="outline"
                        placeholder="Todas"
                        :model-value="filters.category ?? ''"
                        :options="[{ value: '', label: 'Todas' }, ...categories.map((c) => ({ value: c, label: c }))]"
                        @update:model-value="(v) => apply({ category: v || null })"
                    />
                    <UiChip v-if="filters.lote" removable @click="router.visit(route('batches.show', filters.lote))" @remove="apply({ lote: null })">Envio em massa: {{ batch ?? `#${filters.lote}` }}</UiChip>
                    <button v-if="clearable" type="button" class="text-sm text-accent-600 hover:underline" @click="clearFilters">Limpar filtros</button>
                </UiFilterBar>

                <div v-if="bulkEnabled && selected.length" class="mt-4 flex flex-wrap items-center gap-3 rounded-sm bg-accent-100 px-4 py-2 text-sm">
                    <span class="font-semibold">{{ selectedText }}</span>
                    <template v-if="filters.folder === 'deleted'">
                        <UiButton size="sm" variant="secondary" @click="bulk('restore')">Restaurar</UiButton>
                    </template>
                    <template v-else>
                        <UiButton v-if="has('folders')" size="sm" variant="secondary" @click="((moveIds = [...selected]), (moveOpen = true))">Mover para pasta</UiButton>
                        <UiButton size="sm" variant="secondary-danger" @click="bulk('delete')">Excluir</UiButton>
                    </template>
                    <button type="button" class="ml-auto text-accent-600 hover:underline" @click="selected = []">Limpar seleção</button>
                </div>

                <!-- Sem resultados, nem a paginação "0 resultados" (a não ser numa página depois da primeira, para poder voltar). -->
                <UiDataTable :meta="envelopes.data.length || envelopes.meta.current_page > 1 ? envelopes.meta : null" :per-page-options="[5, 10, 25, 50]" @page="(n) => apply({ page: n })" @per-page="(n) => apply({ per_page: n })">
                    <table v-if="envelopes.data.length" class="ods-table">
                        <thead>
                            <tr>
                                <th v-if="bulkEnabled" class="w-10"><UiCheckbox v-model="allChecked" aria-label="Selecionar tudo" /></th>
                                <UiSortHeader label="Nome" @sort="sortBy('subject')" />
                                <UiSortHeader label="Situação" class="hidden md:table-cell" @sort="sortBy('status')" />
                                <UiSortHeader label="Última alteração" class="hidden xl:table-cell" @sort="sortBy('updated_at')" />
                                <th class="sm:w-44"><span class="sr-only">Ações</span></th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="e in envelopes.data" :key="e.id" :class="{ 'bg-accent-100/40': selected.includes(e.id) }">
                                <td v-if="bulkEnabled"><input v-model="selected" type="checkbox" :value="e.id" class="h-4 w-4 accent-accent-600" :aria-label="`Selecionar ${e.subject}`" /></td>
                                <!-- O nome encolhe e corta com "…": a tabela cabe na largura de notebooks com o menu lateral aberto. -->
                                <td class="w-full max-w-0">
                                    <Link :href="route('envelopes.show', e.id)" class="block truncate text-base hover:underline">{{ e.subject }}</Link>
                                    <span class="block truncate text-xs font-medium text-ink-700">
                                        <template v-if="showSender && e.sender_id !== user.id && e.sender">De: {{ e.sender }} · </template>Para: {{ e.recipients || '—' }}<span class="xl:hidden"> · {{ relativeTime(e.updated_at) }}</span>
                                    </span>
                                    <!-- Celular: a situação vai abaixo do nome (a coluna fica escondida) e, quando é a sua vez, o botão Assinar. -->
                                    <div class="mt-2 md:hidden">
                                        <UiStatus :status="e.status" :label="e.status_label" :progress="e.progress" :waiting-for="e.waiting_for" :signed-count="e.signed_count" :total-count="e.total_count" :waiting-names="e.waiting_names" />
                                    </div>
                                    <UiButton v-if="primary(e).primary" variant="primary" class="mt-2 sm:hidden" @click="primary(e).run()">{{ primary(e).label }}</UiButton>
                                </td>
                                <td class="hidden md:table-cell">
                                    <UiStatus :status="e.status" :label="e.status_label" :progress="e.progress" :waiting-for="e.waiting_for" :signed-count="e.signed_count" :total-count="e.total_count" :waiting-names="e.waiting_names" />
                                </td>
                                <td class="hidden whitespace-nowrap xl:table-cell">{{ formatDate(e.updated_at, false) }}<br /><span class="text-xs text-ink-700">{{ formatDate(e.updated_at).split('| ')[1] }}</span></td>
                                <td>
                                    <div class="flex items-center justify-end gap-2">
                                        <span class="hidden sm:inline-flex"><UiButton :variant="primary(e).primary ? 'primary' : 'secondary'" size="md" class="min-w-[110px]" @click="primary(e).run()">{{ primary(e).label }}</UiButton></span>
                                        <UiDropdown :items="rowMenu(e)" :label="`Mais ações para ${e.subject}`">
                                            <button type="button" class="rounded-sm p-2 hover:bg-ink-050" :aria-label="`Mais ações para ${e.subject}`"><MoreVertical :size="24" /></button>
                                        </UiDropdown>
                                    </div>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                    <UiEmptyState v-else :title="empty.title" :description="empty.description">
                        <UiButton v-if="clearable" variant="secondary" @click="clearFilters">Limpar filtros</UiButton>
                        <UiButton v-else-if="empty.send" variant="primary" @click="router.post(route('envelopes.store'))">Enviar para assinatura</UiButton>
                    </UiEmptyState>
                </UiDataTable>
            </section>
        </div>

        <VoidDialog v-model:open="voidOpen" :envelope-id="voidId" />
        <CorrectDialog v-model:open="correctOpen" :envelope-id="correctId" />
        <MoveDialog v-model:open="moveOpen" :ids="moveIds" @done="selected = []" />
        <UiModal v-model:open="renameOpen" title="Renomear pasta" size="sm">
            <form id="rename-folder-form" @submit.prevent="rename"><UiInput id="folder-name" v-model="folderName" label="Nome da pasta" required maxlength="80" autofocus /></form>
            <template #footer>
                <UiButton variant="ghost" @click="renameOpen = false">Cancelar</UiButton>
                <UiButton variant="primary" type="submit" form="rename-folder-form" :disabled="!folderName.trim()">Salvar</UiButton>
            </template>
        </UiModal>
    </AppLayout>
</template>
