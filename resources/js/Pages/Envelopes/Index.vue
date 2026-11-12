<script setup lang="ts">
import UiDataTable from '@/Components/ui/UiDataTable.vue';
import UiFilterBar from '@/Components/ui/UiFilterBar.vue';
import UiFilterMenu from '@/Components/ui/UiFilterMenu.vue';
import UiPageHeader from '@/Components/ui/UiPageHeader.vue';
import UiSortHeader from '@/Components/ui/UiSortHeader.vue';
import { computed, ref, watch } from 'vue';
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { Folder, MoreVertical } from '@/icons';
import AppLayout from '@/Layouts/AppLayout.vue';
import UiSearchInput from '@/Components/ui/UiSearchInput.vue';
import UiButton from '@/Components/ui/UiButton.vue';
import UiStatus from '@/Components/ui/UiStatus.vue';
import UiDropdown from '@/Components/ui/UiDropdown.vue';
import UiEmptyState from '@/Components/ui/UiEmptyState.vue';
import UiModal from '@/Components/ui/UiModal.vue';
import UiCheckbox from '@/Components/ui/UiCheckbox.vue';
import VoidDialog from '@/Components/VoidDialog.vue';
import { envelopeMenu } from '@/Components/EnvelopeActions';
import { formatDate } from '@/lib/format';
import { useFeature } from '@/composables/useFeature';
import type { EnvelopeRow, Paginated } from '@/types';

const props = defineProps<{
    envelopes: Paginated<EnvelopeRow>;
    filters: { folder: string; q: string; status: string[]; date: string; sender: string; sort: string; dir: string; per_page: number };
    folders: { id: number; name: string }[];
    counts: { drafts: number; action: number };
}>();

const page = usePage();
const user = computed(() => page.props.auth.user!);
const { has } = useFeature();
const q = ref(props.filters.q);
const selected = ref<string[]>([]);
const voidId = ref<string | null>(null);
const voidOpen = ref(false);
const moveOpen = ref(false);

const systemFolders: Record<string, string> = {
    all: 'Todos os envelopes',
    action: 'Ação necessária',
    drafts: 'Rascunhos',
    inprogress: 'Em curso',
    completed: 'Concluídos',
    expiring: 'Expiram em breve',
    deleted: 'Eliminados',
};
const title = computed(() => systemFolders[props.filters.folder] ?? props.folders.find((f) => `f${f.id}` === props.filters.folder)?.name ?? 'Envelopes');

