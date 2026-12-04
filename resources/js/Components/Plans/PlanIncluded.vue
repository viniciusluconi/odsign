<script setup lang="ts">
import { Check } from '@/icons';
import UiIconAvatar from '@/Components/ui/UiIconAvatar.vue';
import type { PlanIncluded } from './plans';
import { planIcon } from './planIcons';

/**
 * "Incluído em todos os planos" (Plano e cobrança, como no site): os destaques (ilimitados em todos) e as listas. Só o
 * conteúdo: o cartão, com o título e a abertura (recolhido por padrão), fica em Pages/Settings/Plan.vue.
 */
defineProps<{ included: PlanIncluded }>();
</script>

<template>
    <div>
        <ul v-if="included.highlights.length" class="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-3">
            <li v-for="h in included.highlights" :key="h.label" class="flex gap-3 rounded-lg bg-primary-container p-3">
                <UiIconAvatar :icon="planIcon(h.key)" tone="accent" class="bg-surface!" />
                <div class="min-w-0">
                    <p class="text-sm font-semibold">{{ h.label }}</p>
                    <p v-if="h.help" class="text-xs text-on-surface-variant">{{ h.help }}</p>
                </div>
            </li>
        </ul>
        <div v-if="Object.keys(included.groups).length" class="grid grid-cols-1 gap-x-8 gap-y-5 sm:grid-cols-2 lg:grid-cols-3" :class="{ 'mt-5': included.highlights.length }">
            <section v-for="(items, group) in included.groups" :key="group" :aria-label="String(group)">
                <h4 class="border-b border-outline-variant pb-2 text-sm font-semibold text-on-surface-variant">{{ group }}</h4>
                <ul class="mt-3 space-y-2.5 text-sm">
                    <li v-for="i in items" :key="i.label" class="flex gap-2">
                        <Check :size="18" class="shrink-0 text-accent-600" />
                        <div class="min-w-0">
                            <p class="font-medium">{{ i.label }}</p>
                            <p v-if="i.help" class="text-xs text-on-surface-variant">{{ i.help }}</p>
                        </div>
                    </li>
                </ul>
            </section>
        </div>
    </div>
</template>
