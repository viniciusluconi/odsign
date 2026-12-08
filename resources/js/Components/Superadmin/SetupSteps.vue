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
 * ícone de situação (feito em verde; pendente em on-surface-variant), o título e uma frase, e a ação do passo que falta ao
 * lado, nas linhas de lista do kit (slot `action`, com `step` e `index`; UiButton size="sm"). Some sozinho quando todos estão feitos.
 */
const props = withDefaults(defineProps<{ steps: SetupStep[]; title?: string }>(), { title: 'Primeiros passos' });
defineSlots<{ action?: (p: { step: SetupStep; index: number }) => unknown }>();
const pending = computed(() => props.steps.some((s) => !s.done));
</script>

<template>
    <UiCard v-if="pending" :title="title" :padded="false">
        <ol class="divide-y divide-outline-variant">
            <li v-for="(s, i) in steps" :key="i" class="ods-list-item ods-list-item--actions">
                <component :is="s.done ? CircleCheck : CircleDashed" :size="24" :class="{ 'text-success-600': s.done }" aria-hidden="true" />
                <div class="ods-list-text">
                    <p class="font-medium">{{ i + 1 }}. {{ s.title }}<span class="sr-only"> ({{ s.done ? 'feito' : 'pendente' }})</span></p>
                    <p class="ods-list-detail">{{ s.text }}</p>
                </div>
                <slot v-if="!s.done" name="action" :step="s" :index="i" />
            </li>
        </ol>
    </UiCard>
</template>
