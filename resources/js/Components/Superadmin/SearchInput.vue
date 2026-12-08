<script setup lang="ts">
import UiSearchInput from '@/Components/ui/UiSearchInput.vue';

/** Busca das listas do Superadmin: o mesmo campo de pesquisa do app (UiSearchInput), na largura dele. */
defineProps<{ placeholder: string; label?: string }>();
const model = defineModel<string>();
</script>

<template>
    <UiSearchInput v-model="model" :placeholder="placeholder" :label="label ?? placeholder" />
</template>
