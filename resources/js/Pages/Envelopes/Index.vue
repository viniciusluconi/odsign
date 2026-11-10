<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { Search, Folder, FolderPlus, MoreVertical, Inbox, FileText, Send, CircleCheck, Trash2, PenLine, Clock, ArrowUpDown } from '@lucide/vue';
import AppLayout from '@/Layouts/AppLayout.vue';
import UiButton from '@/Components/ui/UiButton.vue';
import UiStatus from '@/Components/ui/UiStatus.vue';
import UiDropdown from '@/Components/ui/UiDropdown.vue';
import UiPagination from '@/Components/ui/UiPagination.vue';
import UiEmptyState from '@/Components/ui/UiEmptyState.vue';
import UiModal from '@/Components/ui/UiModal.vue';
import UiInput from '@/Components/ui/UiInput.vue';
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
const folderModal = ref(false);
const folderName = ref('');
const moveOpen = ref(false);

const systemFolders = computed(() => [
    { key: 'all', label: 'Todos os envelopes', icon: Inbox },
    { key: 'action', label: 'Ação necessária', icon: PenLine, count: props.counts.action },
    { key: 'drafts', label: 'Rascunhos', icon: FileText, count: props.counts.drafts },
    { key: 'inprogress', label: 'Em curso', icon: Send },
    { key: 'completed', label: 'Concluídos', icon: CircleCheck },
    { key: 'expiring', label: 'Expiram em breve', icon: Clock },
    { key: 'deleted', label: 'Eliminados', icon: Trash2 },
]);
const title = computed(() => systemFolders.value.find((f) => f.key === props.filters.folder)?.label ?? props.folders.find((f) => `f${f.id}` === props.filters.folder)?.name ?? 'Envelopes');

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
function toggleStatus(s: string) {
    const list = props.filters.status.includes(s) ? props.filters.status.filter((x) => x !== s) : [...props.filters.status, s];
    apply({ status: list });
}
function sortBy(col: string) {
    apply({ sort: col, dir: props.filters.sort === col && props.filters.dir === 'desc' ? 'asc' : 'desc' });
}
function primary(e: EnvelopeRow) {
    if (e.deleted) return { label: 'Restaurar', run: () => router.post(route('envelopes.restore', e.id), {}, { preserveScroll: true }) };
    if (e.status === 'created') return { label: 'Editar', run: () => router.visit(route('envelopes.prepare', e.id)) };
    if (e.waiting_for === 'me') return { label: 'Assinar', run: () => router.post(route('envelopes.sign-now', e.id)), primary: true };
    if (['sent', 'delivered'].includes(e.status)) return { label: 'Reenviar', run: () => router.post(route('envelopes.resend', e.id), {}, { preserveScroll: true }) };
    if (e.status === 'completed') return { label: 'Baixar', run: () => (window.location.href = route('envelopes.download', [e.id, 'combined'])) };
    return { label: 'Copiar', run: () => router.post(route('envelopes.duplicate', e.id)) };
}
function bulk(action: 'delete' | 'restore' | 'move', folderId?: number | null) {
    router.post(route('envelopes.bulk'), { action, ids: selected.value, folder_id: folderId ?? null }, { preserveScroll: true, onSuccess: () => (selected.value = []) });
    moveOpen.value = false;
}
function createFolder() {
    router.post(route('folders.store'), { name: folderName.value }, { onSuccess: () => ((folderModal.value = false), (folderName.value = '')) });
}
const exportUrl = computed(() => route('envelopes.export', { ...props.filters }));
</script>

