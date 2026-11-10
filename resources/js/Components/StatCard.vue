<script setup lang="ts">
import { computed, type Component } from 'vue';
import { Link } from '@inertiajs/vue3';
import { ChevronRight } from '@lucide/vue';

/**
 * Card compacto de indicador (mesmo visual do ResourceCard, sem gráfico): rótulo, valor em
 * destaque e detalhe. Com `href` vira link com seta; com `icon`, mostra um ícone de status à direita.
 */
const props = withDefaults(
    defineProps<{
        label: string;
        value: string | number;
        detail?: string | null;
        tone?: 'default' | 'accent' | 'success' | 'warning' | 'danger' | 'muted';
        href?: string;
        icon?: Component;
    }>(),
    { tone: 'default', detail: null, href: undefined, icon: undefined },
);

const toneClass = computed(
    () =>
        ({
            default: 'text-ink-900',
            accent: 'text-accent-600',
            success: 'text-success-600',
            warning: 'text-warning-600',
            danger: 'text-danger-600',
            muted: 'text-ink-500',
        })[props.tone],
);
</script>

<template>
    <component
        :is="href ? Link : 'div'"
        :href="href"
        class="@container block rounded-lg border border-ink-100 bg-white px-5 py-4"
        :class="{ 'transition-colors hover:border-ink-300': href }"
    >
        <div class="flex items-center justify-between gap-2">
            <p class="truncate text-sm text-ink-700">{{ label }}</p>
            <ChevronRight v-if="href" :size="16" class="shrink-0 text-ink-500" aria-hidden="true" />
        </div>
        <div class="mt-1 flex items-end justify-between gap-3">
            <div class="min-w-0">
                <p class="truncate text-2xl font-semibold tabular-nums @[16rem]:text-3xl" :class="toneClass">{{ value }}</p>
                <p v-if="detail" class="truncate text-xs text-ink-700" v-tooltip.truncated="detail">{{ detail }}</p>
            </div>
            <component :is="icon" v-if="icon" :size="22" class="mb-0.5 shrink-0" :class="toneClass" aria-hidden="true" />
        </div>
    </component>
</template>
