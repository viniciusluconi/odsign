<script setup lang="ts">
import { onBeforeUnmount, ref, watch } from 'vue';
import { X } from '@/icons';
import { useDialogFocus } from '@/composables/useDialogFocus';

/**
 * Janela (dialog) com título, conteúdo que rola e rodapé de ações, sempre [Cancelar] [Principal] (a principal é a última
 * do slot `footer`; no celular os botões empilham na largura toda, a principal em cima). `size`: sm (confirmações), md
 * (padrão), lg e full (histórico, sem a folha do celular). No celular, sm/md/lg sobem da base da tela como folha.
 * `dismissible` false: sem o X, o Esc e o clique fora (enquanto algo é gravado). Slot `header` no lugar do título.
 * O foco entra na janela ao abrir, gira dentro dela e volta para quem abriu (useDialogFocus).
 * Com o teclado do celular aberto, a janela encolhe acima dele e o corpo rola até o campo focado aparecer inteiro, com a
 * borda e o halo do foco (o navegador só rolava até o cursor, e o campo ficava cortado no rodapé).
 */
const props = withDefaults(defineProps<{ title?: string; size?: 'sm' | 'md' | 'lg' | 'xl' | 'full'; dismissible?: boolean }>(), { size: 'md', dismissible: true });
const open = defineModel<boolean>('open', { default: false });
const panel = ref<HTMLElement | null>(null);
const { trapTab } = useDialogFocus(panel, open);
const body = ref<HTMLElement | null>(null);

/** Folga em volta do campo focado ao rolar o corpo: a borda e o halo do foco (4 px) aparecem inteiros. */
const FIELD_MARGIN = 12;
let settle: ReturnType<typeof setTimeout> | undefined;

/** Rola só o corpo da janela (nunca a página) até o campo focado caber inteiro nele. */
function revealField() {
    const el = document.activeElement;
    const box = body.value;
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
        <Transition enter-from-class="opacity-0" leave-to-class="opacity-0" enter-active-class="transition duration-150" leave-active-class="transition duration-150">
            <!-- Celular: a janela sobe da base da tela (folha), com os botões ao alcance do polegar; do sm para cima, centralizada. -->
            <div
                v-if="open"
                class="ods-modal-backdrop fixed inset-0 z-50 flex justify-center bg-brand-950/30 backdrop-blur-[2px]"
                :class="size === 'full' ? 'items-center p-4' : 'items-end sm:items-center sm:p-4'"
                @mousedown.self="dismissible && (open = false)"
            >
                <div
                    ref="panel"
                    role="dialog"
                    aria-modal="true"
                    :aria-label="title"
                    tabindex="-1"
                    class="ods-modal flex w-full flex-col overflow-hidden bg-surface shadow-modal"
                    :class="{
                        'max-h-[92dvh] rounded-t-lg sm:max-h-[92vh] sm:rounded-lg': size !== 'full',
                        'sm:max-w-md': size === 'sm',
                        'sm:max-w-xl': size === 'md',
                        'sm:max-w-[46rem]': size === 'lg',
                        'sm:max-w-[54rem]': size === 'xl',
                        'h-full max-h-[92vh] max-w-none rounded-none': size === 'full',
                    }"
                    @keydown="onKey"
                >
                    <header v-if="title || $slots.header" class="flex items-center justify-between gap-3 border-b border-ink-100 px-4 py-4 sm:px-6">
                        <slot name="header"><h2 class="text-base font-medium">{{ title }}</h2></slot>
                        <div v-if="$slots.actions || dismissible" class="ml-auto flex shrink-0 items-center gap-2">
                            <slot name="actions" />
                            <button v-if="dismissible" type="button" class="grid size-9 shrink-0 place-items-center rounded-full bg-secondary hover:bg-muted" aria-label="Fechar" @click="open = false"><X :size="18" /></button>
                        </div>
                    </header>
                    <div ref="body" class="ods-modal-body min-h-0 flex-1 overflow-y-auto px-4 py-5 sm:px-6" @focusin="scheduleReveal"><slot /></div>
                    <!-- Celular: botões empilhados na largura toda, a ação principal (a última) em cima. -->
                    <footer v-if="$slots.footer" class="flex flex-col-reverse gap-2 border-t border-linha-tabela bg-workspace px-4 py-3 sm:flex-row sm:flex-wrap sm:justify-end sm:gap-3 sm:px-6 sm:py-4 [&>*]:max-sm:w-full"><slot name="footer" /></footer>
                </div>
            </div>
        </Transition>
    </Teleport>
</template>
