<script setup lang="ts">
import { computed } from 'vue';
import UiBadge from '@/Components/ui/UiBadge.vue';
import UiProgress from '@/Components/ui/UiProgress.vue';

/**
 * Situação do envelope (lista de envelopes, Início e busca), no selo do Material 3. Em curso, com o progresso: o
 * indicador linear de 4 px no primary com "1 de 3" ao lado e, embaixo, o selo no contêiner do primary com quem falta
 * ("Falta Ana e mais 1" ou "Aguardando você"), até 224 px: o nome comprido termina em "…", com a dica, e não espreme a coluna
 * ao lado. Concluído no verde do selo, Rascunho e Anulado no neutro; recusa e expiração nas cores de feedback. Só o texto, sem
 * ícone.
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
const TONES: Record<string, Tone> = { completed: 'selo', declined: 'danger', expired: 'warning', voided: 'rascunho', created: 'rascunho', correct: 'accent' };
const tone = computed<Tone>(() => TONES[props.status] ?? 'accent');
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
    <div v-if="inProgress && progress !== undefined" class="flex max-w-56 min-w-44 flex-col items-start gap-1.5">
        <div class="flex w-full items-center gap-2">
            <UiProgress class="min-w-0 flex-1" size="sm" :value="Math.max(progress, 4)" />
            <span v-if="count" class="shrink-0 text-xs font-medium text-on-surface-variant">{{ count }}</span>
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
    <UiBadge v-else :tone="tone" class="whitespace-nowrap">{{ label }}</UiBadge>
</template>
