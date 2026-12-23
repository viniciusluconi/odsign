<script setup lang="ts">
import { nextTick, onBeforeUnmount, onMounted, ref, useId, watch, type Component } from 'vue';
import { Check, Minus } from '@/icons';
import { anchoredPosition } from '@/composables/useAnchoredPopover';

export interface MenuItem {
    label: string;
    icon?: Component;
    action?: () => void;
    href?: string;
    danger?: boolean;
    disabled?: boolean;
    divider?: boolean;
    hidden?: boolean;
    /** Opção de filtro: true marcada, false desmarcada (o leitor de tela anuncia "marcada"); undefined, item comum. */
    checked?: boolean | 'mixed';
    /** O atalho do teclado, à direita do texto. */
    hint?: string;
}

/**
 * Menu suspenso com o desenho do submenu do menu lateral (08/12/2026: raio 16, surface, elevação 1, itens de 32 px em
 * pílula, hover a 4%, a escolhida no contêiner do primary, divisórias de 1 px; o item perigoso em vermelho): ações da linha,
 * com o ícone de 20, menus da barra superior, só com o texto, e filtros. O slot padrão é o gatilho (um botão); `label` é o nome do
 * menu. Vai para o <body> com posição fixa (não é cortado por tabelas) e fica dentro da tela. Teclado: Enter ou ↓ no
 * gatilho abre com o foco no primeiro item, ↑ ↓ Home End andam entre os itens, Esc e Tab fecham e devolvem o foco ao
 * gatilho, que recebe aria-haspopup e aria-expanded sozinho. Para o ⋮ de mais ações, use o UiRowMenu.
 */
const props = withDefaults(defineProps<{ items: MenuItem[]; align?: 'left' | 'right'; label?: string; kind?: 'actions' | 'single' | 'multiple'; matchWidth?: boolean }>(), { align: 'right', kind: 'actions' });
const open = ref(false);
const root = ref<HTMLElement | null>(null);
const menu = ref<HTMLElement | null>(null);
/** Posição fixa calculada a partir do gatilho: o menu vai para o <body> e não é cortado por containers com overflow (tabelas). */
const pos = ref<Record<string, string>>({});

const uid = useId();
const target = ref<HTMLElement | string>('body');
function place() {
    if (root.value && menu.value) pos.value = anchoredPosition(root.value, menu.value, {
        align: props.align, width: props.matchWidth ? 'trigger' : undefined,
        gap: props.kind === 'actions' ? 4 : 0, maxHeight: props.kind === 'actions' ? undefined : 320,
    });
}
const triggerEl = () => root.value?.querySelector<HTMLElement>('button, a[href], [tabindex]:not([tabindex="-1"])') ?? null;
const itemEls = () => Array.from(menu.value?.querySelectorAll<HTMLElement>('[data-menu-item]:not(:disabled)') ?? []);

function focusOption(last = false) {
    const items = itemEls();
    const checked = props.kind === 'single' && items.find((el) => el.getAttribute('aria-checked') === 'true');
    (checked || items[last ? items.length - 1 : 0])?.focus();
}
async function show(focusFirst: boolean, last = false) {
    target.value = root.value?.closest<HTMLElement>('[role="dialog"]') ?? 'body';
    open.value = true;
    pos.value = { top: '-9999px', left: '-9999px' };
    await nextTick();
    place();
    if (focusFirst) focusOption(last);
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
    } else if (e.key === 'ArrowDown' || e.key === 'ArrowUp') {
        e.preventDefault();
        if (open.value) focusOption(e.key === 'ArrowUp');
        else void show(true, e.key === 'ArrowUp');
    } else if (e.key === 'Tab' && open.value) close();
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
            e.preventDefault();
            e.stopPropagation();
            return close(true);
        case 'Tab':
            // O Tab segue a ordem do formulário a partir do gatilho do menu teletransportado.
            return close(true);
        default: {
            if (e.key.length !== 1 || !e.key.trim() || e.ctrlKey || e.metaKey || e.altKey) return;
            const sequence = [...list.slice(i + 1), ...list.slice(0, i + 1)];
            const item = sequence.find((el) => el.textContent?.trim().toLocaleLowerCase('pt-BR').startsWith(e.key.toLocaleLowerCase('pt-BR')));
            if (item) { e.preventDefault(); item.focus(); }
        }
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
    if (i.disabled) return;
    if (props.kind !== 'multiple') close(true);
    if (i.href) window.location.href = i.href;
    else i.action?.();
}
watch(open, (expanded) => {
    const trigger = triggerEl();
    trigger?.setAttribute('aria-expanded', String(expanded));
    if (expanded) trigger?.setAttribute('aria-controls', uid);
    else trigger?.removeAttribute('aria-controls');
});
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
/** Para o menu aberto sem o gatilho (botão direito do mouse). */
defineExpose({ show: () => show(true) });
</script>

<template>
    <div ref="root" class="relative inline-block">
        <div @click="toggle" @keydown="onTriggerKey">
            <slot :open="open" />
        </div>
        <Teleport :to="target">
            <div
                v-if="open"
                :id="uid"
                ref="menu"
                role="menu"
                :aria-label="label"
                class="ods-menu fixed z-[60] min-w-[min(14.75rem,calc(100vw-1rem))] max-w-[calc(100vw-1rem)] overflow-y-auto overscroll-contain"
                :class="{ 'ods-choice-menu': kind !== 'actions', 'ods-action-menu': kind === 'actions' }"
                :data-match="matchWidth || undefined"
                :style="pos"
                @keydown="onMenuKey"
            >
                <template v-for="(i, idx) in items" :key="idx">
                    <div v-if="i.divider && !i.hidden" class="ods-menu-divider" role="separator" />
                    <button
                        v-else-if="!i.hidden"
                        type="button"
                        data-menu-item
                        tabindex="-1"
                        :role="i.checked === undefined ? 'menuitem' : kind === 'single' ? 'menuitemradio' : 'menuitemcheckbox'"
                        :aria-checked="i.checked === undefined ? undefined : i.checked"
                        :disabled="i.disabled"
                        class="ods-menu-item"
                        :data-danger="i.danger || undefined"
                        @click="run(i)"
                    >
                        <span v-if="kind === 'multiple'" class="ods-check-mark" :data-checked="i.checked" aria-hidden="true">
                            <Minus v-if="i.checked === 'mixed'" :size="16" /><Check v-else-if="i.checked" :size="16" />
                        </span>
                        <span v-else-if="kind === 'actions' && checkable()" class="ods-menu-check"><Check v-if="i.checked" :size="20" /></span>
                        <component :is="i.icon" v-if="i.icon" :size="20" aria-hidden="true" />
                        {{ i.label }}<span v-if="i.hint" class="ods-menu-secondary">{{ i.hint }}</span>
                    </button>
                </template>
            </div>
        </Teleport>
    </div>
</template>
