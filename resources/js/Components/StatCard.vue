<script setup lang="ts">
import { computed, type Component } from 'vue';
import UiMetricCard from './ui/UiMetricCard.vue';

/**
 * Card compacto de indicador (mesmo visual do ResourceCard, sem gráfico): rótulo, valor em
 * destaque e detalhe. Com `href` vira link com seta; com `icon`, mostra um ícone de status à direita.
 */
const props = withDefaults(
    defineProps<{
        label: string;
        value: string | number;
        detail?: string | null;
        tone?: 'default' | 'accent' | 'success' | 'warning' | 'danger' | 'muted';
        href?: string;
        icon?: Component;
    }>(),
    { tone: 'default', detail: null, href: undefined, icon: undefined },
);

const toneClass = computed(
    () =>
        ({
            default: 'text-ink-900',
            accent: 'text-accent-600',
            success: 'text-success-ink',
            warning: 'text-warning-ink',
            danger: 'text-danger-ink',
            muted: 'text-ink-700',
        })[props.tone],
);
</script>

<template>
    <UiMetricCard :label="label" :href="href" :icon="icon">
        <p class="ods-metric-value break-words" :class="toneClass">{{ value }}</p>
        <p v-if="detail" class="mt-1 text-xs leading-4 text-ink-700">{{ detail }}</p>
    </UiMetricCard>
</template>
