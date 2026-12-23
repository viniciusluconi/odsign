<script setup lang="ts">
import { computed } from 'vue';
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { AlarmClock, BadgePercent, Ban, BarChart3, CircleCheck, CircleX, Clock, Download, Hourglass, Send } from '@/icons';
import AppLayout from '@/Layouts/AppLayout.vue';
import UiButton from '@/Components/ui/UiButton.vue';
import UiPageHeader from '@/Components/ui/UiPageHeader.vue';
import UiFilterBar from '@/Components/ui/UiFilterBar.vue';
import UiFilterMenu from '@/Components/ui/UiFilterMenu.vue';
import { formatDate } from '@/lib/format';

const props = defineProps<{
    days: number;
    totals: { sent: number; completed: number; in_progress: number; declined: number; voided: number; expired: number; drafts: number; completion_rate: number | null; avg_hours: number | null };
    series: { date: string; sent: number; completed: number }[];
}>();
const decimal = (n: number) => n.toLocaleString('pt-BR', { maximumFractionDigits: 1 });
const count = (n: number) => n.toLocaleString('pt-BR');
/**
 * Cada cartão de contagem abre a lista de envelopes com o filtro correspondente: a situação, o período mais próximo que
 * cobre o do relatório (a lista não tem 90 dias: abre em 6 meses) e o mesmo recorte de remetente (o administrador vê a
 * conta; os demais, o que enviaram). A taxa e o tempo médio são cálculos, sem lista própria.
 */
const user = usePage().props.auth.user;
const admin = user?.role === 'admin' || !!user?.is_superadmin;
const LIST_DATES: Record<number, string> = { 7: '7d', 30: '30d', 90: '6m', 365: '12m' };
const list = (status: string[]) => route('envelopes.index', { status, date: LIST_DATES[props.days] ?? 'all', sender: admin ? 'all' : 'me' });
/**
 * Os quatro números principais em cima; a divisão por situação embaixo. Desde 12/12/2026 em blocos no primary a 10%,
 * alinhados à esquerda: o ícone de 28 no primary, sem fundo, na linha do número, e o nome embaixo.
 */
const cards = computed(() => [
    { label: 'Enviados', icon: Send, value: count(props.totals.sent), href: list(['inprogress', 'completed', 'declined', 'voided', 'expired']) },
    { label: 'Concluídos', icon: CircleCheck, value: count(props.totals.completed), href: list(['completed']) },
    { label: 'Taxa de conclusão', icon: BadgePercent, value: props.totals.completion_rate === null ? '—' : `${props.totals.completion_rate}%` },
    { label: 'Tempo médio até concluir', icon: Clock, value: props.totals.avg_hours === null ? '—' : `${decimal(props.totals.avg_hours)} h` },
    { label: 'Em curso', icon: Hourglass, value: count(props.totals.in_progress), href: list(['inprogress']) },
    { label: 'Recusados', icon: CircleX, value: count(props.totals.declined), href: list(['declined']) },
    { label: 'Anulados', icon: Ban, value: count(props.totals.voided), href: list(['voided']) },
    { label: 'Expirados', icon: AlarmClock, value: count(props.totals.expired), href: list(['expired']) },
]);
const periods = [7, 30, 90, 365].map((d) => ({ value: d, label: `Últimos ${d} dias` }));
const periodLabel = computed(() => `últimos ${props.days} dias`);
const setDays = (d?: string | number | null | (string | number)[]) => router.get(route('reports.index'), { days: d }, { preserveState: true });
// Exatamente os envelopes contados na tela (o mesmo período e o mesmo recorte de remetente).
const csv = computed(() => route('reports.export', { days: props.days }));

/**
 * Barras do gráfico: um dia por barra até 30 dias; em 90 dias, uma semana por barra; em 365, 30 dias por barra (as
 * barras de um dia ficavam finas demais e, no celular, não cabiam). Os grupos contam do dia de hoje para trás.
 */
const step = computed(() => (props.days <= 31 ? 1 : props.days <= 90 ? 7 : 30));
const bars = computed(() => {
    const out: { from: string; to: string; sent: number; completed: number }[] = [];
    for (let end = props.series.length; end > 0; end -= step.value) {
        const chunk = props.series.slice(Math.max(0, end - step.value), end);
        out.unshift({ from: chunk[0].date, to: chunk[chunk.length - 1].date, sent: chunk.reduce((s, d) => s + d.sent, 0), completed: chunk.reduce((s, d) => s + d.completed, 0) });
    }
    return out;
});
const max = computed(() => Math.max(1, ...bars.value.map((b) => b.sent)));
const plural = (n: number, one: string, many: string) => `${count(n)} ${n === 1 ? one : many}`;
const barTip = (b: { from: string; to: string; sent: number; completed: number }) =>
    `${b.from === b.to ? formatDate(b.from) : `${formatDate(b.from)} a ${formatDate(b.to)}`}: ${plural(b.sent, 'enviado', 'enviados')}, ${plural(b.completed, 'concluído', 'concluídos')}`;
