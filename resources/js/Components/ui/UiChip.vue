<script setup lang="ts">
import { X } from '@/icons';

/**
 * Chip de filtro ativo fora dos menus (ex.: "Envio em massa: Lote 3" na lista de envelopes): clicar no texto abre o que
 * ele filtra (`click`); com `removable`, o X tira o filtro (`remove`). `removeLabel`: o nome do X para o leitor de tela.
 */
withDefaults(defineProps<{ removable?: boolean; removeLabel?: string }>(), { removeLabel: 'Remover filtro' });
const emit = defineEmits<{ click: []; remove: [] }>();
</script>

<template>
    <!-- 32 px de altura com a área de toque de 40 (ods-hit, por isso sem overflow-hidden: os cantos vêm de cada botão); o X
         com 40 px de largura, para o toque no X não cair no texto e vice-versa. -->
    <span class="inline-flex h-8 items-stretch rounded-sm bg-ink-050 text-sm">
        <button type="button" class="ods-hit px-3 hover:bg-ink-100" :class="removable ? 'rounded-l-sm' : 'rounded-sm'" @click="emit('click')"><slot /></button>
        <button v-if="removable" type="button" class="ods-hit flex w-10 items-center justify-center rounded-r-sm border-l border-white hover:bg-ink-100" :aria-label="removeLabel" @click="emit('remove')"><X :size="16" /></button>
    </span>
</template>
