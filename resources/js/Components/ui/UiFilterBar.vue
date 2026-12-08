<script setup lang="ts">
import UiButton from './UiButton.vue';

/**
 * Barra de busca e filtros das listagens, a barra de ações dos cartões do Firebase: uma linha de 56 px com 8 px entre os
 * controles, num cartão próprio ou, logo antes do UiDataTable ou do UiListPanel, no topo do mesmo cartão. À esquerda, na
 * ordem, a busca (340 × 36), os filtros (chips) e o "Limpar filtros"; os botões da lista à direita, num
 * `.ods-filter-actions`. `clearable` mostra o "Limpar filtros" (sempre o mesmo link, nunca escrito à mão) e emite `clear`: a
 * tela volta a busca e os filtros ao padrão num pedido só. O estado vazio com filtros repete a ação no botão do
 * UiEmptyState.
 */
withDefaults(defineProps<{ clearable?: boolean; as?: 'div' | 'form' }>(), { as: 'div' });
const emit = defineEmits<{ clear: [] }>();
</script>

<template>
    <component :is="as" class="ods-filter-bar">
        <slot />
        <UiButton v-if="clearable" variant="link" @click="emit('clear')">Limpar filtros</UiButton>
    </component>
</template>
