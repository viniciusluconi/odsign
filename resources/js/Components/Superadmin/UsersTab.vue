<script setup lang="ts">
import UiFilterMenu from '@/Components/ui/UiFilterMenu.vue';
import UiFilterBar from '@/Components/ui/UiFilterBar.vue';
import UiDataTable from '@/Components/ui/UiDataTable.vue';
import { computed, ref, watch } from 'vue';
import { Link, router, usePage } from '@inertiajs/vue3';
import { ArrowLeftRight, Ban, CircleCheck, KeyRound, Plus, Trash2 } from '@/icons';
import UiAvatar from '@/Components/ui/UiAvatar.vue';
import UiBadge from '@/Components/ui/UiBadge.vue';
import UiButton from '@/Components/ui/UiButton.vue';
import UiRowMenu from '@/Components/ui/UiRowMenu.vue';
import UiEmptyState from '@/Components/ui/UiEmptyState.vue';
import UiModal from '@/Components/ui/UiModal.vue';
import UiBulkBar from '@/Components/ui/UiBulkBar.vue';
import UiCheckbox from '@/Components/ui/UiCheckbox.vue';
import UiTooltip from '@/Components/ui/UiTooltip.vue';
import { formatDate, relativeTime } from '@/lib/format';
import type { Paginated } from '@/types';
import UserFormDrawer from './UserFormDrawer.vue';
import ImpersonateDialog, { type ImpersonateTarget } from './ImpersonateDialog.vue';
import SearchInput from './SearchInput.vue';
import ViewPills from './ViewPills.vue';
import RemotePicker, { type PickItem } from './RemotePicker.vue';
import { picked, searchAccounts } from './lookups';
import { MOVE_EFFECT, confirmBulkBlock, confirmBulkDeleteUsers, confirmBulkEndSessions, userMenu, userStatus } from './userActions';
import ConfirmDialog from '@/Components/ConfirmDialog.vue';
import { useConfirm } from '@/composables/useConfirm';
import type { UserRow } from './types';

const props = defineProps<{
    users: Paginated<UserRow>;
    roles: Record<string, string>;
    filters: { q: string; view: string; account: string | null; account_name: string | null; role: string | null; sort: string };
    counts: Record<string, number>;
    canAccounts: boolean;
}>();
const me = computed(() => usePage().props.auth.user?.id);
const q = ref(props.filters.q);
const selected = ref<number[]>([]);
const drawer = ref(false);
const editing = ref<UserRow | null>(null);
const moveOpen = ref(false);
const impersonating = ref<ImpersonateTarget | null>(null);
const moveTo = ref<PickItem | null>(null);
const accountFilter = computed(() => picked(props.filters.account, props.filters.account_name));
const apply = (p: Record<string, unknown>) => {
    const { account_name: _name, ...filters } = props.filters;
    router.get(route('superadmin.users.index'), { ...filters, ...p } as Record<string, any>, { preserveState: true, replace: true, onSuccess: () => (selected.value = []) });
};
let t: ReturnType<typeof setTimeout> | undefined;
let skipSearch = false;
watch(q, (v) => {
    clearTimeout(t);
    if (skipSearch) return void (skipSearch = false);
    t = setTimeout(() => apply({ q: v, page: 1 }), 350);
});
const filtered = computed(() => !!props.filters.q || !!props.filters.account || !!props.filters.role || props.filters.view !== 'all');
/** Limpa busca, situação, conta e papel num pedido só (sem o segundo pedido da busca). */
function clearFilters() {
    if (q.value) skipSearch = true;
    q.value = '';
    apply({ q: '', view: 'all', account: null, role: null, page: 1 });
}
const plural = (n: number, one: string, many: string) => `${n.toLocaleString('pt-BR')} ${n === 1 ? one : many}`;
const view = computed({ get: () => props.filters.view, set: (v: string) => apply({ view: v, page: 1 }) });
function open(u?: UserRow) {
    editing.value = u ?? null;
    drawer.value = true;
}
defineExpose({ create: () => open() });
/** Excluir é definitivo, e Bloquear e Encerrar sessões tiram as pessoas do app na hora: confirmam antes (ConfirmDialog). */
const { request: confirmRequest, ask } = useConfirm();
const CONFIRM = { delete: confirmBulkDeleteUsers, block: confirmBulkBlock, logout: confirmBulkEndSessions };
function bulk(action: string, extra: Record<string, unknown> = {}) {
    if (action in CONFIRM) return void ask(CONFIRM[action as keyof typeof CONFIRM]([...selected.value], () => (selected.value = [])));
    router.post(route('superadmin.users.bulk'), { action, ids: selected.value, ...extra } as Record<string, any>, { preserveScroll: true, onSuccess: () => ((selected.value = []), (moveOpen.value = false)) });
}
const allChecked = computed({ get: () => !!props.users.data.length && selected.value.length === props.users.data.length, set: (v: boolean) => (selected.value = v ? props.users.data.map((u) => u.id) : []) });
function openMove() {
    moveTo.value = null;
    moveOpen.value = true;
}
const views = computed(() => [
    { key: 'all', label: 'Todos', count: props.counts.all },
    { key: 'active', label: 'Ativos', count: props.counts.active },
    { key: 'blocked', label: 'Bloqueados', count: props.counts.blocked },
    { key: 'never', label: 'Nunca acessaram', count: props.counts.never },
]);
const sorts = [
    { value: 'recent', label: 'Mais recentes' },
    { value: 'name', label: 'Nome (A–Z)' },
    { value: 'login', label: 'Último acesso' },
];
</script>

