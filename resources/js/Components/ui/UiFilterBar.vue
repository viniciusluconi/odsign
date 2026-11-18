<script setup lang="ts">
import UiButton from './UiButton.vue';

/**
 * Linha de busca e filtros das listagens: tudo à esquerda, na ordem busca → filtros → "Limpar filtros". `clearable`
 * mostra o "Limpar filtros" no fim da linha (sempre o mesmo link, nunca escrito à mão) e emite `clear`: a tela volta a
 * busca e os filtros ao padrão num pedido só. O estado vazio com filtros repete a ação no botão do UiEmptyState.
 */
defineProps<{ clearable?: boolean }>();
const emit = defineEmits<{ clear: [] }>();
</script>

<template>
    <div class="flex flex-wrap items-center gap-2">
        <slot />
        <UiButton v-if="clearable" variant="link" @click="emit('clear')">Limpar filtros</UiButton>
    </div>
</template>
