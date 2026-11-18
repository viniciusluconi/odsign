<script setup lang="ts">
import UiCopyField from '@/Components/ui/UiCopyField.vue';

/**
 * Obsoleto: unido ao UiCopyField em 17/11/2026 (revisão de interface "Componentes e design system"). Não use: as telas
 * chamam o `UiCopyField` direto (Conexão do WhatsApp e provedores de SMS com `compact`). Este apelido só repassa ao
 * UiCopyField e existe porque o escopo de `ui.components` em `App\Services\Review\InterfaceReviewCatalog` ainda lista
 * este caminho (o teste confere que ele existe); sai junto com a linha de lá.
 */
defineProps<{ label: string; value: string | null }>();
</script>

<template>
    <UiCopyField :label="label" :value="value" what="Valor" compact />
</template>
