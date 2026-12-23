<script setup lang="ts">
import type { RubricFit } from '@/types';

/**
 * Rubrica dentro da janela final da assinatura: a prévia, com o dobro do tamanho, do que sai na margem lateral de cada página
 * (PdfService::initials: o primeiro nome na Ms Madi, o começo do ID da assinatura, que só existe depois de assinar, e a data, sem moldura). A rubrica vai junto com a assinatura (o
 * botão diz "Rubricar e assinar"), sem um passo à parte.
 */
defineProps<{ text: string; fit?: RubricFit | null; pages: number; date: string }>();
</script>

<template>
    <div class="flex items-center gap-4 rounded-lg bg-surface-container-high p-3">
        <div class="shrink-0 rounded-xs bg-branco px-3 py-2 text-[.65625rem] leading-3 text-grafite [font-family:Arial,sans-serif]">
            <!-- O mesmo lugar e a mesma letra do PDF: 27 × 10 pontos, em dobro -->
            <p v-if="fit" class="text-nanquim">
                <svg width="54" height="20" viewBox="0 0 27 10" class="block overflow-visible"><text :x="fit.x" :y="fit.y" :font-size="fit.size" font-family="'Ms Madi'" fill="currentColor">{{ text }}</text></svg>
            </p>
            <p v-else class="text-lg leading-5 font-bold text-nanquim">{{ text }}</p>
            <p>ID ••••••...</p>
            <p>{{ date }}</p>
        </div>
        <p class="min-w-0 text-sm text-on-surface-variant">Seu nome, o ID da assinatura e a data vão na margem lateral {{ pages === 1 ? 'da página' : `das ${pages} páginas` }} do documento assinado, onde houver espaço em branco.</p>
    </div>
</template>
