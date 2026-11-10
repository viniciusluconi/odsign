<script setup lang="ts">
import { ChevronRight } from '@lucide/vue';

defineProps<{ steps: { label: string; href?: string }[]; current: number }>();
</script>

<template>
    <nav class="flex items-center gap-2 text-sm" aria-label="Etapas">
        <template v-for="(s, i) in steps" :key="i">
            <a v-if="s.href && i < current" :href="s.href" class="underline underline-offset-2 hover:text-accent-600">{{ s.label }}</a>
            <span v-else :class="i === current ? 'font-medium' : 'text-ink-500'" :aria-current="i === current ? 'step' : undefined">{{ s.label }}</span>
            <ChevronRight v-if="i < steps.length - 1" :size="16" class="text-ink-500" />
        </template>
    </nav>
</template>
