<script setup lang="ts">
/**
 * Cabeçalho das páginas (app e Superadmin), como o do Firebase: o título headline 26/32 400 (`.ods-page-title`), a
 * `description` opcional em 14/20 on-surface-variant embaixo e os botões da página à direita (no slot padrão). As abas
 * da página (UiPageTabs) vêm logo depois dele.
 */
defineProps<{ title: string; description?: string }>();
</script>

<template>
    <div class="ods-page-header">
        <div class="ods-page-header-text">
            <h1 class="ods-page-title">{{ title }}</h1>
            <p v-if="description" class="ods-page-description">{{ description }}</p>
        </div>
        <div v-if="$slots.default" class="ods-page-actions"><slot /></div>
    </div>
</template>
