<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import { Link, router } from '@inertiajs/vue3';
import { Link2 } from '@/icons';
import ConfirmDialog from '@/Components/ConfirmDialog.vue';
import UiAlert from '@/Components/ui/UiAlert.vue';
import UiBadge from '@/Components/ui/UiBadge.vue';
import UiButton from '@/Components/ui/UiButton.vue';
import UiDataTable from '@/Components/ui/UiDataTable.vue';
import UiDateCell from '@/Components/ui/UiDateCell.vue';
import type { MenuItem } from '@/Components/ui/UiDropdown.vue';
import UiEmptyState from '@/Components/ui/UiEmptyState.vue';
import UiFilterBar from '@/Components/ui/UiFilterBar.vue';
import UiRowMenu from '@/Components/ui/UiRowMenu.vue';
import { useConfirm } from '@/composables/useConfirm';
import { copyText } from '@/lib/clipboard';
import type { Paginated } from '@/types';
import SearchInput from './SearchInput.vue';
import ViewPills from './ViewPills.vue';
import type { ShortLinkRow } from './types';

/**
 * Superadmin › Contas e usuários › Links curtos: os links de todos os clientes e os grátis do site, que não têm conta, para achar de quem é um
 * link denunciado e bloquear ou desbloquear (Superadmin\ShortUrlController). Um link já excluído aparece pela pesquisa do link inteiro, com a
 * conta que o tinha.
 */
const props = defineProps<{
    links: Paginated<ShortLinkRow>;
    views: Record<string, string>;
    filters: { q: string; view: string };
    counts: Record<string, number>;
    retired: { label: string; at: string | null; account: { id: number; name: string } | null } | null;
}>();
const q = ref(props.filters.q);
const apply = (p: Record<string, unknown>) => router.get(route('superadmin.short-links.index'), { ...props.filters, ...p } as Record<string, any>, { preserveState: true, replace: true });
let t: ReturnType<typeof setTimeout> | undefined;
let skipSearch = false;
watch(q, (v) => {
    clearTimeout(t);
    if (skipSearch) return void (skipSearch = false);
    t = setTimeout(() => apply({ q: v, page: 1 }), 350);
});
const filtered = computed(() => !!props.filters.q || props.filters.view !== 'all');
function clearFilters() {
    if (q.value) skipSearch = true;
    q.value = '';
    apply({ q: '', view: 'all', page: 1 });
}
const view = computed({ get: () => props.filters.view, set: (v: string) => apply({ view: v, page: 1 }) });
const pills = computed(() => Object.entries(props.views).map(([key, label]) => ({ key, label, count: props.counts[key] ?? 0 })));
const BLOCKED_BY: Record<string, string> = { google: 'pelo Google', team: 'pela equipe' };
const FREE = 'Grátis no site';

const { request: confirmRequest, ask } = useConfirm();
const send = (l: ShortLinkRow, blocked: boolean, done: () => void) => router.post(route('superadmin.short-links.block', l.id), { blocked }, { preserveScroll: true, onFinish: done });
function block(l: ShortLinkRow) {
    ask({
        title: 'Bloquear o link?',
        details: [{ label: 'Link', value: l.label }, { label: 'Destino', value: l.url }, ...(l.account ? [{ label: 'Conta', value: l.account.name }] : [])],
        body: `Quem abrir o link vê que ele foi bloqueado por segurança.${l.account ? ' A conta vê o link como Bloqueado e não consegue mudar o destino nem criar outro com o mesmo final.' : ''}`,
        confirm: 'Bloquear',
        danger: true,
        run: (close) => send(l, true, close),
    });
}
function unblock(l: ShortLinkRow) {
    ask({
        title: 'Desbloquear o link?',
        details: [{ label: 'Link', value: l.label }, { label: 'Destino', value: l.url }],
        body: l.blocked_by === 'google' ? 'O Google apontou este destino como perigoso. Confira a página antes: o link volta a abrir na hora.' : 'O link volta a abrir na hora.',
        confirm: 'Desbloquear',
        run: (close) => send(l, false, close),
    });
}
const menu = (l: ShortLinkRow): MenuItem[] => [
    { label: 'Copiar', action: () => copyText(l.link, 'Link') },
    { label: 'Abrir conta', hidden: !l.account, action: () => router.visit(route('superadmin.accounts.show', l.account!.id)) },
    { divider: true, label: '' },
    l.blocked_at ? { label: 'Desbloquear', action: () => unblock(l) } : { label: 'Bloquear', danger: true, action: () => block(l) },
];
</script>

