<script setup lang="ts">
import { Info, CircleAlert, CircleCheck, TriangleAlert } from '@/icons';

withDefaults(defineProps<{ tone?: 'info' | 'success' | 'warning' | 'danger' | 'accent'; title?: string }>(), { tone: 'info' });
</script>

<template>
    <div
        class="flex items-start gap-3 rounded-canto-lg border px-4 py-3 text-sm"
        :class="
            {
                info: 'border-info-600 bg-info-100',
                success: 'border-success-600 bg-success-100',
                warning: 'border-warning-600 bg-warning-100',
                danger: 'border-danger-600 bg-danger-100',
                accent: 'border-accent-600 bg-accent-100',
            }[tone]
        "
        role="alert"
    >
        <component
            :is="{ info: Info, success: CircleCheck, warning: TriangleAlert, danger: CircleAlert, accent: Info }[tone]"
            :size="20"
            filled
            class="shrink-0"
            :class="{ info: 'text-info-600', success: 'text-success-600', warning: 'text-warning-600', danger: 'text-danger-600', accent: 'text-accent-600' }[tone]"
        />
        <div class="flex-1"><p v-if="title" class="font-semibold">{{ title }}</p><slot /></div>
        <slot name="action" />
    </div>
</template>
