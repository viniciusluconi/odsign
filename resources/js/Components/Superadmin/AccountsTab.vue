<script setup lang="ts">
import UiFilterMenu from '@/Components/ui/UiFilterMenu.vue';
import UiFilterBar from '@/Components/ui/UiFilterBar.vue';
import UiDataTable from '@/Components/ui/UiDataTable.vue';
import { computed, ref, watch } from 'vue';
import { Link, router } from '@inertiajs/vue3';
import { MoreVertical, Plus, Building2 } from '@/icons';
import UiIconAvatar from '@/Components/ui/UiIconAvatar.vue';
import UiBadge from '@/Components/ui/UiBadge.vue';
import UiButton from '@/Components/ui/UiButton.vue';
import UiDropdown from '@/Components/ui/UiDropdown.vue';
import UiEmptyState from '@/Components/ui/UiEmptyState.vue';
import UiPagination from '@/Components/ui/UiPagination.vue';
import { formatDate, relativeTime } from '@/lib/format';
import type { Paginated } from '@/types';
import AccountFormDrawer from './AccountFormDrawer.vue';
import ConfirmDialog from './ConfirmDialog.vue';
import { confirmBulkSuspend, confirmSuspend } from './accountActions';
import { useConfirm } from './useConfirm';
import SearchInput from './SearchInput.vue';
import ViewPills from './ViewPills.vue';
import type { AccountRow, Option } from './types';

const props = defineProps<{
    accounts: Paginated<AccountRow>;
    plans: Option[];
    filters: { q: string; view: string; plan: string | null; sort: string };
    counts: Record<string, number>;
    /** Filtros comerciais (Em teste, Aguardando plano, Inadimplentes...), com a contagem em counts. */
    signalViews: Record<string, string>;
    canUsers: boolean;
}>();
const q = ref(props.filters.q);
const selected = ref<number[]>([]);
const drawer = ref(false);
const editing = ref<AccountRow | null>(null);
const apply = (p: Record<string, unknown>) => router.get(route('superadmin.accounts.index'), { ...props.filters, ...p } as Record<string, any>, { preserveState: true, replace: true, onSuccess: () => (selected.value = []) });
let t: ReturnType<typeof setTimeout> | undefined;
let skipSearch = false;
watch(q, (v) => {
    clearTimeout(t);
    if (skipSearch) return void (skipSearch = false);
    t = setTimeout(() => apply({ q: v, page: 1 }), 350);
});
const filtered = computed(() => !!props.filters.q || !!props.filters.plan || props.filters.view !== 'all');
/** Limpa busca, situação e plano num pedido só (sem o segundo pedido da busca). */
function clearFilters() {
    if (q.value) skipSearch = true;
    q.value = '';
    apply({ q: '', view: 'all', plan: null, page: 1 });
}
const plural = (n: number, one: string, many: string) => `${n.toLocaleString('pt-BR')} ${n === 1 ? one : many}`;
const hasCustomLimits = (a: AccountRow) => Object.values(a.custom_limits ?? {}).some((v) => v !== null);
const statusOf = (a: AccountRow) => a.situation;
const view = computed({ get: () => props.filters.view, set: (v: string) => apply({ view: v, page: 1 }) });
function open(a?: AccountRow) {
    editing.value = a ?? null;
    drawer.value = true;
}
defineExpose({ create: () => open() });
const { request: confirmRequest, ask } = useConfirm();
function bulk(action: string) {
    if (action === 'suspend') return void ask(confirmBulkSuspend([...selected.value], () => (selected.value = [])));
    router.post(route('superadmin.accounts.bulk'), { action, ids: selected.value }, { preserveScroll: true, onSuccess: () => (selected.value = []) });
}
const allChecked = computed({ get: () => !!props.accounts.data.length && selected.value.length === props.accounts.data.length, set: (v: boolean) => (selected.value = v ? props.accounts.data.map((a) => a.id) : []) });
const post = (name: string, id: number) => () => router.post(route(name, id), {}, { preserveScroll: true });
const menu = (a: AccountRow) =>
    a.deleted
        ? [{ label: 'Restaurar', action: post('superadmin.accounts.restore', a.id) }]
        : [
              { label: 'Abrir conta', action: () => router.visit(route('superadmin.accounts.show', a.id)) },
              { label: 'Editar', action: () => open(a) },
              { label: 'Ver usuários', hidden: !props.canUsers, action: () => router.visit(route('superadmin.users.index', { account: a.id })) },
              { divider: true, label: '' },
              { label: a.status === 'active' ? 'Suspender' : 'Reativar', action: a.status === 'active' ? () => ask(confirmSuspend(a)) : post('superadmin.accounts.status', a.id) },
              { label: 'Excluir', danger: true, action: () => router.delete(route('superadmin.accounts.destroy', a.id), { preserveScroll: true }) },
          ];
