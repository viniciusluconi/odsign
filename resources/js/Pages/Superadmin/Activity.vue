<script setup lang="ts">
import UiFilterMenu from '@/Components/ui/UiFilterMenu.vue';
import UiFilterBar from '@/Components/ui/UiFilterBar.vue';
import UiDataTable from '@/Components/ui/UiDataTable.vue';
import { computed, ref, watch } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import { ChevronRight, History, Settings2 } from '@/icons';
import SuperadminLayout from '@/Layouts/SuperadminLayout.vue';
import StatCard from '@/Components/StatCard.vue';
import StatGrid from '@/Components/Superadmin/StatGrid.vue';
import UiAvatar from '@/Components/ui/UiAvatar.vue';
import UiBadge from '@/Components/ui/UiBadge.vue';
import UiDetail from '@/Components/ui/UiDetail.vue';
import UiModal from '@/Components/ui/UiModal.vue';
import UiEmptyState from '@/Components/ui/UiEmptyState.vue';
import UiButton from '@/Components/ui/UiButton.vue';
import SearchInput from '@/Components/Superadmin/SearchInput.vue';
import ViewPills from '@/Components/Superadmin/ViewPills.vue';
import RemotePicker from '@/Components/Superadmin/RemotePicker.vue';
import { picked, searchAccounts, searchPeople } from '@/Components/Superadmin/lookups';
import { TARGET_LABELS, actionLabel, actionTone, hidesTarget } from '@/Components/Superadmin/activityLabels';
import { useFeature } from '@/composables/useFeature';
import { formatDate, formatDateTime, relativeTime } from '@/lib/format';
import type { Paginated } from '@/types';

interface Log { id: number; user: string; user_id: number | null; email: string | null; avatar_url: string | null; action: string; target_type: string | null; target_id: number | null; target_team: boolean; description: string | null; account_id: number | null; impersonated: boolean; ip: string | null; created_at: string; changes: Record<string, unknown> | null }
const props = defineProps<{
    logs: Paginated<Log>;
    filters: { q: string; type: string; period: string; actor: number | null; actor_name: string | null; account: number | null; account_name: string | null };
    counts: Record<string, number>;
    kpis: { today: number; week: number; deletes_week: number; impersonations_30d: number; actors_30d: number };
}>();
const { has } = useFeature();

const apply = (p: Record<string, unknown>) => {
    const { actor_name: _a, account_name: _b, ...filters } = props.filters;
    router.get(route('superadmin.activity'), { ...filters, ...p } as Record<string, any>, { preserveState: true, replace: true });
};
function criteria() {
    return { q: props.filters.q || '', type: props.filters.type, period: props.filters.period,
        actor: picked(props.filters.actor, props.filters.actor_name), account: picked(props.filters.account, props.filters.account_name) };
}
const draft = ref(criteria());
const advanced = ref(criteria());
const filtersOpen = ref(false);
watch(() => props.filters, () => { draft.value = criteria(); });
// Como no servidor (SearchController): pessoas só com Contas ou Usuários; contas também com Cobranças.
const canPickPerson = computed(() => has('superadmin.accounts') || has('superadmin.users') || !!props.filters.actor);
const canPickAccount = computed(() => has('superadmin.accounts') || has('superadmin.users') || has('superadmin.billing') || !!props.filters.account);
const advancedCount = computed(() => Number(!!props.filters.actor) + Number(!!props.filters.account));
const filtered = computed(() => !!props.filters.q || props.filters.type !== 'all' || !!advancedCount.value || props.filters.period !== '7d');
function clearFilters() {
    apply({ q: '', type: 'all', actor: null, user: null, account: null, period: '7d', page: 1 });
}
function openFilters() {
    advanced.value = { ...draft.value };
    filtersOpen.value = true;
}
function submit(advancedForm = false) {
    if (advancedForm) {
        draft.value = advanced.value;
        filtersOpen.value = false;
    }
    const { q, type, period, actor, account } = draft.value;
    apply({ q, type, period, actor: actor?.id ?? null, user: null, account: account?.id ?? null, page: 1 });
}
const views = computed(() => [
    { key: 'all', label: 'Todas', count: props.counts.all },
    { key: 'team', label: 'Só equipe', count: props.counts.team },
    { key: 'changes', label: 'Alterações', count: props.counts.changes },
    { key: 'deletes', label: 'Exclusões', count: props.counts.deletes },
    { key: 'access', label: 'Acessos', count: props.counts.access },
    { key: 'commercial', label: 'Comercial', count: props.counts.commercial },
    { key: 'system', label: 'Sistema', count: props.counts.system },
    { key: 'impersonated', label: 'Via “acessar como”', count: props.counts.impersonated },
]);
const periods = [
    { value: 'today', label: 'Hoje' },
    { value: '7d', label: 'Últimos 7 dias' },
    { value: '30d', label: 'Últimos 30 dias' },
    { value: 'all', label: 'Todo o período' },
];
const detail = ref<Log | null>(null);
const open = ref(false);
function show(l: Log) {
    detail.value = l;
    open.value = true;
}
/** Link para o alvo, quando existe página para ele. */
function targetHref(l: Log): string | null {
    if (!l.target_id || l.action === 'deleted') return null;
    if (l.target_type === 'Account' && has('superadmin.accounts')) return route('superadmin.accounts.show', l.target_id);
    if (l.target_type === 'User' && l.target_team) return has('superadmin.team') ? route('superadmin.team.index', { user: l.target_id }) : null;
    if (l.target_type === 'User' && has('superadmin.users')) return route('superadmin.users.show', l.target_id);
    return null;
}
const fmt = (v: unknown) => (v === null || v === undefined || v === '' ? '—' : typeof v === 'object' ? JSON.stringify(v) : String(v));
</script>

