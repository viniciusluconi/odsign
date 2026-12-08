<script setup lang="ts">
import UiFilterMenu from '@/Components/ui/UiFilterMenu.vue';

/** Filtro rápido das listas do Superadmin (ex.: "Ativas"), no mesmo chip dos filtros do app, com contagem. A primeira opção é a da lista recém-aberta: nela o chip fica neutro. */
withDefaults(defineProps<{ views: { key: string; label: string; count?: number }[]; label?: string }>(), { label: 'Situação' });
const model = defineModel<string>();
</script>

<template>
    <UiFilterMenu :model-value="model" :label="label" :default-value="views[0]?.key" :options="views.map((v) => ({ value: v.key, label: v.label, count: v.count }))" @update:model-value="(v) => (model = String(v))" />
</template>
