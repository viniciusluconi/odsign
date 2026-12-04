<script setup lang="ts">
import { computed, type Component } from 'vue';
import UiMetricCard from './ui/UiMetricCard.vue';

/**
 * Card compacto de indicador (mesmo visual do ResourceCard, sem gráfico): rótulo, valor em destaque e detalhe. Com
 * `href` vira link com seta; com `icon`, mostra um ícone de situação ao lado do rótulo. `tone` usa os nomes do kit: sem
 * tom, o valor em nanquim; accent em ultramar (o número principal da faixa); success, warning e danger nas cores de
 * situação; neutral em grafite (nada a mostrar, desligado, não conectado).
 */
const props = withDefaults(
    defineProps<{
        label: string;
        value: string | number;
        detail?: string | null;
        tone?: 'neutral' | 'accent' | 'success' | 'warning' | 'danger';
        href?: string;
        icon?: Component;
    }>(),
    { tone: undefined, detail: null, href: undefined, icon: undefined },
);

const toneClass = computed(() =>
    props.tone
        ? {
              neutral: 'text-on-surface-variant',
              accent: 'text-accent-600',
              success: 'text-success-ink',
              warning: 'text-warning-ink',
              danger: 'text-danger-ink',
          }[props.tone]
        : 'text-on-surface',
);
</script>

<template>
    <UiMetricCard :label="label" :href="href" :icon="icon">
        <p class="ods-metric-value break-words" :class="toneClass">{{ value }}</p>
        <p v-if="detail" class="mt-1 text-xs leading-4 text-on-surface-variant">{{ detail }}</p>
    </UiMetricCard>
</template>
