<script setup lang="ts">
import { computed, ref } from 'vue';
import { Head, router, useForm } from '@inertiajs/vue3';
import { Download, Megaphone } from '@/icons';
import SuperadminLayout from '@/Layouts/SuperadminLayout.vue';
import StatCard from '@/Components/StatCard.vue';
import DetailHeader from '@/Components/Superadmin/DetailHeader.vue';
import StatGrid from '@/Components/Superadmin/StatGrid.vue';
import UiButton from '@/Components/ui/UiButton.vue';
import UiCard from '@/Components/ui/UiCard.vue';
import UiDataTable from '@/Components/ui/UiDataTable.vue';
import UiIconAvatar from '@/Components/ui/UiIconAvatar.vue';
import UiEmptyState from '@/Components/ui/UiEmptyState.vue';
import UiFilterBar from '@/Components/ui/UiFilterBar.vue';
import UiFilterMenu from '@/Components/ui/UiFilterMenu.vue';
import UiInput from '@/Components/ui/UiInput.vue';
import UiSwitch from '@/Components/ui/UiSwitch.vue';
import { formatDate, formatDateTime, money } from '@/lib/format';

/**
 * Origem dos clientes (Superadmin › Cobranças › Origem dos clientes): o funil por fonte, meio, campanha, página de
 * entrada, domínio de referência, clique de anúncio ou parceiro. Visitas e cadastros iniciados são do período; as contas
 * são as criadas no período (a coorte), com os marcos até hoje. O gasto com anúncios, por mês e fonte, dá o custo por
 * conta e por cliente pagante.
 */
interface Row {
    key: string;
    visits: number;
    signups: number;
    accounts: number;
    activated: number;
    completed: number;
    paying: number;
    revenue: number;
    mrr: number;
    spend: number | null;
    cpa: number | null;
    cac: number | null;
}
interface Option {
    value: string;
    label: string;
}
const props = defineProps<{
    filters: { period: string; dimension: string };
    range: { from: string; to: string };
    periods: Option[];
    dimensions: Option[];
    funnel: { rows: Row[]; totals: Row };
    spend: { month: string; sources: { source: string; value: number }[] }[];
    unfinished: { id: number; created_at: string | null; email: string; name: string | null; step: string; origin: string | null }[];
    conversions: { click_ids: boolean; destinations: { key: string; enabled: boolean; counts: Record<string, number> }[] };
}>();

// Identificadores de clique e plataformas de anúncio: ligar só depois de publicada a Política de privacidade 2.11.
const DESTINATION = { google: 'Google Ads', meta: 'Meta (Conversions API)', microsoft: 'Microsoft Ads' } as Record<string, string>;
const togglingIds = ref(false);
function toggleClickIds(v: boolean | undefined) {
    router.put(route('superadmin.origin.click-ids'), { enabled: !!v }, { preserveScroll: true, onStart: () => (togglingIds.value = true), onFinish: () => (togglingIds.value = false) });
}
const countsLabel = (c: Record<string, number>) =>
    [
        ['pending', 'na fila'],
        ['sent', 'enviadas'],
        ['exported', 'exportadas'],
        ['failed', 'com falha'],
        ['skipped', 'sem envio (oposição)'],
    ]
        .filter(([k]) => c[k])
        .map(([k, l]) => `${c[k]} ${l}`)
        .join(' · ') || 'nenhuma ainda';

const apply = (p: Record<string, string>) => router.get(route('superadmin.origin.index'), { ...props.filters, ...p }, { preserveState: true, preserveScroll: true, replace: true });
const dimensionLabel = computed(() => props.dimensions.find((d) => d.value === props.filters.dimension)?.label ?? 'Origem');
const exportUrl = computed(() => route('superadmin.origin.export', props.filters));
const pct = (part: number, whole: number) => (whole > 0 ? `${Math.round((part / whole) * 100)}%` : '—');
const t = computed(() => props.funnel.totals);

// Gasto com anúncios: o mesmo texto do utm_source (google, meta, bing...), por mês; zero apaga.
const now = new Date();
const spendForm = useForm({ month: `${now.getFullYear()}-${String(now.getMonth() + 1).padStart(2, '0')}`, source: '', value: '' });
function saveSpend() {
    spendForm.put(route('superadmin.origin.spend'), { preserveScroll: true, onSuccess: () => spendForm.reset('source', 'value') });
}
const monthLabel = (m: string) => {
    const [y, mo] = m.split('-').map(Number);
    return new Date(y, mo - 1, 1).toLocaleDateString('pt-BR', { month: 'long', year: 'numeric' });
};
</script>

