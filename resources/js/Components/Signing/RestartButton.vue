<script lang="ts">
import type { InjectionKey, Ref } from 'vue';

/** Recomeço dos links de teste (App\Services\SigningTestLinks), fornecido pela página de assinatura só neles. */
export const RESTART: InjectionKey<{ busy: Ref<boolean>; run: () => void }> = Symbol('signing-restart');
</script>

<script setup lang="ts">
import { inject } from 'vue';
import { RotateCcw } from '@/icons';

/**
 * Começar de novo, só com o ícone, nos links de teste: fica no cabeçalho da página e ao lado do Fechar nas telas da câmera,
 * com a classe do botão vizinho. Nos envelopes de verdade não existe (nada é fornecido e nada aparece).
 */
const restart = inject(RESTART, null);
</script>

<template>
    <button v-if="restart" v-tooltip.bottom="'Começar de novo'" type="button" class="disabled:opacity-40" :disabled="restart.busy.value" aria-label="Começar de novo" @click="restart.run()"><RotateCcw :size="24" /></button>
</template>
