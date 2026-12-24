<script setup lang="ts">
/**
 * Ilustrações dos blocos vazios do Início (24/12/2026), desenhadas com os papéis de cor do app, para o claro e o escuro:
 * `progress` (Em andamento), o documento assinado seguindo num avião de papel; `recent` (Últimos envelopes), o envelope aberto
 * com o documento conferido. Só de enfeite: o texto ao lado diz o que falta.
 */
defineProps<{ name: 'progress' | 'recent' }>();
</script>

<template>
    <svg class="ods-art" viewBox="0 0 200 132" width="200" height="132" aria-hidden="true" focusable="false">
        <ellipse class="ods-art-tint" cx="100" cy="72" rx="82" ry="52" />
        <template v-if="name === 'progress'">
            <g transform="rotate(-6 88 68)">
                <rect class="ods-art-paper" x="56" y="26" width="64" height="84" rx="6" />
                <path class="ods-art-line" d="M68 42h26M68 53h40M68 64h34" />
                <path class="ods-art-ink" d="M69 89c4-9 8-9 9-2s5 5 8-1 6-6 8 0 5 4 9-1" />
                <path class="ods-art-line ods-art-line--thin" d="M68 98h40" />
            </g>
            <path class="ods-art-trail" d="M128 100c18 2 28-12 26-36" />
            <path class="ods-art-main" d="M134 42 178 22 162 64 152 50Z" />
            <path class="ods-art-light" d="M152 50 178 22 144 45.500Z" />
            <circle class="ods-art-light" cx="34" cy="42" r="4" />
            <circle class="ods-art-main" cx="172" cy="92" r="3" />
            <path class="ods-art-ink" d="M30 88v8M26 92h8" />
        </template>
        <template v-else>
            <path class="ods-art-light" d="M50 64 96 33a7 7 0 0 1 8 0l46 31v46a8 8 0 0 1-8 8H58a8 8 0 0 1-8-8Z" />
            <rect class="ods-art-paper" x="65" y="20" width="70" height="80" rx="6" />
            <path class="ods-art-line" d="M78 37h28M78 49h44M78 61h36" />
            <path class="ods-art-main" d="M50 66 96 95a8 8 0 0 0 8 0l46-29v44a8 8 0 0 1-8 8H58a8 8 0 0 1-8-8Z" />
            <path class="ods-art-fold" d="M54 115 84 88M146 115 116 88" />
            <circle class="ods-art-done" cx="136" cy="30" r="15" />
            <path class="ods-art-check" d="m129.500 30.500 4.500 4.500 8.500-9.500" />
            <circle class="ods-art-main" cx="30" cy="50" r="3" />
            <circle class="ods-art-light" cx="174" cy="58" r="4" />
            <path class="ods-art-ink" d="M168 96v8M164 100h8" />
        </template>
    </svg>
</template>
