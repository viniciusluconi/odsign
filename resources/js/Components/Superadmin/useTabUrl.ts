import { ref, watch } from 'vue';

/** Aba local refletida em ?tab= (sem nova visita), para links diretos e voltar no navegador. */
export function useTabUrl(initial: string, allowed: string[], fallback = allowed[0]) {
    const tab = ref(allowed.includes(initial) ? initial : fallback);
    watch(tab, (t) => {
        const url = new URL(window.location.href);
        if (t === fallback) url.searchParams.delete('tab');
        else url.searchParams.set('tab', t);
        url.searchParams.delete('page');
        window.history.replaceState(window.history.state, '', url);
    });
    return tab;
}
