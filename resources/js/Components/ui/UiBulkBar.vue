<script setup lang="ts">
/**
 * Faixa da seleção em lote, entre os filtros e a tabela (app e Superadmin): quantos estão selecionados (`label`, ex.:
 * "3 selecionados"), as ações do lote no slot (UiButton size="sm"; Excluir em secondary-danger) e "Limpar seleção" no fim,
 * que emite `clear`. Aparece só com algo selecionado (v-if na tela); o número é anunciado ao leitor de tela.
 */
defineProps<{ label: string }>();
const emit = defineEmits<{ clear: [] }>();
</script>

<template>
    <div class="mt-4 flex flex-wrap items-center gap-2 rounded-sm bg-accent-100 px-4 py-2 text-sm sm:gap-3">
        <span class="font-semibold" aria-live="polite">{{ label }}</span>
        <slot />
        <button type="button" class="ods-hit ml-auto text-accent-600 hover:underline" @click="emit('clear')">Limpar seleção</button>
    </div>
</template>
