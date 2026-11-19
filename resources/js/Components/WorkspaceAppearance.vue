<script setup lang="ts">
import { Sun } from '@/icons';

const dark = defineModel<boolean>('dark', { required: true });
const scale = defineModel<number>('scale', { required: true });
</script>

<template>
    <div class="ods-appearance">
        <span class="ods-mode-label">{{ dark ? 'Modo escuro' : 'Modo claro' }}</span>
        <div role="group" aria-label="Aparência" class="ods-tool-group">
            <button type="button" aria-label="Modo claro" :aria-pressed="!dark" v-tooltip.bottom="'Modo claro'" @click="dark = false"><Sun :size="18" /></button>
            <button type="button" aria-label="Modo escuro" :aria-pressed="dark" v-tooltip.bottom="'Modo escuro'" @click="dark = true"><span class="ods-moon" aria-hidden="true">☾</span></button>
        </div>
        <div role="group" aria-label="Tamanho do texto" class="ods-tool-group">
            <button type="button" aria-label="Aumentar texto" :disabled="scale >= 2" v-tooltip.bottom="'Aumentar texto'" @click="scale++">A+</button>
            <button type="button" aria-label="Diminuir texto" :disabled="scale <= -1" v-tooltip.bottom="'Diminuir texto'" @click="scale--">A−</button>
        </div>
    </div>
</template>
