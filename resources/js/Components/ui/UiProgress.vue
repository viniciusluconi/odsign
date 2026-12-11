<script setup lang="ts">
import { computed } from 'vue';

/**
 * Indicador linear do Material 3 de progresso ou de consumo: 4 px (lg, 6 px), pontas arredondadas, o trilho no tom claro
 * da cor e a barra na cor do `tone` (accent, o primary, é o padrão; success, warning, danger). `value` de 0 a 100 (fora
 * disso, cortado); `null` é "sem medida" (ilimitado, não incluído): o trilho neutro, sem barra. `size` sm e md (4 px,
 * situação do envelope e consumo nos cartões) e lg (6 px, envio em massa em andamento). No consumo valor/limite, a cor
 * vem do `usageTone` (lib/tones.ts). `label`: a barra vira um progressbar com o valor para o leitor de tela
 * ("Enviando"); sem ele, ela é decorativa (aria-hidden), porque o número já está escrito ao lado. `indeterminate`: o
 * modo contínuo do M3, sem medida (o trecho da barra corre pelo trilho enquanto algo carrega; parado com o movimento
 * reduzido), e o `value` não conta.
 */
const props = withDefaults(defineProps<{ value?: number | null; tone?: 'accent' | 'success' | 'warning' | 'danger'; size?: 'sm' | 'md' | 'lg'; label?: string; indeterminate?: boolean }>(), {
    value: null,
    tone: 'accent',
    size: 'md',
    label: undefined,
    indeterminate: false,
});
const pct = computed(() => (props.value === null ? 0 : Math.min(100, Math.max(0, Math.round(props.value)))));
</script>

<template>
    <div
        class="ods-progress"
        :class="{ 'ods-progress--lg': size === 'lg', 'ods-progress--indeterminate': indeterminate }"
        :data-tone="tone"
        :data-empty="value === null && !indeterminate ? 'true' : undefined"
        :role="label ? 'progressbar' : undefined"
        :aria-label="label"
        :aria-valuenow="label && value !== null && !indeterminate ? pct : undefined"
        :aria-valuemin="label ? 0 : undefined"
        :aria-valuemax="label ? 100 : undefined"
        :aria-hidden="label ? undefined : 'true'"
    >
        <span v-if="indeterminate" />
        <span v-else-if="pct > 0" :style="{ width: `${pct}%` }" />
    </div>
</template>
