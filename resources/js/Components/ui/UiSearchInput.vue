<script setup lang="ts">
import { ref } from 'vue';
import { Search } from '@/icons';

/**
 * Campo de pesquisa padrão (listas e cabeçalho). Atributos extras vão para o <input>; a largura vem de `class`.
 * pill: arredondado e preenchido, sem borda, como a busca de conversas do WhatsApp (Chat do Superadmin).
 */
defineOptions({ inheritAttrs: false });
defineProps<{ placeholder?: string; label?: string; caption?: string; pill?: boolean }>();
const model = defineModel<string | null>();
const input = ref<HTMLInputElement>();
defineExpose({ focus: () => input.value?.focus(), blur: () => input.value?.blur(), el: input });
</script>

<template>
    <label class="relative block" :class="$attrs.class">
        <span v-if="caption" class="ods-filter-label">{{ caption }}</span>
        <span class="relative block">
            <Search :size="20" class="pointer-events-none absolute top-1/2 -translate-y-1/2 text-ink-700" :class="pill ? 'left-4' : 'left-3'" aria-hidden="true" />
            <input
                ref="input"
                v-model="model"
                v-bind="{ ...$attrs, class: undefined }"
                type="search"
                :placeholder="placeholder"
                :aria-label="label ?? placeholder ?? caption"
                class="ods-field block w-full border"
                :class="pill ? 'rounded-full border-panel-edge bg-workspace pr-4 pl-11' : 'border-control-edge bg-surface pr-3 pl-10'"
            />
        </span>
    </label>
</template>
