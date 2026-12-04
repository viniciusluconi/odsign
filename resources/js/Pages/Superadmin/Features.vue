<script setup lang="ts">
import UiFilterBar from '@/Components/ui/UiFilterBar.vue';
import { computed, ref, watch } from 'vue';
import { Head, router } from '@inertiajs/vue3';
import { LayoutGrid, ShieldCheck, ToggleRight } from '@/icons';
import SuperadminLayout from '@/Layouts/SuperadminLayout.vue';
import StatCard from '@/Components/StatCard.vue';
import StatGrid from '@/Components/Superadmin/StatGrid.vue';
import UiBadge from '@/Components/ui/UiBadge.vue';
import UiEmptyState from '@/Components/ui/UiEmptyState.vue';
import UiButton from '@/Components/ui/UiButton.vue';
import UiIconAvatar from '@/Components/ui/UiIconAvatar.vue';
import UiSwitch from '@/Components/ui/UiSwitch.vue';
import UiTooltip from '@/Components/ui/UiTooltip.vue';
import ConfirmDialog from '@/Components/ConfirmDialog.vue';
import FeatureOverridesDrawer from '@/Components/Superadmin/FeatureOverridesDrawer.vue';
import { useConfirm } from '@/composables/useConfirm';
import PageTabs from '@/Components/ui/UiPageTabs.vue';
import SearchInput from '@/Components/Superadmin/SearchInput.vue';
import ViewPills from '@/Components/Superadmin/ViewPills.vue';
import { planTabs } from '@/Components/Superadmin/planTabs';
import { useTabUrl } from '@/Components/Superadmin/useTabUrl';

interface F { key: string; name: string; area: string; enabled: boolean; overrides: Record<string, number> }
const props = defineProps<{ features: F[]; tab: string; can: { app: boolean; superadmin: boolean } }>();
const tab = useTabUrl(props.tab, ['app', 'superadmin']);
const q = ref('');
const state = ref('all');
const filtered = computed(() => q.value !== '' || state.value !== 'all');
function clearFilters() {
    q.value = '';
    state.value = 'all';
}
watch(tab, clearFilters);

const { request: confirmRequest, ask } = useConfirm();
/** Quem pode mudar a linha: as do app com o módulo Planos, os módulos do Superadmin com o módulo Equipe. */
const canChange = (f: F) => (f.area === 'superadmin' ? props.can.superadmin : props.can.app);
const lockedReason = (f: F) => (f.area === 'superadmin' ? 'Só quem tem o módulo Equipe muda os módulos do Superadmin.' : 'Só quem tem o módulo Planos muda as funcionalidades do app.');
const overrideCount = (f: F) => Object.values(f.overrides ?? {}).reduce((n, c) => n + Number(c), 0);
/** O padrão global vale para todos sem ajuste próprio: confirma com o alcance antes de mudar. */
function toggle(f: F, enabled: boolean) {
    const n = overrideCount(f);
    const who = f.area === 'superadmin' ? 'todos os membros da equipe sem ajuste próprio' : 'todas as contas e pessoas sem ajuste próprio';
    ask({
        title: `${enabled ? 'Ligar' : 'Desligar'} ${label(f)}?`,
        details: [
            { label: 'Chave', value: f.key },
            { label: 'Padrão global', value: `${f.enabled ? 'ligada' : 'desligada'} → ${enabled ? 'ligada' : 'desligada'}` },
        ],
        body: [
            `${enabled ? 'Passa a valer' : 'Deixa de valer'} na hora para ${who}.`,
            n ? `Os ${n.toLocaleString('pt-BR')} ajustes próprios (${Object.entries(f.overrides).map(([s, c]) => `${c} por ${SCOPE[s] ?? s}`).join(', ')}) continuam como estão.` : 'Ninguém tem ajuste próprio desta chave: a mudança vale para todos.',
        ],
        confirm: enabled ? 'Ligar' : 'Desligar',
        danger: !enabled,
        run: (done) => router.put(route('superadmin.features.update'), { key: f.key, enabled, scope: 'global' }, { preserveScroll: true, preserveState: true, onFinish: done }),
    });
}
const overridesOf = ref<F | null>(null);

