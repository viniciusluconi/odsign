<script setup lang="ts">
import { computed, nextTick, ref, useAttrs, useId, watch } from 'vue';
import { ArrowDropDown, Calendar, ChevronLeft, ChevronRight } from '@/icons';
import { useAnchoredPopover } from '@/composables/useAnchoredPopover';
import { calendarDay, isoDay, parseDay } from '@/lib/calendar';
import { formatDate, todayISO } from '@/lib/format';
import UiField, { fieldDescription } from './UiField.vue';

/**
 * Campo de data (a caixa do campo do Firebase): digitação no campo de data do navegador (sem o ícone nativo) e o botão
 * de ícone do calendário dentro dela, à direita, que abre um painel no <body> com mês e ano e a grade dos dias
 * (o dia escolhido em círculo no primary), navegável pelo teclado. `v-model` é a data pura AAAA-MM-DD (ou null); `min`/`max` limitam o período e
 * desabilitam os dias de fora. `label` (obrigatório), `help`, `error` e `required` pela moldura do UiField, ligados ao
 * campo por aria-describedby. `disabled` fecha o calendário e impede a escolha pelo painel.
 */
defineOptions({ inheritAttrs: false });
const props = defineProps<{ id?: string; label: string; min?: string; max?: string; required?: boolean; disabled?: boolean; error?: string | null; help?: string }>();
const model = defineModel<string | null>();
const attrs = useAttrs();
const uid = useId();
const id = computed(() => props.id ?? `data-${uid}`);
const group = ref<HTMLElement | null>(null);
const toggle = ref<HTMLButtonElement | null>(null);
const panel = ref<HTMLElement | null>(null);
const { open, target, position, show, close } = useAnchoredPopover(group, panel, () => ({ width: 350, gap: 4 }));
const today = todayISO();
const cursor = ref(parseDay(today)!);
const months = Array.from({ length: 12 }, (_, i) => calendarDay(2000, i, 1).toLocaleString('pt-BR', { month: 'short', timeZone: 'UTC' }));
const weekdays = ['domingo', 'segunda-feira', 'terça-feira', 'quarta-feira', 'quinta-feira', 'sexta-feira', 'sábado'];
const year = computed(() => cursor.value.getUTCFullYear());
const month = computed(() => cursor.value.getUTCMonth());
const weeks = computed(() => {
    const start = calendarDay(year.value, month.value, 1).getUTCDay();
    const length = calendarDay(year.value, month.value + 1, 0).getUTCDate();
    return Array.from({ length: Math.ceil((start + length) / 7) }, (_, row) =>
        Array.from({ length: 7 }, (_, col) => {
            const d = row * 7 + col - start + 1;
            return d > 0 && d <= length ? isoDay(calendarDay(year.value, month.value, d)) : '';
        }),
    );
});

function allowed(iso: string) {
    return (!props.min || iso >= props.min) && (!props.max || iso <= props.max);
}
function bounded(date: Date) {
    const iso = isoDay(date);
    if (props.min && iso < props.min) return parseDay(props.min) ?? date;
    if (props.max && iso > props.max) return parseDay(props.max) ?? date;
    return date;
}
async function focusDay() {
    await nextTick();
    panel.value?.querySelector<HTMLButtonElement>('[data-day][tabindex="0"]')?.focus({ preventScroll: true });
}
async function openCalendar() {
    if (props.disabled) return;
    if (open.value) return dismiss();
    cursor.value = bounded(parseDay(model.value ?? '') ?? parseDay(today)!);
    await show();
    if (open.value) await focusDay();
}
function dismiss() {
    close();
    toggle.value?.focus({ preventScroll: true });
}
watch(() => props.disabled, (disabled) => {
    if (disabled && open.value) close();
});
function pick(iso: string) {
    if (props.disabled || !allowed(iso)) return;
    model.value = iso;
    dismiss();
}
function monthAllowed(y: number, m: number) {
    const first = calendarDay(y, m, 1);
    const last = calendarDay(y, m + 1, 0);
    return first.getUTCFullYear() >= 1 && last.getUTCFullYear() <= 9999
        && (!props.min || isoDay(last) >= props.min) && (!props.max || isoDay(first) <= props.max);
}
function changeMonth(y: number, m: number) {
    const first = calendarDay(y, m, 1);
    if (first.getUTCFullYear() < 1 || first.getUTCFullYear() > 9999) return;
    const last = calendarDay(y, m + 1, 0).getUTCDate();
    cursor.value = bounded(calendarDay(y, m, Math.min(cursor.value.getUTCDate(), last)));
}
function changeYear(e: Event) {
    const input = e.target as HTMLInputElement;
    const y = input.valueAsNumber;
    if (Number.isInteger(y) && y >= 1 && y <= 9999) changeMonth(y, month.value);
    input.value = String(year.value);
}
function dayKey(e: KeyboardEvent) {
    const day = cursor.value;
    const offsets: Record<string, number> = { ArrowLeft: -1, ArrowRight: 1, ArrowUp: -7, ArrowDown: 7, Home: -day.getUTCDay(), End: 6 - day.getUTCDay() };
    if (e.key in offsets) {
        const date = calendarDay(year.value, month.value, day.getUTCDate() + offsets[e.key]);
        if (date.getUTCFullYear() >= 1 && date.getUTCFullYear() <= 9999) cursor.value = bounded(date);
    } else if (e.key === 'PageUp' || e.key === 'PageDown') {
        const step = e.key === 'PageUp' ? -1 : 1;
        changeMonth(year.value, month.value + step * (e.shiftKey ? 12 : 1));
    } else return;
    e.preventDefault();
    void focusDay();
}
function panelKey(e: KeyboardEvent) {
    if (e.key === 'Escape') {
        e.preventDefault();
        e.stopPropagation();
        dismiss();
    } else if (e.key === 'Tab') {
        const first = panel.value?.querySelector('button:not(:disabled), select, input');
        if ((e.shiftKey && e.target === first) || (!e.shiftKey && (e.target as HTMLElement).hasAttribute('data-day'))) {
            e.preventDefault();
            e.stopPropagation();
            dismiss();
        }
    }
}
</script>

