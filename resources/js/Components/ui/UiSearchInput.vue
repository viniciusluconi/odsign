<script setup lang="ts">
import { ref } from 'vue';
import { Search } from '@/icons';

/**
 * Campo de pesquisa padrão (listas e cabeçalho), a busca do Firebase: pílula de 40 px com o fundo
 * surface-container-high, a lupa à esquerda e sem contorno até o foco (2 px no primary). Atributos extras vão para o
 * <input>; a largura vem de `class`. `caption`: rótulo de 13 px acima (nos filtros). `pill` continua aceito (a busca já
 * é em pílula; era a busca de conversas do Chat do Superadmin).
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
        <span class="ods-search">
            <Search :size="20" class="ods-search-icon" aria-hidden="true" />
            <input
                ref="input"
                v-model="model"
                v-bind="{ ...$attrs, class: undefined }"
                type="search"
                :placeholder="placeholder"
                :aria-label="label ?? placeholder ?? caption"
                class="ods-search-input"
            />
        </span>
    </label>
</template>
