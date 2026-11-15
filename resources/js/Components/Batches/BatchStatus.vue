<script setup lang="ts">
import { computed } from 'vue';
import { CircleCheck, Clock, TriangleAlert, Ban } from '@/icons';
import UiBadge from '@/Components/ui/UiBadge.vue';
import type { BatchRow } from './types';

/** Situação do envio em massa em pílula: na fila ou enviando (névoa), concluído (selo), com erros (aviso), cancelado. */
const props = defineProps<{ batch: Pick<BatchRow, 'status' | 'status_label' | 'failed'> }>();
const look = computed(() => {
    if (props.batch.status === 'canceled') return { tone: 'rascunho' as const, icon: Ban, text: props.batch.status_label };
    if (props.batch.status === 'done' && props.batch.failed) return { tone: 'warning' as const, icon: TriangleAlert, text: 'Concluído com erros' };
    if (props.batch.status === 'done') return { tone: 'selo' as const, icon: CircleCheck, text: props.batch.status_label };
    return { tone: 'accent' as const, icon: Clock, text: props.batch.status_label };
});
</script>

<template>
    <UiBadge :tone="look.tone"><component :is="look.icon" :size="16" filled aria-hidden="true" />{{ look.text }}</UiBadge>
</template>
