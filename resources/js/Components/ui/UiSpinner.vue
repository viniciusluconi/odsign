<script setup lang="ts">
withDefaults(defineProps<{ size?: 'sm' | 'md' | 'lg'; label?: string }>(), { size: 'md', label: 'Carregando...' });
</script>

<template>
    <span role="status" :aria-label="label" class="inline-block animate-spin rounded-full border-2 border-ink-100 border-t-accent-600" :class="{ 'h-4 w-4': size === 'sm', 'h-6 w-6': size === 'md', 'h-12 w-12 border-4': size === 'lg' }" />
</template>
