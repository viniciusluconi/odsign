<script setup lang="ts">
import UiBadge from '@/Components/ui/UiBadge.vue';
import { actionLabel, hidesTarget, targetWord } from './activityLabels';

/**
 * A frase de um registro do log nas linhas do tempo (da conta e do usuário): "{quem} {ação} {alvo} {descrição}" e, no
 * "acessar como", a pílula de aviso (a mesma do Log de atividades). Os espaços ficam dentro das interpolações: o Vue
 * descarta o espaço entre o fim de uma linha e o elemento seguinte ("envelopeContrato"). Nome comprido sem espaço quebra
 * onde precisar, sem alargar a página.
 */
defineProps<{ user: string; action: string; targetType?: string | null; description?: string | null; impersonated?: boolean }>();
</script>

<template>
    <p class="text-sm wrap-anywhere">
        <b class="font-medium">{{ user }}</b>{{ ` ${actionLabel(action)}` }}<template v-if="targetWord(targetType, description) && !hidesTarget(action)">{{ ` ${targetWord(targetType, description)}` }}</template
        ><span v-if="description && !hidesTarget(action)" class="font-medium">{{ ` ${description}` }}</span
        ><UiBadge v-if="impersonated" tone="warning" class="ml-1.5 align-middle whitespace-nowrap">via “acessar como”</UiBadge>
    </p>
</template>
