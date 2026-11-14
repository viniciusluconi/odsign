<script setup lang="ts">
import { computed } from 'vue';

/** Barra de consumo valor/limite (limite nulo = ilimitado). */
const props = defineProps<{ label: string; value: number; max: number | null; unit?: string }>();
const pct = computed(() => (props.max ? Math.min(100, Math.round((props.value / props.max) * 100)) : 0));
</script>

<template>
    <div class="rounded-lg border border-ink-100 bg-white px-5 py-4">
        <div class="flex items-baseline justify-between gap-2">
            <p class="text-sm text-ink-700">{{ label }}</p>
            <p class="text-xs text-ink-500">{{ max === null ? 'ilimitado' : `${pct}%` }}</p>
        </div>
        <p class="mt-1 font-display text-2xl font-semibold tabular-nums">
            {{ value }}<span class="text-base font-normal text-ink-500"> / {{ max ?? '∞' }}{{ unit ? ` ${unit}` : '' }}</span>
        </p>
        <div class="mt-2 h-1.5 overflow-hidden rounded-full bg-ink-100">
            <div class="h-full rounded-full transition-all" :class="pct >= 90 ? 'bg-danger-600' : pct >= 70 ? 'bg-warning-600' : 'bg-accent-600'" :style="{ width: `${max === null ? 0 : pct}%` }" />
        </div>
    </div>
</template>
