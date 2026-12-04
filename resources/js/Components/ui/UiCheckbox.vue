<script setup lang="ts" generic="T extends boolean | (string | number)[]">
import { useId } from 'vue';

/**
 * Caixa de seleção do Material 3 (18 px, raio 2, marcada no primary com o `check`, camada de estado redonda de 40 px)
 * com o rótulo ao lado (o texto todo é clicável) e, embaixo, a `description` em 12 px, ligada à caixa
 * por aria-describedby. O v-model é um sim/não ou, com `value`, a lista dos marcados (a seleção das linhas de uma tabela:
 * `v-model="selected" :value="linha.id"`). Sem rótulo visível (cabeçalho e linhas de tabela), passe `aria-label`: ele vai
 * para a própria caixa (no rótulo em volta, o leitor de tela não o lia). Com `description`, o nome da caixa é só o
 * rótulo (aria-labelledby), para a descrição não ser lida duas vezes. O cursor vem do app.css.
 */
defineProps<{ label?: string; description?: string; disabled?: boolean; indeterminate?: boolean; ariaLabel?: string; value?: string | number }>();
// O tipo segue o do v-model: sim/não, ou a lista dos marcados com `value`.
const model = defineModel<T>();
const uid = useId();
</script>

<template>
    <!-- Sem texto (linhas e cabeçalho de tabela), a caixa ganha a área de toque de 40 (ods-hit) no rótulo em volta. -->
    <label class="ods-choice" :class="{ 'ods-hit': !label && !$slots.default }" :data-disabled="disabled ? 'true' : undefined">
        <input
            v-model="model"
            type="checkbox"
            :value="value"
            :disabled="disabled"
            :indeterminate="indeterminate"
            :aria-label="ariaLabel"
            :aria-labelledby="!ariaLabel && description && (label || $slots.default) ? `${uid}-label` : undefined"
            :aria-describedby="description ? `${uid}-desc` : undefined"
            class="ods-checkbox-input"
        />
        <span v-if="label || $slots.default">
            <span :id="`${uid}-label`"><slot>{{ label }}</slot></span>
            <span v-if="description" :id="`${uid}-desc`" class="ods-choice-description">{{ description }}</span>
        </span>
    </label>
</template>
