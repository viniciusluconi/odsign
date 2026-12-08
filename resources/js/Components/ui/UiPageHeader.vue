<script setup lang="ts">
/**
 * Cabeçalho das páginas (app e Superadmin), como o do Firebase: o título 32/38 500 (`.ods-page-title`; 24/32 no celular),
 * a `description` opcional em 14/20 on-surface-variant embaixo (no slot `description` quando tem link, selo ou botão) e
 * os botões da página à direita, na altura do título (no slot padrão). As abas da página (UiPageTabs) vêm logo depois.
 */
defineProps<{ title: string; description?: string }>();
</script>

<template>
    <div class="ods-page-header">
        <div class="ods-page-header-text">
            <h1 class="ods-page-title">{{ title }}</h1>
            <p v-if="description || $slots.description" class="ods-page-description"><slot name="description">{{ description }}</slot></p>
        </div>
        <div v-if="$slots.default" class="ods-page-actions"><slot /></div>
    </div>
</template>
