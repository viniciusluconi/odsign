<script setup lang="ts">
import { computed } from 'vue';
import { Head, router } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import UiCard from '@/Components/ui/UiCard.vue';
import UiSelect from '@/Components/ui/UiSelect.vue';

const props = defineProps<{
    days: number;
    totals: { sent: number; completed: number; in_progress: number; declined: number; voided: number; expired: number; drafts: number; completion_rate: number | null; avg_hours: number | null };
    series: { date: string; sent: number; completed: number }[];
}>();
const max = computed(() => Math.max(1, ...props.series.map((s) => s.sent)));
const cards = computed(() => [
    { label: 'Enviados', value: props.totals.sent },
    { label: 'Concluídos', value: props.totals.completed },
    { label: 'Em curso', value: props.totals.in_progress },
    { label: 'Recusados', value: props.totals.declined },
    { label: 'Anulados', value: props.totals.voided },
    { label: 'Expirados', value: props.totals.expired },
    { label: 'Taxa de conclusão', value: props.totals.completion_rate === null ? '—' : `${props.totals.completion_rate}%` },
    { label: 'Tempo médio até concluir', value: props.totals.avg_hours === null ? '—' : `${props.totals.avg_hours} h` },
]);
const setDays = (d?: string | number | null) => router.get(route('reports.index'), { days: d }, { preserveState: true });
const csv = computed(() => route('envelopes.export', { date: props.days <= 30 ? '30d' : props.days <= 180 ? '6m' : '12m', sender: 'all' }));
</script>

<template>
    <Head title="Relatórios" />
    <AppLayout>
        <div class="mx-auto max-w-6xl px-4 py-6 sm:px-8 sm:py-8">
            <div class="flex flex-wrap items-center justify-between gap-4">
                <h1 class="text-[32px] leading-10 font-normal">Relatórios</h1>
                <div class="flex items-center gap-3">
                    <div class="w-48"><UiSelect :model-value="days" :options="[7, 30, 90, 365].map((d) => ({ value: d, label: `Últimos ${d} dias` }))" aria-label="Período" @update:model-value="setDays" /></div>
                    <a :href="csv" class="inline-flex h-10 items-center rounded-md border border-ink-500 px-4 text-[13px] font-bold tracking-[0.9px] uppercase hover:bg-ink-050">Exportar CSV</a>
                </div>
            </div>
            <div class="mt-6 grid grid-cols-2 gap-3 sm:gap-4 lg:grid-cols-4">
                <div v-for="c in cards" :key="c.label" class="rounded-lg border border-ink-100 bg-white p-5"><p class="text-sm text-ink-700">{{ c.label }}</p><p class="mt-1 text-3xl font-semibold">{{ c.value }}</p></div>
            </div>
            <UiCard title="Utilização de envelopes" class="mt-6">
                <div class="flex h-56 items-end gap-[2px]" role="img" :aria-label="`Envelopes enviados por dia nos últimos ${days} dias`">
                    <div v-for="s in series" :key="s.date" class="group relative flex flex-1 flex-col justify-end" v-tooltip="`${s.date}: ${s.sent} enviados, ${s.completed} concluídos`">
                        <div class="w-full rounded-t-sm bg-accent-100" :style="{ height: `${(s.sent / max) * 100}%` }">
                            <div class="w-full rounded-t-sm bg-accent-600" :style="{ height: s.sent ? `${(s.completed / s.sent) * 100}%` : '0' }" />
                        </div>
                    </div>
                </div>
                <div class="mt-3 flex gap-4 text-xs text-ink-700"><span class="flex items-center gap-1"><span class="h-3 w-3 bg-accent-100" />Enviados</span><span class="flex items-center gap-1"><span class="h-3 w-3 bg-accent-600" />Concluídos</span></div>
            </UiCard>
        </div>
    </AppLayout>
</template>
