<script setup lang="ts">
import UiFilterBar from '@/Components/ui/UiFilterBar.vue';
import UiDataTable from '@/Components/ui/UiDataTable.vue';
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { Head, router } from '@inertiajs/vue3';
import { Blocks, LayoutGrid, ShieldCheck, Sparkles, ToggleRight } from '@/icons';
import SuperadminLayout from '@/Layouts/SuperadminLayout.vue';
import StatCard from '@/Components/StatCard.vue';
import UiBadge from '@/Components/ui/UiBadge.vue';
import UiEmptyState from '@/Components/ui/UiEmptyState.vue';
import UiAlert from '@/Components/ui/UiAlert.vue';
import UiButton from '@/Components/ui/UiButton.vue';
import UiModal from '@/Components/ui/UiModal.vue';
import UiSwitch from '@/Components/ui/UiSwitch.vue';
import UiTooltip from '@/Components/ui/UiTooltip.vue';
import ModuleReviewDrawer from '@/Components/Superadmin/ModuleReviewDrawer.vue';
import ConfirmDialog from '@/Components/Superadmin/ConfirmDialog.vue';
import FeatureOverridesDrawer from '@/Components/Superadmin/FeatureOverridesDrawer.vue';
import { useConfirm } from '@/Components/Superadmin/useConfirm';
import PageTabs from '@/Components/Superadmin/PageTabs.vue';
import SearchInput from '@/Components/Superadmin/SearchInput.vue';
import ViewPills from '@/Components/Superadmin/ViewPills.vue';
import { useTabUrl } from '@/Components/Superadmin/useTabUrl';

interface F { key: string; name: string; area: string; enabled: boolean; overrides: Record<string, number> }
interface ReviewInfo { id: number; status: string; status_label: string; last_review_at: string | null; available_at: string | null; available_at_label: string | null }
/** Módulo do app sem chave de funcionalidade (aba Outros módulos): só revisão pela IA, sem liga/desliga. */
interface Other { key: string; name: string; description: string }
/** O que a revisão precisa de uma linha (funcionalidade ou outro módulo). */
type Reviewable = { key: string; name: string };
const props = defineProps<{ features: F[]; tab: string; can: { app: boolean; superadmin: boolean }; reviews: { modules: Record<string, ReviewInfo>; others: Other[]; blockers: string[] } | null }>();
const tab = useTabUrl(props.tab, ['app', 'superadmin', 'others']);
const q = ref('');
const state = ref('all');
watch(tab, () => ((q.value = ''), (state.value = 'all')));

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
const others = computed(() => props.reviews?.others ?? []);
const tabs = computed(() => [
    { key: 'app', label: 'App', icon: LayoutGrid, count: kpis.value.appTotal },
    { key: 'superadmin', label: 'Módulos do Superadmin', icon: ShieldCheck, count: kpis.value.saTotal },
    // Só para quem pode revisar (módulo Sistema): a aba não tem liga/desliga.
    ...(props.reviews ? [{ key: 'others', label: 'Outros módulos', icon: Blocks, count: others.value.length }] : []),
]);
const otherRows = computed(() => others.value.filter((o) => !q.value || norm(o.name).includes(norm(q.value)) || o.key.includes(norm(q.value)) || norm(o.description).includes(norm(q.value))));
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
const label = (f: Reviewable) => f.name.replace('Superadmin: ', '');

