<script setup lang="ts">
defineProps<{ text: string; position?: 'top' | 'bottom' }>();
</script>

<template>
    <span class="group relative inline-flex">
        <slot />
        <span
            role="tooltip"
            class="pointer-events-none absolute left-1/2 z-[70] -translate-x-1/2 rounded-sm border border-ink-100 bg-white px-2 py-1 text-xs whitespace-nowrap text-ink-900 opacity-0 shadow-menu transition-opacity group-hover:opacity-100 group-focus-within:opacity-100"
            :class="position === 'bottom' ? 'top-full mt-1' : 'bottom-full mb-1'"
            >{{ text }}</span
        >
    </span>
</template>
