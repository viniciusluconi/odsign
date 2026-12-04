<script setup lang="ts">
import { ref, type Component } from 'vue';
import { Check } from '@/icons';

export interface SegmentedOption {
    value: string;
    label: string;
    icon?: Component;
    /** Vantagem curta em verde depois do rótulo (ex.: "−20%" no Anual). */
    hint?: string | null;
}

/**
 * Botões segmentados do Material 3 (uma escolha entre poucas opções lado a lado): pílula por fora com o contorno e as
 * divisórias, a escolhida no contêiner do primary com o `check`. `md` 40 px na largura toda (ex.: receber o código por SMS
 * ou WhatsApp; Anual · Mensal em Plano e cobrança e no pagamento), `sm` compacto de 32 px em 12 px (ex.: Padrão ·
 * Incluída · Não incluída de cada funcionalidade do plano). É um radiogroup completo: só a opção escolhida entra no Tab e
 * as setas (← → ↑ ↓, Home e End) trocam a escolha, como num grupo de rádios. Dê o nome por `label` ou `labelledby`. Nos
 * dois tamanhos, a área de toque de 40 px (ods-hit) sem mudar o desenho.
 */
const props = withDefaults(defineProps<{ options: SegmentedOption[]; size?: 'sm' | 'md'; label?: string; labelledby?: string }>(), { size: 'md', label: undefined, labelledby: undefined });
const model = defineModel<string>();
const buttons = ref<HTMLButtonElement[]>([]);

function move(e: KeyboardEvent, i: number) {
    const n = props.options.length;
    const next = { ArrowRight: i + 1, ArrowDown: i + 1, ArrowLeft: i - 1, ArrowUp: i - 1, Home: 0, End: n - 1 }[e.key];
    if (next === undefined) return;
    e.preventDefault();
    const j = (next + n) % n;
    model.value = props.options[j].value;
    buttons.value[j]?.focus();
}
</script>

<template>
    <div class="ods-segmented" :class="{ 'ods-segmented--sm': size === 'sm' }" role="radiogroup" :aria-label="label" :aria-labelledby="labelledby">
        <button
            v-for="(o, i) in options"
            :key="o.value"
            ref="buttons"
            type="button"
            role="radio"
            class="ods-hit"
            :aria-checked="model === o.value"
            :tabindex="model === o.value || (!options.some((x) => x.value === model) && i === 0) ? 0 : -1"
            @click="model = o.value"
            @keydown="move($event, i)"
        >
            <Check v-if="model === o.value" :size="size === 'sm' ? 16 : 18" aria-hidden="true" /><component :is="o.icon" v-else-if="o.icon" :size="18" aria-hidden="true" />{{ o.label }}<span v-if="o.hint" class="ods-segmented-hint">{{ o.hint }}</span>
        </button>
    </div>
</template>
