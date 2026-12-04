<script setup lang="ts">
import { useId } from 'vue';
import { Check } from '@/icons';

/**
 * Interruptor do Material 3 (role switch, 52 × 32: desligado com o trilho claro, a borda de 2 px e a bolinha de 16;
 * ligado com o trilho no primary e a bolinha de 24 com o `check`; pressionado, a bolinha cresce para 28) com o rótulo ao
 * lado e a `description` embaixo, ligada ao botão por aria-describedby. Sem texto visível (coluna "Ligada" de uma
 * tabela), `aria-label` é o nome do botão para o leitor de tela. Preferências salvam a cada mudança, sem botão Salvar.
 * Desabilitado com uma razão que não é óbvia: envolva no UiTooltip. O nome do botão é só o rótulo (aria-labelledby): a
 * descrição, que fica dentro do mesmo <label>, não é lida duas vezes.
 */
defineProps<{ label?: string; description?: string; disabled?: boolean; ariaLabel?: string }>();
const model = defineModel<boolean>();
const uid = useId();
</script>

<template>
    <label class="ods-choice items-center" :data-disabled="disabled ? 'true' : undefined">
        <button
            type="button"
            role="switch"
            :aria-label="ariaLabel"
            :aria-labelledby="!ariaLabel && (label || $slots.default) ? `${uid}-label` : undefined"
            :aria-checked="!!model"
            :aria-describedby="description ? `${uid}-desc` : undefined"
            :disabled="disabled"
            class="ods-switch"
            @click="model = !model"
        >
            <span class="ods-switch-handle" aria-hidden="true"><Check :size="16" /></span>
        </button>
        <span v-if="label || $slots.default">
            <span :id="`${uid}-label`"><slot>{{ label }}</slot></span>
            <span v-if="description" :id="`${uid}-desc`" class="ods-choice-description">{{ description }}</span>
        </span>
    </label>
</template>
