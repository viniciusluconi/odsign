<script setup lang="ts">
import { X } from '@/icons';

/**
 * Chip do Material 3 fora dos menus (32 px, raio 8, 14/20 500): o filtro ativo (ex.: "Envio em massa: Lote 3" na lista de
 * envelopes: clicar no texto abre o que ele filtra; com `removable`, o X tira o filtro), no contêiner do primary como
 * chip de entrada, ou a sugestão que entra com um clique (os documentos pedidos em Preparar, com o ícone de 18 antes do
 * texto), contornada. `selected`: a sugestão que já está em uso (as variáveis do texto do SMS), no contêiner do primary.
 * `removeLabel`: o nome do X para o leitor de tela. Vizinhos a `gap-2`.
 */
withDefaults(defineProps<{ removable?: boolean; removeLabel?: string; selected?: boolean }>(), { removeLabel: 'Remover filtro' });
const emit = defineEmits<{ click: []; remove: [] }>();
</script>

<template>
    <!-- 32 px de altura com a área de toque de 40 (ods-hit); o X com 32 px de largura, para o toque no X não cair no texto. -->
    <span v-if="removable" class="ods-chip-group">
        <button type="button" class="ods-chip ods-hit" @click="emit('click')"><slot /></button>
        <button type="button" class="ods-chip ods-hit" :aria-label="removeLabel" @click="emit('remove')"><X :size="18" /></button>
    </span>
    <button v-else type="button" class="ods-chip ods-hit" :data-selected="selected ? 'true' : undefined" @click="emit('click')"><slot /></button>
</template>
