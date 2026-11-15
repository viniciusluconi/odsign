<script setup lang="ts">
import { computed } from 'vue';

/**
 * Barra de consumo valor/limite. Limite nulo = ilimitado e 0 = não incluído (as duas sem barra cheia nem "x / y").
 * Números no formato brasileiro (o armazenamento chega fracionado: "0,3 MB"). Rótulo numa linha só, com a dica do
 * texto inteiro quando cortado, para os cartões de uma mesma linha ficarem alinhados.
 */
const props = defineProps<{ label: string; value: number; max: number | null; unit?: string }>();
const pct = computed(() => (props.max ? Math.min(100, Math.round((props.value / props.max) * 100)) : 0));
const num = (v: number) => v.toLocaleString('pt-BR', { maximumFractionDigits: 1 });
const note = computed(() => (props.max === null ? 'Ilimitado' : props.max === 0 ? 'Não incluído' : `${pct.value}% usado`));
</script>

<template>
    <div class="rounded-lg border border-ink-100 bg-white px-4 py-3 sm:px-5 sm:py-4">
        <!-- Rótulo em até duas linhas (em 2 colunas no celular, "WhatsApp neste mês" não cabe numa só). -->
        <p v-tooltip.truncated="label" class="line-clamp-2 min-h-10 text-sm text-ink-700 sm:min-h-0">{{ label }}</p>
        <p class="mt-1 truncate font-display text-2xl font-semibold tabular-nums">
            {{ num(value) }}<span v-if="max" class="text-base font-medium text-ink-500"> / {{ num(max) }}</span><span v-if="unit" class="text-base font-medium text-ink-500"> {{ unit }}</span>
        </p>
        <div class="mt-2 h-1.5 overflow-hidden rounded-full" :class="max ? 'bg-ink-100' : 'bg-ink-050'">
            <div class="h-full rounded-full transition-all" :class="pct >= 90 ? 'bg-danger-600' : pct >= 70 ? 'bg-warning-600' : 'bg-accent-600'" :style="{ width: `${pct}%` }" />
        </div>
        <p class="mt-1.5 text-xs" :class="pct >= 90 ? 'text-danger-600' : 'text-ink-500'">{{ note }}</p>
    </div>
</template>
