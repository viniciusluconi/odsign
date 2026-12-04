<script setup lang="ts">
import { nextTick, onBeforeUnmount, onMounted, onUpdated, ref, useId } from 'vue';
import { TOOLTIP_CLASS, placeTooltip } from '@/lib/tooltip';

/**
 * Dica simples do Material 3 que envolve o gatilho (mesmo visual da diretiva `v-tooltip`, veja `@/lib/tooltip`). Use para botões
 * desabilitados (e o ⓘ ao lado de um campo); no resto, prefira `v-tooltip`. Sem `text`, renderiza só o conteúdo.
 * Leitor de tela: o texto fica num `sr-only` logo depois do gatilho, ligado a ele por aria-describedby. Assim o motivo
 * de um botão desabilitado (que não recebe o foco) é lido junto dele, e o ⓘ focado diz o que explica; a bolha visível
 * fica fora da leitura. Esc fecha a dica.
 */
const props = defineProps<{ text?: string | null; position?: 'top' | 'bottom' }>();

const root = ref<HTMLElement | null>(null);
const tip = ref<HTMLElement | null>(null);
const open = ref(false);
const uid = useId();
const descId = `${uid}-dica`;
/** Posição fixa a partir do gatilho: a dica vai para o <body>, não é cortada por containers com overflow (tabelas) e fica dentro da tela. */
const pos = ref<Record<string, string>>({});

async function show() {
    if (open.value || !props.text) return;
    pos.value = { top: '-9999px', left: '-9999px' };
    open.value = true;
    window.addEventListener('scroll', hide, true);
    window.addEventListener('resize', hide);
    document.addEventListener('keydown', onEscape, true);
    await nextTick();
    const trigger = root.value?.getBoundingClientRect();
    if (trigger && tip.value) pos.value = placeTooltip(trigger, tip.value, props.position);
}
function hide() {
    open.value = false;
    window.removeEventListener('scroll', hide, true);
    window.removeEventListener('resize', hide);
    document.removeEventListener('keydown', onEscape, true);
}
function onEscape(e: KeyboardEvent) {
    if (e.key === 'Escape') hide();
}

/** Liga o texto ao controle de dentro (aria-describedby), sem apagar uma descrição que ele já tenha. */
function describe() {
    const el = root.value?.querySelector<HTMLElement>('button, a[href], input, select, textarea, [role="switch"], [tabindex]');
    if (!el) return;
    const ids = (el.getAttribute('aria-describedby') ?? '').split(/\s+/).filter((id) => id && id !== descId);
    if (props.text) ids.push(descId);
    if (ids.length) el.setAttribute('aria-describedby', ids.join(' '));
    else el.removeAttribute('aria-describedby');
}
onMounted(describe);
onUpdated(describe);
onBeforeUnmount(hide);
</script>

<template>
    <!-- Botões desabilitados não emitem eventos de mouse: o filho desabilitado deixa o ponteiro passar para o wrapper (o cursor
         "não permitido" vem do app.css, por data-disabled-hint). relative: o texto sr-only fica dentro dele. -->
    <span ref="root" data-disabled-hint class="relative inline-flex [&_:disabled]:pointer-events-none" @mouseenter="show" @mouseleave="hide" @focusin="show" @focusout="hide" @pointerdown="hide">
        <slot />
        <span v-if="text" :id="descId" class="sr-only">{{ text }}</span>
        <Teleport to="body">
            <span v-if="open && text" ref="tip" aria-hidden="true" :class="TOOLTIP_CLASS" :style="pos">{{ text }}</span>
        </Teleport>
    </span>
</template>