const byArea = (a: string) => props.features.filter((f) => f.area === a);
const sumOverrides = (scopes: string[]) => props.features.reduce((n, f) => n + scopes.reduce((m, s) => m + Number(f.overrides?.[s] ?? 0), 0), 0);
const kpis = computed(() => ({
    app: byArea('app').filter((f) => f.enabled).length,
    appTotal: byArea('app').length,
    sa: byArea('superadmin').filter((f) => f.enabled).length,
    saTotal: byArea('superadmin').length,
    planAccount: sumOverrides(['plan', 'account']),
    plan: sumOverrides(['plan']),
    account: sumOverrides(['account']),
}));
const tabs = computed(() => [
    { key: 'app', label: 'App', icon: LayoutGrid, count: kpis.value.appTotal },
    { key: 'superadmin', label: 'Módulos do Superadmin', icon: ShieldCheck, count: kpis.value.saTotal },
]);
const norm = (s: string | null | undefined) => (s ?? '').toLocaleLowerCase('pt-BR');
const rows = computed(() =>
    byArea(tab.value === 'superadmin' ? 'superadmin' : 'app')
        .filter((f) => state.value === 'all' || (state.value === 'on') === f.enabled)
        .filter((f) => !q.value || norm(f.name).includes(norm(q.value)) || f.key.includes(norm(q.value))),
);
const pillViews = computed(() => {
    const list = byArea(tab.value === 'superadmin' ? 'superadmin' : 'app');
    return [
        { key: 'all', label: 'Todas', count: list.length },
        { key: 'on', label: 'Ligadas', count: list.filter((f) => f.enabled).length },
        { key: 'off', label: 'Desligadas', count: list.filter((f) => !f.enabled).length },
    ];
});
const SCOPE: Record<string, string> = { plan: 'plano', account: 'conta', user: 'usuário' };
const label = (f: { name: string }) => f.name.replace('Superadmin: ', '');
</script>

<template>
    <Head title="Funcionalidades" />
    <SuperadminLayout title="Planos">
        <PageTabs model-value="features" :tabs="planTabs()" label="Planos" />
        <StatGrid :columns="3">
            <StatCard label="Funcionalidades do app" :value="`${kpis.app} de ${kpis.appTotal}`" detail="ligadas no padrão global" tone="accent" />
            <StatCard label="Módulos do Superadmin" :value="`${kpis.sa} de ${kpis.saTotal}`" detail="ligados no padrão global" />
            <StatCard label="Ajustes por plano e conta" :value="kpis.planAccount" :detail="`${kpis.plan} por plano · ${kpis.account} por conta`" />
        </StatGrid>

        <UiFilterBar :clearable="filtered" @clear="clearFilters">
            <ViewPills v-model="tab" :views="tabs" label="Área" />
            <SearchInput caption="Pesquisa" v-model="q" placeholder="Nome ou chave" width="w-full sm:w-72" />
            <ViewPills v-model="state" :views="pillViews" />
        </UiFilterBar>

        <!-- Funcionalidades em cartões (01/12/2026; antes uma tabela): nome, chave e o padrão global no topo; os ajustes
             próprios por plano e por conta no pé (abrem a lista de quem tem). -->
        <ul v-if="rows.length" class="mt-4 grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-3">
            <li v-for="f in rows" :key="f.key" class="ods-panel flex flex-col gap-4 p-6">
                <div class="flex items-start gap-3">
                    <UiIconAvatar :icon="f.area === 'superadmin' ? ShieldCheck : ToggleRight" :tone="f.enabled ? 'accent' : 'neutral'" />
                    <div class="min-w-0 flex-1">
                        <p class="font-medium">{{ label(f) }}</p>
                        <p class="truncate font-mono text-xs text-on-surface-variant" v-tooltip.truncated="f.key">{{ f.key }}</p>
                    </div>
                    <UiSwitch v-if="canChange(f)" :model-value="f.enabled" :aria-label="f.name" @update:model-value="(v) => toggle(f, !!v)" />
                    <UiTooltip v-else :text="lockedReason(f)">
                        <UiSwitch :model-value="f.enabled" :aria-label="f.name" disabled />
                    </UiTooltip>
                </div>
                <div class="mt-auto flex flex-wrap items-center gap-2 text-xs text-on-surface-variant">
                    <span>{{ f.enabled ? 'Ligada' : 'Desligada' }} no padrão global</span>
                    <button v-if="Object.keys(f.overrides ?? {}).length" type="button" class="flex flex-wrap gap-1 text-left" :aria-label="`Ver os ajustes próprios de ${label(f)}`" v-tooltip="'Ver quem tem ajuste próprio'" @click="overridesOf = f">
                        <UiBadge v-for="(n, sc) in f.overrides" :key="sc" tone="info">{{ n }} por {{ SCOPE[sc] ?? sc }}</UiBadge>
                    </button>
                    <span v-else class="text-on-surface-variant">· sem ajustes próprios</span>
                </div>
            </li>
        </ul>
        <div v-else class="ods-panel mt-4">
            <UiEmptyState title="Nenhuma funcionalidade encontrada" :description="filtered ? 'Ajuste a busca ou a situação para ver outros resultados.' : undefined">
                <UiButton v-if="filtered" @click="clearFilters">Limpar filtros</UiButton>
            </UiEmptyState>
        </div>
        <p v-if="tab === 'superadmin'" class="mt-3 text-xs text-on-surface-variant">Para dar ou tirar módulos de um membro específico, use Configurações › Equipe Superadmin › Permissões.</p>
        <p v-if="tab === 'app' && !can.app" class="mt-3 text-xs text-on-surface-variant">As funcionalidades do app mudam só com o módulo Planos.</p>

        <ConfirmDialog v-model:request="confirmRequest" />
        <FeatureOverridesDrawer :feature="overridesOf ? { key: overridesOf.key, name: label(overridesOf) } : null" @close="overridesOf = null" />
    </SuperadminLayout>
</template>