<template>
    <Head title="Origem dos clientes" />
    <SuperadminLayout title="Origem dos clientes" :back="{ href: route('superadmin.billing.index'), label: 'Cobranças' }">
        <!-- Com o link de voltar, o layout não mostra o título nem as ações: o cabeçalho de detalhe traz os dois. -->
        <DetailHeader title="Origem dos clientes">
            <template #avatar><UiIconAvatar :icon="Megaphone" tone="accent" size="lg" /></template>
            <p class="mt-1 max-w-3xl text-sm text-ink-700">
                De onde vêm as visitas, os cadastros e os clientes pagantes, de {{ formatDate(range.from, false) }} a {{ formatDate(range.to, false) }}. As contas são as criadas no período, com os
                marcos até hoje; visitas e cadastros iniciados são somados por dia, sem identificar ninguém.
            </p>
            <template #actions>
                <UiButton :href="exportUrl" external class="max-sm:w-full"><Download :size="20" />Exportar CSV</UiButton>
            </template>
        </DetailHeader>

        <StatGrid>
            <StatCard label="Visitas" :value="t.visits.toLocaleString('pt-BR')" :detail="`${t.signups.toLocaleString('pt-BR')} cadastros iniciados`" />
            <StatCard label="Contas criadas" :value="t.accounts" :detail="`${pct(t.activated, t.accounts)} ativaram (1º envio a outra pessoa)`" tone="accent" />
            <StatCard label="Clientes pagantes" :value="t.paying" :detail="`${pct(t.paying, t.accounts)} das contas`" tone="success" />
            <StatCard label="Receita" :value="money(t.revenue)" :detail="`${money(t.mrr)} por mês hoje`" />
        </StatGrid>

        <UiFilterBar>
            <UiFilterMenu label="Período" :model-value="filters.period" :options="periods" @update:model-value="(v) => apply({ period: String(v) })" />
            <UiFilterMenu label="Agrupar por" :model-value="filters.dimension" :options="dimensions" @update:model-value="(v) => apply({ dimension: String(v) })" />
        </UiFilterBar>

        <UiDataTable>
            <table v-if="funnel.rows.length" class="ods-table">
                <thead>
                    <tr>
                        <th class="w-full max-w-0">{{ dimensionLabel }}</th>
                        <th class="hidden text-right md:table-cell">Visitas</th>
                        <th class="hidden text-right xl:table-cell">Cadastros iniciados</th>
                        <th class="text-right">Contas</th>
                        <th class="hidden text-right xl:table-cell">Ativação</th>
                        <th class="hidden text-right xl:table-cell">1º concluído</th>
                        <th class="text-right">Pagantes</th>
                        <th class="hidden text-right md:table-cell">Receita</th>
                        <th class="hidden text-right xl:table-cell">Receita mensal</th>
                        <th class="hidden text-right xl:table-cell">Gasto</th>
                        <th class="hidden text-right xl:table-cell">Custo por cliente</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="r in [...funnel.rows, funnel.totals]" :key="r.key" :class="{ 'font-semibold': r === funnel.totals }">
                        <td class="w-full max-w-0">
                            <p v-tooltip.truncated="r.key" class="truncate">{{ r.key }}</p>
                            <p class="text-xs text-ink-700 md:hidden">{{ r.visits.toLocaleString('pt-BR') }} visitas · {{ money(r.revenue) }}</p>
                        </td>
                        <td class="hidden text-right md:table-cell">{{ r.visits.toLocaleString('pt-BR') }}</td>
                        <td class="hidden text-right xl:table-cell">{{ r.signups }}</td>
                        <td class="text-right">{{ r.accounts }}</td>
                        <td class="hidden text-right xl:table-cell">{{ r.activated }}</td>
                        <td class="hidden text-right xl:table-cell">{{ r.completed }}</td>
                        <td class="text-right">{{ r.paying }}</td>
                        <td class="hidden text-right whitespace-nowrap md:table-cell">{{ money(r.revenue) }}</td>
                        <td class="hidden text-right whitespace-nowrap xl:table-cell">{{ money(r.mrr) }}</td>
                        <td class="hidden text-right whitespace-nowrap xl:table-cell">{{ r.spend === null ? '—' : money(r.spend) }}</td>
                        <td class="hidden text-right whitespace-nowrap xl:table-cell">{{ r.cac === null ? '—' : money(r.cac) }}</td>
                    </tr>
                </tbody>
            </table>
            <UiEmptyState v-else title="Nada no período" description="Ainda não há visitas medidas nem contas criadas neste período.">
                <template #icon><Megaphone :size="28" /></template>
            </UiEmptyState>
        </UiDataTable>

        <div class="mt-8 grid grid-cols-1 gap-6 xl:grid-cols-2">
            <UiCard title="Gasto com anúncios" description="Por mês e fonte (o mesmo texto do utm_source). Com o agrupamento por fonte, dá o custo por conta e por cliente.">
                <form id="spend-form" class="grid grid-cols-1 gap-4 sm:grid-cols-3" @submit.prevent="saveSpend">
                    <UiInput id="spend-month" v-model="spendForm.month" label="Mês" type="month" required :error="spendForm.errors.month" />
                    <UiInput id="spend-source" v-model="spendForm.source" label="Fonte" required placeholder="google" :error="spendForm.errors.source" />
                    <UiInput id="spend-value" v-model="spendForm.value" label="Valor (R$)" type="number" min="0" step="0.01" required help="Zero apaga." :error="spendForm.errors.value" />
                </form>
                <dl v-if="spend.length" class="mt-5 space-y-3 text-sm">
                    <div v-for="m in spend" :key="m.month">
                        <dt class="font-medium capitalize">{{ monthLabel(m.month) }}</dt>
                        <dd class="text-ink-700">
                            <span v-for="(s, i) in m.sources" :key="s.source">{{ i ? ' · ' : '' }}{{ s.source }} {{ money(s.value) }}</span>
                        </dd>
                    </div>
                </dl>
                <template #footer><UiButton type="submit" form="spend-form" variant="primary" :loading="spendForm.processing">Salvar gasto</UiButton></template>
            </UiCard>

            <UiCard title="Conversões para as plataformas de anúncio" description="Tudo desligado até publicar a Política de privacidade 2.11 (docs/legal/privacidade-2.11.md).">
                <UiSwitch
                    :model-value="conversions.click_ids"
                    :disabled="togglingIds"
                    label="Guardar os identificadores de clique"
                    description="gclid, gbraid e wbraid (Google), fbclid (Meta) e msclkid (Microsoft) na origem dos cadastros. Desligado, eles seguem no endereço, mas não são guardados."
                    @update:model-value="toggleClickIds"
                />
                <ul class="mt-5 space-y-3 text-sm">
                    <li v-for="d in conversions.destinations" :key="d.key" class="flex flex-wrap items-center justify-between gap-x-4 gap-y-1">
                        <span class="min-w-[12rem] flex-1">
                            <b class="font-medium">{{ DESTINATION[d.key] ?? d.key }}</b> · {{ d.enabled ? 'ligada' : 'desligada' }}
                            <span class="block text-xs text-ink-700">{{ countsLabel(d.counts) }}</span>
                        </span>
                        <UiButton v-if="d.key !== 'meta'" size="sm" :href="route('superadmin.origin.feed', d.key)" external><Download :size="18" />Arquivo</UiButton>
                    </li>
                </ul>
                <p class="mt-4 text-xs text-ink-700">Credenciais e nomes das conversões em Integrações › Anúncios e conversões.</p>
            </UiCard>

            <UiCard title="Cadastros não concluídos" description="Dos últimos 7 dias (depois disso, os dados do cadastro são apagados).">
                <div v-if="unfinished.length" class="relative overflow-x-auto">
                    <table class="ods-table">
                        <thead><tr><th class="w-full max-w-0">Quem</th><th class="hidden sm:table-cell">Parou em</th><th class="hidden md:table-cell">Quando</th></tr></thead>
                        <tbody>
                            <tr v-for="s in unfinished" :key="s.id">
                                <td class="w-full max-w-0">
                                    <p class="truncate font-medium">{{ s.name ?? s.email }}</p>
                                    <p class="truncate text-xs text-ink-700">{{ s.name ? s.email : '' }}{{ s.name && s.origin ? ' · ' : '' }}{{ s.origin ?? (s.name ? '' : 'sem origem') }}</p>
                                    <p class="text-xs text-ink-700 sm:hidden">Parou em {{ s.step }}</p>
                                    <p v-if="s.created_at" class="text-xs text-ink-700 md:hidden">{{ formatDateTime(s.created_at) }}</p>
                                </td>
                                <td class="hidden whitespace-nowrap sm:table-cell">{{ s.step }}</td>
                                <td class="hidden whitespace-nowrap md:table-cell">{{ s.created_at ? formatDateTime(s.created_at) : '—' }}</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
                <p v-else class="text-sm text-ink-700">Nenhum cadastro parado nos últimos 7 dias.</p>
            </UiCard>
        </div>
    </SuperadminLayout>
</template>