const chartLabel = computed(() => `Envelopes enviados e concluídos nos últimos ${props.days} dias: ${plural(props.totals.sent, 'enviado', 'enviados')}, ${plural(props.totals.completed, 'concluído', 'concluídos')}`);
</script>

<template>
    <Head title="Relatórios" />
    <AppLayout>
        <div class="ods-page">
            <!-- Mesmo arranjo das listas: título e exportação no cabeçalho, o período na linha de filtros. -->
            <UiPageHeader title="Relatórios">
                <UiButton variant="secondary" external :href="csv"><Download :size="18" />Exportar CSV</UiButton>
            </UiPageHeader>
            <UiFilterBar>
                <UiFilterMenu label="Período" :default-value="30" :model-value="days" :options="periods" @update:model-value="setDays" />
            </UiFilterBar>

            <div class="ods-feature-numbers mt-4">
                <component :is="c.href ? Link : 'div'" v-for="c in cards" :key="c.label" :href="c.href" class="ods-feature-card">
                    <span class="ods-feature-card-icon" aria-hidden="true"><component :is="c.icon" :size="20" /></span>
                    <div class="ods-feature-card-body">
                        <p class="ods-feature-card-value">{{ c.value }}</p>
                        <p class="ods-feature-card-text">{{ c.label }}</p>
                    </div>
                </component>
            </div>

            <!-- Cartão de métricas do console do Firebase: título "Envelopes | Utilização", legenda à direita, os totais do
                 período como números grandes e o gráfico ao lado, com os valores do eixo e as datas das pontas. -->
            <section class="ods-panel ods-metric-panel mt-6" aria-labelledby="uso-envelopes">
                <header class="ods-metric-panel-head">
                    <span class="ods-metric-panel-icon" aria-hidden="true"><BarChart3 :size="20" /></span>
                    <h2 id="uso-envelopes" class="ods-metric-panel-title">
                        <span class="ods-metric-panel-section">Envelopes</span><span class="ods-metric-panel-sep" aria-hidden="true">|</span>Utilização
                    </h2>
                    <p class="ods-metric-legend">
                        <span><span class="ods-metric-legend-swatch bg-accent-300" aria-hidden="true" />Enviados</span>
                        <span><span class="ods-metric-legend-swatch bg-accent-600" aria-hidden="true" />Concluídos</span>
                    </p>
                </header>
                <div class="ods-metric-panel-body">
                    <div class="ods-metric-figures">
                        <div>
                            <p class="ods-metric-figure-label">Enviados <span class="ods-metric-figure-note">({{ periodLabel }})</span></p>
                            <p class="ods-metric-value">{{ count(totals.sent) }}</p>
                        </div>
                        <div>
                            <p class="ods-metric-figure-label">Concluídos <span class="ods-metric-figure-note">({{ periodLabel }})</span></p>
                            <p class="ods-metric-value">{{ count(totals.completed) }}</p>
                        </div>
                    </div>
                    <div class="ods-metric-chart">
                        <div class="ods-metric-chart-axis" aria-hidden="true">
                            <span>{{ decimal(max) }}</span><span>{{ decimal(max / 2) }}</span><span>0</span>
                        </div>
                        <div class="ods-metric-chart-plot">
                            <div class="ods-metric-chart-grid" aria-hidden="true"><span /><span /><span /></div>
                            <!-- Cada coluna ocupa a altura toda (a área da dica); a barra de enviados sobe da base e os concluídos ficam dentro dela, também a partir da base. -->
                            <div class="relative flex h-full items-stretch gap-0.5" role="img" :aria-label="chartLabel">
                                <div v-for="b in bars" :key="b.from" class="flex min-w-0 flex-1 flex-col justify-end" v-tooltip="barTip(b)">
                                    <div class="mx-auto flex w-full max-w-10 flex-col justify-end overflow-hidden rounded-t-sm bg-accent-300" :style="{ height: `${(b.sent / max) * 100}%` }">
                                        <div class="w-full bg-accent-600" :style="{ height: b.sent ? `${(b.completed / b.sent) * 100}%` : '0' }" />
                                    </div>
                                </div>
                            </div>
                            <p v-if="!totals.sent" class="absolute inset-x-0 top-1/2 -translate-y-1/2 text-center text-sm text-on-surface-variant">Nenhum envelope enviado no período.</p>
                        </div>
                        <div v-if="bars.length" class="ods-metric-chart-dates">
                            <span>{{ formatDate(bars[0].from) }}</span>
                            <span>{{ formatDate(bars[bars.length - 1].to) }}</span>
                        </div>
                    </div>
                </div>
            </section>
        </div>
    </AppLayout>
</template>
