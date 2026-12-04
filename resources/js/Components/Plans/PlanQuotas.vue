<script setup lang="ts">
import { computed } from 'vue';
import type { PlanQuota } from './plans';
import { planIcon } from './planIcons';

/**
 * Limites do cartão do plano (Plano e cobrança, como no site): os números em destaque e, na caixa de destaque, o que é
 * ilimitado no plano (hoje usuários e WhatsApp em todos).
 */
const props = defineProps<{ quotas: PlanQuota[] }>();
const limited = computed(() => props.quotas.filter((q) => !q.unlimited));
const unlimited = computed(() => props.quotas.filter((q) => q.unlimited));
</script>

<template>
    <div>
        <ul v-if="limited.length" class="space-y-0.5">
            <li v-for="q in limited" :key="q.key" class="flex flex-wrap items-baseline gap-x-1.5">
                <span class="text-lg font-semibold tabular-nums">{{ q.value }}</span><span class="text-sm text-on-surface-variant">{{ q.text }}</span>
            </li>
        </ul>
        <ul v-if="unlimited.length" class="grid gap-2 rounded-lg bg-primary-container px-3 py-2.5 text-sm font-semibold" :class="{ 'mt-3': limited.length }">
            <li v-for="q in unlimited" :key="q.key" class="flex items-center gap-2"><component :is="planIcon(q.key)" :size="18" class="shrink-0 text-accent-600" />{{ q.text }}</li>
        </ul>
    </div>
</template>
