<script setup lang="ts">
import { Check, Minus } from '@/icons';
import UiBadge from '@/Components/ui/UiBadge.vue';
import UiTableScroll from '@/Components/ui/UiTableScroll.vue';
import type { PlanComparison } from './plans';

/**
 * Comparativo dos planos (Plano e cobrança, como no site): só o que muda de um plano para outro, com o plano atual
 * marcado. Rola de lado dentro da caixa no celular, com a coluna dos recursos parada à esquerda.
 */
defineProps<{ plans: { key: string; name: string; badge: string | null; current: boolean }[]; comparison: PlanComparison }>();
</script>

<template>
    <UiTableScroll label="Comparativo dos planos">
        <table class="ods-table min-w-[640px]">
            <caption class="sr-only">Comparativo do que muda entre os planos</caption>
            <thead>
                <tr>
                    <th scope="col" class="sticky left-0 z-[1] w-[34%] bg-surface"><span class="sr-only">Recurso</span></th>
                    <th v-for="p in plans" :key="p.key" scope="col" class="text-center whitespace-normal" :class="{ 'bg-primary-container': p.badge }">
                        <span class="block text-sm font-semibold text-on-surface">{{ p.name }}</span>
                        <UiBadge v-if="p.current" tone="success" class="mt-1">Seu plano</UiBadge>
                    </th>
                </tr>
            </thead>
            <tbody v-for="(rows, group) in comparison" :key="group">
                <tr>
                    <th scope="colgroup" :colspan="plans.length + 1" class="bg-surface-container-high text-sm font-semibold text-on-surface-variant">
                        <span class="sticky left-4 inline-block sm:left-6">{{ group }}</span>
                    </th>
                </tr>
                <tr v-for="row in rows" :key="row.label">
                    <th scope="row" class="sticky left-0 z-[1] bg-surface font-normal whitespace-normal">
                        <span class="block text-sm font-medium text-on-surface">{{ row.label }}</span>
                        <span v-if="row.help" class="block text-xs text-on-surface-variant">{{ row.help }}</span>
                    </th>
                    <td v-for="(v, i) in row.values" :key="i" class="text-center" :class="{ 'bg-primary-container/40': plans[i]?.badge }">
                        <template v-if="v === true"><Check :size="20" class="mx-auto text-accent-600" /><span class="sr-only">Incluído</span></template>
                        <template v-else-if="v === false"><Minus :size="20" class="mx-auto text-on-surface-variant" /><span class="sr-only">Não incluído</span></template>
                        <span v-else-if="v === 'Ilimitado'" class="font-semibold text-accent-600">Ilimitado</span>
                        <span v-else class="font-medium">{{ v }}</span>
                    </td>
                </tr>
            </tbody>
        </table>
    </UiTableScroll>
</template>
