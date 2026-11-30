<script setup lang="ts">
import { computed } from 'vue';
import UiBadge from '@/Components/ui/UiBadge.vue';
import type { BatchRow } from './types';

/** Situação do envio em massa em pílula: na fila ou enviando (névoa), concluído (selo), com erros (aviso), cancelado. */
const props = defineProps<{ batch: Pick<BatchRow, 'status' | 'status_label' | 'failed'> }>();
const look = computed(() => {
    if (props.batch.status === 'canceled') return { tone: 'rascunho' as const, text: props.batch.status_label };
    if (props.batch.status === 'done' && props.batch.failed) return { tone: 'warning' as const, text: 'Concluído com erros' };
    if (props.batch.status === 'done') return { tone: 'selo' as const, text: props.batch.status_label };
    return { tone: 'accent' as const, text: props.batch.status_label };
});
</script>

<template>
    <UiBadge :tone="look.tone">{{ look.text }}</UiBadge>
</template>
