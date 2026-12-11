<script setup lang="ts">
import { nextTick, ref } from 'vue';
import { DarkMode, Sun, TextDecrease, TextIncrease } from '@/icons';
/**
 * Aparência por navegador (tema e tamanho do texto), numa linha com o nome do tema: na gaveta do menu no celular (saiu da
 * barra superior do computador em 09/12/2026).
 */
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
        <div role="group" aria-label="Tamanho do texto" class="ods-appearance-group">
            <button ref="bigger" type="button" class="ods-icon-button" aria-label="Aumentar texto" :disabled="scale >= 2" @click="resize(1)"><TextIncrease :size="20" /></button>
            <button ref="smaller" type="button" class="ods-icon-button" aria-label="Diminuir texto" :disabled="scale <= -1" @click="resize(-1)"><TextDecrease :size="20" /></button>
        </div>
        <button
            type="button"
            class="ods-icon-button"
            :aria-label="dark ? 'Usar o modo claro' : 'Usar o modo escuro'"
            :aria-pressed="dark"
            @click="dark = !dark"
        >
            <component :is="dark ? Sun : DarkMode" :size="20" />
        </button>
        <span class="ods-appearance-label">{{ dark ? 'Modo escuro' : 'Modo claro' }}</span>
    </div>
</template>
