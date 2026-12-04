<script setup lang="ts">
import { computed } from 'vue';

/**
 * Contador do Material 3 ao lado de um rótulo: pílula de 20 px (16 nas abas), 11/16 500 com algarismos tabulares e o
 * milhar com ponto ("1.204"). `tone`: accent (contêiner do primary, o que espera por quem usa: "Aguardando você" no menu
 * do app, conversas aguardando a equipe no menu do Superadmin), neutral (a contagem de uma aba de página) e selo
 * (mensagens não lidas do Chat, verde com o número em branco). `max`: acima dele, mostra "99+"; sem ele, o número
 * inteiro. `label`: o que o número conta, lido depois dele pelo leitor de tela ("aguardando você"); quando o nome do
 * controle já diz o número, passe aria-hidden. A bolha sobre um ícone (sino e botão da Ajuda) é outra forma, com o
 * `badgeLabel` de lib/format.ts.
 */
const props = withDefaults(defineProps<{ value: number; tone?: 'accent' | 'neutral' | 'selo'; max?: number; label?: string }>(), { tone: 'accent', max: undefined, label: undefined });
const text = computed(() => (props.max !== undefined && props.value > props.max ? `${props.max}+` : props.value.toLocaleString('pt-BR')));
</script>

<template>
    <span class="ods-count" :class="`ods-tone-${tone}`">{{ text }}<span v-if="label" class="sr-only"> {{ label }}</span></span>
</template>
