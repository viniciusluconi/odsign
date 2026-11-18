<script setup lang="ts">
import { nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { Check } from '@/icons';

export interface MenuItem {
    label: string;
    action?: () => void;
    href?: string;
    danger?: boolean;
    disabled?: boolean;
    divider?: boolean;
    hidden?: boolean;
    /** Opção de filtro: true marcada, false desmarcada (o leitor de tela anuncia "marcada"); undefined, item comum. */
    checked?: boolean;
}

/**
 * Menu suspenso (ações da linha, menu do usuário, filtros). O slot padrão é o gatilho (um botão); `label` é o nome do
 * menu. Vai para o <body> com posição fixa (não é cortado por tabelas) e fica dentro da tela. Teclado: Enter ou ↓ no
 * gatilho abre com o foco no primeiro item, ↑ ↓ Home End andam entre os itens, Esc e Tab fecham e devolvem o foco ao
 * gatilho, que recebe aria-haspopup e aria-expanded sozinho. Slot `header`: topo informativo (nome e e-mail no menu do
 * usuário). Para o ⋮ de mais ações, use o UiRowMenu.
 */
const props = withDefaults(defineProps<{ items: MenuItem[]; align?: 'left' | 'right'; label?: string }>(), { align: 'right' });
const open = ref(false);
const root = ref<HTMLElement | null>(null);
const menu = ref<HTMLElement | null>(null);
/** Posição fixa calculada a partir do gatilho: o menu vai para o <body> e não é cortado por containers com overflow (tabelas). */
const pos = ref<Record<string, string>>({});

const GAP = 4;
const MARGIN = 8;
function place() {
    const trigger = root.value?.getBoundingClientRect();
    const el = menu.value;
    if (!trigger || !el) return;
    const { width, height } = el.getBoundingClientRect();
    const vw = document.documentElement.clientWidth;
    const vh = window.innerHeight;
    const preferredLeft = props.align === 'right' ? trigger.right - width : trigger.left;
    const left = Math.max(MARGIN, Math.min(preferredLeft, vw - width - MARGIN));
    const below = vh - trigger.bottom - GAP - MARGIN;
    const above = trigger.top - GAP - MARGIN;
    const up = height > below && above > below;
    const maxHeight = Math.max(1, up ? above : below);
    const top = up ? Math.max(MARGIN, trigger.top - GAP - Math.min(height, maxHeight)) : trigger.bottom + GAP;
    pos.value = { top: `${top}px`, left: `${left}px`, maxHeight: `${maxHeight}px` };
}
const triggerEl = () => root.value?.querySelector<HTMLElement>('button, a[href], [tabindex]:not([tabindex="-1"])') ?? null;
const itemEls = () => Array.from(menu.value?.querySelectorAll<HTMLElement>('[data-menu-item]:not(:disabled)') ?? []);

async function show(focusFirst: boolean) {
    open.value = true;
    pos.value = { top: '-9999px', left: '-9999px' };
    await nextTick();
    place();
    if (focusFirst) itemEls()[0]?.focus();
}
/** Clique no gatilho; aberto pelo teclado (Enter ou espaço, `detail` 0), o foco vai ao primeiro item. */
function toggle(e: MouseEvent) {
    if (open.value) close();
    else show(e.detail === 0);
}
function close(focusTrigger = false) {
    open.value = false;
    if (focusTrigger) triggerEl()?.focus();
}
function onTriggerKey(e: KeyboardEvent) {
    if (e.key === 'Escape' && open.value) {
        e.stopPropagation();
        close(true);
    } else if (e.key === 'ArrowDown' && !open.value) {
        e.preventDefault();
        show(true);
    }
}
function onMenuKey(e: KeyboardEvent) {
    const list = itemEls();
    const i = list.indexOf(document.activeElement as HTMLElement);
    const go = (n: number) => list[(n + list.length) % list.length]?.focus();
    switch (e.key) {
        case 'ArrowDown':
            e.preventDefault();
            return go(i + 1);
        case 'ArrowUp':
            e.preventDefault();
            return go(i < 0 ? -1 : i - 1);
        case 'Home':
            e.preventDefault();
            return go(0);
        case 'End':
            e.preventDefault();
            return go(-1);
        case 'Escape':
        case 'Tab':
            // O menu fica no fim do <body>: o Tab sairia da página. Fecha e volta ao gatilho, de onde o Tab segue.
            e.preventDefault();
            e.stopPropagation();
            return close(true);
    }
}
function onDoc(e: MouseEvent) {
    const t = e.target as Node;
    if (root.value?.contains(t) || menu.value?.contains(t)) return;
    close();
}
function onScroll(e: Event) {
    if (open.value && !menu.value?.contains(e.target as Node)) close();
}
function onResize() {
    close();
}
function run(i: MenuItem) {
    // O foco volta ao gatilho antes da ação: a janela que ela abrir devolve o foco a ele ao fechar.
    close(true);
    if (i.disabled) return;
    if (i.href) window.location.href = i.href;
    else i.action?.();
}
watch(open, (v) => triggerEl()?.setAttribute('aria-expanded', String(v)));
onMounted(() => {
    const t = triggerEl();
    if (t && !t.hasAttribute('aria-haspopup')) t.setAttribute('aria-haspopup', 'menu');
    if (t && !t.hasAttribute('aria-expanded')) t.setAttribute('aria-expanded', 'false');
    document.addEventListener('mousedown', onDoc);
    window.addEventListener('scroll', onScroll, true);
    window.addEventListener('resize', onResize);
});
onBeforeUnmount(() => {
    document.removeEventListener('mousedown', onDoc);
    window.removeEventListener('scroll', onScroll, true);
    window.removeEventListener('resize', onResize);
});
const checkable = () => props.items.some((i) => i.checked !== undefined);
</script>

<template>
    <div ref="root" class="relative inline-block">
        <div @click="toggle" @keydown="onTriggerKey">
            <slot :open="open" />
        </div>
        <Teleport to="body">
            <div
                v-if="open"
                ref="menu"
                role="menu"
                :aria-label="label"
                class="ods-menu fixed z-[60] min-w-[min(220px,calc(100vw-1rem))] max-w-[calc(100vw-1rem)] overflow-y-auto overscroll-contain p-1"
                :style="pos"
                @keydown="onMenuKey"
            >
                <!-- Topo informativo opcional (ex.: nome e e-mail no menu do usuário), fora dos itens clicáveis. -->
                <div v-if="$slots.header" class="mb-1 border-b border-ink-100 px-4 pt-2 pb-3"><slot name="header" /></div>
                <template v-for="(i, idx) in items" :key="idx">
                    <div v-if="i.divider && !i.hidden" class="my-1 border-t border-ink-100" role="separator" />
                    <button
                        v-else-if="!i.hidden"
                        type="button"
                        data-menu-item
                        tabindex="-1"
                        :role="i.checked === undefined ? 'menuitem' : 'menuitemcheckbox'"
                        :aria-checked="i.checked === undefined ? undefined : i.checked"
                        :disabled="i.disabled"
                        class="ods-menu-item w-full hover:bg-surface-tint disabled:opacity-40"
                        :class="i.danger ? 'text-danger-600' : 'text-ink-900'"
                        @click="run(i)"
                    >
                        <!-- Filtros: a marca da opção escolhida numa coluna própria, com os rótulos alinhados. -->
                        <span v-if="checkable()" class="flex w-[18px] shrink-0 justify-center text-accent-600"><Check v-if="i.checked" :size="18" /></span>
                        {{ i.label }}
                    </button>
                </template>
            </div>
        </Teleport>
    </div>
</template>
