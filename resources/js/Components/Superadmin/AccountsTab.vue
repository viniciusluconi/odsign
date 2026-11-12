<script setup lang="ts">
import UiFilterMenu from '@/Components/ui/UiFilterMenu.vue';
import UiFilterBar from '@/Components/ui/UiFilterBar.vue';
import UiDataTable from '@/Components/ui/UiDataTable.vue';
import { computed, ref, watch } from 'vue';
import { Link, router } from '@inertiajs/vue3';
import { MoreVertical, Plus, Building2 } from '@lucide/vue';
import UiIconAvatar from '@/Components/ui/UiIconAvatar.vue';
import UiBadge from '@/Components/ui/UiBadge.vue';
import UiButton from '@/Components/ui/UiButton.vue';
import UiDropdown from '@/Components/ui/UiDropdown.vue';
import UiEmptyState from '@/Components/ui/UiEmptyState.vue';
import UiPagination from '@/Components/ui/UiPagination.vue';
import { formatDate, relativeTime } from '@/lib/format';
import type { Paginated } from '@/types';
import AccountFormDrawer from './AccountFormDrawer.vue';
import SearchInput from './SearchInput.vue';
import ViewPills from './ViewPills.vue';
import type { AccountRow, Option } from './types';

const props = defineProps<{
    accounts: Paginated<AccountRow>;
    plans: Option[];
    filters: { q: string; view: string; plan: string | null; sort: string };
    counts: Record<string, number>;
    canUsers: boolean;
}>();
const q = ref(props.filters.q);
const selected = ref<number[]>([]);
const drawer = ref(false);
const editing = ref<AccountRow | null>(null);
const apply = (p: Record<string, unknown>) => router.get(route('superadmin.accounts.index'), { ...props.filters, ...p } as Record<string, any>, { preserveState: true, replace: true, onSuccess: () => (selected.value = []) });
let t: ReturnType<typeof setTimeout> | undefined;
watch(q, (v) => {
    clearTimeout(t);
    t = setTimeout(() => apply({ q: v, page: 1 }), 350);
});
const view = computed({ get: () => props.filters.view, set: (v: string) => apply({ view: v, page: 1 }) });
function open(a?: AccountRow) {
    editing.value = a ?? null;
    drawer.value = true;
}
defineExpose({ create: () => open() });
function bulk(action: string) {
    router.post(route('superadmin.accounts.bulk'), { action, ids: selected.value }, { preserveScroll: true, onSuccess: () => (selected.value = []) });
}
const allChecked = computed({ get: () => !!props.accounts.data.length && selected.value.length === props.accounts.data.length, set: (v: boolean) => (selected.value = v ? props.accounts.data.map((a) => a.id) : []) });
const post = (name: string, id: number) => () => router.post(route(name, id), {}, { preserveScroll: true });
const menu = (a: AccountRow) =>
    a.deleted
        ? [{ label: 'Restaurar', action: post('superadmin.accounts.restore', a.id) }]
        : [
              { label: 'Abrir visão 360°', action: () => router.visit(route('superadmin.accounts.show', a.id)) },
              { label: 'Editar', action: () => open(a) },
              { label: 'Ver usuários', hidden: !props.canUsers, action: () => router.visit(route('superadmin.users.index', { account: a.id })) },
              { divider: true, label: '' },
              { label: a.status === 'active' ? 'Suspender' : 'Reativar', action: post('superadmin.accounts.status', a.id) },
              { label: 'Excluir', danger: true, action: () => router.delete(route('superadmin.accounts.destroy', a.id), { preserveScroll: true }) },
          ];
