<script setup lang="ts">
import { computed } from 'vue';

/**
 * Ícone da IA (Preencher com IA, 12/12/2026): a faísca de quatro pontas em branco num quadrado arredondado em degradê do
 * ultramar ao azul da informação, com a aurora girando atrás, o brilho passando por cima, a faísca grande pulsando e as
 * duas pequenas piscando. Só cores da paleta, em matiz azul (nunca lilás). `active` acelera tudo (hover do cartão ou
 * lendo). Com o movimento reduzido, fica parado.
 */
const props = withDefaults(defineProps<{ size?: number; active?: boolean }>(), { size: 40, active: false });

/** Faísca de quatro pontas com os lados curvos para dentro, centrada em (cx, cy) com raio r. */
function star(cx: number, cy: number, r: number): string {
    const k = r * 0.16;
    return [
        `M${cx} ${cy - r}`,
        `Q${cx + k} ${cy - k} ${cx + r} ${cy}`,
        `Q${cx + k} ${cy + k} ${cx} ${cy + r}`,
        `Q${cx - k} ${cy + k} ${cx - r} ${cy}`,
        `Q${cx - k} ${cy - k} ${cx} ${cy - r}Z`,
    ].join(' ');
}
const paths = { main: star(10.5, 13.5, 7.5), small: star(18, 5.8, 3), tiny: star(18.6, 18.6, 1.8) };
const style = computed(() => ({ '--ai-size': `${props.size}px` }));
</script>

<template>
    <span class="ods-ai-spark" :class="{ 'ods-ai-spark--active': active }" :style="style" aria-hidden="true">
        <span class="ods-ai-spark-aurora" />
        <span class="ods-ai-spark-core">
            <svg viewBox="0 0 24 24" class="ods-ai-spark-svg">
                <path class="ods-ai-spark-main" :d="paths.main" />
                <path class="ods-ai-spark-small" :d="paths.small" />
                <path class="ods-ai-spark-tiny" :d="paths.tiny" />
            </svg>
        </span>
    </span>
</template>
