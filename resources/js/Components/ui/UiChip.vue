<script setup lang="ts">
import { X } from '@lucide/vue';

defineProps<{ removable?: boolean }>();
const emit = defineEmits<{ click: []; remove: [] }>();
</script>

<template>
    <span class="inline-flex h-8 items-stretch overflow-hidden rounded-sm bg-ink-050 text-sm">
        <button type="button" class="px-3 hover:bg-ink-100" @click="emit('click')"><slot /></button>
        <button v-if="removable" type="button" class="border-l border-white px-2 hover:bg-ink-100" aria-label="Remover filtro" @click="emit('remove')"><X :size="16" /></button>
    </span>
</template>
