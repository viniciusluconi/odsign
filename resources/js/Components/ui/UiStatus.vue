<script setup lang="ts">
import { computed } from 'vue';
import { CircleCheck, Ban, CircleX, FilePen, Clock, CircleAlert } from '@/icons';
import UiBadge from '@/Components/ui/UiBadge.vue';

/**
 * Situação do envelope (lista de envelopes, Início e busca), em pílula (identidade visual v2). Em curso, com o progresso:
 * barra fina em ultramar com "1 de 3" ao lado e, embaixo, a pílula névoa com quem falta ("Falta Ana e mais 1" ou
 * "Aguardando você"). Concluído em Selo com texto branco, Rascunho e Anulado no cinza de rascunho; recusa e expiração nas
 * cores de feedback. O ícone preenchido da situação acompanha a cor do texto.
 */
type Tone = 'neutral' | 'success' | 'danger' | 'warning' | 'info' | 'accent' | 'selo' | 'rascunho';
const props = defineProps<{
    status: string;
    label: string;
    progress?: number;
    waitingFor?: string | null;
    /** Quantos assinaram de quantos ("1 de 3") e quem tem a vez agora (telas do app). */
    signedCount?: number;
    totalCount?: number;
    waitingNames?: string[];
}>();
// Em correção ninguém assina: a pílula "A corrigir" no lugar da barra com quem falta.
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
const waitingText = computed(() => {
    if (props.waitingFor === 'me') return 'Aguardando você';
    const names = props.waitingNames ?? [];
    if (names.length) return names.length === 1 ? `Falta ${names[0]}` : `Falta ${names[0]} e mais ${names.length - 1}`;
    return props.waitingFor ? `Falta ${props.waitingFor}` : props.label;
});
/** "1 de 3" ao lado da barra, quando há mais de uma pessoa para assinar. */
const count = computed(() => (props.totalCount && props.totalCount > 1 ? `${props.signedCount ?? 0} de ${props.totalCount}` : null));
</script>

<template>
    <div v-if="inProgress && progress !== undefined" class="flex min-w-[180px] flex-col items-start gap-1.5">
        <div class="flex w-full items-center gap-2">
            <div class="h-1 min-w-0 flex-1 overflow-hidden rounded-full bg-ink-100"><div class="h-full rounded-full bg-accent-600" :style="{ width: `${Math.max(progress, 4)}%` }" /></div>
            <span v-if="count" class="shrink-0 text-xs font-medium text-ink-700 tabular-nums">{{ count }}</span>
        </div>
        <UiBadge tone="accent" class="max-w-full">
            <!-- Mais de uma pessoa na vez: a dica mostra todos os nomes (só com o mouse); o leitor de tela lê a lista inteira. -->
            <template v-if="waitingFor !== 'me' && waitingNames && waitingNames.length > 1">
                <span v-tooltip="`Falta ${waitingNames.join(', ')}`" class="min-w-0 truncate" aria-hidden="true">{{ waitingText }}</span>
                <span class="sr-only">Falta {{ waitingNames.join(', ') }}</span>
            </template>
            <span v-else v-tooltip.truncated="waitingText" class="min-w-0 truncate">{{ waitingText }}</span>
        </UiBadge>
    </div>
    <UiBadge v-else :tone="badge.tone" class="whitespace-nowrap"><component :is="badge.icon" :size="16" class="shrink-0" aria-hidden="true" />{{ label }}</UiBadge>
</template>
