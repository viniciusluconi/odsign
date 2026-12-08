<script setup lang="ts">
import { computed } from 'vue';
import { ArrowDropDown } from '@/icons';
import UiDropdown, { type MenuItem } from './UiDropdown.vue';

export interface FilterOption {
    value: string | number | null;
    label: string;
    count?: number;
    /** Texto do chip quando a opção está escolhida, se for mais curto que o do menu (ex.: "Canais" para "Todos os canais"). */
    short?: string;
}

/**
 * Filtro das listagens, dentro do UiFilterBar: o chip de filtro do Material 3 (32 px, raio 8, contorno em outline-variant)
 * com o nome do filtro, a escolha atual e a seta ("Situação: Todas"), que abre o menu de opções (UiDropdown). `v-model` é o
 * `value` da opção escolhida (`null` = todas, com o `placeholder`); com `multiple`, a lista dos escolhidos, com "Marcar
 * todos" no topo e "N selecionados" no chip. Com um filtro ligado, o chip fica no contêiner do primary; `defaultValue` é a
 * opção que não filtra (a da lista recém-aberta, como "Últimos 6 meses"), que o deixa neutro. Cada opção pode ter a
 * contagem (`count`, entre parênteses) e um texto mais curto para o chip (`short`). Dentro de um formulário
 * (`.ods-advanced-fields`, a janela Mais filtros), o nome vira o rótulo em cima e o chip, a caixa do campo.
 */
const props = withDefaults(defineProps<{ label: string; options: FilterOption[]; multiple?: boolean; placeholder?: string; defaultValue?: string | number | null }>(), {
    multiple: false,
    placeholder: 'Todos',
    defaultValue: null,
});
const model = defineModel<string | number | null | (string | number)[] | undefined>();

const selected = computed(() => (props.multiple ? (Array.isArray(model.value) ? model.value : []) : []));
const current = computed(() => props.options.find((o) => o.value === model.value) ?? null);
const text = computed(() => {
    if (props.multiple) {
        if (!selected.value.length) return props.placeholder;
        if (selected.value.length === 1) return props.options.find((o) => selected.value.includes(o.value as string | number))?.label ?? props.placeholder;
        return `${selected.value.length} selecionados`;
    }
    return current.value?.short ?? current.value?.label ?? props.placeholder;
});
/** Há um filtro ligado (algo além de "todos" e do padrão da lista): o chip fica no contêiner do primary. */
const filtered = computed(() => (props.multiple ? selected.value.length > 0 : ![null, undefined, '', props.defaultValue].includes(model.value as string | number | null | undefined)));
const isActive = (o: FilterOption) => (props.multiple ? selected.value.includes(o.value as string | number) : o.value === model.value);
function choose(o: FilterOption) {
    if (!props.multiple) {
        model.value = o.value;
        return;
    }
    const v = o.value as string | number;
    model.value = selected.value.includes(v) ? selected.value.filter((x) => x !== v) : [...selected.value, v];
}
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
    <div class="ods-filter-field">
        <span class="ods-filter-label">{{ label }}</span>
        <UiDropdown :items="items" :kind="multiple ? 'multiple' : 'single'" match-width align="left" :label="label" class="min-w-0">
            <button type="button" class="ods-filter-control ods-hit" :data-active="filtered ? 'true' : undefined" :aria-label="`${label}: ${text}`">
                <span class="truncate"><span class="ods-filter-name">{{ label }}: </span>{{ text }}</span><span class="ods-filter-chevron"><ArrowDropDown :size="18" aria-hidden="true" /></span>
            </button>
        </UiDropdown>
    </div>
</template>
