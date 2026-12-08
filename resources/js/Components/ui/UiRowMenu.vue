<script setup lang="ts">
import { MoreVertical } from '@/icons';
import UiDropdown, { type MenuItem } from './UiDropdown.vue';

/**
 * O botão de mais ações (⋮, `more_vert`) com o menu (UiDropdown), sempre ele, nunca o botão escrito à mão: o botão de
 * ícone de 40 com o glifo de 24 em on-surface-variant, sem moldura, na linha da tabela e ao lado dos botões do cabeçalho,
 * como no Firebase. `inverse` na barra escura da assinatura (ícone branco). `label` é o nome do botão e do menu para o
 * leitor de tela ("Ações para Ana Souza"); `align` abre o menu para a esquerda ou a direita do botão.
 */
defineProps<{ items: MenuItem[]; label: string; inverse?: boolean; align?: 'left' | 'right' }>();
</script>

<template>
    <UiDropdown :items="items" :label="label" :align="align">
        <button type="button" class="ods-row-action" :class="{ 'ods-row-action--inverse': inverse }" :aria-label="label">
            <MoreVertical :size="24" />
        </button>
    </UiDropdown>
</template>
