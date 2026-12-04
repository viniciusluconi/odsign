<script setup lang="ts">
import { computed } from 'vue';
import { Head, router, usePage } from '@inertiajs/vue3';
import { Download } from '@/icons';
import AppLayout from '@/Layouts/AppLayout.vue';
import UiCard from '@/Components/ui/UiCard.vue';
import UiButton from '@/Components/ui/UiButton.vue';
import UiPageHeader from '@/Components/ui/UiPageHeader.vue';
import UiFilterBar from '@/Components/ui/UiFilterBar.vue';
import UiFilterMenu from '@/Components/ui/UiFilterMenu.vue';
import StatCard from '@/Components/StatCard.vue';
import { formatDate } from '@/lib/format';

const props = defineProps<{
    days: number;
    totals: { sent: number; completed: number; in_progress: number; declined: number; voided: number; expired: number; drafts: number; completion_rate: number | null; avg_hours: number | null };
    series: { date: string; sent: number; completed: number }[];
}>();
const decimal = (n: number) => n.toLocaleString('pt-BR', { maximumFractionDigits: 1 });
/**
 * Cada cartão de contagem abre a lista de envelopes com o filtro correspondente: a situação, o período mais próximo que
 * cobre o do relatório (a lista não tem 90 dias: abre em 6 meses) e o mesmo recorte de remetente (o administrador vê a
 * conta; os demais, o que enviaram). A taxa e o tempo médio são cálculos, sem lista própria.
 */
const user = usePage().props.auth.user;
const admin = user?.role === 'admin' || !!user?.is_superadmin;
const LIST_DATES: Record<number, string> = { 7: '7d', 30: '30d', 90: '6m', 365: '12m' };
const list = (status: string[]) => route('envelopes.index', { status, date: LIST_DATES[props.days] ?? 'all', sender: admin ? 'all' : 'me' });
/** Os quatro números principais em cima; a divisão por situação embaixo. */
const cards = computed(() => [
    { label: 'Enviados', value: props.totals.sent, href: list(['inprogress', 'completed', 'declined', 'voided', 'expired']) },
    { label: 'Concluídos', value: props.totals.completed, href: list(['completed']) },
    { label: 'Taxa de conclusão', value: props.totals.completion_rate === null ? '—' : `${props.totals.completion_rate}%` },
    { label: 'Tempo médio até concluir', value: props.totals.avg_hours === null ? '—' : `${decimal(props.totals.avg_hours)} h` },
    { label: 'Em curso', value: props.totals.in_progress, href: list(['inprogress']) },
    { label: 'Recusados', value: props.totals.declined, href: list(['declined']) },
    { label: 'Anulados', value: props.totals.voided, href: list(['voided']) },
    { label: 'Expirados', value: props.totals.expired, href: list(['expired']) },
]);
const periods = [7, 30, 90, 365].map((d) => ({ value: d, label: `Últimos ${d} dias` }));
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
const plural = (n: number, one: string, many: string) => `${n} ${n === 1 ? one : many}`;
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
            <UiFilterBar class="mt-6">
                <UiFilterMenu label="Período" :model-value="days" :options="periods" @update:model-value="setDays" />
            </UiFilterBar>

            <div class="mt-4 grid grid-cols-2 gap-3 sm:gap-4 md:grid-cols-4">
                <StatCard v-for="c in cards" :key="c.label" :label="c.label" :value="c.value" :href="c.href" />
            </div>

            <UiCard title="Utilização de envelopes" class="mt-6">
                <template #actions>
                    <div class="flex gap-4 text-xs text-on-surface-variant">
                        <span class="flex items-center gap-1.5"><span class="h-3 w-3 rounded-sm bg-accent-300" aria-hidden="true" />Enviados</span>
                        <span class="flex items-center gap-1.5"><span class="h-3 w-3 rounded-sm bg-accent-600" aria-hidden="true" />Concluídos</span>
                    </div>
                </template>
                <div class="relative">
                    <!-- Cada coluna ocupa a altura toda (a área da dica); a barra de enviados sobe da base e os concluídos ficam dentro dela, também a partir da base. -->
                    <div class="flex h-56 items-stretch gap-0.5 border-b border-outline-variant" role="img" :aria-label="chartLabel">
                        <div v-for="b in bars" :key="b.from" class="flex min-w-0 flex-1 flex-col justify-end" v-tooltip="barTip(b)">
                            <div class="mx-auto flex w-full max-w-10 flex-col justify-end overflow-hidden rounded-t-sm bg-accent-300" :style="{ height: `${(b.sent / max) * 100}%` }">
                                <div class="w-full bg-accent-600" :style="{ height: b.sent ? `${(b.completed / b.sent) * 100}%` : '0' }" />
                            </div>
                        </div>
                    </div>
                    <p v-if="!totals.sent" class="absolute inset-x-0 top-1/2 -translate-y-1/2 text-center text-sm text-on-surface-variant">Nenhum envelope enviado no período.</p>
                </div>
                <div v-if="bars.length" class="mt-2 flex justify-between gap-4 text-xs text-on-surface-variant tabular-nums">
                    <span>{{ formatDate(bars[0].from) }}</span>
                    <span>{{ formatDate(bars[bars.length - 1].to) }}</span>
                </div>
            </UiCard>
        </div>
    </AppLayout>
</template>
