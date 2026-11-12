<script setup lang="ts">
import type { Component } from 'vue';
import { Link } from '@inertiajs/vue3';

export interface PageTab {
    key: string;
    label: string;
    icon?: Component;
    count?: number;
    /** Bolinha de situação ao lado do rótulo. */
    tone?: 'success' | 'danger' | 'warning' | 'neutral' | null;
    /** Com href a aba vira link Inertia (rota própria); sem href, alterna o v-model. */
    href?: string;
}

/** Abas de seção das páginas do Superadmin: ícone, rótulo, contador ou bolinha de situação. */
defineProps<{ tabs: PageTab[]; label: string }>();
const model = defineModel<string>();
const dot = { success: 'bg-success-600', danger: 'bg-danger-600', warning: 'bg-warning-600', neutral: 'bg-ink-300' };
</script>

<template>
    <nav class="scrollbar-none relative mb-5 flex gap-6 overflow-x-auto border-b border-ink-100" :aria-label="label">
        <component
            :is="t.href ? Link : 'button'"
            v-for="t in tabs"
            :key="t.key"
            :href="t.href"
            :type="t.href ? undefined : 'button'"
            class="-mb-px flex shrink-0 items-center gap-2 border-b-3 px-1 pb-3 text-sm font-medium transition-colors"
            :class="model === t.key ? 'border-brand-900 text-ink-900' : 'border-transparent text-ink-700 hover:text-ink-900'"
            :aria-current="model === t.key ? 'page' : undefined"
            @click="!t.href && (model = t.key)"
        >
            <component :is="t.icon" v-if="t.icon" :size="18" class="shrink-0" />{{ t.label }}
            <span v-if="t.count !== undefined" class="rounded-full bg-ink-050 px-2 py-0.5 text-xs tabular-nums">{{ t.count }}</span>
            <span v-if="t.tone" class="h-2 w-2 rounded-full" :class="dot[t.tone]" aria-hidden="true" />
        </component>
    </nav>
</template>
