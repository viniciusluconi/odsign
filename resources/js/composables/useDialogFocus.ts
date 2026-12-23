import { nextTick, onBeforeUnmount, watch, type Ref } from 'vue';
import { lockScroll } from '@/lib/scrollLock';

const FOCUSABLE = 'a[href], button:not([disabled]), input:not([disabled]):not([type="hidden"]), select:not([disabled]), textarea:not([disabled]), [tabindex]:not([tabindex="-1"]), [contenteditable="true"]';

/** O que recebe o foco pelo Tab dentro de `root`: sem desabilitado, tabindex negativo, inerte, escondido ou invisível. */
export function tabbables(root: ParentNode): HTMLElement[] {
    return Array.from(root.querySelectorAll<HTMLElement>(FOCUSABLE)).filter((item) =>
        !item.matches(':disabled, [tabindex^="-"]') &&
        !item.closest('[inert]') &&
        item.getClientRects().length > 0 &&
        getComputedStyle(item).visibility === 'visible',
    );
}

/**
 * O controle focado ficou desabilitado e não volta (ex.: "Marcar todas como lidas" depois de usado): o foco passa ao
 * controle seguinte (ou ao anterior), dentro da janela em que ele está, em vez de cair no início da página. Sem nenhum,
 * vai para a própria janela (tabindex="-1").
 */
export function focusNear(el: HTMLElement) {
    const dialog = el.closest<HTMLElement>('[role="dialog"]');
    const items = tabbables(dialog ?? document);
    const next = items.find((item) => el.compareDocumentPosition(item) & Node.DOCUMENT_POSITION_FOLLOWING);
    const previous = [...items].reverse().find((item) => el.compareDocumentPosition(item) & Node.DOCUMENT_POSITION_PRECEDING);
    (next ?? previous ?? dialog)?.focus({ preventScroll: true });
}

/**
 * Prende o Tab dentro de `el` (no keydown do painel): Tab no último volta ao primeiro, Shift+Tab no primeiro (ou no
 * próprio painel) vai ao último. Ignora o que não recebe o foco pelo Tab (`tabbables`).
 */
export function trapTabWithin(el: HTMLElement, e: KeyboardEvent) {
    if (e.key !== 'Tab') return;
    const items = tabbables(el);
    if (!items.length) {
        e.preventDefault();
        return;
    }
    const first = items[0];
    const last = items[items.length - 1];
    const current = document.activeElement;
    if (e.shiftKey && (current === first || current === el)) {
        e.preventDefault();
        last.focus();
    } else if (!e.shiftKey && current === last) {
        e.preventDefault();
        first.focus();
    }
}

/** Quem tinha o foco: o botão que carrega antes de abrir a janela perde o dele ao ficar desabilitado. */
let holder: Element | null = null;
if (typeof document !== 'undefined') {
    document.addEventListener('focusin', (e) => (holder = e.target as Element));
    document.addEventListener('focusout', (e) => {
        if (!(e.target as Element).matches(':disabled')) holder = null;
    });
}
/** O controle da página que abriu a primeira janela: numa sequência (CPF, código), quem abriu a segunda já saiu da tela. */
let starter: HTMLElement | null = null;

/** O controle que está abrindo a janela, ou null quando nenhum tinha o foco. */
function openerNow(): HTMLElement | null {
    const active = document.activeElement === document.body ? holder : document.activeElement;
    return active instanceof HTMLElement && active.isConnected && active !== document.body ? active : null;
}

/**
 * Foco das janelas do kit (UiModal e UiDrawer): ao abrir, o foco entra na janela: no campo com `autofocus` ou no próprio painel,
 * que tem tabindex="-1", a não ser que a tela já tenha focado um campo dela; o Tab e o Shift+Tab giram dentro dela; ao fechar,
 * o foco volta para quem abriu (o botão ou o gatilho do menu ⋮). Sem isso, o teclado e o leitor de tela continuavam na
 * página por trás e o Esc da gaveta só funcionava depois de um clique dentro dela. Enquanto está aberta, a página não rola.
 */
export function useDialogFocus(panel: Ref<HTMLElement | null>, open: Ref<boolean>) {
    let opener: HTMLElement | null = null;
    let unlock: (() => void) | undefined;

    function restore() {
        unlock?.();
        const el = opener?.isConnected && !panel.value?.contains(opener) ? opener : opener && starter;
        opener = null;
        if (el?.isConnected && !panel.value?.contains(el)) el.focus({ preventScroll: true });
    }

    watch(
        open,
        (v) => {
            if (typeof document === 'undefined') return;
            if (!v) return restore();
            opener = openerNow();
            if (!opener?.closest('[role="dialog"]')) starter = opener;
            unlock = lockScroll();
            nextTick(() => {
                const el = panel.value;
                if (el && !el.contains(document.activeElement)) (el.querySelector<HTMLElement>('[autofocus]') ?? el).focus({ preventScroll: true });
            });
        },
        { immediate: true },
    );
    onBeforeUnmount(() => open.value && restore());

    /** No keydown do painel: Tab no último volta ao primeiro, Shift+Tab no primeiro vai ao último. */
    function trapTab(e: KeyboardEvent) {
        if (panel.value) trapTabWithin(panel.value, e);
    }

    return { trapTab };
}

const feet = new Set<HTMLElement>();
/** No celular, os avisos rápidos ficam acima dos botões da janela aberta: a altura do rodapé dela vai em --ods-dialog-foot. */
export function useDialogFoot(foot: Ref<HTMLElement | null>) {
    const measure = () => document.documentElement.style.setProperty('--ods-dialog-foot', `${Math.max(0, ...[...feet].map((el) => el.offsetHeight))}px`);
    const observer = typeof ResizeObserver === 'undefined' ? null : new ResizeObserver(measure);
    const change = (el: HTMLElement | null, before?: HTMLElement | null) => {
        observer?.disconnect();
        if (before) feet.delete(before);
        if (el) {
            feet.add(el);
            observer?.observe(el);
        } else measure();
    };
    watch(foot, change, { flush: 'post' });
    onBeforeUnmount(() => foot.value && change(null, foot.value));
}
