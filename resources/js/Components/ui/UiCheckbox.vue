<script setup lang="ts">
defineProps<{ label?: string; description?: string; disabled?: boolean; indeterminate?: boolean }>();
const model = defineModel<boolean>();
</script>

<template>
    <label class="inline-flex cursor-pointer items-start gap-2 text-sm" :class="{ 'cursor-not-allowed opacity-50': disabled }">
        <input v-model="model" type="checkbox" :disabled="disabled" :indeterminate="indeterminate" class="mt-0.5 h-4 w-4 shrink-0 rounded-sm border-ink-500 accent-accent-600" />
        <span v-if="label || $slots.default">
            <slot>{{ label }}</slot>
            <span v-if="description" class="block text-xs text-ink-700">{{ description }}</span>
        </span>
    </label>
</template>
