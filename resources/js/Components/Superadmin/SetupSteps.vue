<script setup lang="ts">
import { computed } from 'vue';
import { CircleCheck, CircleDashed } from '@/icons';
import UiCard from '@/Components/ui/UiCard.vue';

export interface SetupStep {
    title: string;
    text: string;
    done: boolean;
}

/**
 * "Primeiros passos" de um canal do Superadmin (Visão geral do WhatsApp e do SMS): os passos numerados, cada um com o
 * ícone de situação (feito em verde preenchido; pendente vazado em ink-500), o título e uma frase, e a ação do passo que
 * falta ao lado (slot `action`, com `step` e `index`; UiButton size="sm"). Some sozinho quando todos estão feitos.
 */
const props = withDefaults(defineProps<{ steps: SetupStep[]; title?: string }>(), { title: 'Primeiros passos' });
defineSlots<{ action?: (p: { step: SetupStep; index: number }) => unknown }>();
const pending = computed(() => props.steps.some((s) => !s.done));
</script>

<template>
    <UiCard v-if="pending" :title="title">
        <ol class="divide-y divide-outline-variant">
            <li v-for="(s, i) in steps" :key="i" class="flex flex-wrap items-center gap-x-3 gap-y-2 py-3 first:pt-0 last:pb-0">
                <component :is="s.done ? CircleCheck : CircleDashed" :size="20" class="shrink-0" :class="s.done ? 'text-success-600' : 'text-on-surface-variant'" aria-hidden="true" />
                <div class="min-w-[12rem] flex-1">
                    <p class="text-sm font-medium">{{ i + 1 }}. {{ s.title }}<span class="sr-only"> ({{ s.done ? 'feito' : 'pendente' }})</span></p>
                    <p class="text-xs text-on-surface-variant">{{ s.text }}</p>
                </div>
                <slot v-if="!s.done" name="action" :step="s" :index="i" />
            </li>
        </ol>
    </UiCard>
</template>
