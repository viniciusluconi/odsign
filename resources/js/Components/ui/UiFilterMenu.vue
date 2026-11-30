<script setup lang="ts">
import { computed } from 'vue';
import { ChevronDown } from '@/icons';
import UiDropdown, { type MenuItem } from './UiDropdown.vue';

export interface FilterOption {
    value: string | number | null;
    label: string;
    count?: number;
    /** Texto do chip quando a opção está escolhida, se for mais curto que o do menu (ex.: "Canais" para "Todos os canais"). */
    short?: string;
}

/**
 * Filtro das listagens, dentro do UiFilterBar: o rótulo de 12 px em cima e o campo com a escolha atual, que abre o menu
 * de opções (UiDropdown com a marca ✓ e aria-checked). `v-model` é o `value` da opção escolhida (`null` = todas, com o
 * `placeholder`); com `multiple`, a lista dos escolhidos, com "Marcar todos" no topo e "N selecionados" no campo. Cada
 * opção pode ter a contagem (`count`, entre parênteses) e um texto mais curto para o campo (`short`). `pill`: o chip
 * compacto de 32 px, sem rótulo em cima (visões do Chat do Superadmin). O nome do botão para o leitor de tela diz o
 * filtro e a escolha ("Últimos 6 meses, Período").
 */
const props = withDefaults(defineProps<{ label: string; options: FilterOption[]; multiple?: boolean; placeholder?: string; pill?: boolean }>(), {
    multiple: false,
    placeholder: 'Todos',
    pill: false,
});
const model = defineModel<string | number | null | (string | number)[] | undefined>();

const selected = computed(() => (props.multiple ? (Array.isArray(model.value) ? model.value : []) : []));
const current = computed(() => props.options.find((o) => o.value === model.value) ?? null);
const text = computed(() => {
    if (props.multiple && !props.pill) {
        if (!selected.value.length) return props.placeholder;
        if (selected.value.length === 1) return props.options.find((o) => selected.value.includes(o.value as string | number))?.label ?? props.placeholder;
        return `${selected.value.length} selecionados`;
    }
    if (props.multiple) return `${props.label}${selected.value.length ? ` (${selected.value.length})` : ''}`;
    return current.value?.short ?? current.value?.label ?? props.placeholder;
});
const isActive = (o: FilterOption) => (props.multiple ? selected.value.includes(o.value as string | number) : o.value === model.value);
function choose(o: FilterOption) {
    if (!props.multiple) {
        model.value = o.value;
        return;
    }
    const v = o.value as string | number;
    model.value = selected.value.includes(v) ? selected.value.filter((x) => x !== v) : [...selected.value, v];
}
// Nome do botão para o leitor de tela: o filtro e a escolha ("Período: Últimos 6 meses"), não só a escolha, que sozinha
// não diz o que filtra. Começa pelo texto visível (WCAG 2.5.3).
const buttonLabel = computed(() => (text.value.startsWith(props.label) ? text.value : `${text.value}, ${props.label}`));
const items = computed<MenuItem[]>(() => {
    const options = props.options.map((o) => ({ label: `${o.label}${o.count !== undefined ? ` (${o.count})` : ''}`, checked: isActive(o), action: () => choose(o) }));
    if (!props.multiple || !options.length) return options;
    const all = options.every((o) => o.checked);
    return [
        { label: 'Marcar todos', checked: all ? true : options.some((o) => o.checked) ? 'mixed' : false,
          action: () => { model.value = all ? [] : props.options.flatMap((o) => o.value === null ? [] : [o.value]); } },
        { label: '', divider: true }, ...options,
    ];
});
</script>

<template>
    <div :class="pill ? 'inline-flex' : 'ods-filter-field'">
        <span v-if="!pill" class="ods-filter-label">{{ label }}</span>
        <UiDropdown :items="items" :kind="multiple ? 'multiple' : 'single'" :match-width="!pill" align="left" :label="label" class="min-w-0">
            <button type="button" :class="pill ? 'ods-hit inline-flex h-8 items-center gap-1 rounded-full bg-ink-050 pr-2.5 pl-3.5 text-sm hover:bg-ink-100' : 'ods-filter-control'" :aria-label="buttonLabel">
                <span class="truncate">{{ text }}</span><span :class="{ 'ods-filter-chevron': !pill }"><ChevronDown :size="16" aria-hidden="true" /></span>
            </button>
        </UiDropdown>
    </div>
</template>
