<script setup lang="ts">
import { MoreVertical } from '@/icons';
import UiButton from './UiButton.vue';
import UiDropdown, { type MenuItem } from './UiDropdown.vue';

/**
 * O botão de mais ações (⋯) com o menu (UiDropdown), sempre ele, nunca o botão escrito à mão: sem moldura na linha da
 * tabela (40 px, ícone de 20 em ultramar), `bordered` ao lado dos botões do cabeçalho (secundário quadrado) e `inverse`
 * na barra escura da assinatura (ícone branco de 24 em pé). `label` é o nome do botão e do menu para o leitor de tela
 * ("Ações para Ana Souza"); `align` abre o menu para a esquerda ou a direita do botão.
 */
defineProps<{ items: MenuItem[]; label: string; bordered?: boolean; inverse?: boolean; align?: 'left' | 'right' }>();
</script>

<template>
    <UiDropdown :items="items" :label="label" :align="align">
        <UiButton v-if="bordered" variant="secondary" icon :aria-label="label"><MoreVertical class="rotate-90" :size="20" /></UiButton>
        <button v-else type="button" :class="inverse ? 'flex h-10 w-10 items-center justify-center rounded-md text-white hover:bg-white/10' : 'ods-row-action'" :aria-label="label">
            <MoreVertical :class="{ 'rotate-90': !inverse }" :size="inverse ? 24 : 20" />
        </button>
    </UiDropdown>
</template>
