<script setup lang="ts">
import { nextTick, ref } from 'vue';
import { Sun } from '@/icons';

const dark = defineModel<boolean>('dark', { required: true });
const scale = defineModel<number>('scale', { required: true });

const bigger = ref<HTMLButtonElement | null>(null);
const smaller = ref<HTMLButtonElement | null>(null);
/** No limite, o botão usado fica desabilitado: o foco passa ao outro, em vez de cair no início da página (teclado). */
async function resize(step: 1 | -1) {
    scale.value += step;
    await nextTick();
    const [used, other] = step > 0 ? [bigger.value, smaller.value] : [smaller.value, bigger.value];
    if (used?.disabled && document.activeElement !== other) other?.focus();
}
</script>

<template>
    <div class="ods-appearance">
        <span class="ods-mode-label">{{ dark ? 'Modo escuro' : 'Modo claro' }}</span>
        <div role="group" aria-label="Aparência" class="ods-tool-group">
            <button type="button" aria-label="Modo claro" :aria-pressed="!dark" v-tooltip.bottom="'Modo claro'" @click="dark = false"><Sun :size="18" /></button>
            <button type="button" aria-label="Modo escuro" :aria-pressed="dark" v-tooltip.bottom="'Modo escuro'" @click="dark = true"><span class="ods-moon" aria-hidden="true">☾</span></button>
        </div>
        <div role="group" aria-label="Tamanho do texto" class="ods-tool-group">
            <button ref="bigger" type="button" aria-label="Aumentar texto" :disabled="scale >= 2" v-tooltip.bottom="'Aumentar texto'" @click="resize(1)">A+</button>
            <button ref="smaller" type="button" aria-label="Diminuir texto" :disabled="scale <= -1" v-tooltip.bottom="'Diminuir texto'" @click="resize(-1)">A−</button>
        </div>
    </div>
</template>
