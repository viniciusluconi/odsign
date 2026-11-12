<script setup lang="ts">
import UiFilterMenu from '@/Components/ui/UiFilterMenu.vue';

/** Filtro rápido das listas do Superadmin (ex.: "Ativas"), no mesmo chip dos filtros do app, com contagem. pill: chip do WhatsApp (Chat). */
withDefaults(defineProps<{ views: { key: string; label: string; count?: number }[]; label?: string; pill?: boolean }>(), { label: 'Situação', pill: false });
const model = defineModel<string>();
</script>

<template>
    <UiFilterMenu :model-value="model" :label="label" :pill="pill" :options="views.map((v) => ({ value: v.key, label: v.label, count: v.count }))" @update:model-value="(v) => (model = String(v))" />
</template>
