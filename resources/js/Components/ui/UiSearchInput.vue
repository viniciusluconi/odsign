<script setup lang="ts">
import { ref } from 'vue';
import { Search } from '@lucide/vue';

/** Campo de pesquisa padrão (listas e cabeçalho). Atributos extras vão para o <input>; a largura vem de `class`. */
defineOptions({ inheritAttrs: false });
defineProps<{ placeholder?: string; label?: string }>();
const model = defineModel<string | null>();
const input = ref<HTMLInputElement>();
defineExpose({ focus: () => input.value?.focus(), blur: () => input.value?.blur(), el: input });
</script>

<template>
    <label class="relative block" :class="$attrs.class">
        <Search :size="18" class="pointer-events-none absolute top-1/2 left-3 -translate-y-1/2 text-ink-700" aria-hidden="true" />
        <input
            ref="input"
            v-model="model"
            v-bind="{ ...$attrs, class: undefined }"
            type="search"
            :placeholder="placeholder"
            :aria-label="label ?? placeholder"
            class="block h-10 w-full rounded-sm border border-ink-500 bg-white pr-3 pl-10"
        />
    </label>
</template>
