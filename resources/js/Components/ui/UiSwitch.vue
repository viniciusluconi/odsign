<script setup lang="ts">
import { useId } from 'vue';

/**
 * Interruptor (role switch) com o rótulo ao lado e a `description` embaixo, ligada ao botão por aria-describedby. Sem
 * texto visível (coluna "Ligada" de uma tabela), `aria-label` é o nome do botão para o leitor de tela. Preferências
 * salvam a cada mudança, sem botão Salvar. Desabilitado com uma razão que não é óbvia: envolva no UiTooltip. Desligado,
 * o trilho fica em ink-500 (contraste de 3:1 com o branco, o mínimo de um controle; o ink-300 sumia). O trilho de 20 px
 * tem a área de toque de 40 (ods-hit), para a coluna sem texto de uma tabela. O nome do botão é só o rótulo
 * (aria-labelledby): a descrição, que fica dentro do mesmo <label>, não é lida duas vezes.
 */
defineProps<{ label?: string; description?: string; disabled?: boolean; ariaLabel?: string }>();
const model = defineModel<boolean>();
const uid = useId();
</script>

<template>
    <label class="inline-flex items-center gap-3 text-sm" :class="{ 'opacity-50': disabled }">
        <button
            type="button"
            role="switch"
            :aria-label="ariaLabel"
            :aria-labelledby="!ariaLabel && (label || $slots.default) ? `${uid}-label` : undefined"
            :aria-checked="!!model"
            :aria-describedby="description ? `${uid}-desc` : undefined"
            :disabled="disabled"
            class="ods-switch ods-hit relative h-5 w-9 shrink-0 rounded-full transition-colors duration-200"
            :class="model ? 'bg-accent-600' : 'bg-ink-500'"
            @click="model = !model"
        >
            <span class="ods-switch-knob absolute top-0.5 left-0.5 h-4 w-4 rounded-full bg-white shadow-sm transition-transform duration-200" :class="model ? 'translate-x-4' : ''" />
        </button>
        <span v-if="label || $slots.default">
            <span :id="`${uid}-label`"><slot>{{ label }}</slot></span>
            <span v-if="description" :id="`${uid}-desc`" class="block text-xs text-ink-700">{{ description }}</span>
        </span>
    </label>
</template>
