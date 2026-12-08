<script setup lang="ts">
/**
 * Cartão do Material 3 no desenho do Firebase (o mat-card contornado: surface, contorno de 1 px em outline-variant, raio
 * 12, sem sombra): cabeçalho com o título 16/24 500 e a `description` 14/20 em on-surface-variant embaixo, 24 px de
 * respiro, e o slot `actions` à direita do título (um ou mais botões, sem contêiner próprio). Slot `footer`: as ações do
 * cartão (ex.: Salvar), na faixa de baixo com a divisória, à direita (no celular, empilhadas na largura toda, a principal
 * em cima). `padded` false: o conteúdo encosta nas bordas (tabelas e listas).
 */
// Props booleanas ausentes viram `false` no Vue — por isso o padrão explícito `padded: true`.
withDefaults(defineProps<{ title?: string; description?: string; padded?: boolean }>(), { padded: true });
</script>

<template>
    <section class="ods-panel">
        <header v-if="title || $slots.actions" class="ods-card-header">
            <div class="min-w-0 flex-auto">
                <h3 v-if="title" class="ods-section-title break-words">{{ title }}</h3>
                <p v-if="description" class="ods-card-description">{{ description }}</p>
            </div>
            <div v-if="$slots.actions" class="ods-card-actions"><slot name="actions" /></div>
        </header>
        <div :class="padded ? 'ods-card-body' : 'ods-card-body ods-card-body--flush'"><slot /></div>
        <footer v-if="$slots.footer" class="ods-card-footer">
            <slot name="footer" />
        </footer>
    </section>
</template>