// ---------------------------------------------------------------- revisão de módulo pela IA
const reviewOf = (key: string) => props.reviews?.modules[key] ?? null;
const running = computed(() => Object.entries(props.reviews?.modules ?? {}).find(([, r]) => r.status === 'running')?.[0] ?? null);
// "Últ. revisão" aparece depois da primeira revisão de qualquer módulo (na aba Outros módulos, sempre).
const showLastReview = computed(() => Object.keys(props.reviews?.modules ?? {}).length > 0);
const now = ref(Date.now());
let clock: ReturnType<typeof setInterval> | undefined;
let poll: ReturnType<typeof setInterval> | undefined;
onMounted(() => (clock = setInterval(() => (now.value = Date.now()), 15000)));
onBeforeUnmount(() => (clearInterval(clock), clearInterval(poll)));
// Enquanto houver revisão em andamento, recarrega a situação das linhas.
watch(
    running,
    (key) => {
        clearInterval(poll);
        if (key) poll = setInterval(() => router.reload({ only: ['reviews'] }), 10000);
    },
    { immediate: true },
);
const blockedReason = (f: Reviewable): string | null => {
    const r = reviewOf(f.key);
    if (props.reviews?.blockers.length) return `Indisponível: ${props.reviews.blockers.length > 1 ? 'há pré-requisitos pendentes' : 'há um pré-requisito pendente'}. Veja o aviso "Revisão de módulo indisponível" acima da tabela.`;
    if (running.value === f.key) return 'Revisão em andamento';
    if (running.value) return 'Outra revisão em andamento';
    if (r?.available_at && Date.parse(r.available_at) > now.value) return `Disponível a partir de ${r.available_at_label}`;
    return null;
};
const confirming = ref<Reviewable | null>(null);
const confirmOpen = computed({ get: () => !!confirming.value, set: (v) => !v && (confirming.value = null) });
const starting = ref(false);
function startReview() {
    const f = confirming.value;
    if (!f) return;
    starting.value = true;
    router.post(route('superadmin.reviews.store'), { key: f.key }, {
        preserveScroll: true,
        onSuccess: () => {
            confirming.value = null;
            openReview(f);
        },
        onFinish: () => (starting.value = false),
    });
}
const drawer = ref<{ id: number; name: string } | null>(null);
const drawerOpen = computed({ get: () => !!drawer.value, set: (v) => !v && (drawer.value = null) });
const openReview = (f: Reviewable) => {
    const r = reviewOf(f.key);
    if (r) drawer.value = { id: r.id, name: label(f) };
};
const TONE: Record<string, 'success' | 'danger' | 'info' | 'neutral'> = { integro: 'success', nao_integro: 'danger', error: 'danger', running: 'info', canceled: 'neutral' };
</script>

