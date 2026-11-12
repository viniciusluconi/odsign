<script setup lang="ts">
import { computed } from 'vue';
import { Link } from '@inertiajs/vue3';
import UiSpinner from './UiSpinner.vue';

const props = withDefaults(
    defineProps<{
        variant?: 'primary' | 'accent' | 'secondary' | 'ghost' | 'danger' | 'link';
        size?: 'sm' | 'md' | 'lg';
        href?: string;
        method?: 'get' | 'post' | 'put' | 'delete';
        type?: 'button' | 'submit';
        loading?: boolean;
        disabled?: boolean;
        block?: boolean;
        icon?: boolean;
    }>(),
    { variant: 'secondary', size: 'md', type: 'button' },
);

const classes = computed(() => [
    'inline-flex items-center justify-center gap-2 rounded-md whitespace-nowrap select-none transition-colors duration-100 disabled:opacity-40 disabled:cursor-not-allowed',
    props.icon ? (props.size === 'sm' ? 'h-8 w-8' : 'h-10 w-10') : props.size === 'sm' ? 'h-8 px-3' : props.size === 'lg' ? 'h-12 px-5' : 'h-10 px-4',
    // Rótulo em 700, 13 px, caixa-alta e espaçamento de 0,9 px (identidade visual v2); o link fica no estilo de link de texto.
    props.variant === 'link' ? 'text-sm font-medium' : 'text-[13px] font-bold tracking-[0.9px] uppercase',
    {
        primary: 'bg-brand-900 text-white hover:bg-brand-800 border border-transparent',
        accent: 'bg-accent-600 text-white hover:bg-accent-700 border border-transparent',
        secondary: 'bg-transparent text-ink-900 border border-ink-500 hover:bg-ink-050',
        ghost: 'bg-transparent text-ink-900 border border-transparent hover:bg-ink-050',
        danger: 'bg-danger-600 text-white hover:opacity-90 border border-transparent',
        link: 'bg-transparent text-accent-600 underline-offset-2 hover:underline px-0 h-auto',
    }[props.variant],
    props.block ? 'w-full' : '',
]);
</script>

<template>
    <Link v-if="href && !disabled" :href="href" :method="method" :as="method && method !== 'get' ? 'button' : 'a'" :class="classes">
        <slot />
    </Link>
    <button v-else :type="type" :class="classes" :disabled="disabled || loading">
        <UiSpinner v-if="loading" size="sm" />
        <slot />
    </button>
</template>