<template>
    <UiFilterBar :clearable="filtered" @clear="clearFilters">
        <SearchInput caption="Pesquisa" v-model="q" placeholder="Nome, e-mail ou celular" />
        <ViewPills v-model="view" :views="views" />
        <RemotePicker label="Conta" all-label="Todas as contas" search-placeholder="Nome, e-mail ou CNPJ da conta" :fetcher="searchAccounts" :selected="accountFilter" @update:selected="(a) => apply({ account: a?.id ?? null, page: 1 })" />
        <UiFilterMenu label="Papel" :model-value="filters.role" :options="[{ value: null, label: 'Todos os papéis', short: 'Todos' }, ...Object.entries(roles).map(([value, label]) => ({ value, label }))]" @update:model-value="(v) => apply({ role: v, page: 1 })" />
        <UiFilterMenu label="Ordenar" :default-value="filters.sort" :model-value="filters.sort" :options="sorts" @update:model-value="(v) => apply({ sort: v, page: 1 })" />
    </UiFilterBar>
    <UiBulkBar v-if="selected.length" :label="plural(selected.length, 'usuário selecionado', 'usuários selecionados')" @clear="selected = []">
        <UiButton size="sm" @click="bulk('block')"><Ban :size="18" />Bloquear</UiButton>
        <UiButton size="sm" @click="bulk('unblock')"><CircleCheck :size="18" />Desbloquear</UiButton>
        <UiButton size="sm" @click="openMove"><ArrowLeftRight :size="18" />Mover de conta</UiButton>
        <UiButton size="sm" @click="bulk('logout')"><KeyRound :size="18" />Encerrar sessões</UiButton>
        <UiButton size="sm" variant="secondary-danger" @click="bulk('delete')"><Trash2 :size="18" />Excluir</UiButton>
    </UiBulkBar>
    <UiDataTable :meta="users.meta" @page="(n) => apply({ page: n })">
        <table v-if="users.data.length" class="ods-table">
            <thead><tr><th class="w-10"><UiCheckbox v-model="allChecked" :indeterminate="!!selected.length && !allChecked" aria-label="Selecionar tudo" /></th><th>Usuário</th><th class="hidden md:table-cell">Conta</th><th class="hidden xl:table-cell">Papel</th><th class="hidden sm:table-cell">Situação</th><th class="hidden lg:table-cell">Último acesso</th><th class="w-12"><span class="sr-only">Ações</span></th></tr></thead>
            <tbody>
                <tr v-for="u in users.data" :key="u.id">
                    <td><UiCheckbox v-model="selected" :value="u.id" :aria-label="`Selecionar ${u.name}`" /></td>
                    <!-- A célula do usuário encolhe em qualquer largura: as colunas que aparecem com a tela cabem sem rolar de lado. -->
                    <td class="w-full max-w-0">
                        <div class="flex items-center gap-3">
                            <UiAvatar :name="u.name" :src="u.avatar_url" :color-index="u.id" size="md" />
                            <div class="min-w-0">
                                <Link :href="route('superadmin.users.show', u.id)" class="ods-row-link block truncate font-medium">{{ u.name }}</Link>
                                <p class="truncate text-xs text-on-surface-variant">{{ u.email }}</p>
                                <!-- Até o computador largo: o papel abaixo do nome (no celular, também a conta e a situação). -->
                                <p class="mt-1 flex flex-wrap items-center gap-x-1.5 gap-y-1 text-xs text-on-surface-variant xl:hidden">
                                    <span class="basis-full truncate md:hidden">{{ u.account ?? 'sem conta' }}</span><span>{{ roles[u.role] }}</span><UiBadge class="sm:hidden" :tone="userStatus(u).tone">{{ userStatus(u).label }}</UiBadge>
                                </p>
                            </div>
                        </div>
                    </td>
                    <!-- O nome da conta corta com reticências (inteiro na dica), para sobrar o da pessoa. -->
                    <td class="hidden md:table-cell">
                        <Link v-if="u.account && canAccounts" v-tooltip.truncated="u.account" :href="route('superadmin.accounts.show', u.account_id!)" class="block max-w-32 truncate hover:underline xl:max-w-52 2xl:max-w-80">{{ u.account }}</Link>
                        <span v-else v-tooltip.truncated="u.account ?? ''" class="block max-w-32 truncate xl:max-w-52 2xl:max-w-80">{{ u.account ?? '—' }}</span>
                    </td>
                    <td class="hidden whitespace-nowrap xl:table-cell">{{ roles[u.role] }}</td>
                    <td class="hidden whitespace-nowrap sm:table-cell"><UiBadge :tone="userStatus(u).tone">{{ userStatus(u).label }}</UiBadge></td>
                    <td class="whitespace-nowrap text-on-surface-variant hidden lg:table-cell" v-tooltip="formatDate(u.last_login_at)">{{ u.last_login_at ? relativeTime(u.last_login_at) : 'nunca' }}</td>
                    <td><UiRowMenu :items="userMenu(u, me, { edit: () => open(u), detail: true, impersonate: (x) => (impersonating = x), ask })" :label="`Ações para ${u.name}`" /></td>
                </tr>
            </tbody>
        </table>
        <UiEmptyState v-else-if="filtered" title="Nenhum usuário encontrado" description="Nenhum usuário com essa busca ou esses filtros.">
            <UiButton @click="clearFilters">Limpar filtros</UiButton>
        </UiEmptyState>
        <UiEmptyState v-else title="Nenhum usuário ainda" description="Os usuários das contas de clientes aparecem aqui. A equipe Superadmin fica em Equipe.">
            <UiButton variant="primary" @click="open()"><Plus :size="18" />Novo usuário</UiButton>
        </UiEmptyState>
    </UiDataTable>

    <UserFormDrawer v-model:open="drawer" :user="editing" :roles="roles" :default-account="accountFilter" />
    <ImpersonateDialog v-model:target="impersonating" />
    <ConfirmDialog v-model:request="confirmRequest" />
    <UiModal v-model:open="moveOpen" title="Mover para outra conta" size="sm">
        <div class="ods-modal-text mb-4 space-y-2">
            <p>{{ plural(selected.length, 'usuário selecionado vai', 'usuários selecionados vão') }} para a conta escolhida.</p>
            <p v-for="effect in MOVE_EFFECT" :key="effect">{{ effect }}</p>
        </div>
        <RemotePicker id="move-account" v-model:selected="moveTo" variant="field" label="Conta de destino" search-placeholder="Nome, e-mail ou CNPJ da conta" :fetcher="searchAccounts" />
        <template #footer>
            <UiButton variant="ghost" @click="moveOpen = false">Cancelar</UiButton>
            <UiTooltip :text="moveTo ? null : 'Escolha a conta de destino.'">
                <UiButton variant="primary" class="max-sm:w-full" :disabled="!moveTo" @click="bulk('move', { account_id: moveTo?.id })">Mover</UiButton>
            </UiTooltip>
        </template>
    </UiModal>
</template>
