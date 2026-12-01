<script setup lang="ts">
import { X } from '@/icons';

/**
 * Chip fora dos menus: o filtro ativo (ex.: "Envio em massa: Lote 3" na lista de envelopes: clicar no texto abre o que
 * ele filtra; com `removable`, o X tira o filtro) ou a sugestão que entra com um clique (os documentos pedidos em
 * Preparar, com o ícone de 16 antes do texto). `removeLabel`: o nome do X para o leitor de tela. Vizinhos a `gap-2`.
 */
withDefaults(defineProps<{ removable?: boolean; removeLabel?: string }>(), { removeLabel: 'Remover filtro' });
const emit = defineEmits<{ click: []; remove: [] }>();
</script>

<template>
    <!-- 32 px de altura com a área de toque de 40 (ods-hit, por isso sem overflow-hidden: os cantos vêm de cada botão); o X
         com 40 px de largura, para o toque no X não cair no texto e vice-versa. -->
    <span class="inline-flex h-8 items-stretch rounded-full bg-muted text-sm font-medium">
        <button type="button" class="ods-hit inline-flex items-center gap-1 px-3 hover:bg-ink-100" :class="removable ? 'rounded-l-full' : 'rounded-full'" @click="emit('click')"><slot /></button>
        <button v-if="removable" type="button" class="ods-hit flex w-10 items-center justify-center rounded-r-full border-l border-background hover:bg-ink-100" :aria-label="removeLabel" @click="emit('remove')"><X :size="16" /></button>
    </span>
</template>
