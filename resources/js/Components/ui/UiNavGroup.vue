<script setup lang="ts">
import { useId } from 'vue';
import { ChevronDown } from '@/icons';
import UiCollapse from './UiCollapse.vue';

defineProps<{ label: string; active?: boolean; nested?: boolean }>();
const open = defineModel<boolean>('open', { default: false });
const id = useId();
</script>

<template>
    <div>
        <button type="button" class="ods-nav-item ods-subnav-toggle" :class="{ 'ods-subnav-item': nested }" :aria-expanded="open" :aria-controls="id" :data-section-active="active" @click="open = !open">
            <slot name="icon" /><span class="min-w-0 flex-1 truncate">{{ label }}</span><slot name="badge" />
            <ChevronDown :size="16" class="shrink-0 transition-transform" :class="{ 'rotate-180': open }" />
        </button>
        <UiCollapse :id="id" :open="open"><div class="ods-subnav"><slot /></div></UiCollapse>
    </div>
</template>
