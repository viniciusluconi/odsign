<script setup lang="ts">
import UiSearchInput from '@/Components/ui/UiSearchInput.vue';

/** Busca das listas do Superadmin: o mesmo campo de pesquisa do app (UiSearchInput). pill: formato da busca do WhatsApp (Chat). */
withDefaults(defineProps<{ placeholder: string; label?: string; width?: string; pill?: boolean }>(), { label: undefined, width: 'w-72', pill: false });
const model = defineModel<string>();
</script>

<template>
    <UiSearchInput v-model="model" :class="width" :placeholder="placeholder" :label="label ?? placeholder" :pill="pill" />
</template>
