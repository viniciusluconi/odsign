<script setup lang="ts">
import { computed, nextTick, ref, useId } from 'vue';
import { ArrowDropDown, Calendar } from '@/icons';
import { useAnchoredPopover } from '@/composables/useAnchoredPopover';
import { calendarDay, isoDay, parseDay } from '@/lib/calendar';
import { formatDate, todayISO } from '@/lib/format';
import UiDateInput from '@/Components/ui/UiDateInput.vue';
import UiRadio from '@/Components/ui/UiRadio.vue';

/**
 * Período da última alteração (lista de envelopes): o chip de filtro com o ícone do calendário ("Período: Últimos 6
 * meses", ou as datas do período personalizado), que abre as opções em duas colunas e as duas datas. `fallback` é o período
 * da lista sem escolha, que deixa o chip neutro. Na janela Mais filtros, a caixa do campo com o rótulo em cima.
 */
export interface EnvelopePeriod { date: string; from: string; to: string }
const props = defineProps<{ fallback: string; error?: string }>();
const model = defineModel<EnvelopePeriod>({ required: true });
const presets = [
    { value: '7d', label: 'Últimos 7 dias' }, { value: '15d', label: 'Últimos 15 dias' }, { value: '30d', label: 'Últimos 30 dias' },
    { value: '24h', label: 'Últimas 24 horas' }, { value: '6m', label: 'Últimos 6 meses' }, { value: '12m', label: 'Últimos 12 meses' },
    { value: 'all', label: 'Qualquer data' }, { value: 'custom', label: 'Personalizado' },
];
const effective = computed(() => model.value.date || props.fallback);
const range = computed(() => {
    if (effective.value === 'custom') return model.value;
    if (effective.value === 'all') return { from: '', to: '' };
    const to = todayISO();
    const d = parseDay(to)!;
    const amount = parseInt(effective.value, 10);
    const y = d.getUTCFullYear(), m = d.getUTCMonth(), day = d.getUTCDate();
    const start = effective.value.endsWith('m')
        ? calendarDay(y, m - amount, Math.min(day, calendarDay(y, m - amount + 1, 0).getUTCDate()))
        : calendarDay(y, m, day - (effective.value === '24h' ? 1 : amount));
    return { from: isoDay(start), to };
});
const label = computed(() => effective.value === 'custom' && range.value.from && range.value.to
    ? `${formatDate(range.value.from)} – ${formatDate(range.value.to)}`
    : presets.find((p) => p.value === effective.value)?.label ?? 'Escolher período');
const uid = useId();
const trigger = ref<HTMLButtonElement | null>(null);
const panel = ref<HTMLElement | null>(null);
const { open, target, position, show, close } = useAnchoredPopover(trigger, panel, () => ({ width: Math.max(404, trigger.value?.offsetWidth ?? 0), gap: 4 }));
async function toggle() {
    if (open.value) return close(true);
    await show();
    await nextTick();
    panel.value?.querySelector<HTMLInputElement>('input[type="radio"]:checked')?.focus({ preventScroll: true });
}
function preset(value: string | number | null | undefined) {
    if (!value) return;
    model.value = value === 'custom' ? { date: 'custom', from: range.value.from, to: range.value.to } : { date: String(value), from: '', to: '' };
}
function date(side: 'from' | 'to', value: string | null | undefined) {
    model.value = { date: 'custom', from: range.value.from, to: range.value.to, [side]: value ?? '' };
}
function onTab(e: KeyboardEvent) {
    const inputs = panel.value?.querySelectorAll<HTMLElement>('input[type="radio"]:checked, input[type="date"], .ods-date-field button');
    if (!inputs?.length) return;
    if (e.target === inputs[e.shiftKey ? 0 : inputs.length - 1]) {
        e.preventDefault();
        e.stopPropagation();
        close(true);
    }
}
</script>

<template>
    <div class="ods-filter-field ods-period-field">
        <span class="ods-filter-label">Período</span>
        <button ref="trigger" type="button" class="ods-filter-control ods-hit ods-period-trigger" :data-active="effective !== fallback ? 'true' : undefined" aria-haspopup="dialog" :aria-expanded="open" :aria-controls="open ? uid : undefined"
            :aria-label="`Período: ${label}`" :aria-invalid="error ? true : undefined" :aria-describedby="error ? `${uid}-error` : undefined" @click="toggle" @keydown.down.prevent="toggle">
            <Calendar :size="18" aria-hidden="true" /><span class="min-w-0 flex-1 truncate"><span class="ods-filter-name">Período: </span>{{ label }}</span><span class="ods-filter-chevron"><ArrowDropDown :size="18" aria-hidden="true" /></span>
        </button>
        <span v-if="error" :id="`${uid}-error`" class="ods-error">{{ error }}</span>
        <Teleport :to="target">
            <div v-if="open" :id="uid" ref="panel" class="ods-menu ods-period-options" role="dialog" aria-label="Período da última alteração" :style="position"
                @keydown.esc.stop.prevent="close(true)" @keydown.tab="onTab">
                <UiRadio :model-value="effective" :name="uid" :options="presets" aria-label="Períodos" grid @update:model-value="preset" />
                <div class="ods-range-dates">
                    <UiDateInput label="A partir de" :model-value="range.from" :max="range.to || undefined" @update:model-value="date('from', $event)" />
                    <UiDateInput label="Até" :model-value="range.to" :min="range.from || undefined" @update:model-value="date('to', $event)" />
                </div>
                <p v-if="error" class="ods-error" role="status">{{ error }}</p>
            </div>
        </Teleport>
    </div>
</template>