<template>
    <UiAlert v-if="retired" class="mb-4">
        {{ retired.label }} foi excluído em {{ retired.at }}<template v-if="retired.account"> pela conta <Link :href="route('superadmin.accounts.show', retired.account.id)" class="underline">{{ retired.account.name }}</Link></template>. Ninguém mais pode usar este final{{ retired.account ? ', só a mesma conta' : '' }}.
    </UiAlert>
    <UiFilterBar :clearable="filtered" @clear="clearFilters">
        <SearchInput v-model="q" caption="Pesquisa" placeholder="Link, destino ou conta" label="Buscar por link, destino ou nome da conta" />
        <ViewPills v-model="view" :views="pills" label="Mostrar" />
    </UiFilterBar>
    <UiDataTable :meta="links.meta" @page="(n) => apply({ page: n })">
        <table v-if="links.data.length" class="ods-table">
            <thead>
                <tr><th>Link</th><th class="hidden md:table-cell">Destino</th><th class="hidden lg:table-cell">Conta</th><th class="hidden sm:table-cell">Criado em</th><th class="hidden sm:table-cell">Situação</th><th class="w-12"><span class="sr-only">Ações</span></th></tr>
            </thead>
            <tbody>
                <tr v-for="l in links.data" :key="l.id">
                    <!-- O link não abre daqui: o destino pode ser perigoso. Ele se copia no menu. -->
                    <td class="max-md:w-full max-md:max-w-0">
                        <span v-tooltip.truncated="l.label" class="block truncate font-medium md:max-w-64">{{ l.label }}</span>
                        <span class="block truncate text-xs text-on-surface-variant md:hidden">{{ l.url }}</span>
                        <span class="block truncate text-xs text-on-surface-variant lg:hidden">{{ l.account?.name ?? FREE }}</span>
                        <UiBadge v-if="l.blocked_at" tone="danger" class="mt-1 sm:hidden">Bloqueado</UiBadge>
                    </td>
                    <td class="hidden w-full max-w-0 md:table-cell"><span v-tooltip.truncated="l.url" class="block truncate">{{ l.url }}</span></td>
                    <td class="hidden max-w-56 lg:table-cell">
                        <Link v-if="l.account" v-tooltip.truncated="l.account.name" :href="route('superadmin.accounts.show', l.account.id)" class="ods-row-link block truncate">{{ l.account.name }}</Link>
                        <span v-else class="whitespace-nowrap text-on-surface-variant">{{ FREE }}</span>
                        <span v-if="l.by" class="block truncate text-xs text-on-surface-variant">{{ l.by }}</span>
                    </td>
                    <td class="hidden whitespace-nowrap sm:table-cell"><UiDateCell :value="l.created_at" /></td>
                    <td class="hidden whitespace-nowrap sm:table-cell">
                        <UiBadge :tone="l.blocked_at ? 'danger' : 'success'">{{ l.blocked_at ? 'Bloqueado' : 'Ativo' }}</UiBadge>
                        <span v-if="l.blocked_by" class="mt-0.5 block text-xs text-on-surface-variant">{{ BLOCKED_BY[l.blocked_by] }}</span>
                    </td>
                    <td><UiRowMenu :items="menu(l)" :label="`Ações para ${l.label}`" /></td>
                </tr>
            </tbody>
        </table>
        <UiEmptyState v-else-if="filtered" title="Nenhum link encontrado" description="Nenhum link com essa busca ou esse filtro.">
            <template #icon><Link2 :size="48" /></template>
            <UiButton @click="clearFilters">Limpar filtros</UiButton>
        </UiEmptyState>
        <UiEmptyState v-else title="Nenhum link curto ainda" description="Os links dos clientes e os grátis do site aparecem aqui.">
            <template #icon><Link2 :size="48" /></template>
        </UiEmptyState>
    </UiDataTable>
    <ConfirmDialog v-model:request="confirmRequest" />
</template>
