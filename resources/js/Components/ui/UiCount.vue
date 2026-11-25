<script setup lang="ts">
import { computed } from 'vue';

/**
 * Contador ao lado de um rótulo, no lugar da pílula de número escrita à mão: 20 px de altura, 12 px em 600 com
 * algarismos tabulares e o milhar com ponto ("1.204"). `tone`: accent (névoa com ultramar, o que espera por quem usa:
 * "Aguardando você" no menu do app, conversas aguardando a equipe no menu do Superadmin), neutral (a contagem de uma aba
 * de página, com o texto na cor da aba) e selo (mensagens não lidas do Chat, verde com o número em branco). `max`: acima
 * dele, mostra "99+" (o menu do Superadmin); sem ele, o número inteiro. `label`: o que o número conta, lido depois dele
 * pelo leitor de tela ("aguardando você"); quando o nome do controle já diz o número, passe aria-hidden. A bolha sobre
 * um ícone (sino e botão da Ajuda) é outra forma, com o `badgeLabel` de lib/format.ts.
 */
const props = withDefaults(defineProps<{ value: number; tone?: 'accent' | 'neutral' | 'selo'; max?: number; label?: string }>(), { tone: 'accent', max: undefined, label: undefined });
const text = computed(() => (props.max !== undefined && props.value > props.max ? `${props.max}+` : props.value.toLocaleString('pt-BR')));
</script>

<template>
    <span
        class="inline-flex h-5 min-w-5 shrink-0 items-center justify-center rounded-full px-2 text-xs font-semibold tabular-nums"
        :class="{ accent: 'bg-accent-100 text-accent-600', neutral: 'bg-ink-050', selo: 'bg-selo text-white' }[tone]"
        >{{ text }}<span v-if="label" class="sr-only"> {{ label }}</span></span
    >
</template>