<template>
    <UiField :for="id" :label="label" :required="required" :error="error" :help="help" :class="$attrs.class">
        <div ref="group" class="ods-date-field" :data-open="open" :data-invalid="!!error">
            <input :id="id" v-model="model" v-bind="{ ...attrs, class: undefined }" type="date" :min="min" :max="max" :required="required" :disabled="disabled"
                :aria-invalid="error ? true : undefined" :aria-describedby="fieldDescription(id, error, help, attrs['aria-describedby'])" @keydown.alt.down.prevent="openCalendar" />
            <button ref="toggle" type="button" :aria-label="`Abrir calendário de ${label}`" :aria-controls="open ? `${uid}-cal` : undefined" aria-haspopup="dialog" :aria-expanded="open" :disabled="disabled" @click="openCalendar">
                <Calendar :size="20" aria-hidden="true" />
            </button>
        </div>
        <Teleport :to="target">
            <div v-if="open" :id="`${uid}-cal`" ref="panel" role="dialog" :aria-label="`Calendário de ${label}`" class="ods-menu ods-calendar" :style="position" @keydown="panelKey">
                <div class="ods-calendar-nav">
                    <div>
                        <button type="button" aria-label="Mês anterior" :disabled="!monthAllowed(year, month - 1)" @click="changeMonth(year, month - 1)"><ChevronLeft :size="20" /></button>
                        <label><select :value="month" aria-label="Mês" @change="changeMonth(year, Number(($event.target as HTMLSelectElement).value))">
                            <option v-for="(name, i) in months" :key="name" :value="i" :disabled="!monthAllowed(year, i)">{{ name }}</option>
                        </select><ArrowDropDown :size="20" aria-hidden="true" /></label>
                        <button type="button" aria-label="Próximo mês" :disabled="!monthAllowed(year, month + 1)" @click="changeMonth(year, month + 1)"><ChevronRight :size="20" /></button>
                    </div>
                    <div>
                        <button type="button" aria-label="Ano anterior" :disabled="!monthAllowed(year - 1, month)" @click="changeMonth(year - 1, month)"><ChevronLeft :size="20" /></button>
                        <input type="number" min="1" max="9999" aria-label="Ano" :value="year" @change="changeYear" />
                        <button type="button" aria-label="Próximo ano" :disabled="!monthAllowed(year + 1, month)" @click="changeMonth(year + 1, month)"><ChevronRight :size="20" /></button>
                    </div>
                </div>
                <table role="grid" :aria-label="`${months[month]} ${year}`" class="ods-calendar-grid">
                    <thead><tr><th v-for="day in weekdays" :key="day" scope="col" :abbr="day">{{ day[0].toUpperCase() }}</th></tr></thead>
                    <tbody><tr v-for="(week, i) in weeks" :key="i">
                        <td v-for="(iso, j) in week" :key="j" :aria-selected="iso ? model === iso : undefined">
                            <button v-if="iso" type="button" data-day :aria-label="formatDate(iso)" :aria-current="iso === today ? 'date' : undefined"
                                :tabindex="iso === isoDay(cursor) ? 0 : -1" :disabled="!allowed(iso)" @keydown="dayKey" @click="pick(iso)">{{ Number(iso.slice(-2)) }}</button>
                        </td>
                    </tr></tbody>
                </table>
            </div>
        </Teleport>
    </UiField>
</template>
