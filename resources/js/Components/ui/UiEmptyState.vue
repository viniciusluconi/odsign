<script setup lang="ts">
import { Inbox } from '@lucide/vue';

defineProps<{ title: string; description?: string }>();
</script>

<template>
    <div class="flex flex-col items-center justify-center px-6 py-16 text-center">
        <div class="mb-4 flex h-14 w-14 items-center justify-center rounded-full bg-ink-050 text-ink-700"><slot name="icon"><Inbox :size="28" /></slot></div>
        <h3 class="text-lg font-medium">{{ title }}</h3>
        <p v-if="description" class="mt-1 max-w-md text-sm text-ink-700">{{ description }}</p>
        <div v-if="$slots.default" class="mt-5"><slot /></div>
    </div>
</template>