<template>
    <Head title="Envelopes" />
    <AppLayout>
        <div class="flex min-h-[calc(100vh-112px)]">
            <aside class="w-[280px] shrink-0 border-r border-ink-100 bg-white py-5">
                <div class="px-5 pb-4">
                    <UiButton v-if="has('envelopes.send') && user.role !== 'viewer'" variant="primary" block @click="router.post(route('envelopes.store'))">Iniciar agora</UiButton>
                </div>
                <nav aria-label="Pastas">
                    <button
                        v-for="f in systemFolders"
                        :key="f.key"
                        type="button"
                        class="flex w-full items-center gap-3 border-l-4 py-[11px] pr-4 pl-5 text-left text-sm transition-colors"
                        :class="filters.folder === f.key ? 'border-brand-900 bg-ink-050 font-semibold' : 'border-transparent hover:bg-ink-050'"
                        @click="apply({ folder: f.key })"
                    >
                        <component :is="f.icon" :size="18" class="text-ink-700" />
                        <span class="flex-1">{{ f.label }}</span>
                        <span v-if="f.count" class="rounded-full bg-accent-100 px-2 text-xs font-semibold text-accent-700">{{ f.count }}</span>
                    </button>
                    <div v-if="has('folders')" class="mt-4 border-t border-ink-100 pt-4">
                        <div class="flex items-center justify-between px-5 pb-1">
                            <span class="text-xs font-semibold tracking-wide text-ink-700 uppercase">Pastas</span>
                            <button type="button" class="rounded-sm p-1 hover:bg-ink-050" aria-label="Nova pasta" @click="folderModal = true"><FolderPlus :size="18" /></button>
                        </div>
                        <button
                            v-for="f in folders"
                            :key="f.id"
                            type="button"
                            class="flex w-full items-center gap-3 border-l-4 py-2.5 pr-4 pl-5 text-left text-sm"
                            :class="filters.folder === `f${f.id}` ? 'border-brand-900 bg-ink-050 font-semibold' : 'border-transparent hover:bg-ink-050'"
                            @click="apply({ folder: `f${f.id}` })"
                        >
                            <Folder :size="18" class="text-ink-700" />{{ f.name }}
                        </button>
                        <p v-if="!folders.length" class="px-5 text-xs text-ink-500">Nenhuma pasta.</p>
                    </div>
                </nav>
            </aside>

            <section class="min-w-0 flex-1 px-12 py-8">
                <div class="flex flex-wrap items-center justify-between gap-4">
                    <h1 class="text-[32px] leading-10 font-normal">{{ title }}</h1>
                    <div class="flex gap-2">
                        <a :href="exportUrl" class="inline-flex h-10 items-center rounded-sm border border-ink-500 px-3 text-sm hover:bg-ink-050">Exportar CSV</a>
                        <UiButton v-if="filters.folder.startsWith('f')" variant="ghost" @click="router.delete(route('folders.destroy', filters.folder.slice(1)))">Excluir pasta</UiButton>
                    </div>
                </div>

                <div class="mt-6 flex flex-wrap items-center gap-2">
                    <label class="relative w-72">
                        <Search :size="18" class="absolute top-1/2 left-3 -translate-y-1/2 text-ink-700" />
                        <input v-model="q" type="search" placeholder="Pesquisar envelopes" aria-label="Pesquisar envelopes" class="h-10 w-full rounded-sm border border-ink-500 pr-3 pl-10 focus:border-accent-600 focus:outline-none" />
                    </label>
                    <UiDropdown :items="Object.entries(dateLabels).map(([k, l]) => ({ label: l, action: () => apply({ date: k }) }))" align="left">
                        <button type="button" class="h-8 rounded-sm bg-ink-050 px-3 text-sm hover:bg-ink-100">Data: {{ dateLabels[filters.date] ?? 'Qualquer data' }}</button>
                    </UiDropdown>
                    <UiDropdown
                        v-if="user.role !== 'sender'"
                        :items="[
                            { label: 'Enviados por mim', action: () => apply({ sender: 'me' }) },
                            { label: 'Todos da conta', action: () => apply({ sender: 'all' }) },
                        ]"
                        align="left"
                    >
                        <button type="button" class="h-8 rounded-sm bg-ink-050 px-3 text-sm hover:bg-ink-100">Remetente: {{ filters.sender === 'me' ? 'Enviados por mim' : 'Todos' }}</button>
                    </UiDropdown>
                    <UiDropdown :items="statusOptions.map((s) => ({ label: (filters.status.includes(s.key) ? '✓ ' : '') + s.label, action: () => toggleStatus(s.key) }))" align="left">
                        <button type="button" class="h-8 rounded-sm border border-ink-500 px-3 text-sm hover:bg-ink-050">Estado{{ filters.status.length ? ` (${filters.status.length})` : '' }} ▾</button>
                    </UiDropdown>
                    <button v-if="filters.status.length || filters.q || filters.date !== '6m'" type="button" class="text-sm text-info-600 hover:underline" @click="(q = ''), apply({ status: [], q: '', date: '6m' })">Limpar filtros</button>
                </div>

                <div v-if="selected.length" class="mt-4 flex items-center gap-3 rounded-sm bg-accent-100 px-4 py-2 text-sm">
                    <span class="font-semibold">{{ selected.length }} selecionado(s)</span>
                    <template v-if="filters.folder === 'deleted'">
                        <UiButton size="sm" variant="secondary" @click="bulk('restore')">Restaurar</UiButton>
                    </template>
                    <template v-else>
                        <UiButton v-if="has('folders')" size="sm" variant="secondary" @click="moveOpen = true">Mover para pasta</UiButton>
                        <UiButton size="sm" variant="secondary" @click="bulk('delete')">Eliminar</UiButton>
                    </template>
                    <button type="button" class="ml-auto text-info-600 hover:underline" @click="selected = []">Limpar seleção</button>
                </div>

                <div class="mt-4 overflow-x-auto">
                    <table class="ods-table">
                        <thead>
                            <tr>
                                <th class="w-10"><UiCheckbox v-model="allChecked" aria-label="Selecionar tudo" /></th>
                                <th><button type="button" class="inline-flex items-center gap-1" @click="sortBy('subject')">Nome <ArrowUpDown :size="14" /></button></th>
                                <th><button type="button" class="inline-flex items-center gap-1" @click="sortBy('status')">Estado <ArrowUpDown :size="14" /></button></th>
                                <th><button type="button" class="inline-flex items-center gap-1" @click="sortBy('updated_at')">Última alteração <ArrowUpDown :size="14" /></button></th>
                                <th class="w-44"><span class="sr-only">Ações</span></th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="e in envelopes.data" :key="e.id" :class="{ 'bg-accent-100/40': selected.includes(e.id) }">
                                <td><input v-model="selected" type="checkbox" :value="e.id" class="h-4 w-4 accent-[#260559]" :aria-label="`Selecionar ${e.subject}`" /></td>
                                <td class="max-w-[420px]">
                                    <Link :href="route('envelopes.show', e.id)" class="block truncate text-base hover:underline">{{ e.subject }}</Link>
                                    <span class="block truncate text-xs font-medium text-ink-700">Para: {{ e.recipients || '—' }}</span>
                                </td>
                                <td><UiStatus :status="e.status" :label="e.status_label" :progress="e.progress" :waiting-for="e.waiting_for" /></td>
                                <td class="whitespace-nowrap">{{ formatDate(e.updated_at, false) }}<br /><span class="text-xs text-ink-700">{{ formatDate(e.updated_at).split('| ')[1] }}</span></td>
                                <td>
                                    <div class="flex items-center justify-end gap-2">
                                        <UiButton :variant="primary(e).primary ? 'primary' : 'secondary'" size="md" class="min-w-[110px]" @click="primary(e).run()">{{ primary(e).label }}</UiButton>
                                        <UiDropdown :items="envelopeMenu(e, { canManage: user.role === 'admin' || e.sender_id === user.id, templates: has('templates'), onVoid: () => ((voidId = e.id), (voidOpen = true)) })" :label="`Mais ações para ${e.subject}`">
                                            <button type="button" class="rounded-sm p-2 hover:bg-ink-050" :aria-label="`Mais ações para ${e.subject}`"><MoreVertical :size="20" /></button>
                                        </UiDropdown>
                                    </div>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                    <UiEmptyState v-if="!envelopes.data.length" :title="filters.q ? 'Nenhum resultado' : 'Nenhum envelope aqui'" :description="filters.q ? 'Tente outro termo ou limpe os filtros.' : 'Envie um documento para assinatura para começar.'">
                        <UiButton v-if="!filters.q && has('envelopes.send') && user.role !== 'viewer'" variant="primary" @click="router.post(route('envelopes.store'))">Iniciar agora</UiButton>
                    </UiEmptyState>
                </div>
                <UiPagination :meta="envelopes.meta" :per-page-options="[5, 10, 25, 50]" @page="(n) => apply({ page: n })" @per-page="(n) => apply({ per_page: n })" />
            </section>
        </div>

        <VoidDialog v-model:open="voidOpen" :envelope-id="voidId" />
        <UiModal v-model:open="folderModal" title="Nova pasta" size="sm">
            <form id="folder-form" @submit.prevent="createFolder"><UiInput v-model="folderName" label="Nome da pasta" required maxlength="80" autofocus /></form>
            <template #footer>
                <UiButton variant="ghost" @click="folderModal = false">Cancelar</UiButton>
                <UiButton variant="primary" type="submit" form="folder-form" :disabled="!folderName">Criar</UiButton>
            </template>
        </UiModal>
        <UiModal v-model:open="moveOpen" title="Mover para pasta" size="sm">
            <div class="space-y-1">
                <button v-for="f in folders" :key="f.id" type="button" class="flex w-full items-center gap-2 rounded-sm px-3 py-2 text-left hover:bg-ink-050" @click="bulk('move', f.id)"><Folder :size="18" />{{ f.name }}</button>
                <button type="button" class="flex w-full items-center gap-2 rounded-sm px-3 py-2 text-left text-ink-700 hover:bg-ink-050" @click="bulk('move', null)">Remover da pasta</button>
                <p v-if="!folders.length" class="text-sm text-ink-700">Crie uma pasta primeiro.</p>
            </div>
        </UiModal>
    </AppLayout>
</template>
