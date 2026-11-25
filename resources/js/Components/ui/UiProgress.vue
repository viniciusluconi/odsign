<script setup lang="ts">
import { computed } from 'vue';
import { TONE_DOT } from '@/lib/tones';

/**
 * Barra fina de progresso ou de consumo, no lugar da barra escrita à mão: trilho em linha (ink-100) e o preenchimento na
 * cor do `tone` (accent, o padrão; success, warning, danger). `value` de 0 a 100 (fora disso, cortado); `null` é "sem
 * medida" (ilimitado, não incluído): o trilho fica mais claro, sem preenchimento. `size`: sm 4 px (situação do envelope),
 * md 6 px (consumo nos cartões e no Atendimento, o padrão) e lg 8 px (envio em massa em andamento). No consumo
 * valor/limite, a cor vem do `usageTone` (lib/tones.ts). `label`: a barra vira um progressbar com o valor para o leitor de
 * tela ("Enviando"); sem ele, ela é decorativa (aria-hidden), porque o número já está escrito ao lado.
 */
const props = withDefaults(defineProps<{ value: number | null; tone?: 'accent' | 'success' | 'warning' | 'danger'; size?: 'sm' | 'md' | 'lg'; label?: string }>(), {
    tone: 'accent',
    size: 'md',
    label: undefined,
});
const pct = computed(() => (props.value === null ? 0 : Math.min(100, Math.max(0, Math.round(props.value)))));
</script>

<template>
    <div
        class="overflow-hidden rounded-full"
        :class="[{ sm: 'h-1', md: 'h-1.5', lg: 'h-2' }[size], value === null ? 'bg-ink-050' : 'bg-ink-100']"
        :role="label ? 'progressbar' : undefined"
        :aria-label="label"
        :aria-valuenow="label && value !== null ? pct : undefined"
        :aria-valuemin="label ? 0 : undefined"
        :aria-valuemax="label ? 100 : undefined"
        :aria-hidden="label ? undefined : 'true'"
    >
        <div v-if="pct > 0" class="h-full rounded-full transition-[width] duration-500" :class="TONE_DOT[tone]" :style="{ width: `${pct}%` }" />
    </div>
</template>
