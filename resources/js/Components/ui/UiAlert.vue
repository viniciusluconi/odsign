<script setup lang="ts">
import { Info, CircleAlert, CircleCheck, TriangleAlert } from '@lucide/vue';

withDefaults(defineProps<{ tone?: 'info' | 'success' | 'warning' | 'danger' | 'accent'; title?: string }>(), { tone: 'info' });
</script>

<template>
    <div
        class="flex items-start gap-3 rounded-sm px-4 py-3 text-sm"
        :class="{ info: 'bg-info-100', success: 'bg-success-100', warning: 'bg-warning-100', danger: 'bg-danger-100', accent: 'bg-accent-100' }[tone]"
        role="alert"
    >
        <component
            :is="{ info: Info, success: CircleCheck, warning: TriangleAlert, danger: CircleAlert, accent: Info }[tone]"
            :size="20"
            class="mt-0.5 shrink-0"
            :class="{ info: 'text-info-600', success: 'text-success-600', warning: 'text-warning-600', danger: 'text-danger-600', accent: 'text-accent-600' }[tone]"
        />
        <div class="flex-1"><p v-if="title" class="font-semibold">{{ title }}</p><slot /></div>
        <slot name="action" />
    </div>
</template>
