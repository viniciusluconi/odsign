<script setup lang="ts">
import { computed } from 'vue';
import { initials } from '@/lib/format';
import tokens from '@/tokens.json';

const props = withDefaults(defineProps<{ name?: string | null; text?: string; colorIndex?: number; size?: 'sm' | 'md' }>(), { size: 'md' });
const label = computed(() => props.text ?? initials(props.name));
const bg = computed(() => (props.colorIndex !== undefined ? tokens.color.recipient[props.colorIndex % 6] : '#CAF4FC'));
</script>

<template>
    <span class="inline-flex shrink-0 items-center justify-center rounded-full font-semibold text-ink-900" :class="size === 'sm' ? 'h-7 w-7 text-xs' : 'h-10 w-10 text-sm'" :style="{ background: bg }" aria-hidden="true">{{ label }}</span>
</template>
