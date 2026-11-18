<script setup lang="ts">
import { computed } from 'vue';
import { ChevronDown } from '@/icons';
import UiDropdown from './UiDropdown.vue';

export interface FilterOption {
    value: string | number | null;
    label: string;
    count?: number;
    /** Texto do chip quando a opção está escolhida, se for mais curto que o do menu (ex.: "Canais" para "Todos os canais"). */
    short?: string;
}

/**
 * Filtro das listagens em "chip" com menu; mostra só a opção escolhida, sem prefixo (ex.: "Últimos 6 meses"). `label` vira o
 * nome acessível do menu. `variant="outline"` é o filtro de várias escolhas com borda (ex.: "Situação (2)"); com
 * `multiple`, o v-model é uma lista e cada opção liga/desliga. A opção escolhida leva a marca (✓ em ultramar) e
 * aria-checked no menu. `pill`: chip arredondado e mais baixo, como os filtros da lista de conversas do Atendimento
 * (32 px, com a área de toque de 40). O botão se anuncia com o texto e o filtro ("Últimos 6 meses, Período").
 */
const props = withDefaults(defineProps<{ label: string; options: FilterOption[]; variant?: 'chip' | 'outline'; multiple?: boolean; placeholder?: string; pill?: boolean }>(), {
    variant: 'chip',
    multiple: false,
    placeholder: 'Todos',
    pill: false,
});
const model = defineModel<string | number | null | (string | number)[] | undefined>();

const selected = computed(() => (props.multiple ? (Array.isArray(model.value) ? model.value : []) : []));
const current = computed(() => props.options.find((o) => o.value === model.value) ?? null);
const text = computed(() => {
    if (props.multiple) return `${props.label}${selected.value.length ? ` (${selected.value.length})` : ''}`;
    return props.variant === 'outline' && !current.value ? props.label : (current.value?.short ?? current.value?.label ?? props.placeholder);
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
const items = computed(() => props.options.map((o) => ({ label: `${o.label}${o.count !== undefined ? ` (${o.count})` : ''}`, checked: isActive(o), action: () => choose(o) })));
</script>

<template>
    <UiDropdown :items="items" align="left" :label="label">
        <button
            type="button"
            class="inline-flex items-center gap-1 text-sm whitespace-nowrap"
            :class="[pill ? 'ods-hit h-8 rounded-full pr-2.5 pl-3.5' : 'min-h-(--control-md) rounded-md pr-2 pl-3', variant === 'outline' ? 'border border-control-edge bg-white hover:bg-surface-tint' : 'bg-ink-050 hover:bg-ink-100']"
            :aria-label="buttonLabel"
        >
            {{ text }}<ChevronDown :size="16" aria-hidden="true" />
        </button>
    </UiDropdown>
</template>
