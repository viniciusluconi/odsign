<script setup lang="ts">
/**
 * Rubrica dentro da janela final da assinatura: a prévia das iniciais e da data que saem no canto de cada página. A
 * rubrica vai junto com a assinatura (o botão diz "Rubricar e assinar"), sem um passo à parte.
 */
defineProps<{ text: string; pages: number; date: string }>();
</script>

<template>
    <div class="flex items-center gap-4 rounded-canto bg-ink-050 p-3">
        <div class="shrink-0 border-t border-l border-ink-900 bg-white px-2.5 pt-1.5 pb-1" aria-hidden="true">
            <p class="font-display text-lg leading-6 font-semibold text-ink-900">{{ text }}</p>
            <p class="text-xs text-ink-700">Rubrica · {{ date }}</p>
        </div>
        <p class="text-sm text-ink-700">Suas iniciais vão no canto {{ pages === 1 ? 'da página' : `das ${pages} páginas` }} do documento assinado.</p>
    </div>
</template>
