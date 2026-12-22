<script setup lang="ts">
import { X } from '@/icons';
import RestartButton from '@/Components/Signing/RestartButton.vue';

/**
 * Cartão das telas fora da câmera (introdução, conclusão, erro da câmera e continuar no celular) do documento pessoal
 * (IdDocumentCapture) e da selfie com documento (SelfieCapture): o fundo claro sobre a câmera, o cartão centralizado no
 * computador (no topo, rolando, no celular) e o Fechar de 40 px no canto. O conteúdo vem no slot.
 */
const emit = defineEmits<{ close: [] }>();
</script>

<template>
    <div class="flex flex-1 items-start justify-center overflow-y-auto bg-canvas p-4 text-on-surface sm:items-center-safe">
        <div class="ods-panel relative w-full max-w-lg p-6 sm:p-8">
            <RestartButton class="absolute top-3 right-14 flex h-10 w-10 items-center justify-center rounded-full text-on-surface-variant hover:bg-surface-container-high" />
            <button type="button" class="absolute top-3 right-3 flex h-10 w-10 items-center justify-center rounded-full text-on-surface-variant hover:bg-surface-container-high" aria-label="Fechar" @click="emit('close')"><X :size="24" /></button>
            <slot />
        </div>
    </div>
</template>
