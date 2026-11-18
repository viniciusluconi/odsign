<script setup lang="ts">
import { Info } from '@/icons';
import UiTooltip from './UiTooltip.vue';

/**
 * ⓘ ao lado do rótulo de um campo, com a explicação numa dica (UiTooltip): o ícone de 16 em ultramar, a área de toque de
 * 40 px (ods-hit) e o nome do botão em `label` ("Sobre o papel"); o leitor de tela lê a explicação como descrição do
 * botão. No celular, tocar abre a dica (o foco a mostra). Classes (ex.: `mb-1` para alinhar ao rótulo) vão para o invólucro.
 */
defineProps<{ text: string; label: string }>();
</script>

<template>
    <UiTooltip :text="text">
        <button type="button" class="ods-hit inline-flex text-accent-600" :aria-label="label"><Info :size="16" /></button>
    </UiTooltip>
</template>
