import { nextTick, ref, watch, type Ref } from 'vue';

type Geometry = { align?: 'left' | 'right'; width?: 'trigger' | number; gap?: number; maxHeight?: number };

/** Posiciona a partir da borda do controle, inclusive dentro de janelas e perto dos limites da tela. */
export function anchoredPosition(anchor: HTMLElement, panel: HTMLElement, options: Geometry = {}) {
    const rect = anchor.getBoundingClientRect();
    const margin = 8;
    const vw = document.documentElement.clientWidth;
    const vh = window.innerHeight;
    const gap = options.gap ?? 0;
    const width = Math.min(vw - 2 * margin, options.width === 'trigger' ? rect.width : options.width ?? panel.offsetWidth);
    const left = options.align === 'right' ? rect.right - width : rect.left;
    const below = vh - rect.bottom - gap - margin;
    const above = rect.top - gap - margin;
    const height = Math.min(panel.scrollHeight + 2, options.maxHeight ?? vh);
    const up = height > below && above > below;
    return {
        width: width + 'px',
        left: Math.max(margin, Math.min(left, vw - margin - width)) + 'px',
        maxHeight: Math.max(1, Math.min(up ? above : below, options.maxHeight ?? vh)) + 'px',
        ...(up ? { bottom: vh - rect.top + gap + 'px' } : { top: rect.bottom + gap + 'px' }),
    };
}

/** Popover de campo. O calendário de um período pertence ao próprio painel, inclusive para o clique fora e o Escape. */
export function useAnchoredPopover(anchor: Ref<HTMLElement | null>, panel: Ref<HTMLElement | null>, geometry: () => Geometry) {
    const open = ref(false);
    const target = ref<HTMLElement | string>('body');
    const position = ref<Record<string, string>>({});
    function place() {
        if (anchor.value && panel.value) position.value = anchoredPosition(anchor.value, panel.value, geometry());
    }
    function close(restore = false) {
        open.value = false;
        if (restore) anchor.value?.focus({ preventScroll: true });
    }
    async function show() {
        if (!anchor.value || open.value) return;
        target.value = anchor.value.closest<HTMLElement>('[role="dialog"]') ?? 'body';
        position.value = { top: '-9999px', left: '-9999px' };
        open.value = true;
        await nextTick();
        place();
        await nextTick();
    }
    watch(panel, (el, _, cleanup) => {
        if (!el) return;
        const observer = new ResizeObserver(place);
        observer.observe(el);
        cleanup(() => observer.disconnect());
    }, { flush: 'post' });
    function contains(node: EventTarget | null) {
        return node instanceof Node && (anchor.value?.contains(node) || panel.value?.contains(node));
    }
    function outside(e: Event) {
        if (!contains(e.target)) close();
    }
    function scroll(e: Event) {
        if (!panel.value?.contains(e.target as Node)) place();
    }
    watch(open, (active, _, cleanup) => {
        if (!active) return;
        document.addEventListener('pointerdown', outside);
        document.addEventListener('focusin', outside);
        window.addEventListener('scroll', scroll, true);
        window.addEventListener('resize', place);
        cleanup(() => {
            document.removeEventListener('pointerdown', outside);
            document.removeEventListener('focusin', outside);
            window.removeEventListener('scroll', scroll, true);
            window.removeEventListener('resize', place);
        });
    });
    return { open, target, position, show, close };
}
