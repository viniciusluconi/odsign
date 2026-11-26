import type { Directive } from 'vue';

/**
 * Dicas de ferramenta (tooltips): um único visual para o app e o Superadmin — fundo nanquim, texto branco, cantos
 * arredondados. Duas formas de uso, ambas com este visual e este posicionamento:
 *  - `v-tooltip="'Texto'"` (diretiva global): no lugar do `title` nativo, sem mudar o markup. Modificadores:
 *    `.bottom` (abre abaixo), `.right` (abre à direita, como no menu lateral recolhido) e `.truncated` (só aparece se
 *    o texto estiver cortado por `truncate`).
 *  - `<UiTooltip text="...">`: para envolver botões desabilitados (eles não emitem eventos de mouse).
 * Não use `title` para dicas.
 */
export const TOOLTIP_CLASS =
    'ods-tooltip pointer-events-none fixed z-[70] w-max max-w-[min(20rem,calc(100vw-1rem))] rounded-md bg-brand-950 px-2.5 py-1.5 text-[13px] leading-5 font-normal break-words text-white shadow-menu';

export type TooltipPosition = 'top' | 'bottom' | 'right';

const GAP = 6;
const MARGIN = 8;

/** Centraliza a dica no gatilho, acima (ou abaixo, ou à direita) dele, sem sair da tela. */
export function placeTooltip(trigger: DOMRect, tip: HTMLElement, position: TooltipPosition = 'top'): { top: string; left: string } {
    const { width, height } = tip.getBoundingClientRect();
    const vw = document.documentElement.clientWidth;
    const vh = window.innerHeight;
    if (position === 'right' && trigger.right + GAP + width <= vw - MARGIN) {
        const middle = Math.max(Math.min(trigger.top + trigger.height / 2 - height / 2, vh - height - MARGIN), MARGIN);
        return { top: `${middle}px`, left: `${trigger.right + GAP}px` };
    }
    const left = Math.max(Math.min(trigger.left + trigger.width / 2 - width / 2, vw - width - MARGIN), MARGIN);
    const above = trigger.top - GAP - height;
    const below = trigger.bottom + GAP;
    const top = position === 'bottom' ? (below + height <= vh - MARGIN || above < MARGIN ? below : above) : above >= MARGIN ? above : below;
    return { top: `${top}px`, left: `${left}px` };
}

type TooltipValue = string | null | undefined | false;
interface TooltipState {
    text: string;
    position: TooltipPosition;
    truncated: boolean;
    /** O elemento que recebeu o aria-describedby da dica (o próprio ou o controle focado dentro dele). */
    described: HTMLElement | null;
    cleanup: () => void;
}

const BUBBLE_ID = 'ods-tooltip';
const states = new WeakMap<HTMLElement, TooltipState>();
let bubble: HTMLElement | null = null;
let owner: HTMLElement | null = null;

function hide() {
    if (!owner) return;
    const s = states.get(owner);
    const target = s?.described;
    if (s && target) {
        const ids = (target.getAttribute('aria-describedby') ?? '').split(/\s+/).filter((id) => id && id !== BUBBLE_ID);
        if (ids.length) target.setAttribute('aria-describedby', ids.join(' '));
        else target.removeAttribute('aria-describedby');
        s.described = null;
    }
    owner = null;
    bubble?.remove();
    window.removeEventListener('scroll', hide, true);
    window.removeEventListener('resize', hide);
    document.removeEventListener('keydown', onEscape, true);
}

/** Esc fecha a dica aberta pelo mouse também quando o foco está em outro lugar (WCAG 1.4.13), sem fechar mais nada. */
function onEscape(e: KeyboardEvent) {
    if (e.key === 'Escape' && owner && !owner.contains(document.activeElement)) hide();
}

/** A dica que só repete o nome do controle (o aria-label ou o texto visível) não vira descrição: o leitor de tela leria duas vezes. */
function repeatsName(el: HTMLElement, text: string) {
    const name = (el.getAttribute('aria-label') ?? el.textContent ?? '').replace(/\s+/g, ' ').trim().toLowerCase();
    return name !== '' && name.includes(text.replace(/\s+/g, ' ').trim().toLowerCase());
}

function isTruncated(el: HTMLElement) {
    return el.scrollWidth > el.clientWidth + 1 || el.scrollHeight > el.clientHeight + 1;
}

/**
 * `target`: quem o leitor de tela lê com a dica. Pelo mouse, o próprio elemento; pelo foco, o controle focado, que pode
 * estar dentro dele (o invólucro de um campo sobre o PDF da assinatura: o aria-describedby num <div> não era lido).
 */
function show(el: HTMLElement, target: HTMLElement = el) {
    const s = states.get(el);
    if (!s?.text || (s.truncated && !isTruncated(el))) return;
    if (owner && owner !== el) hide();
    if (!bubble) {
        bubble = document.createElement('span');
        bubble.id = BUBBLE_ID;
        bubble.setAttribute('role', 'tooltip');
        bubble.className = TOOLTIP_CLASS;
    }
    bubble.textContent = s.text;
    Object.assign(bubble.style, { top: '-9999px', left: '-9999px' });
    document.body.appendChild(bubble);
    Object.assign(bubble.style, placeTooltip(el.getBoundingClientRect(), bubble, s.position));
    owner = el;
    const ids = (target.getAttribute('aria-describedby') ?? '').split(/\s+/).filter(Boolean);
    if (!repeatsName(target, s.text) && !ids.includes(BUBBLE_ID)) {
        target.setAttribute('aria-describedby', [...ids, BUBBLE_ID].join(' '));
        s.described = target;
    }
    window.addEventListener('scroll', hide, true);
    window.addEventListener('resize', hide);
    document.addEventListener('keydown', onEscape, true);
}

export const vTooltip: Directive<HTMLElement, TooltipValue, 'bottom' | 'right' | 'truncated'> = {
    mounted(el, binding) {
        const enter = () => show(el);
        const focus = (e: Event) => {
            // Já aberta pelo mouse: troca para o controle focado, que é quem o leitor de tela lê.
            if (owner === el) hide();
            show(el, e.target instanceof HTMLElement ? e.target : el);
        };
        const leave = () => owner === el && hide();
        const key = (e: KeyboardEvent) => e.key === 'Escape' && leave();
        const events: [string, EventListener][] = [
            ['mouseenter', enter],
            ['focusin', focus],
            ['mouseleave', leave],
            ['focusout', leave],
            ['pointerdown', leave],
            ['keydown', key as EventListener],
        ];
        events.forEach(([type, fn]) => el.addEventListener(type, fn));
        states.set(el, {
            text: binding.value || '',
            position: binding.modifiers.right ? 'right' : binding.modifiers.bottom ? 'bottom' : 'top',
            truncated: !!binding.modifiers.truncated,
            described: null,
            cleanup: () => events.forEach(([type, fn]) => el.removeEventListener(type, fn)),
        });
    },
    updated(el, binding) {
        const s = states.get(el);
        if (!s) return;
        s.text = binding.value || '';
        if (owner !== el) return;
        if (!s.text) hide();
        else if (bubble) bubble.textContent = s.text;
    },
    beforeUnmount(el) {
        if (owner === el) hide();
        states.get(el)?.cleanup();
        states.delete(el);
    },
};
