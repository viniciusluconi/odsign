<script setup lang="ts">
import type { Component } from 'vue';
import { Link } from '@inertiajs/vue3';
import { ChevronRight } from '@/icons';

defineProps<{ label: string; href?: string; icon?: Component }>();
</script>

<template>
    <component :is="href ? Link : 'div'" :href="href" class="ods-panel @container block p-3.5 sm:p-4">
        <div class="ods-metric-head">
            <span v-if="icon" class="ods-metric-icon" aria-hidden="true"><component :is="icon" :size="18" /></span>
            <span class="ods-metric-label flex-1">{{ label }}</span>
            <ChevronRight v-if="href" :size="16" class="shrink-0 text-ink-700" aria-hidden="true" />
        </div>
        <div class="mt-3"><slot /></div>
    </component>
</template>
