<script setup lang="ts">
import { computed, type Component } from 'vue';
import { Link } from '@inertiajs/vue3';
import { ChevronRight } from '@/icons';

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
        class="@container block rounded-lg border border-ink-100 bg-white px-4 py-3 sm:px-5 sm:py-4"
        :class="{ 'transition-colors hover:border-ink-300': href }"
    >
        <div class="flex items-center justify-between gap-2">
            <p class="text-sm leading-tight text-ink-700 @[16rem]:truncate">{{ label }}</p>
            <ChevronRight v-if="href" :size="16" class="shrink-0 text-ink-500" aria-hidden="true" />
        </div>
        <div class="mt-1 flex items-end justify-between gap-3">
            <div class="min-w-0">
                <p class="truncate font-display text-xl font-semibold tabular-nums @[11rem]:text-2xl @[16rem]:text-3xl" :class="toneClass">{{ value }}</p>
                <p v-if="detail" class="truncate text-xs text-ink-700" v-tooltip.truncated="detail">{{ detail }}</p>
            </div>
            <component :is="icon" v-if="icon" :size="24" filled class="mb-0.5 hidden shrink-0 @[13rem]:block" :class="toneClass" aria-hidden="true" />
        </div>
    </component>
</template>
