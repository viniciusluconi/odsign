<script setup lang="ts">
import { computed } from 'vue';
import { Link } from '@inertiajs/vue3';
import UiSpinner from './UiSpinner.vue';

/** Botão do kit com as mesmas medidas em links e ações. O link externo faz uma visita completa. */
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
    'ods-button',
    `ods-button--${props.variant}`,
    `ods-button--${props.size}`,
    { 'ods-button--icon': props.icon, 'w-full': props.block, 'ods-hit': props.size === 'sm' || props.variant === 'link' },
]);
</script>

<template>
    <a v-if="href && !disabled && !loading && plain && (!method || method === 'get')" :href="href" :class="classes">
        <slot />
    </a>
    <Link v-else-if="href && !disabled && !loading" :href="href" :method="method" :as="method && method !== 'get' ? 'button' : 'a'" :class="classes">
        <slot />
    </Link>
    <button v-else :type="type" :class="classes" :disabled="disabled || loading" :aria-busy="loading || undefined">
        <UiSpinner v-if="loading" size="sm" />
        <slot />
    </button>
</template>
