<script setup lang="ts">
import { computed } from 'vue';
import { CircleCheck, Ban, CircleX, FilePen, Clock, CircleAlert } from '@/icons';
import UiBadge from '@/Components/ui/UiBadge.vue';

/**
 * Situação do envelope (lista de envelopes, Início e busca), em pílula (identidade visual v2). Em curso, com o progresso:
 * barra fina em ultramar e, embaixo, a pílula névoa com quem falta ("Aguardando Fulano" ou "É necessário assinar").
 * Concluído em Selo com texto branco, Rascunho e Anulado no cinza de rascunho; recusa e expiração nas cores de feedback.
 * O ícone preenchido da situação acompanha a cor do texto.
 */
type Tone = 'neutral' | 'success' | 'danger' | 'warning' | 'info' | 'accent' | 'selo' | 'rascunho';
const props = defineProps<{ status: string; label: string; progress?: number; waitingFor?: string | null }>();
// Em correção ninguém assina: a pílula "A corrigir" no lugar da barra com "Aguardando Fulano".
const inProgress = computed(() => ['sent', 'delivered'].includes(props.status));
const BADGES: Record<string, { icon: unknown; tone: Tone }> = {
    completed: { icon: CircleCheck, tone: 'selo' },
    declined: { icon: CircleX, tone: 'danger' },
    expired: { icon: Clock, tone: 'warning' },
    voided: { icon: Ban, tone: 'rascunho' },
    created: { icon: FilePen, tone: 'rascunho' },
    correct: { icon: CircleAlert, tone: 'accent' },
};
const badge = computed(() => BADGES[props.status] ?? { icon: Clock, tone: 'accent' as Tone });
const waitingText = computed(() => (props.waitingFor === 'me' ? 'É necessário assinar' : props.waitingFor ? `Aguardando ${props.waitingFor}` : props.label));
</script>

<template>
    <div v-if="inProgress && progress !== undefined" class="flex min-w-[180px] flex-col items-start gap-1.5">
        <div class="h-1 w-full overflow-hidden rounded-full bg-ink-100"><div class="h-full rounded-full bg-accent-600" :style="{ width: `${Math.max(progress, 4)}%` }" /></div>
        <UiBadge tone="accent" class="max-w-full"><span v-tooltip.truncated="waitingText" class="min-w-0 truncate">{{ waitingText }}</span></UiBadge>
    </div>
    <UiBadge v-else :tone="badge.tone" class="whitespace-nowrap"><component :is="badge.icon" :size="16" filled class="shrink-0" aria-hidden="true" />{{ label }}</UiBadge>
</template>
