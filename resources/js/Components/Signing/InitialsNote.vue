<script setup lang="ts">
/**
 * Rubrica dentro da janela final da assinatura: a prévia, com o dobro do tamanho, do que sai na margem lateral de cada página
 * (PdfService::initials: as iniciais, "Rubrica" e a data, em Arial e sem moldura). A rubrica vai junto com a assinatura (o
 * botão diz "Rubricar e assinar"), sem um passo à parte.
 */
defineProps<{ text: string; pages: number; date: string }>();
</script>

<template>
    <div class="flex items-center gap-4 rounded-lg bg-surface-container-high p-3">
        <div class="shrink-0 rounded-xs bg-branco px-3 py-2 text-[.65625rem] leading-3 text-grafite [font-family:Arial,sans-serif]">
            <p class="text-lg leading-5 font-bold text-nanquim">{{ text }}</p>
            <p>Rubrica</p>
            <p>{{ date }}</p>
        </div>
        <p class="min-w-0 text-sm text-on-surface-variant">Suas iniciais vão na margem lateral {{ pages === 1 ? 'da página' : `das ${pages} páginas` }} do documento assinado, onde houver espaço em branco.</p>
    </div>
</template>
