<script setup lang="ts">
/**
 * Painel com título e rodapé do kit. `description`: uma linha embaixo do título. Slot `footer`: as ações do cartão
 * (ex.: Salvar), na faixa de baixo, à direita (no celular, na largura toda). Slot `actions`: ações pequenas no cabeçalho.
 */
// Props booleanas ausentes viram `false` no Vue — por isso o padrão explícito `padded: true`.
withDefaults(defineProps<{ title?: string; description?: string; padded?: boolean }>(), { padded: true });
</script>

<template>
    <section class="ods-panel">
        <header v-if="title || $slots.actions" class="flex flex-wrap items-center justify-between gap-3 border-b border-linha-tabela px-4 py-4 sm:px-5">
            <div class="min-w-0 flex-auto">
                <h3 v-if="title" class="ods-section-title break-words">{{ title }}</h3>
                <p v-if="description" class="mt-0.5 text-sm text-ink-700">{{ description }}</p>
            </div>
            <slot name="actions" />
        </header>
        <div :class="padded ? 'p-4 sm:p-5' : ''"><slot /></div>
        <footer v-if="$slots.footer" class="flex flex-col-reverse gap-2 rounded-b-lg border-t border-linha-tabela bg-workspace px-4 py-3 sm:flex-row sm:flex-wrap sm:items-center sm:justify-end sm:px-5 [&>*]:max-sm:w-full">
            <slot name="footer" />
        </footer>
    </section>
</template>
