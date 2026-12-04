<script setup lang="ts">
import { nextTick, ref } from 'vue';
import { DarkMode, Sun, TextDecrease, TextIncrease } from '@/icons';
/**
 * Aparência por navegador (tema e tamanho do texto). `compact`: na barra superior do computador, só os botões de ícone,
 * com as dicas abaixo; sem ele, uma linha com o nome do tema (gaveta do menu no celular).
 */
defineProps<{ compact?: boolean }>();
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
    <div class="ods-appearance" :class="{ 'ods-appearance--compact': compact }">
        <div role="group" aria-label="Tamanho do texto" class="ods-appearance-group">
            <button ref="bigger" type="button" class="ods-icon-button" aria-label="Aumentar texto" :disabled="scale >= 2" v-tooltip.bottom="compact ? 'Aumentar texto' : null" @click="resize(1)"><TextIncrease :size="compact ? 24 : 20" /></button>
            <button ref="smaller" type="button" class="ods-icon-button" aria-label="Diminuir texto" :disabled="scale <= -1" v-tooltip.bottom="compact ? 'Diminuir texto' : null" @click="resize(-1)"><TextDecrease :size="compact ? 24 : 20" /></button>
        </div>
        <button
            type="button"
            class="ods-icon-button"
            :aria-label="dark ? 'Usar o modo claro' : 'Usar o modo escuro'"
            :aria-pressed="dark"
            v-tooltip.bottom="compact ? (dark ? 'Modo claro' : 'Modo escuro') : null"
            @click="dark = !dark"
        >
            <component :is="dark ? Sun : DarkMode" :size="compact ? 24 : 20" />
        </button>
        <span v-if="!compact" class="ods-appearance-label">{{ dark ? 'Modo escuro' : 'Modo claro' }}</span>
    </div>
</template>
