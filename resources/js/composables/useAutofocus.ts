import { onMounted, useAttrs, type Ref } from 'vue';

/**
 * Campo com `autofocus`: o cursor já está nele quando aparece. O atributo sozinho só vale quando a página carrega, e não na tela
 * aberta pelo app, no passo seguinte nem na janela, onde quem digitava direto perdia o começo do código.
 */
export function useAutofocus(input: Readonly<Ref<HTMLElement | null>>) {
    const attrs = useAttrs();
    onMounted(() => {
        if (attrs.autofocus !== undefined && attrs.autofocus !== false) input.value?.focus({ preventScroll: !!input.value.closest('[role="dialog"]') });
    });
}
