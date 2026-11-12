<script setup lang="ts">
withDefaults(defineProps<{ tone?: 'neutral' | 'success' | 'danger' | 'warning' | 'info' | 'accent' }>(), { tone: 'neutral' });
</script>

<template>
    <span
        class="inline-flex items-center gap-1 rounded-sm px-2 py-0.5 text-xs font-medium"
        :class="{
            neutral: 'bg-ink-050 text-ink-900',
            success: 'bg-success-100 text-success-600',
            danger: 'bg-danger-100 text-danger-600',
            warning: 'bg-warning-100 text-warning-600',
            info: 'bg-info-100 text-info-600',
            accent: 'bg-accent-100 text-accent-600',
        }[tone]"
        ><slot
    /></span>
</template>
