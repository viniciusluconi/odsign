/** Aproxima o alvo na tela respeitando a preferência de movimento do navegador. */
export function scrollToElement(element: Element | null | undefined, block: ScrollLogicalPosition) {
    if (!element) return;
    const reducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    element.scrollIntoView({ block, behavior: reducedMotion ? 'auto' : 'smooth' });
}

/**
 * Leva a pessoa ao primeiro campo com erro de `root`, com o foco: numa tela curta, ele fica longe do botão que ela tocou.
 * Falso quando nenhum campo está com erro.
 */
export function focusInvalid(root: ParentNode = document): boolean {
    const field = root.querySelector<HTMLElement>('[aria-invalid="true"]');
    if (!field) return false;
    scrollToElement(field, 'center');
    field.focus({ preventScroll: true });
    return true;
}
