<script setup lang="ts">
import { ref } from 'vue';
import { Search } from '@/icons';

/**
 * Campo de pesquisa padrão, a busca das listas do Firebase: 36 px, raio 12, fundo on-surface a 8%, a lupa de 20 à esquerda
 * e sem contorno até o foco (2 px no primary); na barra superior, a pílula de 40. Atributos extras vão para o <input>. No
 * UiFilterBar ela já tem os 340 px do Firebase (a linha toda no celular); fora dele, a largura vem de `class`. `caption`: o
 * rótulo de 13 px em cima, que só aparece nos formulários de filtros (a janela Mais filtros).
 */
defineOptions({ inheritAttrs: false });
defineProps<{ placeholder?: string; label?: string; caption?: string }>();
const model = defineModel<string | null>();
const input = ref<HTMLInputElement>();
defineExpose({ focus: () => input.value?.focus(), blur: () => input.value?.blur(), el: input });
</script>

<template>
    <label class="ods-search-field relative block" :class="$attrs.class">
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
