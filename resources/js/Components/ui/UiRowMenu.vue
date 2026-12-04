<script setup lang="ts">
import { MoreVertical } from '@/icons';
import UiButton from './UiButton.vue';
import UiDropdown, { type MenuItem } from './UiDropdown.vue';

/**
 * O botão de mais ações (⋮, `more_vert`) com o menu (UiDropdown), sempre ele, nunca o botão escrito à mão: na linha da
 * tabela, o botão de ícone de 40 do Material 3 em on-surface-variant; `bordered` ao lado dos botões do cabeçalho (botão
 * de ícone contornado) e `inverse` na barra escura da assinatura (ícone branco de 24). `label` é o nome do botão e do
 * menu para o leitor de tela ("Ações para Ana Souza"); `align` abre o menu para a esquerda ou a direita do botão.
 */
defineProps<{ items: MenuItem[]; label: string; bordered?: boolean; inverse?: boolean; align?: 'left' | 'right' }>();
</script>

<template>
    <UiDropdown :items="items" :label="label" :align="align">
        <UiButton v-if="bordered" variant="secondary" icon :aria-label="label"><MoreVertical :size="20" /></UiButton>
        <button v-else type="button" class="ods-row-action" :class="{ 'ods-row-action--inverse': inverse }" :aria-label="label">
            <MoreVertical :size="24" />
        </button>
    </UiDropdown>
</template>
