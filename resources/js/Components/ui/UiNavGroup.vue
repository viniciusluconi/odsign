<script setup lang="ts">
import { computed, nextTick, onBeforeUnmount, onMounted, ref, useId, watch } from 'vue';
import { ChevronDown, ChevronRight } from '@/icons';
import { useSidebar } from '@/composables/useSidebar';
import UiCollapse from './UiCollapse.vue';

/**
 * Grupo do menu lateral (Envelopes e as pastas, Configurações), o do console do Firebase: o botão com o ícone (slot
 * `icon`, 20 px na coluna dos outros itens), o rótulo, um contador (slot `badge`) e o `chevron_right`, que abre os
 * subitens (slot padrão) num painel encostado ao menu, na altura do botão e sempre dentro da janela. Com o menu recolhido,
 * só o ícone, com a dica, um ponto no lugar do contador e o nome completo em `name`. Na gaveta do celular, os subitens
 * abrem na própria lista (UiCollapse). `v-model:open` abre e fecha; `active` marca a seção da página aberta.
 * Mouse (08/12/2026): o painel abre ao passar em cima e fecha ao sair do botão e do painel; o clique no botão não faz nada.
 * Sem o mouse (toque, gaveta do celular, Enter, Espaço e leitor de tela), o botão abre e fecha.
 * Teclado: → abre e entra no painel, ↑ ↓ Home End andam nele, ← e Esc fecham e devolvem o foco ao botão; sair dele com o
 * Tab, clicar fora ou escolher um subitem também fecha.
 * `inline` (12/12/2026, Envelopes): no computador com o menu aberto, os subitens abrem na própria lista, como na gaveta do
 * celular, sem o painel ao lado e sem abrir ao passar o mouse; o clique só abre e fecha a lista, sem levar a uma página
 * (12/12/2026). Com o menu recolhido, segue o painel ao lado.
 */
const props = defineProps<{ label: string; name?: string; active?: boolean; inline?: boolean }>();
const open = defineModel<boolean>('open', { default: false });
const { desktop, mini } = useSidebar();
/** Painel ao lado (computador, fora do `inline` com o menu aberto) ou a lista que abre no próprio menu. */
const flyout = computed(() => desktop.value && !(props.inline && !mini.value));
const id = useId();
const root = ref<HTMLElement | null>(null);
const trigger = ref<HTMLButtonElement | null>(null);
const panel = ref<HTMLElement | null>(null);
const top = ref('0px');

const MARGIN = 8;
/** O painel começa na altura do botão e sobe o que for preciso para caber na janela. */
function place() {
    if (!trigger.value || !panel.value) return;
    const limit = window.innerHeight - panel.value.offsetHeight - MARGIN;
    top.value = `${Math.max(MARGIN, Math.min(trigger.value.getBoundingClientRect().top, limit))}px`;
}
const items = () => Array.from(panel.value?.querySelectorAll<HTMLElement>('a[href], button:not(:disabled)') ?? []);

function close(focusTrigger = false) {
    clearTimeout(timer);
    // Só o próprio painel: com outro grupo já aberto, fechar este não pode fechar o outro.
    if (open.value) open.value = false;
    if (focusTrigger) trigger.value?.focus({ preventScroll: true });
}
/** Atravessar o menu com o mouse não abre o painel; na saída, dá tempo de passar do botão para ele na diagonal. */
const OPEN_DELAY = 80;
const CLOSE_DELAY = 250;
let timer: ReturnType<typeof setTimeout> | undefined;
let pointer = '';
function onEnter(e: PointerEvent) {
    if (!flyout.value || e.pointerType !== 'mouse') return;
    clearTimeout(timer);
    if (!open.value) timer = setTimeout(() => (open.value = true), OPEN_DELAY);
}
function onLeave(e: PointerEvent) {
    if (!flyout.value || e.pointerType !== 'mouse') return;
    clearTimeout(timer);
    timer = setTimeout(() => {
        // Quem está no painel pelo teclado continua nele.
        if (!panel.value?.querySelector(':focus-visible')) close();
    }, CLOSE_DELAY);
}
/** `detail` 0: clique do teclado ou do leitor de tela. */
function onTriggerClick(e: MouseEvent) {
    if (desktop.value && !flyout.value) {
        open.value = !open.value;
        return;
    }
    if (desktop.value && e.detail > 0 && pointer === 'mouse') return;
    open.value = !open.value;
}
async function onTriggerKey(e: KeyboardEvent) {
    if (!flyout.value || e.key !== 'ArrowRight') return;
    e.preventDefault();
    open.value = true;
    await nextTick();
    items()[0]?.focus();
}
function onPanelKey(e: KeyboardEvent) {
    const list = items();
    const i = list.indexOf(document.activeElement as HTMLElement);
    const target = { ArrowDown: i + 1, ArrowUp: i - 1, Home: 0, End: -1 }[e.key];
    if (target !== undefined) list.at(target % list.length)?.focus();
    else if (e.key === 'ArrowLeft') close(true);
    else return;
    e.preventDefault();
}
function onEsc(e: KeyboardEvent) {
    if (!flyout.value || !open.value) return;
    e.stopPropagation();
    close(true);
}
/** Um subitem escolhido: o foco volta ao botão antes da ação (a janela que ela abrir devolve o foco a ele). */
function onChoose(e: MouseEvent) {
    if (flyout.value && (e.target as HTMLElement).closest('a, button')) close(true);
}
function onFocusOut(e: FocusEvent) {
    if (flyout.value && e.relatedTarget && !root.value?.contains(e.relatedTarget as Node)) close();
}
function onDoc(e: MouseEvent) {
    if (flyout.value && open.value && !root.value?.contains(e.target as Node)) close();
}

watch(open, (v) => { if (v && flyout.value) void nextTick(place); });
onMounted(() => {
    document.addEventListener('mousedown', onDoc);
    window.addEventListener('resize', place);
    window.addEventListener('scroll', place, { capture: true, passive: true });
});
onBeforeUnmount(() => {
    clearTimeout(timer);
    document.removeEventListener('mousedown', onDoc);
    window.removeEventListener('resize', place);
    window.removeEventListener('scroll', place, { capture: true });
});
</script>

<template>
    <div ref="root" @pointerenter="onEnter" @pointerleave="onLeave" @keydown.esc="onEsc" @focusout="onFocusOut">
        <button
            ref="trigger"
            type="button"
            class="ods-nav-item"
            :aria-expanded="open"
            :aria-controls="id"
            :aria-label="mini ? (name ?? label) : undefined"
            :data-section-active="active"
            :data-inline="!flyout || undefined"
            v-tooltip.right="mini && !open ? label : null"
            @pointerdown="pointer = $event.pointerType"
            @click="onTriggerClick"
            @keydown="onTriggerKey"
        >
            <slot name="icon" />
            <span v-if="mini && $slots.badge" class="ods-nav-dot" aria-hidden="true" />
            <template v-if="!mini">
                <span class="min-w-0 flex-1 truncate">{{ props.label }}</span><slot name="badge" />
                <component :is="flyout ? ChevronRight : ChevronDown" :size="20" class="ods-nav-chevron" :class="{ 'rotate-180': open && !flyout }" aria-hidden="true" />
            </template>
        </button>
        <div v-if="flyout && open" :id="id" ref="panel" role="group" :aria-label="label" class="ods-nav-flyout" :style="{ top }" @click="onChoose" @keydown="onPanelKey"><slot /></div>
        <UiCollapse v-else-if="!flyout" :id="id" :open="open"><div class="ods-subnav"><slot /></div></UiCollapse>
    </div>
</template>
