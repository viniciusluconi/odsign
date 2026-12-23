<script setup lang="ts">
import { computed } from 'vue';
import { CircleAlert } from '@/icons';
import UiMetricCard from './ui/UiMetricCard.vue';

/**
 * Card compacto de indicador (mesmo visual do ResourceCard, sem gráfico): rótulo, valor em destaque e detalhe. Com
 * `href` vira link com seta. O valor fica em on-surface, como nos indicadores do Firebase; `tone` (warning, danger) só
 * quando ele pede atenção, sempre com o ícone ao lado do rótulo (nunca só pela cor).
 */
const props = withDefaults(
    defineProps<{
        label: string;
        value: string | number;
        detail?: string | null;
        tone?: 'warning' | 'danger';
        href?: string;
    }>(),
    { tone: undefined, detail: null, href: undefined },
);

const shown = computed(() => (typeof props.value === 'number' ? props.value.toLocaleString('pt-BR') : props.value));
const toneClass = computed(() => (props.tone ? { warning: 'text-warning-600', danger: 'text-danger-600' }[props.tone] : undefined));
// Valor em palavras ("Não conectado", "nunca", "Mail API"): no título 24/32, para caber numa linha como no Firebase; números
// e valores curtos seguem no display.
const wordy = computed(() => typeof props.value === 'string' && /\p{L}{3,}/u.test(props.value.replace(/^R\$/, '')) && props.value.length > 4);
</script>

<template>
    <UiMetricCard :label="label" :href="href" :icon="tone ? CircleAlert : undefined">
        <p class="ods-metric-value break-words" :class="[toneClass, { 'ods-metric-value--text': wordy }]">{{ shown }}</p>
        <p v-if="detail" class="mt-1 text-xs leading-4 text-on-surface-variant">{{ detail }}</p>
    </UiMetricCard>
</template>
