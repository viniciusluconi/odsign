<script setup lang="ts">
import { computed, nextTick, ref, watch } from 'vue';
import { Link } from '@inertiajs/vue3';
import UiSpinner from './UiSpinner.vue';
import { focusNear } from '@/composables/useDialogFocus';

/**
 * Botão do Material 3 (36 px, pílula, 14/20 500), com as mesmas medidas em links e ações. O link externo faz uma visita
 * completa. Variantes: `primary` (preenchido; `accent` é sinônimo), `tonal` (contêiner do primary), `secondary`
 * (contornado), `secondary-danger` (contornado com o texto em vermelho), `ghost` ou `text` (botão de texto), `danger`
 * (preenchido em vermelho), `link` (link de texto) e `icon` (botão de ícone de 40, redondo, em on-surface-variant; o
 * mesmo que `ghost` com `icon`). `icon` (prop) deixa o botão quadrado e redondo, só com o ícone, em qualquer variante.
 * Teclado: o botão focado que fica indisponível (`loading` enquanto grava, `disabled` depois de usado) deixava o foco cair
 * no início da página. Se nada mais pegou o foco (uma janela, um campo), ele volta ao botão quando este se libera ou,
 * se o botão segue desabilitado, passa ao controle seguinte (`focusNear`).
 */
const props = withDefaults(
    defineProps<{
        /** `secondary-danger`: o contornado com texto e ícone em vermelho, para ação destrutiva secundária. */
        variant?: 'primary' | 'accent' | 'tonal' | 'secondary' | 'secondary-danger' | 'ghost' | 'text' | 'danger' | 'link' | 'icon';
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

// Link para outro endereço (o Google, o site) não pode ser visita do Inertia: o pedido XHR para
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

// `variant="icon"` é o botão de ícone do M3 (`.ods-icon-button`, o mesmo do layout: 40 px; 32 no sm, com a área de toque
// de 40), que fica no contêiner do primary com aria-pressed ou aria-expanded.
const classes = computed(() =>
    props.variant === 'icon'
        ? ['ods-icon-button', { 'ods-hit size-8 p-1': props.size === 'sm' }]
        : [
              'ods-button',
              `ods-button--${props.variant}`,
              `ods-button--${props.size}`,
              { 'ods-button--icon': props.icon, 'w-full': props.block, 'ods-hit': props.size === 'sm' || props.variant === 'link' },
          ],
);

const root = ref<HTMLElement | { $el?: Element } | null>(null);
const node = (): HTMLElement | null => {
    const r = root.value;
    if (r instanceof HTMLElement) return r;
    return r?.$el instanceof HTMLElement ? r.$el : null;
};
const blocked = computed(() => !!props.disabled || !!props.loading);
/** O botão tinha o foco quando ficou indisponível. */
let lostFocus = false;
/** Desabilitado (sem `loading`): o controle vizinho que guardou o foco enquanto isso. */
let parked: HTMLElement | null = null;
function forget() {
    lostFocus = false;
    parked = null;
}
watch(blocked, (now) => {
    // Antes da renderização: o botão ainda é o elemento focado.
    if (now && typeof document !== 'undefined' && node() === document.activeElement) {
        lostFocus = true;
        parked = null;
    }
});
watch(
    () => [props.disabled, props.loading],
    async () => {
        if (!lostFocus) return;
        await nextTick();
        const el = node();
        if (!el) return forget();
        const active = document.activeElement;
        // Ninguém pegou o foco (uma janela, um campo): ele está no início da página ou no vizinho que o guardou.
        const free = !active || active === document.body || active === parked;
        if (!props.disabled && !props.loading) {
            if (free) el.focus({ preventScroll: true });
            return forget();
        }
        if (props.loading || parked) return; // gravando: espera a resposta
        if (!free) return forget();
        focusNear(el);
        const near = document.activeElement;
        if (!(near instanceof HTMLElement) || near === document.body) return forget();
        parked = near;
        // A pessoa seguiu para outro lugar: o botão não puxa mais o foco de volta.
        near.addEventListener('focusout', forget, { once: true });
    },
    { flush: 'post' },
);
</script>

<template>
    <a v-if="href && !disabled && !loading && plain && (!method || method === 'get')" ref="root" :href="href" :class="classes">
        <slot />
    </a>
    <Link v-else-if="href && !disabled && !loading" ref="root" :href="href" :method="method" :as="method && method !== 'get' ? 'button' : 'a'" :class="classes">
        <slot />
    </Link>
    <button v-else ref="root" :type="type" :class="classes" :disabled="disabled || loading" :aria-busy="loading || undefined">
        <UiSpinner v-if="loading" size="sm" />
        <slot />
    </button>
</template>
