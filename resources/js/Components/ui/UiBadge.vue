<script setup lang="ts">
/**
 * Selo de situação do Material 3 (24 px, pílula, 0 8px, 12/16 500, sem caixa-alta): o fundo da cor bem claro e o texto na
 * tinta da cor, só com o texto. `tone`: selo (Concluído, verde), rascunho (Rascunho e Anulado, neutro), accent (em curso,
 * no contêiner do primary), neutral e as cores de feedback (success, danger, warning, info). Situação de envelope: use o
 * UiStatus, que já escolhe o tom.
 */
withDefaults(defineProps<{ tone?: 'neutral' | 'success' | 'danger' | 'warning' | 'info' | 'accent' | 'selo' | 'rascunho' }>(), { tone: 'neutral' });
</script>

<template>
    <span class="ods-badge" :class="`ods-tone-${tone}`"><slot /></span>
</template>