<template>
    <Head title="Funcionalidades" />
    <SuperadminLayout title="Funcionalidades">
        <div class="mb-6 grid grid-cols-2 gap-3 sm:grid-cols-3 sm:gap-4">
            <StatCard label="Funcionalidades do app" :value="`${kpis.app} de ${kpis.appTotal}`" detail="ligadas no padrão global" tone="accent" />
            <StatCard label="Módulos do Superadmin" :value="`${kpis.sa} de ${kpis.saTotal}`" detail="ligados no padrão global" />
            <StatCard label="Ajustes por plano e conta" :value="kpis.planAccount" :detail="`${kpis.plan} por plano · ${kpis.account} por conta`" class="col-span-2 sm:col-span-1" />
        </div>

        <PageTabs v-model="tab" :tabs="tabs" label="Funcionalidades" />

        <UiFilterBar class="mb-4">
            <SearchInput v-model="q" placeholder="Nome ou chave" width="w-full sm:w-72" />
            <ViewPills v-if="tab !== 'others'" v-model="state" :views="pillViews" />
        </UiFilterBar>

        <UiAlert v-if="reviews?.blockers.length" tone="warning" title="Revisão de módulo indisponível" class="mb-4">
            <ul class="list-disc pl-4">
                <li v-for="b in reviews.blockers" :key="b">{{ b }}</li>
            </ul>
        </UiAlert>

        <!-- Outros módulos: partes do app sem chave de funcionalidade, só com a revisão pela IA -->
        <UiDataTable v-if="tab === 'others' && reviews">
            <table v-if="otherRows.length" class="ods-table">
                <thead>
                    <tr>
                        <th>Módulo</th>
                        <th class="hidden w-44 md:table-cell">Últ. revisão</th>
                        <th class="w-12 sm:w-44"><span class="sr-only">Ações</span></th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="o in otherRows" :key="o.key">
                        <td class="w-full max-w-0">
                            <div class="flex items-center gap-3">
                                <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-full bg-accent-100 text-accent-600"><Blocks :size="20" /></span>
                                <div class="min-w-0">
                                    <p class="font-medium">{{ o.name }}</p>
                                    <p class="text-xs text-ink-700">{{ o.description }}</p>
                                    <p class="truncate font-mono text-xs text-ink-500">{{ o.key }}</p>
                                    <!-- Celular: a última revisão sob o nome (a coluna fica escondida). -->
                                    <button v-if="reviewOf(o.key)" type="button" class="mt-1 flex flex-wrap items-center gap-2 text-left md:hidden" :aria-label="`Ver revisão de ${o.name}`" @click="openReview(o)">
                                        <UiBadge :tone="TONE[reviewOf(o.key)!.status] ?? 'neutral'">{{ reviewOf(o.key)!.status_label }}</UiBadge>
                                        <span v-if="reviewOf(o.key)!.last_review_at" class="text-xs text-ink-700">{{ reviewOf(o.key)!.last_review_at }}</span>
                                    </button>
                                </div>
                            </div>
                        </td>
                        <td class="hidden md:table-cell">
                            <button v-if="reviewOf(o.key)" type="button" class="flex flex-col items-start gap-1 text-left" :aria-label="`Ver revisão de ${o.name}`" @click="openReview(o)">
                                <UiBadge :tone="TONE[reviewOf(o.key)!.status] ?? 'neutral'">{{ reviewOf(o.key)!.status_label }}</UiBadge>
                                <span v-if="reviewOf(o.key)!.last_review_at" class="text-xs text-ink-700">{{ reviewOf(o.key)!.last_review_at }}</span>
                            </button>
                            <span v-else class="text-xs text-ink-500">nunca</span>
                        </td>
                        <td class="text-right">
                            <UiTooltip v-if="blockedReason(o)" :text="blockedReason(o)!">
                                <UiButton size="sm" variant="ghost" disabled :aria-label="`Revisar módulo ${o.name}`"><Sparkles :size="18" /><span class="hidden sm:inline">Revisar módulo</span></UiButton>
                            </UiTooltip>
                            <UiButton v-else size="sm" variant="ghost" :aria-label="`Revisar módulo ${o.name}`" @click="confirming = o"><Sparkles :size="18" /><span class="hidden sm:inline">Revisar módulo</span></UiButton>
                        </td>
                    </tr>
                </tbody>
            </table>
            <UiEmptyState v-else title="Nenhum módulo encontrado" description="Ajuste a busca." />
        </UiDataTable>

        <!-- App / Superadmin -->
        <UiDataTable v-else>
            <table v-if="rows.length" class="ods-table">
                <thead>
                    <tr>
                        <th>Funcionalidade</th>
                        <th class="hidden md:table-cell">Ajustes específicos</th>
                        <th class="sm:w-40">Padrão global</th>
                        <th v-if="reviews && showLastReview" class="hidden w-44 xl:table-cell">Últ. revisão</th>
                        <th v-if="reviews" class="w-12 sm:w-44"><span class="sr-only">Ações</span></th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="f in rows" :key="f.key">
                        <td class="w-full max-w-0">
                            <div class="flex items-center gap-3">
                                <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-full" :class="f.enabled ? 'bg-accent-100 text-accent-600' : 'bg-ink-050 text-ink-500'"><component :is="f.area === 'superadmin' ? ShieldCheck : ToggleRight" :size="20" :filled="f.enabled" /></span>
                                <div class="min-w-0">
                                    <p class="font-medium">{{ label(f) }}</p>
                                    <p class="truncate font-mono text-xs text-ink-700">{{ f.key }}</p>
                                    <!-- Sob o nome, o que as colunas escondidas mostrariam: ajustes por plano e conta e a última revisão. -->
                                    <button v-if="Object.keys(f.overrides ?? {}).length" type="button" class="mt-1 flex flex-wrap gap-1 text-left md:hidden" :aria-label="`Ver os ajustes próprios de ${label(f)}`" @click="overridesOf = f">
                                        <UiBadge v-for="(n, s) in f.overrides" :key="s" tone="info">{{ n }} por {{ SCOPE[s] ?? s }}</UiBadge>
                                    </button>
                                    <button v-if="reviews && reviewOf(f.key)" type="button" class="mt-1 flex flex-wrap items-center gap-2 text-left xl:hidden" :aria-label="`Ver revisão de ${label(f)}`" @click="openReview(f)">
                                        <UiBadge :tone="TONE[reviewOf(f.key)!.status] ?? 'neutral'">{{ reviewOf(f.key)!.status_label }}</UiBadge>
                                        <span v-if="reviewOf(f.key)!.last_review_at" class="text-xs text-ink-700">{{ reviewOf(f.key)!.last_review_at }}</span>
                                    </button>
                                </div>
                            </div>
                        </td>
                        <td class="hidden md:table-cell">
                            <button v-if="Object.keys(f.overrides ?? {}).length" type="button" class="flex flex-wrap gap-1 text-left" :aria-label="`Ver os ajustes próprios de ${label(f)}`" v-tooltip="'Ver quem tem ajuste próprio'" @click="overridesOf = f">
                                <UiBadge v-for="(n, s) in f.overrides" :key="s" tone="info">{{ n }} por {{ SCOPE[s] ?? s }}</UiBadge>
                            </button>
                            <span v-else class="text-xs text-ink-500">nenhum</span>
                        </td>
                        <td>
                            <UiSwitch v-if="canChange(f)" :model-value="f.enabled" :aria-label="f.name" @update:model-value="(v) => toggle(f, !!v)"><span class="sr-only sm:not-sr-only sm:whitespace-nowrap">{{ f.enabled ? 'Ligada' : 'Desligada' }}</span></UiSwitch>
                            <UiTooltip v-else :text="lockedReason(f)">
                                <UiSwitch :model-value="f.enabled" :aria-label="f.name" disabled><span class="sr-only sm:not-sr-only sm:whitespace-nowrap">{{ f.enabled ? 'Ligada' : 'Desligada' }}</span></UiSwitch>
                            </UiTooltip>
                        </td>
                        <td v-if="reviews && showLastReview" class="hidden xl:table-cell">
                            <button v-if="reviewOf(f.key)" type="button" class="flex flex-col items-start gap-1 text-left" :aria-label="`Ver revisão de ${label(f)}`" @click="openReview(f)">
                                <UiBadge :tone="TONE[reviewOf(f.key)!.status] ?? 'neutral'">{{ reviewOf(f.key)!.status_label }}</UiBadge>
                                <span v-if="reviewOf(f.key)!.last_review_at" class="text-xs text-ink-700">{{ reviewOf(f.key)!.last_review_at }}</span>
                            </button>
                            <span v-else class="text-xs text-ink-500">nunca</span>
                        </td>
                        <td v-if="reviews" class="text-right">
                            <UiTooltip v-if="blockedReason(f)" :text="blockedReason(f)!">
                                <UiButton size="sm" variant="ghost" disabled :aria-label="`Revisar módulo ${label(f)}`"><Sparkles :size="18" /><span class="hidden sm:inline">Revisar módulo</span></UiButton>
                            </UiTooltip>
                            <UiButton v-else size="sm" variant="ghost" :aria-label="`Revisar módulo ${label(f)}`" @click="confirming = f"><Sparkles :size="18" /><span class="hidden sm:inline">Revisar módulo</span></UiButton>
                        </td>
                    </tr>
                </tbody>
            </table>
            <UiEmptyState v-else title="Nenhuma funcionalidade encontrada" description="Ajuste a busca ou o filtro." />
        </UiDataTable>
        <p v-if="tab === 'superadmin'" class="mt-3 text-xs text-ink-700">Para dar ou tirar módulos de um membro específico, use Equipe Superadmin › Permissões.</p>
        <p v-if="tab === 'app' && !can.app" class="mt-3 text-xs text-ink-700">As funcionalidades do app mudam só com o módulo Planos.</p>
        <p v-if="tab === 'others'" class="mt-3 text-xs text-ink-700">Partes do app que não se ligam por plano (site, central de ajuda, cadastro, contratação, provas). Integrações externas são revisadas em Integrações.</p>

        <UiModal v-model:open="confirmOpen" :title="`Revisar módulo · ${confirming ? label(confirming) : ''}`">
            <div class="space-y-3 text-sm">
                <p>A IA (Claude, pela conexão escolhida em Integrações › Anthropic: API key ou assinatura) vai revisar este módulo direto no código local, na branch main: procurar problemas, corrigir o que encontrar, rodar testes, lint, tipos e build, e registrar a integridade na documentação (docs/modulos).</p>
                <p>Nada é commitado, enviado ao GitHub nem publicado: as alterações ficam no código local para você revisar. A revisão pode levar de minutos a mais de uma hora e consome créditos da API ou os limites de uso da assinatura.</p>
                <p class="text-ink-700">Só uma revisão roda por vez. Depois de concluir, o módulo só pode ser revisado de novo após 1 hora.</p>
            </div>
            <template #footer>
                <UiButton variant="ghost" @click="confirming = null">Cancelar</UiButton>
                <UiButton variant="primary" :loading="starting" @click="startReview">Iniciar revisão</UiButton>
            </template>
        </UiModal>
        <ConfirmDialog v-model:request="confirmRequest" />
        <FeatureOverridesDrawer :feature="overridesOf ? { key: overridesOf.key, name: label(overridesOf) } : null" @close="overridesOf = null" />
        <ModuleReviewDrawer v-model:open="drawerOpen" :review-id="drawer?.id ?? null" :module-name="drawer?.name ?? ''" @finished="router.reload({ only: ['reviews'] })" />
    </SuperadminLayout>
</template>