const views = computed(() => [
    { key: 'all', label: 'Todas', count: props.counts.all },
    { key: 'active', label: 'Ativas', count: props.counts.active },
    { key: 'suspended', label: 'Suspensas', count: props.counts.suspended },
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
    <UiFilterBar class="mb-4">
        <SearchInput v-model="q" placeholder="Nome, e-mail ou CPF/CNPJ" width="w-72" />
        <ViewPills v-model="view" :views="views" />
        <UiFilterMenu label="Plano" placeholder="Todos" :model-value="filters.plan ? Number(filters.plan) : null" :options="[{ value: null, label: 'Todos os planos' }, ...plans.map((p) => ({ value: p.id, label: p.name }))]" @update:model-value="(v) => apply({ plan: v, page: 1 })" />
        <UiFilterMenu label="Ordenar" :model-value="filters.sort" :options="sorts" @update:model-value="(v) => apply({ sort: v, page: 1 })" />
    </UiFilterBar>
    <div v-if="selected.length" class="mb-3 flex items-center gap-2 rounded-sm bg-accent-100 px-4 py-2 text-sm">
        <b>{{ selected.length }} selecionada(s)</b>
        <template v-if="filters.view === 'deleted'"><UiButton size="sm" @click="bulk('restore')">Restaurar</UiButton></template>
        <template v-else><UiButton size="sm" @click="bulk('suspend')">Suspender</UiButton><UiButton size="sm" @click="bulk('activate')">Reativar</UiButton><UiButton size="sm" @click="bulk('delete')">Excluir</UiButton></template>
        <button type="button" class="ml-auto text-ink-700 hover:underline" @click="selected = []">Limpar seleção</button>
    </div>
    <UiDataTable>
        <table v-if="accounts.data.length" class="ods-table">
            <thead>
                <tr><th class="w-10"><input v-model="allChecked" type="checkbox" class="accent-accent-600" aria-label="Selecionar tudo" /></th><th>Conta</th><th class="hidden md:table-cell">Plano</th><th class="text-right hidden lg:table-cell">Usuários</th><th class="text-right hidden lg:table-cell">Envelopes/mês</th><th class="hidden md:table-cell">Última atividade</th><th class="hidden sm:table-cell">Situação</th><th class="hidden xl:table-cell">Cliente desde</th><th class="w-12"></th></tr>
            </thead>
            <tbody>
                <tr v-for="a in accounts.data" :key="a.id" :class="{ 'opacity-60': a.deleted }">
                    <td><input v-model="selected" type="checkbox" :value="a.id" class="accent-accent-600" :aria-label="`Selecionar ${a.name}`" /></td>
                    <td class="w-full max-w-0 md:w-auto md:max-w-none">
                        <div class="flex items-center gap-3">
                            <UiIconAvatar :icon="Building2" :color-index="a.id" size="md" />
                            <div class="min-w-0">
                                <Link :href="route('superadmin.accounts.show', a.id)" class="font-medium hover:underline">{{ a.name }}</Link>
                                <p class="truncate text-xs text-ink-700">{{ a.email ?? 'sem e-mail' }}{{ a.document ? ` · ${a.document}` : '' }}</p>
                                <!-- Celular: plano e situação abaixo do nome (as colunas ficam escondidas). -->
                                <p class="mt-1 flex flex-wrap items-center gap-1.5 md:hidden">
                                    <UiBadge v-if="a.plan" tone="info">{{ a.plan }}</UiBadge>
                                    <UiBadge class="sm:hidden" :tone="a.deleted ? 'neutral' : a.status === 'active' ? 'success' : 'danger'">{{ a.deleted ? 'Excluída' : a.status === 'active' ? 'Ativa' : 'Suspensa' }}</UiBadge>
                                </p>
                            </div>
                        </div>
                    </td>
                    <td class="hidden md:table-cell"><UiBadge v-if="a.plan" tone="info">{{ a.plan }}</UiBadge><span v-else class="text-ink-500">—</span><span v-if="Object.values(a.custom_limits ?? {}).some((v) => v !== null)" class="ml-1 text-xs text-ink-500" v-tooltip="'Possui limites personalizados'">*</span></td>
                    <td class="text-right tabular-nums hidden lg:table-cell">{{ a.users_count }}</td>
                    <td class="text-right tabular-nums hidden lg:table-cell">{{ a.envelopes_month }}</td>
                    <td class="whitespace-nowrap text-ink-700 hidden md:table-cell" v-tooltip="formatDate(a.last_activity_at)">{{ a.last_activity_at ? relativeTime(a.last_activity_at) : 'nunca' }}</td>
                    <td class="hidden sm:table-cell"><UiBadge :tone="a.deleted ? 'neutral' : a.status === 'active' ? 'success' : 'danger'">{{ a.deleted ? 'Excluída' : a.status === 'active' ? 'Ativa' : 'Suspensa' }}</UiBadge></td>
                    <td class="whitespace-nowrap hidden xl:table-cell">{{ formatDate(a.created_at, false) }}</td>
                    <td><UiDropdown :items="menu(a)"><button type="button" class="rounded-sm p-2 hover:bg-ink-050" :aria-label="`Ações para ${a.name}`"><MoreVertical :size="20" /></button></UiDropdown></td>
                </tr>
            </tbody>
        </table>
        <UiEmptyState v-else title="Nenhuma conta encontrada" :description="filters.q ? 'Ajuste a busca ou os filtros.' : 'Crie a primeira conta de cliente.'">
            <UiButton v-if="!filters.q && filters.view !== 'deleted'" variant="primary" @click="open()"><Plus :size="16" />Nova conta</UiButton>
        </UiEmptyState>
    </UiDataTable>
    <UiPagination :meta="accounts.meta" @page="(n) => apply({ page: n })" />
    <AccountFormDrawer v-model:open="drawer" :account="editing" :plans="plans" />
</template>