const views = computed(() => [
    { key: 'all', label: 'Todas', count: props.counts.all },
    { key: 'active', label: 'Ativas', count: props.counts.active },
    { key: 'suspended', label: 'Suspensas', count: props.counts.suspended },
    ...Object.entries(props.signalViews).map(([key, label]) => ({ key, label: key === 'ending' ? `${label} (até 3 dias)` : key === 'near_limit' ? `${label} (80% ou mais)` : label, count: props.counts[key] ?? 0 })),
    { key: 'deleted', label: 'Lixeira', count: props.counts.deleted },
]);
const sorts = [
    { value: 'recent', label: 'Mais recentes' },
    { value: 'name', label: 'Nome (A–Z)' },
    { value: 'users', label: 'Mais usuários' },
    { value: 'activity', label: 'Última atividade' },
];
</script>

<template>
    <UiFilterBar>
        <SearchInput v-model="q" placeholder="Conta, CPF/CNPJ, e-mail ou celular" label="Buscar por nome da conta, CPF ou CNPJ, e-mail ou celular de quem usa" width="w-full sm:w-80" />
        <ViewPills v-model="view" :views="views" />
        <UiFilterMenu label="Plano" placeholder="Todos" :model-value="filters.plan ? Number(filters.plan) : null" :options="[{ value: null, label: 'Todos os planos' }, ...plans.map((p) => ({ value: p.id, label: p.name }))]" @update:model-value="(v) => apply({ plan: v, page: 1 })" />
        <UiFilterMenu label="Ordenar" :model-value="filters.sort" :options="sorts" @update:model-value="(v) => apply({ sort: v, page: 1 })" />
        <button v-if="filtered" type="button" class="text-sm text-accent-600 hover:underline" @click="clearFilters">Limpar filtros</button>
    </UiFilterBar>
    <div v-if="selected.length" class="mt-4 flex flex-wrap items-center gap-2 rounded-sm bg-accent-100 px-4 py-2 text-sm">
        <span class="mr-1 font-semibold">{{ plural(selected.length, 'selecionada', 'selecionadas') }}</span>
        <UiButton v-if="filters.view === 'deleted'" size="sm" @click="bulk('restore')">Restaurar</UiButton>
        <template v-else>
            <UiButton size="sm" @click="bulk('suspend')">Suspender</UiButton>
            <UiButton size="sm" @click="bulk('activate')">Reativar</UiButton>
            <UiButton size="sm" variant="secondary-danger" @click="bulk('delete')">Excluir</UiButton>
        </template>
        <button type="button" class="ml-auto text-accent-600 hover:underline" @click="selected = []">Limpar seleção</button>
    </div>
    <UiDataTable>
        <table v-if="accounts.data.length" class="ods-table">
            <thead>
                <tr><th class="w-10"><input v-model="allChecked" type="checkbox" class="accent-accent-600" aria-label="Selecionar tudo" /></th><th>Conta</th><th class="hidden md:table-cell">Plano</th><th class="hidden text-right xl:table-cell">Usuários</th><th class="hidden text-right xl:table-cell">Envelopes/mês</th><th class="hidden md:table-cell">Atividade</th><th class="hidden sm:table-cell">Situação</th><th class="w-12"><span class="sr-only">Ações</span></th></tr>
            </thead>
            <tbody>
                <tr v-for="a in accounts.data" :key="a.id" :class="{ 'opacity-60': a.deleted }">
                    <td><input v-model="selected" type="checkbox" :value="a.id" class="accent-accent-600" :aria-label="`Selecionar ${a.name}`" /></td>
                    <!-- A célula da conta encolhe em qualquer largura: as colunas que aparecem com a tela cabem sem rolar de lado. -->
                    <td class="w-full max-w-0">
                        <div class="flex items-center gap-3">
                            <UiIconAvatar :icon="Building2" :color-index="a.id" size="md" />
                            <div class="min-w-0">
                                <Link :href="route('superadmin.accounts.show', a.id)" class="block truncate font-medium hover:underline">{{ a.name }}</Link>
                                <p class="truncate text-xs text-ink-700">{{ a.email ?? 'sem e-mail' }}{{ a.document ? ` · ${a.document}` : '' }}</p>
                                <!-- Celular: plano e situação abaixo do nome (as colunas ficam escondidas). -->
                                <p class="mt-1 flex flex-wrap items-center gap-1.5 md:hidden">
                                    <UiBadge v-if="a.plan" tone="info">{{ a.plan }}</UiBadge>
                                    <UiBadge class="sm:hidden" :tone="statusOf(a).tone">{{ statusOf(a).label }}</UiBadge>
                                    <span v-if="statusOf(a).reason" class="text-xs text-ink-700 sm:hidden">{{ statusOf(a).reason }}</span>
                                </p>
                            </div>
                        </div>
                    </td>
                    <td class="hidden whitespace-nowrap md:table-cell">
                        <UiBadge v-if="a.plan" tone="info">{{ a.plan }}</UiBadge><span v-else class="text-ink-500">Sem plano</span>
                        <span v-if="hasCustomLimits(a)" class="mt-0.5 block text-xs text-ink-500">limites próprios</span>
                    </td>
                    <td class="hidden text-right tabular-nums xl:table-cell">{{ a.users_count }}</td>
                    <td class="hidden text-right tabular-nums xl:table-cell">{{ a.envelopes_month }}</td>
                    <td class="hidden whitespace-nowrap md:table-cell">
                        <span class="text-ink-700" v-tooltip="formatDate(a.last_activity_at)">{{ a.last_activity_at ? relativeTime(a.last_activity_at) : 'nunca' }}</span>
                        <span class="block text-xs text-ink-500">cliente desde {{ formatDate(a.created_at, false) }}</span>
                    </td>
                    <td class="hidden sm:table-cell">
                        <UiBadge :tone="statusOf(a).tone" class="whitespace-nowrap">{{ statusOf(a).label }}</UiBadge>
                        <span v-if="statusOf(a).reason" class="mt-0.5 block max-w-[11rem] text-xs text-ink-700">{{ statusOf(a).reason }}</span>
                    </td>
                    <td><UiDropdown :items="menu(a)"><button type="button" class="rounded-sm p-2 hover:bg-ink-050" :aria-label="`Ações para ${a.name}`"><MoreVertical :size="24" /></button></UiDropdown></td>
                </tr>
            </tbody>
        </table>
        <UiEmptyState v-else-if="filters.view === 'deleted' && !filters.q && !filters.plan" title="A lixeira está vazia" description="Contas excluídas ficam aqui e podem ser restauradas." />
        <UiEmptyState v-else-if="filtered" title="Nenhuma conta encontrada" description="Nenhuma conta com essa busca ou esses filtros.">
            <UiButton @click="clearFilters">Limpar filtros</UiButton>
        </UiEmptyState>
        <UiEmptyState v-else title="Nenhuma conta ainda" description="Crie a conta de um cliente para dar acesso ao ODSign à equipe dele.">
            <UiButton variant="primary" @click="open()"><Plus :size="20" />Nova conta</UiButton>
        </UiEmptyState>
    </UiDataTable>
    <UiPagination :meta="accounts.meta" @page="(n) => apply({ page: n })" />
    <AccountFormDrawer v-model:open="drawer" :account="editing" :plans="plans" />
    <ConfirmDialog v-model:request="confirmRequest" />
</template>
