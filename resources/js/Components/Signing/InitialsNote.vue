<script setup lang="ts">
/**
 * Rubrica dentro da janela final da assinatura: a prévia das iniciais e da data que saem na margem lateral de cada página. A
 * rubrica vai junto com a assinatura (o botão diz "Rubricar e assinar"), sem um passo à parte.
 */
defineProps<{ text: string; pages: number; date: string }>();
</script>

<template>
    <div class="flex items-center gap-4 rounded-lg bg-surface-container-high p-3">
        <div class="shrink-0 border-t border-l border-on-surface bg-surface px-2.5 pt-1.5 pb-1">
            <p class="text-lg leading-6 font-semibold text-on-surface">{{ text }}</p>
            <p class="text-xs text-on-surface-variant">Rubrica · {{ date }}</p>
        </div>
        <p class="text-sm text-on-surface-variant">Suas iniciais vão na margem lateral {{ pages === 1 ? 'da página' : `das ${pages} páginas` }} do documento assinado.</p>
    </div>
</template>
