<script setup lang="ts">
import { nextTick, onBeforeUnmount, ref, useId } from 'vue';
import { TOOLTIP_CLASS, placeTooltip } from '@/lib/tooltip';

/**
 * Dica de ferramenta que envolve o gatilho (mesmo visual da diretiva `v-tooltip`, veja `@/lib/tooltip`). Use para botões
 * desabilitados; no resto, prefira `v-tooltip`. Sem `text`, renderiza só o conteúdo.
 */
const props = defineProps<{ text?: string | null; position?: 'top' | 'bottom' }>();

const root = ref<HTMLElement | null>(null);
const tip = ref<HTMLElement | null>(null);
const open = ref(false);
const uid = useId();
/** Posição fixa a partir do gatilho: a dica vai para o <body>, não é cortada por containers com overflow (tabelas) e fica dentro da tela. */
const pos = ref<Record<string, string>>({});

async function show() {
    if (open.value || !props.text) return;
    pos.value = { top: '-9999px', left: '-9999px' };
    open.value = true;
    window.addEventListener('scroll', hide, true);
    window.addEventListener('resize', hide);
    await nextTick();
    const trigger = root.value?.getBoundingClientRect();
    if (trigger && tip.value) pos.value = placeTooltip(trigger, tip.value, props.position);
}
function hide() {
    open.value = false;
    window.removeEventListener('scroll', hide, true);
    window.removeEventListener('resize', hide);
}
onBeforeUnmount(hide);
</script>

<template>
    <!-- Botões desabilitados não emitem eventos de mouse: o filho desabilitado deixa o ponteiro passar para o wrapper. -->
    <span
        ref="root"
        class="inline-flex has-[:disabled]:cursor-not-allowed [&_:disabled]:pointer-events-none"
        :aria-describedby="open ? uid : undefined"
        @mouseenter="show"
        @mouseleave="hide"
        @focusin="show"
        @focusout="hide"
        @pointerdown="hide"
        @keydown.esc="hide"
    >
        <slot />
        <Teleport to="body">
            <span v-if="open && text" :id="uid" ref="tip" role="tooltip" :class="TOOLTIP_CLASS" :style="pos">{{ text }}</span>
        </Teleport>
    </span>
</template>
