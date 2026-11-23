<script setup lang="ts">
import { computed, nextTick, onBeforeUnmount, ref, useAttrs, useId, watch, type Component } from 'vue';
import { anchoredPosition } from '@/composables/useAnchoredPopover';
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
const target = ref<HTMLElement | string>('body');
function place() {
    if (!trigger.value || !list.value) return;
    pos.value = anchoredPosition(trigger.value, list.value, {
        width: props.variant === 'bare' ? undefined : 'trigger', maxHeight: 320,
    });
}

function scrollActive() {
    nextTick(() => list.value?.querySelector<HTMLElement>(`[data-idx="${active.value}"]`)?.scrollIntoView({ block: 'nearest' }));
}

function show() {
    if (props.disabled || open.value) return;
    target.value = trigger.value?.closest<HTMLElement>('[role="dialog"]') ?? 'body';
    pos.value = { visibility: 'hidden' };
    open.value = true;
    nextTick(place);
    const idx = allOptions.value.findIndex((o) => !o.disabled && o.value === (model.value ?? null));
    active.value = idx >= 0 ? idx : allOptions.value.findIndex((o) => !o.disabled);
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
function choose(o: SelectOption | undefined) {
    if (!o || props.disabled || o.disabled) return;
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
watch(() => props.disabled, (disabled) => {
    if (disabled && open.value) hide();
});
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
        'ods-field ods-select-control w-full border bg-surface pl-3 pr-2',
        props.error ? 'border-danger-600' : 'border-control-edge',
        { 'ods-hit ods-field--sm': props.size === 'sm' },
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
            :aria-controls="open ? listId : undefined"
            :aria-activedescendant="open && allOptions[active] && !allOptions[active].disabled ? `${listId}-${active}` : undefined"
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
            <span class="ods-select-arrow"><ChevronDown :size="16" aria-hidden="true" :class="{ 'rotate-180': open }" /></span>
        </button>
        <Teleport :to="target">
            <ul
                v-if="open"
                :id="listId"
                ref="list"
                role="listbox"
                :aria-labelledby="(attrs['aria-labelledby'] as string | undefined)"
                :aria-label="label ?? (attrs['aria-label'] as string | undefined)"
                class="ods-menu ods-choice-menu fixed z-[60] overflow-y-auto p-1"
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
                    class="ods-menu-item"
                    :class="[
                        o.disabled ? 'opacity-40' : 'text-ink-900',
                        i === active && !o.disabled ? 'bg-surface-tint' : '',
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
