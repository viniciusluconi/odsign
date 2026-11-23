<script setup lang="ts">
import { ref, type Component } from 'vue';

export interface SegmentedOption {
    value: string;
    label: string;
    icon?: Component;
    /** Vantagem curta em verde depois do rótulo (ex.: "−20%" no Anual). */
    hint?: string | null;
}

/**
 * Controle segmentado (uma escolha entre poucas opções lado a lado, no fundo névoa-cinza com a escolhida em branco):
 * `md` 36 px na largura toda (ex.: receber o código por SMS ou WhatsApp; Anual · Mensal em Plano e cobrança e no
 * pagamento), `sm` compacto em 12 px (ex.: Padrão · Incluída · Não incluída de cada funcionalidade do plano). É um
 * radiogroup completo: só a opção escolhida entra no Tab e as setas (← → ↑ ↓, Home e End) trocam a escolha, como num grupo
 * de rádios. Dê o nome por `label` ou `labelledby`. Nos dois tamanhos, a área de toque de 40 px (ods-hit) sem mudar o desenho.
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
    <div class="flex border border-panel-edge bg-workspace p-0.5" :class="size === 'sm' ? 'shrink-0 rounded-sm' : 'rounded-md'" role="radiogroup" :aria-label="label" :aria-labelledby="labelledby">
        <button
            v-for="(o, i) in options"
            :key="o.value"
            ref="buttons"
            type="button"
            role="radio"
            :aria-checked="model === o.value"
            :tabindex="model === o.value || (!options.some((x) => x.value === model) && i === 0) ? 0 : -1"
            :class="[
                size === 'sm' ? 'ods-hit rounded-sm px-2.5 py-1 text-xs' : 'ods-hit flex h-9 flex-1 items-center justify-center gap-2 rounded-md px-3 text-sm',
                model === o.value ? ['bg-surface font-semibold text-accent-600', size === 'md' ? 'shadow-sm' : ''] : 'text-ink-700 hover:text-ink-900',
            ]"
            @click="model = o.value"
            @keydown="move($event, i)"
        >
            <component :is="o.icon" v-if="o.icon" :size="18" />{{ o.label }}<span v-if="o.hint" class="text-xs font-semibold text-success-ink" :class="{ 'ml-1': size === 'sm' }">{{ o.hint }}</span>
        </button>
    </div>
</template>
