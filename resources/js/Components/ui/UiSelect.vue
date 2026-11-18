<script setup lang="ts">
import { computed, nextTick, onBeforeUnmount, ref, useAttrs, useId, watch, type Component } from 'vue';
import { ChevronDown } from '@/icons';
import UiField, { fieldDescription } from './UiField.vue';

export interface SelectOption {
    value: string | number | null;
    label: string;
    disabled?: boolean;
    /** Ícone (@/icons) à esquerda do rótulo, na lista e no campo. */
    icon?: Component;
}

/**
 * Seleção de uma opção (combobox com lista própria, no lugar do <select> nativo): rótulo, ajuda e erro pelo UiField,
 * teclado completo (↑ ↓ Home End, Enter, Esc, digitar a primeira letra), lista no <body> sem ser cortada por tabelas.
 * `placeholder` vira a opção vazia (null). `size="sm"` nos filtros e na paginação; `variant="bare"` sem borda, embutido
 * (chips, campos sobre o PDF). Opção com `icon` mostra o ícone na lista e no campo. Sem `label`, passe `aria-label`.
 */
defineOptions({ inheritAttrs: false });
const props = withDefaults(
    defineProps<{
        label?: string;
        error?: string | null;
        help?: string;
        required?: boolean;
        id?: string;
        size?: 'sm' | 'md';
        options: SelectOption[];
        placeholder?: string;
        disabled?: boolean;
        /** "bare" remove borda/fundo para uso embutido (ex.: chips, campos sobre o PDF). */
        variant?: 'default' | 'bare';
        triggerClass?: string;
    }>(),
    { size: 'md', variant: 'default' },
);
const model = defineModel<string | number | null>();
const emit = defineEmits<{ change: [value: string | number | null] }>();

const attrs = useAttrs();
const rootAttrs = computed(() => ({ class: attrs.class, style: attrs.style }));
const triggerAttrs = computed(() => {
    const rest: Record<string, unknown> = { ...attrs };
    delete rest.class;
    delete rest.style;
    return rest;
});

const uid = useId();
const triggerId = computed(() => props.id ?? `sel-${uid}`);
const listId = computed(() => `${triggerId.value}-list`);
const describedBy = computed(() => fieldDescription(triggerId.value, props.error, props.help, attrs['aria-describedby']));

const allOptions = computed<SelectOption[]>(() => (props.placeholder ? [{ value: null, label: props.placeholder }, ...props.options] : props.options));
const current = computed(() => props.options.find((o) => o.value === model.value) ?? null);
const display = computed(() => current.value?.label ?? props.placeholder ?? '');
const isPlaceholder = computed(() => !current.value);

const open = ref(false);
const active = ref(-1);
const trigger = ref<HTMLButtonElement | null>(null);
const list = ref<HTMLUListElement | null>(null);
const pos = ref<Record<string, string>>({});
const MARGIN = 8;

function place() {
    const el = trigger.value;
    if (!el) return;
    const r = el.getBoundingClientRect();
    const spaceBelow = window.innerHeight - r.bottom;
    const spaceAbove = r.top;
    const up = spaceBelow < 240 && spaceAbove > spaceBelow;
    const maxH = Math.max(120, Math.min(320, (up ? spaceAbove : spaceBelow) - 12));
    const vw = document.documentElement.clientWidth;
    // Dentro da tela (celular de 390 px): nunca mais larga que ela, e a lista que passaria da borda direita volta para a
    // esquerda depois de medida (`fit`).
    pos.value = {
        left: `${Math.max(MARGIN, Math.min(r.left, vw - r.width - MARGIN))}px`,
        minWidth: `${Math.min(r.width, vw - 2 * MARGIN)}px`,
        maxWidth: `${vw - 2 * MARGIN}px`,
        maxHeight: `${maxH}px`,
        ...(up ? { bottom: `${window.innerHeight - r.top + 4}px` } : { top: `${r.bottom + 4}px` }),
    };
    nextTick(fit);
}
function fit() {
    const el = list.value;
    if (!el) return;
    const vw = document.documentElement.clientWidth;
    const { left, width } = el.getBoundingClientRect();
    if (left + width > vw - MARGIN) pos.value = { ...pos.value, left: `${Math.max(MARGIN, vw - width - MARGIN)}px` };
}

function scrollActive() {
    nextTick(() => list.value?.querySelector<HTMLElement>(`[data-idx="${active.value}"]`)?.scrollIntoView({ block: 'nearest' }));
}

function show() {
    if (props.disabled || open.value) return;
    place();
    open.value = true;
    const idx = allOptions.value.findIndex((o) => o.value === (model.value ?? null));
    active.value = idx >= 0 ? idx : firstEnabled(0, 1);
    scrollActive();
}
function hide(focus = false) {
    open.value = false;
    if (focus) trigger.value?.focus();
}
function toggle() {
    if (open.value) hide();
    else show();
}
function choose(o: SelectOption) {
    if (o.disabled) return;
    hide(true);
    if (o.value !== model.value) {
        model.value = o.value;
        emit('change', o.value);
    }
}
function firstEnabled(from: number, step: 1 | -1): number {
    const opts = allOptions.value;
    for (let i = from; i >= 0 && i < opts.length; i += step) if (!opts[i].disabled) return i;
    return active.value;
}

let typed = '';
let typedTimer: ReturnType<typeof setTimeout> | undefined;
function typeAhead(ch: string) {
    typed += ch.toLowerCase();
    clearTimeout(typedTimer);
    typedTimer = setTimeout(() => (typed = ''), 600);
    const idx = allOptions.value.findIndex((o) => !o.disabled && o.label.toLowerCase().startsWith(typed));
    if (idx < 0) return;
    if (open.value) {
        active.value = idx;
        scrollActive();
    } else choose(allOptions.value[idx]);
}

