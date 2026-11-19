<script setup lang="ts">
import { MoreVertical } from '@/icons';
import UiButton from './UiButton.vue';
import UiDropdown, { type MenuItem } from './UiDropdown.vue';

/**
 * Botão ⋮ de "mais ações" com o menu do UiDropdown, no lugar do botão escrito à mão em cada tela. `label` é o nome do
 * botão e do menu para o leitor de tela ("Ações para Ana Souza", "Mais ações da lista"). Na linha de tabela ou item de
 * lista, sem moldura (ícone 24 no quadrado de 40 px); `bordered`, ao lado dos botões do cabeçalho da página, no mesmo
 * botão secundário só de ícone (UiButton icon). O UiDropdown marca o gatilho com aria-haspopup e aria-expanded.
 */
defineProps<{ items: MenuItem[]; label: string; bordered?: boolean; align?: 'left' | 'right' }>();
</script>

<template>
    <UiDropdown :items="items" :label="label" :align="align">
        <UiButton v-if="bordered" variant="secondary" icon :aria-label="label"><MoreVertical class="rotate-90" :size="20" /></UiButton>
        <button v-else type="button" class="ods-row-action" :aria-label="label"><MoreVertical class="rotate-90" :size="20" /></button>
    </UiDropdown>
</template>
