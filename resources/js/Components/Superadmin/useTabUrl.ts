import { onBeforeUnmount, ref, watch } from 'vue';

/**
 * Aba local refletida em ?tab= (sem nova visita), para links diretos e voltar no navegador. Com `push`, cada troca de
 * aba entra no histórico (lista → detalhe, como em Integrações): Voltar volta à aba anterior em vez de sair da página.
 */
export function useTabUrl(initial: string, allowed: string[], fallback = allowed[0], opts: { push?: boolean } = {}) {
    const fromUrl = () => {
        const t = new URL(window.location.href).searchParams.get('tab');
        return t && allowed.includes(t) ? t : null;
    };
    // O endereço vale mais que a prop: no Voltar/Avançar o Inertia restaura a página com as props da visita original.
    const tab = ref(fromUrl() ?? (allowed.includes(initial) ? initial : fallback));
    let fromHistory = false;
    watch(tab, (t) => {
        if (fromHistory) {
            fromHistory = false;
            return;
        }
        const url = new URL(window.location.href);
        if (t === fallback) url.searchParams.delete('tab');
        else url.searchParams.set('tab', t);
        url.searchParams.delete('page');
        if (opts.push) window.history.pushState(window.history.state, '', url);
        else window.history.replaceState(window.history.state, '', url);
    });
    if (opts.push) {
        const onPop = () => {
            const next = fromUrl() ?? fallback;
            if (next !== tab.value) {
                fromHistory = true;
                tab.value = next;
            }
        };
        window.addEventListener('popstate', onPop);
        onBeforeUnmount(() => window.removeEventListener('popstate', onPop));
    }
    return tab;
}
