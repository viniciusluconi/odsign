<script setup lang="ts">
import { onBeforeUnmount, ref, watch } from 'vue';
import { X } from '@/icons';
import { useDialogFocus, useDialogFoot } from '@/composables/useDialogFocus';

/**
 * Janela do Firebase (raio 16, surface, elevação 4, 24 px de respiro, título 20/28 500 e o X de 40 no canto, sobre o véu de
 * 40%, com a entrada enfatizada) com título, conteúdo que rola e as ações à direita, sempre [Cancelar] [Principal]
 * (Cancelar de texto, `variant="ghost"`, que no pé sai em on-surface-variant; a principal preenchida, a última do slot
 * `footer`; no celular os botões empilham na largura toda, a principal em cima). `size`: sm (confirmações), md
 * (padrão), lg e full (histórico, sem a folha do celular). No celular, sm/md/lg sobem da base da tela como folha.
 * `dismissible` false: sem o X, o Esc e o clique fora (enquanto algo é gravado). Slot `header` no lugar do título.
 * O foco entra na janela ao abrir, gira dentro dela e volta para quem abriu (useDialogFocus).
 * Com o teclado do celular aberto, a janela encolhe acima dele e rola até o campo focado aparecer inteiro, com a borda e o
 * halo do foco (o navegador só rolava até o cursor, e o campo ficava cortado no rodapé): o corpo ou, em tela baixa, a janela
 * inteira, com o título e as ações (components.css).
 */
const props = withDefaults(defineProps<{ title?: string; size?: 'sm' | 'md' | 'lg' | 'xl' | 'full'; dismissible?: boolean }>(), { size: 'md', dismissible: true });
const open = defineModel<boolean>('open', { default: false });
const panel = ref<HTMLElement | null>(null);
const { trapTab } = useDialogFocus(panel, open);
const foot = ref<HTMLElement | null>(null);
useDialogFoot(foot);
const body = ref<HTMLElement | null>(null);

/** Folga em volta do campo focado ao rolar o corpo: a borda e o halo do foco (4 px) aparecem inteiros. */
const FIELD_MARGIN = 12;
let settle: ReturnType<typeof setTimeout> | undefined;

/** Rola só a janela (nunca a página) até o campo focado caber inteiro nela. */
function revealField() {
    const el = document.activeElement;
    const box = body.value && getComputedStyle(body.value).overflowY === 'visible' ? panel.value : body.value;
    if (!box || !(el instanceof HTMLElement) || !box.contains(el) || !el.matches('input, textarea, select, [contenteditable="true"]')) return;
    const r = el.getBoundingClientRect();
    const b = box.getBoundingClientRect();
    if (r.bottom + FIELD_MARGIN > b.bottom) box.scrollTop += Math.max(0, Math.min(r.bottom + FIELD_MARGIN - b.bottom, r.top - FIELD_MARGIN - b.top));
    else if (r.top - FIELD_MARGIN < b.top) box.scrollTop -= b.top - (r.top - FIELD_MARGIN);
}
/** Depois do foco e de cada mudança da área visível (o teclado subindo leva uns 300 ms), confere de novo. */
function scheduleReveal() {
    requestAnimationFrame(revealField);
    clearTimeout(settle);
    settle = setTimeout(revealField, 350);
}
function listen(on: boolean) {
    const method = on ? 'addEventListener' : 'removeEventListener';
    window.visualViewport?.[method]('resize', scheduleReveal);
    window[method]('resize', scheduleReveal);
    if (!on) clearTimeout(settle);
}
watch(open, (v) => listen(v), { immediate: true });
onBeforeUnmount(() => listen(false));

function onKey(e: KeyboardEvent) {
    if (e.key === 'Escape' && props.dismissible) {
        e.stopPropagation();
        open.value = false;
    } else trapTab(e);
}
</script>

<template>
    <Teleport to="body">
        <Transition enter-from-class="opacity-0" leave-to-class="opacity-0" enter-active-class="transition duration-200" leave-active-class="transition duration-150">
            <!-- Celular: a janela sobe da base da tela (folha), com os botões ao alcance do polegar; do sm para cima, centralizada. -->
            <div
                v-if="open"
                class="ods-modal-backdrop fixed inset-0 z-50 flex justify-center"
                :class="size === 'full' ? 'items-center p-4' : 'items-end sm:items-center sm:p-6'"
                @mousedown.self="dismissible && (open = false)"
            >
                <div
                    ref="panel"
                    role="dialog"
                    aria-modal="true"
                    :aria-label="title"
                    tabindex="-1"
                    class="ods-modal"
                    :class="{
                        'max-h-[92dvh] sm:max-h-[90vh]': size !== 'full',
                        'sm:max-w-md': size === 'sm',
                        'sm:max-w-xl': size === 'md',
                        'sm:max-w-3xl': size === 'lg',
                        'sm:max-w-4xl': size === 'xl',
                        'ods-modal--full h-full max-h-[92vh] max-w-none': size === 'full',
                    }"
                    @keydown="onKey"
                >
                    <header v-if="title || $slots.header">
                        <slot name="header"><h2 class="ods-modal-title">{{ title }}</h2></slot>
                        <div v-if="$slots.actions || dismissible" class="ods-modal-tools">
                            <slot name="actions" />
                            <button v-if="dismissible" type="button" class="ods-icon-button ods-modal-close" aria-label="Fechar" @click="open = false"><X :size="24" /></button>
                        </div>
                    </header>
                    <div ref="body" class="ods-modal-body" @focusin="scheduleReveal"><slot /></div>
                    <!-- Celular: botões empilhados na largura toda, a ação principal (a última) em cima. -->
                    <footer v-if="$slots.footer" ref="foot"><slot name="footer" /></footer>
                </div>
            </div>
        </Transition>
    </Teleport>
</template>
