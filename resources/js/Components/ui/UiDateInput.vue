<script setup lang="ts">
import { computed, nextTick, ref, useAttrs, useId, watch } from 'vue';
import { ArrowDropDown, Calendar, ChevronLeft, ChevronRight } from '@/icons';
import { useAnchoredPopover } from '@/composables/useAnchoredPopover';
import { calendarDay, isoDay, parseDay } from '@/lib/calendar';
import { formatDate, todayISO } from '@/lib/format';
import UiField, { fieldDescription } from './UiField.vue';

/**
 * Campo de data (a caixa do campo do Firebase): digitação no campo de data do navegador (sem o ícone nativo) e o botão
 * de ícone do calendário dentro dela, à direita, que abre no <body> o calendário do Material 3: a grade dos dias (o
 * escolhido em círculo no primary, hoje com o contorno), os botões ‹ › e o botão do período ("dez. de 2026"), que troca
 * os dias pelos anos e, escolhido o ano, pelos meses. Tudo pelo teclado (setas, Home, End, Page Up e Page Down).
 * `v-model` é a data pura AAAA-MM-DD (ou null); `min`/`max` limitam o período e desabilitam o que fica de fora. `label`
 * (obrigatório), `help`, `error` e `required` pela moldura do UiField, ligados ao campo por aria-describedby. `disabled`
 * fecha o calendário e impede a escolha pelo painel.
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
/** A grade à vista: os dias do mês, os 24 anos da página ou os meses do ano. */
const view = ref<'days' | 'years' | 'months'>('days');
const YEARS = 24;
const COLUMNS = 4;
const firstYear = computed(() => Math.floor(year.value / YEARS) * YEARS);
const period = computed(() => ({
    days: `${months[month.value]} de ${year.value}`,
    years: `${Math.max(firstYear.value, 1)} – ${Math.min(firstYear.value + YEARS - 1, 9999)}`,
    months: String(year.value),
})[view.value]);
/** Os botões ‹ ›: um mês, um ano ou os 24 anos da página. */
const pager = computed(() => {
    const step = { days: 1, months: 12, years: 12 * YEARS }[view.value];
    const [previous, next] = { days: ['Mês anterior', 'Próximo mês'], months: ['Ano anterior', 'Próximo ano'], years: ['24 anos anteriores', 'Próximos 24 anos'] }[view.value];
    const outside = (n: number) => view.value === 'years'
        ? !yearAllowed(n < 0 ? firstYear.value - 1 : firstYear.value + YEARS)
        : view.value === 'months' ? !yearAllowed(year.value + Math.sign(n)) : !monthAllowed(year.value, month.value + n);
    return [{ label: previous, icon: ChevronLeft, months: -step, disabled: outside(-step) }, { label: next, icon: ChevronRight, months: step, disabled: outside(step) }];
});
interface Cell { value: number; text: string; name: string; now: boolean; chosen: boolean; active: boolean; disabled: boolean }
const rows = computed<Cell[][]>(() => {
    const chosen = parseDay(model.value ?? '');
    const [thisYear, thisMonth] = today.split('-').map(Number);
    const cells = view.value === 'years'
        ? Array.from({ length: YEARS }, (_, i) => firstYear.value + i).map((y) => ({ value: y, text: y < 1 || y > 9999 ? '' : String(y), name: String(y), now: y === thisYear, chosen: chosen?.getUTCFullYear() === y, active: y === year.value, disabled: !yearAllowed(y) }))
        : months.map((text, m) => ({ value: m, text, name: `${calendarDay(2000, m, 1).toLocaleString('pt-BR', { month: 'long', timeZone: 'UTC' })} de ${year.value}`, now: m === thisMonth - 1 && year.value === thisYear, chosen: chosen?.getUTCFullYear() === year.value && chosen.getUTCMonth() === m, active: m === month.value, disabled: !monthAllowed(year.value, m) }));
    return Array.from({ length: cells.length / COLUMNS }, (_, i) => cells.slice(i * COLUMNS, (i + 1) * COLUMNS));
});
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
async function focusCell() {
    await nextTick();
    panel.value?.querySelector<HTMLButtonElement>('[data-cell][tabindex="0"]')?.focus({ preventScroll: true });
}
async function openCalendar() {
    if (props.disabled) return;
    if (open.value) return dismiss();
    cursor.value = bounded(parseDay(model.value ?? '') ?? parseDay(today)!);
    view.value = 'days';
    await show();
    if (open.value) await focusCell();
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
function yearAllowed(y: number) {
    return y >= 1 && y <= 9999 && (!props.min || isoDay(calendarDay(y, 11, 31)) >= props.min) && (!props.max || isoDay(calendarDay(y, 0, 1)) <= props.max);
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
/** O botão do período: dos dias aos anos e de volta, com o foco já na célula ativa. */
function switchView() {
    view.value = view.value === 'days' ? 'years' : 'days';
    void focusCell();
}
/** Escolhido o ano, os meses dele; escolhido o mês, os dias. */
function choose(value: number) {
    if (view.value === 'years') {
        changeMonth(value, month.value);
        view.value = 'months';
    } else {
        changeMonth(year.value, value);
        view.value = 'days';
    }
    void focusCell();
}
function cellKey(e: KeyboardEvent) {
    const years = view.value === 'years';
    const steps: Record<string, number> = { ArrowLeft: -1, ArrowRight: 1, ArrowUp: -COLUMNS, ArrowDown: COLUMNS, PageUp: years ? -YEARS : -12, PageDown: years ? YEARS : 12 };
    if (!(e.key in steps)) return;
    if (years) changeMonth(year.value + steps[e.key], month.value);
    else changeMonth(year.value, month.value + steps[e.key]);
    e.preventDefault();
    void focusCell();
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
    void focusCell();
}
function panelKey(e: KeyboardEvent) {
    if (e.key === 'Escape') {
        e.preventDefault();
        e.stopPropagation();
        dismiss();
    } else if (e.key === 'Tab') {
        const first = panel.value?.querySelector('button:not(:disabled)');
        if ((e.shiftKey && e.target === first) || (!e.shiftKey && (e.target as HTMLElement).hasAttribute('data-cell'))) {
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
                    <button type="button" class="ods-calendar-period" :aria-label="`${period}: ${view === 'days' ? 'escolher o mês e o ano' : 'voltar aos dias'}`" :aria-expanded="view !== 'days'" @click="switchView">
                        {{ period }}<ArrowDropDown :size="24" aria-hidden="true" />
                    </button>
                    <button v-for="p in pager" :key="p.months" type="button" :aria-label="p.label" :disabled="p.disabled" @click="changeMonth(year, month + p.months)"><component :is="p.icon" :size="24" /></button>
                </div>
                <table v-if="view !== 'days'" role="grid" :aria-label="view === 'years' ? `Anos, ${period}` : `Meses de ${period}`" class="ods-calendar-grid ods-calendar-grid--wide">
                    <tbody><tr v-for="(row, i) in rows" :key="i">
                        <td v-for="c in row" :key="c.value" :aria-selected="c.chosen">
                            <button v-if="c.text" type="button" data-cell :aria-label="c.name" :aria-current="c.now ? 'date' : undefined" :tabindex="c.active ? 0 : -1" :disabled="c.disabled" @keydown="cellKey" @click="choose(c.value)">{{ c.text }}</button>
                        </td>
                    </tr></tbody>
                </table>
                <table v-else role="grid" :aria-label="period" class="ods-calendar-grid">
                    <thead><tr><th v-for="day in weekdays" :key="day" scope="col" :abbr="day">{{ day[0].toUpperCase() }}</th></tr></thead>
                    <tbody><tr v-for="(week, i) in weeks" :key="i">
                        <td v-for="(iso, j) in week" :key="j" :aria-selected="iso ? model === iso : undefined">
                            <button v-if="iso" type="button" data-cell :aria-label="formatDate(iso)" :aria-current="iso === today ? 'date' : undefined"
                                :tabindex="iso === isoDay(cursor) ? 0 : -1" :disabled="!allowed(iso)" @keydown="dayKey" @click="pick(iso)">{{ Number(iso.slice(-2)) }}</button>
                        </td>
                    </tr></tbody>
                </table>
            </div>
        </Teleport>
    </UiField>
</template>
