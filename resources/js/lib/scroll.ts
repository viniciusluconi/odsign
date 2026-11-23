/** Aproxima o alvo na tela respeitando a preferência de movimento do navegador. */
export function scrollToElement(element: Element | null | undefined, block: ScrollLogicalPosition) {
    if (!element) return;
    const reducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    element.scrollIntoView({ block, behavior: reducedMotion ? 'auto' : 'smooth' });
}
