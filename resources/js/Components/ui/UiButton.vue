<script setup lang="ts">
import { computed } from 'vue';
import { Link } from '@inertiajs/vue3';
import UiSpinner from './UiSpinner.vue';

const props = withDefaults(
    defineProps<{
        /** `secondary-danger`: o secundário com texto e ícone em vermelho, para ação destrutiva com Desfazer (Descartar rascunho). */
        variant?: 'primary' | 'accent' | 'secondary' | 'secondary-danger' | 'ghost' | 'danger' | 'link';
        size?: 'sm' | 'md' | 'lg';
        href?: string;
        method?: 'get' | 'post' | 'put' | 'delete';
        type?: 'button' | 'submit';
        loading?: boolean;
        disabled?: boolean;
        block?: boolean;
        icon?: boolean;
        /** Abre a página inteira (link comum), sem a visita do Inertia: outro endereço ou um redirecionamento externo. */
        external?: boolean;
    }>(),
    { variant: 'secondary', size: 'md', type: 'button' },
);

// Link para outro endereço (o secure. a partir do app, ou o contrário) não pode ser visita do Inertia: o pedido XHR para
// outro host falha no navegador.
const plain = computed(() => {
    if (props.external) return true;
    if (!props.href || !/^https?:\/\//i.test(props.href) || typeof window === 'undefined') return false;
    try {
        return new URL(props.href).origin !== window.location.origin;
    } catch {
        return false;
    }
});

const classes = computed(() => [
    'inline-flex items-center justify-center gap-2 rounded-md whitespace-nowrap select-none transition-colors duration-100 disabled:opacity-40 disabled:cursor-not-allowed',
    props.icon ? (props.size === 'sm' ? 'h-8 w-8' : 'h-10 w-10') : props.size === 'sm' ? 'h-8 px-3' : props.size === 'lg' ? 'h-12 px-5' : 'h-10 px-4',
    // Rótulo em 500 e 14 px, sem caixa-alta nem espaçamento extra entre letras (desde 13/11/2026), também no link de texto.
    'text-sm font-medium',
    {
        primary: 'bg-brand-900 text-white hover:bg-brand-800 border border-transparent',
        accent: 'bg-accent-600 text-white hover:bg-accent-700 border border-transparent',
        secondary: 'bg-transparent text-ink-900 border border-ink-500 hover:bg-ink-050',
        'secondary-danger': 'bg-transparent text-danger-600 border border-ink-500 hover:bg-ink-050',
        ghost: 'bg-transparent text-ink-900 border border-transparent hover:bg-ink-050',
        danger: 'bg-danger-600 text-white hover:opacity-90 border border-transparent',
        link: 'bg-transparent text-accent-600 underline-offset-2 hover:underline px-0 h-auto',
    }[props.variant],
    props.block ? 'w-full' : '',
]);
</script>

<template>
    <a v-if="href && !disabled && plain && (!method || method === 'get')" :href="href" :class="classes">
        <slot />
    </a>
    <Link v-else-if="href && !disabled" :href="href" :method="method" :as="method && method !== 'get' ? 'button' : 'a'" :class="classes">
        <slot />
    </Link>
    <button v-else :type="type" :class="classes" :disabled="disabled || loading">
        <UiSpinner v-if="loading" size="sm" />
        <slot />
    </button>
</template>
