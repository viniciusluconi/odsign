<script setup lang="ts">
import { useId } from 'vue';

/**
 * Grupo de opções exclusivas (radiogroup), a opção do Material 3 (20 px, anel de 2 px e ponto de 10 no primary, camada de
 * estado redonda de 40 px, o texto a 14 px dela): cada opção com o rótulo clicável e a `description` embaixo. `inline`
 * deixa as opções lado a lado e `grid`, em duas colunas alinhadas. Dê o nome do grupo com `aria-label` ou
 * `aria-labelledby` (vão para o radiogroup). O nome de cada opção é só o rótulo (aria-labelledby) e a descrição é a
 * descrição dela (aria-describedby), para não ser lida duas vezes. O cursor vem do app.css.
 */
defineProps<{ options: { value: string | number; label: string; description?: string }[]; name: string; inline?: boolean; grid?: boolean }>();
const model = defineModel<string | number | null>();
const uid = useId();
</script>

<template>
    <div :class="grid ? 'ods-radio-group--grid' : ['flex gap-4 pointer-coarse:gap-6', inline ? 'flex-row flex-wrap' : 'flex-col']" role="radiogroup">
        <label v-for="(o, i) in options" :key="o.value" class="ods-choice">
            <input
                v-model="model"
                type="radio"
                :name="name"
                :value="o.value"
                :aria-labelledby="o.description ? `${uid}-${i}-label` : undefined"
                :aria-describedby="o.description ? `${uid}-${i}-desc` : undefined"
                class="ods-radio-input"
            />
            <span><span :id="`${uid}-${i}-label`">{{ o.label }}</span><span v-if="o.description" :id="`${uid}-${i}-desc`" class="ods-choice-description">{{ o.description }}</span></span>
        </label>
    </div>
</template>
