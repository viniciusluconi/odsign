<script setup lang="ts">
import { computed } from 'vue';
import UiProgress from '@/Components/ui/UiProgress.vue';
import { usageTone } from '@/lib/tones';

/**
 * Barra de consumo valor/limite. Limite nulo = ilimitado e 0 = não incluído (as duas sem barra cheia nem "x / y").
 * Números no formato brasileiro (o armazenamento chega fracionado: "0,3 MB"). Rótulo numa linha só, com a dica do
 * texto inteiro quando cortado, para os cartões de uma mesma linha ficarem alinhados. A barra é o UiProgress, na cor do
 * usageTone (70% aviso, 90% perigo).
 */
const props = defineProps<{ label: string; value: number; max: number | null; unit?: string }>();
const pct = computed(() => (props.max ? Math.min(100, Math.round((props.value / props.max) * 100)) : 0));
const num = (v: number) => v.toLocaleString('pt-BR', { maximumFractionDigits: 1 });
const note = computed(() => (props.max === null ? 'Ilimitado' : props.max === 0 ? 'Não incluído' : `${pct.value}% usado`));
</script>

<template>
    <div class="ods-panel px-4 py-3 sm:px-6 sm:py-4">
        <!-- Rótulo em até duas linhas (em 2 colunas no celular, "WhatsApp neste mês" não cabe numa só). -->
        <p v-tooltip.truncated="label" class="line-clamp-2 min-h-10 text-sm text-on-surface-variant sm:min-h-0">{{ label }}</p>
        <p class="mt-1 truncate text-2xl font-semibold tabular-nums">
            {{ num(value) }}<span v-if="max" class="text-base font-medium text-on-surface-variant"> / {{ num(max) }}</span><span v-if="unit" class="text-base font-medium text-on-surface-variant"> {{ unit }}</span>
        </p>
        <UiProgress class="mt-2" :value="max ? pct : null" :tone="usageTone(pct)" />
        <p class="mt-1.5 text-xs" :class="pct >= 90 ? 'text-danger-600' : 'text-on-surface-variant'">{{ note }}</p>
    </div>
</template>
