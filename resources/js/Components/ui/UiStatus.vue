<script setup lang="ts">
import { computed } from 'vue';
import { CircleCheck, Ban, CircleX, FilePen, Clock, CircleAlert } from '@/icons';
import UiBadge from '@/Components/ui/UiBadge.vue';

/**
 * Situação do envelope (lista de envelopes, Início e busca). Em curso, com o progresso: barra fina em ultramar e, embaixo,
 * quem falta ("Aguardando Fulano" ou "É necessário assinar"). Nas demais, o mesmo rótulo do UiBadge (fundo claro, texto
 * de 12 px na cor da situação), com o ícone preenchido da situação na mesma cor.
 */
type Tone = 'neutral' | 'success' | 'danger' | 'warning' | 'info' | 'accent';
const props = defineProps<{ status: string; label: string; progress?: number; waitingFor?: string | null }>();
const inProgress = computed(() => ['sent', 'delivered', 'correct'].includes(props.status));
const BADGES: Record<string, { icon: unknown; tone: Tone }> = {
    completed: { icon: CircleCheck, tone: 'success' },
    declined: { icon: CircleX, tone: 'danger' },
    expired: { icon: Clock, tone: 'warning' },
    voided: { icon: Ban, tone: 'neutral' },
    created: { icon: FilePen, tone: 'neutral' },
    correct: { icon: CircleAlert, tone: 'accent' },
};
const badge = computed(() => BADGES[props.status] ?? { icon: Clock, tone: 'accent' as Tone });
</script>

<template>
    <div v-if="inProgress && progress !== undefined" class="min-w-[180px]">
        <div class="mb-1 h-1 w-full overflow-hidden rounded-full bg-ink-100"><div class="h-full rounded-full bg-accent-600" :style="{ width: `${Math.max(progress, 4)}%` }" /></div>
        <span class="text-sm">{{ waitingFor === 'me' ? 'É necessário assinar' : waitingFor ? `Aguardando ${waitingFor}` : label }}</span>
    </div>
    <UiBadge v-else :tone="badge.tone" class="whitespace-nowrap"><component :is="badge.icon" :size="16" filled class="shrink-0" aria-hidden="true" />{{ label }}</UiBadge>
</template>