<template>
    <Head title="Atividades" />
    <SuperadminLayout title="Atividades">
        <StatGrid>
            <StatCard label="Eventos hoje" :value="kpis.today" :detail="`${kpis.week.toLocaleString('pt-BR')} nos últimos 7 dias`" :href="route('superadmin.activity', { period: 'today' })" />
            <StatCard label="Pessoas ativas" :value="kpis.actors_30d" detail="com eventos em 30 dias" />
            <StatCard label="Exclusões" :value="kpis.deletes_week" detail="nos últimos 7 dias" :href="route('superadmin.activity', { type: 'deletes', period: '7d' })" />
            <StatCard label="“Acessar como”" :value="kpis.impersonations_30d" detail="sessões nos últimos 30 dias" :href="route('superadmin.activity', { q: 'impersonate_start', period: '30d' })" />
        </StatGrid>

        <UiFilterBar as="form" :clearable="filtered" @clear="clearFilters" @submit.prevent="submit()">
            <SearchInput caption="Pesquisa" v-model="draft.q" placeholder="Ação, alvo, descrição ou IP" />
            <ViewPills v-model="draft.type" :views="views" label="Tipo" />
            <UiFilterMenu label="Período" default-value="7d" :model-value="draft.period" :options="periods" @update:model-value="draft.period = String($event)" />
            <div class="ods-filter-actions">
                <UiButton type="submit" variant="primary">Filtrar</UiButton>
                <UiButton @click="openFilters"><Settings2 :size="18" />Mais filtros<span v-if="advancedCount"> ({{ advancedCount }})</span></UiButton>
            </div>
        </UiFilterBar>

        <UiModal v-model:open="filtersOpen" title="Mais filtros" size="lg">
            <form id="activity-filters" class="ods-advanced-fields" @submit.prevent="submit(true)">
                <SearchInput caption="Pesquisa" v-model="advanced.q" placeholder="Ação, alvo, descrição ou IP" />
                <ViewPills v-model="advanced.type" :views="views" label="Tipo" />
                <UiFilterMenu label="Período" default-value="7d" :model-value="advanced.period" :options="periods" @update:model-value="advanced.period = String($event)" />
                <RemotePicker v-if="canPickPerson" id="activity-person" v-model:selected="advanced.actor" variant="field" label="Pessoa" search-placeholder="Nome, e-mail ou celular" :fetcher="searchPeople" />
                <RemotePicker v-if="canPickAccount" id="activity-account" v-model:selected="advanced.account" variant="field" label="Conta" search-placeholder="Nome, e-mail ou CNPJ da conta" :fetcher="searchAccounts" />
            </form>
            <template #footer>
                <UiButton variant="ghost" @click="filtersOpen = false">Cancelar</UiButton>
                <UiButton type="submit" form="activity-filters" variant="primary">Aplicar filtros</UiButton>
            </template>
        </UiModal>

        <!-- Celular: quem, a ação e quando numa célula só; o alvo (com os campos alterados) entra no tablet e a data e o IP no computador largo. A linha inteira abre os detalhes. -->
        <UiDataTable :meta="logs.meta" @page="(n) => apply({ page: n })">
            <table v-if="logs.data.length" class="ods-table">
                <thead><tr><th class="hidden xl:table-cell">Quando</th><th class="max-xl:pl-6 max-sm:pl-4">Quem</th><th class="hidden sm:table-cell">Ação</th><th class="hidden md:table-cell">Alvo</th><th class="hidden 2xl:table-cell">IP</th><th class="w-12"><span class="sr-only">Detalhes</span></th></tr></thead>
                <tbody>
                    <tr v-for="l in logs.data" :key="l.id" data-clickable @click="show(l)">
                        <td class="hidden whitespace-nowrap xl:table-cell">{{ relativeTime(l.created_at) }}<span class="block text-xs text-on-surface-variant">{{ formatDate(l.created_at) }}</span></td>
                        <td class="w-full max-w-0 max-xl:pl-6 max-sm:pl-4">
                            <div class="flex items-center gap-3">
                                <UiAvatar :name="l.user" :src="l.avatar_url" :color-index="l.user_id ?? 0" size="md" />
                                <div class="min-w-0">
                                    <p class="truncate font-medium">{{ l.user }}</p>
                                    <p v-if="l.email" class="max-w-[14rem] truncate text-xs text-on-surface-variant">{{ l.email }}</p>
                                    <!-- Celular: a ação e quando, abaixo do nome (as colunas ficam escondidas). -->
                                    <p class="mt-0.5 text-xs text-on-surface-variant sm:hidden">
                                        <span class="font-medium text-on-surface">{{ actionLabel(l.action) }}</span><span v-if="l.impersonated" class="text-warning-600"> · via “acessar como”</span> · {{ relativeTime(l.created_at) }}
                                    </p>
                                </div>
                            </div>
                        </td>
                        <td class="hidden sm:table-cell">
                            <div class="flex flex-col items-start gap-1">
                                <UiBadge :tone="actionTone(l.action)" class="whitespace-nowrap">{{ actionLabel(l.action) }}</UiBadge>
                                <UiBadge v-if="l.impersonated" tone="warning" class="whitespace-nowrap">acessar como</UiBadge>
                                <span class="text-xs whitespace-nowrap text-on-surface-variant xl:hidden" v-tooltip="formatDate(l.created_at)">{{ relativeTime(l.created_at) }}</span>
                            </div>
                        </td>
                        <td class="hidden md:table-cell">
                            <template v-if="!hidesTarget(l.action)">
                                <!-- Endereço longo (ex.: URL de webhook) quebra a linha em vez de alargar a tabela. -->
                                <p class="max-w-xs min-w-48 [overflow-wrap:anywhere] xl:min-w-64">
                                    <span class="text-on-surface-variant">{{ l.target_type ? (TARGET_LABELS[l.target_type] ?? l.target_type) : '' }}</span>
                                    <Link v-if="targetHref(l)" :href="targetHref(l)!" class="ml-1 font-medium hover:underline" @click.stop>{{ l.description }}</Link>
                                    <span v-else class="ml-1 font-medium">{{ l.description }}</span>
                                </p>
                                <p v-if="l.changes" v-tooltip.truncated="Object.keys(l.changes).join(', ')" class="mt-0.5 max-w-xs truncate font-mono text-xs text-on-surface-variant">{{ Object.keys(l.changes).join(', ') }}</p>
                            </template>
                        </td>
                        <td class="hidden text-xs font-medium whitespace-nowrap text-on-surface-variant 2xl:table-cell">{{ l.ip }}</td>
                        <td><UiButton icon variant="ghost" :aria-label="`Ver detalhes do evento de ${l.user}`" @click.stop="show(l)"><ChevronRight :size="24" /></UiButton></td>
                    </tr>
                </tbody>
            </table>
            <UiEmptyState v-else title="Nenhum evento encontrado" description="Ajuste o período, a busca ou os filtros.">
                <template #icon><History :size="48" /></template>
                <UiButton v-if="filtered" @click="clearFilters">Limpar filtros</UiButton>
            </UiEmptyState>
        </UiDataTable>

        <UiModal v-model:open="open" title="Detalhes do evento" size="lg">
            <template v-if="detail">
                <div class="ods-detail-summary mb-5 flex items-center gap-3">
                    <UiAvatar :name="detail.user" :src="detail.avatar_url" :color-index="detail.user_id ?? 0" />
                    <div>
                        <p class="text-sm"><b class="font-medium">{{ detail.user }}</b> {{ actionLabel(detail.action) }} {{ detail.target_type ? (TARGET_LABELS[detail.target_type] ?? detail.target_type) : '' }} <b v-if="!hidesTarget(detail.action)" class="font-medium">{{ detail.description }}</b></p>
                        <p class="text-xs text-on-surface-variant">{{ formatDateTime(detail.created_at) }} · {{ relativeTime(detail.created_at) }}</p>
                    </div>
                </div>
                <dl class="space-y-2.5 text-sm">
                    <UiDetail label="Ação"><code class="font-mono text-xs">{{ detail.action }}</code></UiDetail>
                    <UiDetail v-if="detail.target_type" label="Alvo">{{ TARGET_LABELS[detail.target_type] ?? detail.target_type }}<span v-if="detail.target_id">{{ ` #${detail.target_id}` }}</span></UiDetail>
                    <UiDetail label="IP"><span class="text-xs font-medium">{{ detail.ip ?? '—' }}</span></UiDetail>
                    <UiDetail label="Via “acessar como”" :value="detail.impersonated ? 'sim' : 'não'" />
                </dl>
                <div v-if="detail.changes" class="mt-5">
                    <p class="ods-label">Alterações</p>
                    <table class="w-full overflow-hidden rounded-lg border border-outline-variant text-sm">
                        <tbody>
                            <tr v-for="(v, k) in detail.changes" :key="k" class="border-b border-outline-variant last:border-0">
                                <td class="w-1/3 bg-surface-container-high px-3 py-2 align-top font-mono text-xs">{{ k }}</td>
                                <td class="px-3 py-2 break-all">{{ fmt(v) }}</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
                <UiButton v-if="targetHref(detail)" variant="ghost" size="sm" :href="targetHref(detail)!" class="mt-5 -ml-3">Abrir {{ TARGET_LABELS[detail.target_type ?? ''] ?? 'alvo' }}</UiButton>
            </template>
        </UiModal>
    </SuperadminLayout>
</template>
