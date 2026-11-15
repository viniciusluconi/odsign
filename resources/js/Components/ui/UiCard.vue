<script setup lang="ts">
/**
 * Cartão (raio 10, título 16 px 600). `description`: uma linha embaixo do título. Slot `footer`: as ações do cartão
 * (ex.: Salvar), na faixa de baixo, à direita (no celular, na largura toda). Slot `actions`: ações pequenas no cabeçalho.
 */
// Props booleanas ausentes viram `false` no Vue — por isso o padrão explícito `padded: true`.
withDefaults(defineProps<{ title?: string; description?: string; padded?: boolean }>(), { padded: true });
</script>

<template>
    <section class="rounded-lg border border-ink-100 bg-white">
        <header v-if="title || $slots.actions" class="flex flex-wrap items-center justify-between gap-2 border-b border-ink-100 px-4 py-3 sm:px-5">
            <div class="min-w-[12rem] flex-1">
                <h3 class="text-base font-semibold break-words">{{ title }}</h3>
                <p v-if="description" class="text-sm text-ink-700">{{ description }}</p>
            </div>
            <slot name="actions" />
        </header>
        <div :class="padded ? 'p-4 sm:p-5' : ''"><slot /></div>
        <footer v-if="$slots.footer" class="flex flex-col-reverse gap-2 border-t border-ink-100 px-4 py-3 sm:flex-row sm:flex-wrap sm:items-center sm:justify-end sm:px-5 [&>*]:max-sm:w-full">
            <slot name="footer" />
        </footer>
    </section>
</template>