function onKey(e: KeyboardEvent) {
    if (props.disabled) return;
    const last = allOptions.value.length - 1;
    switch (e.key) {
        case 'ArrowDown':
        case 'ArrowUp':
            e.preventDefault();
            if (!open.value) return show();
            active.value = e.key === 'ArrowDown' ? firstEnabled(active.value + 1, 1) : firstEnabled(active.value - 1, -1);
            scrollActive();
            return;
        case 'Home':
        case 'End':
            if (!open.value) return;
            e.preventDefault();
            active.value = e.key === 'Home' ? firstEnabled(0, 1) : firstEnabled(last, -1);
            scrollActive();
            return;
        case 'Enter':
        case ' ':
            e.preventDefault();
            if (open.value && active.value >= 0) choose(allOptions.value[active.value]);
            else show();
            return;
        case 'Escape':
            if (open.value) {
                e.preventDefault();
                e.stopPropagation();
                hide(true);
            }
            return;
        case 'Tab':
            hide();
            return;
        default:
            if (e.key.length === 1 && !e.ctrlKey && !e.metaKey && !e.altKey) typeAhead(e.key);
    }
}

function onDocDown(e: MouseEvent) {
    const t = e.target as Node;
    if (trigger.value?.contains(t) || list.value?.contains(t)) return;
    hide();
}
function onScroll(e: Event) {
    if (list.value && list.value.contains(e.target as Node)) return;
    place();
}
watch(open, (v) => {
    if (v) {
        document.addEventListener('mousedown', onDocDown);
        window.addEventListener('scroll', onScroll, true);
        window.addEventListener('resize', place);
    } else {
        document.removeEventListener('mousedown', onDocDown);
        window.removeEventListener('scroll', onScroll, true);
        window.removeEventListener('resize', place);
    }
});
onBeforeUnmount(() => {
    open.value = false;
    clearTimeout(typedTimer);
    document.removeEventListener('mousedown', onDocDown);
    window.removeEventListener('scroll', onScroll, true);
    window.removeEventListener('resize', place);
});

// Campo compacto (sm ou bare, texto de 14 px): ícone 18 e chevron 16; no tamanho padrão (16 px), os dois com 20.
const compact = computed(() => props.size === 'sm' || props.variant === 'bare');
const triggerClasses = computed(() => {
    if (props.triggerClass) return props.triggerClass;
    if (props.variant === 'bare') return 'w-full rounded-sm bg-transparent text-sm';
    return [
        'w-full rounded-md border bg-white pl-3 pr-2',
        props.error ? 'border-danger-600' : 'border-ink-500',
        // sm: 32 px com a área de toque de 40 (ods-hit, app.css).
        props.size === 'sm' ? 'ods-hit h-8 text-sm' : 'h-10',
    ];
});
</script>

<template>
    <UiField :label="label" :error="error" :help="help" :required="required" :for="triggerId" v-bind="rootAttrs">
        <button
            :id="triggerId"
            ref="trigger"
            type="button"
            role="combobox"
            aria-haspopup="listbox"
            :aria-expanded="open"
            :aria-controls="listId"
            :aria-activedescendant="open && active >= 0 ? `${listId}-${active}` : undefined"
            :aria-invalid="error ? true : undefined"
            :aria-required="required || undefined"
            :disabled="disabled"
            v-bind="triggerAttrs"
            :aria-describedby="describedBy"
            class="flex min-w-0 items-center gap-2 text-left text-ink-900 disabled:opacity-50"
            :class="triggerClasses"
            @click="toggle"
            @keydown="onKey"
        >
            <component :is="current.icon" v-if="current?.icon" :size="compact ? 18 : 20" aria-hidden="true" class="shrink-0" />
            <span class="min-w-0 flex-1 truncate" :class="{ 'text-ink-700': isPlaceholder }">{{ display }}</span>
            <ChevronDown :size="compact ? 16 : 20" aria-hidden="true" class="shrink-0 transition-transform" :class="{ 'rotate-180': open }" />
        </button>
        <Teleport to="body">
            <ul
                v-if="open"
                :id="listId"
                ref="list"
                role="listbox"
                :aria-label="label ?? (attrs['aria-label'] as string | undefined)"
                class="fixed z-[60] overflow-y-auto rounded-sm border border-ink-100 bg-white py-1 shadow-menu"
                :style="pos"
            >
                <li
                    v-for="(o, i) in allOptions"
                    :id="`${listId}-${i}`"
                    :key="String(o.value)"
                    :data-idx="i"
                    role="option"
                    :aria-selected="o.value === (model ?? null)"
                    :aria-disabled="o.disabled || undefined"
                    class="flex items-center gap-2 px-4 py-2 text-left text-sm sm:whitespace-nowrap"
                    :class="[
                        o.disabled ? 'opacity-40' : 'text-ink-900',
                        i === active && !o.disabled ? 'bg-ink-050' : '',
                        o.value === (model ?? null) ? 'font-medium text-accent-600' : '',
                    ]"
                    @mouseenter="!o.disabled && (active = i)"
                    @mousedown.prevent
                    @click="choose(o)"
                >
                    <component :is="o.icon" v-if="o.icon" :size="18" aria-hidden="true" class="shrink-0" />
                    {{ o.label }}
                </li>
            </ul>
        </Teleport>
    </UiField>
</template>
