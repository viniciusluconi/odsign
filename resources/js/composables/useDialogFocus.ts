import { nextTick, onBeforeUnmount, watch, type Ref } from 'vue';

const FOCUSABLE = 'a[href], button:not([disabled]), input:not([disabled]):not([type="hidden"]), select:not([disabled]), textarea:not([disabled]), [tabindex]:not([tabindex="-1"]), [contenteditable="true"]';

/**
 * Prende o Tab dentro de `el` (no keydown do painel): Tab no último volta ao primeiro, Shift+Tab no primeiro (ou no
 * próprio painel) vai ao último. Ignora o que não recebe o foco pelo Tab: desabilitado, tabindex negativo, inerte,
 * escondido ou invisível. Também usado pela janela da Ajuda no celular (ChatWindow), que ocupa a tela inteira.
 */
export function trapTabWithin(el: HTMLElement, e: KeyboardEvent) {
    if (e.key !== 'Tab') return;
    const items = Array.from(el.querySelectorAll<HTMLElement>(FOCUSABLE)).filter((item) =>
        !item.matches(':disabled, [tabindex^="-"]') &&
        !item.closest('[inert]') &&
        item.getClientRects().length > 0 &&
        getComputedStyle(item).visibility === 'visible',
    );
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

/**
 * Foco das janelas do kit (UiModal e UiDrawer): ao abrir, o foco entra na janela (no próprio painel, que tem
 * tabindex="-1", a não ser que a tela já tenha focado um campo dela); o Tab e o Shift+Tab giram dentro dela; ao fechar,
 * o foco volta para quem abriu (o botão ou o gatilho do menu ⋮). Sem isso, o teclado e o leitor de tela continuavam na
 * página por trás e o Esc da gaveta só funcionava depois de um clique dentro dela.
 */
export function useDialogFocus(panel: Ref<HTMLElement | null>, open: Ref<boolean>) {
    let opener: HTMLElement | null = null;

    function restore() {
        const el = opener;
        opener = null;
        if (el?.isConnected && !panel.value?.contains(el)) el.focus({ preventScroll: true });
    }

    watch(
        open,
        (v) => {
            if (typeof document === 'undefined') return;
            if (!v) return restore();
            opener = document.activeElement instanceof HTMLElement && document.activeElement !== document.body ? document.activeElement : null;
            nextTick(() => {
                const el = panel.value;
                if (el && !el.contains(document.activeElement)) el.focus({ preventScroll: true });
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