function apply(patch: Record<string, unknown>) {
    router.get(route('envelopes.index'), { ...props.filters, ...patch, page: patch.page ?? 1 } as Record<string, any>, { preserveState: true, preserveScroll: true, replace: true });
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
function primary(e: EnvelopeRow) {
    if (e.deleted) return { label: 'Restaurar', run: () => router.post(route('envelopes.restore', e.id), {}, { preserveScroll: true }) };
    if (e.status === 'created') return { label: 'Editar', run: () => router.visit(route('envelopes.prepare', e.id)) };
    if (e.waiting_for === 'me') return { label: 'Assinar', run: () => router.post(route('envelopes.sign-now', e.id)), primary: true };
    if (['sent', 'delivered'].includes(e.status)) return { label: 'Reenviar', run: () => router.post(route('envelopes.resend', e.id), {}, { preserveScroll: true }) };
    if (e.status === 'completed') return { label: 'Baixar', run: () => (window.location.href = route('envelopes.download', [e.id, 'signed'])) };
    return { label: 'Copiar', run: () => router.post(route('envelopes.duplicate', e.id)) };
}
function bulk(action: 'delete' | 'restore' | 'move', folderId?: number | null) {
    router.post(route('envelopes.bulk'), { action, ids: selected.value, folder_id: folderId ?? null }, { preserveScroll: true, onSuccess: () => (selected.value = []) });
    moveOpen.value = false;
}
const exportUrl = computed(() => route('envelopes.export', { ...props.filters }));
</script>

<template>
    <Head title="Envelopes" />
    <AppLayout>
        <div class="flex min-h-[calc(100vh-112px)]">
            <section class="min-w-0 flex-1 px-4 py-6 sm:px-8 lg:px-12 lg:py-8">
                <UiPageHeader :title="title">
                    <UiButton v-if="has('envelopes.send') && user.role !== 'viewer'" variant="primary" @click="router.post(route('envelopes.store'))">Enviar para assinatura</UiButton>
                    <a :href="exportUrl" class="inline-flex h-10 items-center rounded-md border border-ink-500 px-4 text-[13px] font-bold tracking-[0.9px] uppercase hover:bg-ink-050">Exportar CSV</a>
                    <UiButton v-if="filters.folder.startsWith('f')" variant="ghost" @click="router.delete(route('folders.destroy', filters.folder.slice(1)))">Excluir pasta</UiButton>
                </UiPageHeader>

                <UiFilterBar class="mt-6">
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
                    <UiFilterMenu label="Estado" variant="outline" multiple :model-value="filters.status" :options="statusOptions.map((s) => ({ value: s.key, label: s.label }))" @update:model-value="(v) => apply({ status: v })" />
                    <button v-if="filters.status.length || filters.q || filters.date !== '6m'" type="button" class="text-sm text-accent-600 hover:underline" @click="(q = ''), apply({ status: [], q: '', date: '6m' })">Limpar filtros</button>
                </UiFilterBar>

                <div v-if="selected.length" class="mt-4 flex flex-wrap items-center gap-3 rounded-sm bg-accent-100 px-4 py-2 text-sm">
                    <span class="font-semibold">{{ selected.length }} selecionado(s)</span>
                    <template v-if="filters.folder === 'deleted'">
                        <UiButton size="sm" variant="secondary" @click="bulk('restore')">Restaurar</UiButton>
                    </template>
                    <template v-else>
                        <UiButton v-if="has('folders')" size="sm" variant="secondary" @click="moveOpen = true">Mover para pasta</UiButton>
                        <UiButton size="sm" variant="secondary" @click="bulk('delete')">Eliminar</UiButton>
                    </template>
                    <button type="button" class="ml-auto text-accent-600 hover:underline" @click="selected = []">Limpar seleção</button>
                </div>

                <UiDataTable :meta="envelopes.meta" :per-page-options="[5, 10, 25, 50]" @page="(n) => apply({ page: n })" @per-page="(n) => apply({ per_page: n })">
                    <table class="ods-table">
                        <thead>
                            <tr>
                                <th class="w-10"><UiCheckbox v-model="allChecked" aria-label="Selecionar tudo" /></th>
                                <UiSortHeader label="Nome" @sort="sortBy('subject')" />
                                <UiSortHeader label="Estado" class="hidden md:table-cell" @sort="sortBy('status')" />
                                <UiSortHeader label="Última alteração" class="hidden lg:table-cell" @sort="sortBy('updated_at')" />
                                <th class="sm:w-44"><span class="sr-only">Ações</span></th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="e in envelopes.data" :key="e.id" :class="{ 'bg-accent-100/40': selected.includes(e.id) }">
                                <td><input v-model="selected" type="checkbox" :value="e.id" class="h-4 w-4 accent-accent-600" :aria-label="`Selecionar ${e.subject}`" /></td>
                                <td class="w-full max-w-0 md:w-auto md:max-w-[420px]">
                                    <Link :href="route('envelopes.show', e.id)" class="block truncate text-base hover:underline">{{ e.subject }}</Link>
                                    <span class="block truncate text-xs font-medium text-ink-700">Para: {{ e.recipients || '—' }}</span>
                                    <!-- Celular: o estado vai abaixo do nome (a coluna fica escondida). -->
                                    <div class="mt-2 md:hidden"><UiStatus :status="e.status" :label="e.status_label" :progress="e.progress" :waiting-for="e.waiting_for" /></div>
                                </td>
                                <td class="hidden md:table-cell"><UiStatus :status="e.status" :label="e.status_label" :progress="e.progress" :waiting-for="e.waiting_for" /></td>
                                <td class="hidden whitespace-nowrap lg:table-cell">{{ formatDate(e.updated_at, false) }}<br /><span class="text-xs text-ink-700">{{ formatDate(e.updated_at).split('| ')[1] }}</span></td>
                                <td>
                                    <div class="flex items-center justify-end gap-2">
                                        <span class="hidden sm:inline-flex"><UiButton :variant="primary(e).primary ? 'primary' : 'secondary'" size="md" class="min-w-[110px]" @click="primary(e).run()">{{ primary(e).label }}</UiButton></span>
                                        <UiDropdown :items="envelopeMenu(e, { canManage: user.role === 'admin' || e.sender_id === user.id, templates: has('templates'), onVoid: () => ((voidId = e.id), (voidOpen = true)) })" :label="`Mais ações para ${e.subject}`">
                                            <button type="button" class="rounded-sm p-2 hover:bg-ink-050" :aria-label="`Mais ações para ${e.subject}`"><MoreVertical :size="24" /></button>
                                        </UiDropdown>
                                    </div>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                    <UiEmptyState v-if="!envelopes.data.length" :title="filters.q ? 'Nenhum resultado' : 'Nenhum envelope aqui'" :description="filters.q ? 'Tente outro termo ou limpe os filtros.' : 'Envie um documento para assinatura para começar.'">
                        <UiButton v-if="!filters.q && has('envelopes.send') && user.role !== 'viewer'" variant="primary" @click="router.post(route('envelopes.store'))">Enviar para assinatura</UiButton>
                    </UiEmptyState>
                </UiDataTable>
            </section>
        </div>

        <VoidDialog v-model:open="voidOpen" :envelope-id="voidId" />
        <UiModal v-model:open="moveOpen" title="Mover para pasta" size="sm">
            <div class="space-y-1">
                <button v-for="f in folders" :key="f.id" type="button" class="flex w-full items-center gap-2 rounded-sm px-3 py-2 text-left hover:bg-ink-050" @click="bulk('move', f.id)"><Folder :size="20" class="shrink-0" />{{ f.name }}</button>
                <button type="button" class="flex w-full items-center gap-2 rounded-sm px-3 py-2 text-left text-ink-700 hover:bg-ink-050" @click="bulk('move', null)">Remover da pasta</button>
                <p v-if="!folders.length" class="text-sm text-ink-700">Crie uma pasta primeiro.</p>
            </div>
        </UiModal>
    </AppLayout>
</template>
