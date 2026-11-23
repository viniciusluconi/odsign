<script setup lang="ts">
import { useId } from 'vue';

/**
 * Grupo de opções exclusivas (radiogroup): cada opção com o rótulo clicável e a `description` embaixo. `inline` deixa as
 * opções lado a lado. Dê o nome do grupo com `aria-label` ou `aria-labelledby` (vão para o radiogroup). O nome de cada
 * opção é só o rótulo (aria-labelledby) e a descrição é a descrição dela (aria-describedby), para não ser lida duas
 * vezes. O cursor vem do app.css.
 */
defineProps<{ options: { value: string | number; label: string; description?: string }[]; name: string; inline?: boolean }>();
const model = defineModel<string | number | null>();
const uid = useId();
</script>

<template>
    <div class="flex gap-4" :class="inline ? 'flex-row flex-wrap' : 'flex-col'" role="radiogroup">
        <label v-for="(o, i) in options" :key="o.value" class="inline-flex items-start gap-2 text-sm">
            <input
                v-model="model"
                type="radio"
                :name="name"
                :value="o.value"
                :aria-labelledby="o.description ? `${uid}-${i}-label` : undefined"
                :aria-describedby="o.description ? `${uid}-${i}-desc` : undefined"
                class="ods-radio-input mt-0.5 h-4 w-4 accent-accent-600"
            />
            <span><span :id="`${uid}-${i}-label`">{{ o.label }}</span><span v-if="o.description" :id="`${uid}-${i}-desc`" class="block text-xs text-ink-700">{{ o.description }}</span></span>
        </label>
    </div>
</template>
