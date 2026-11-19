import { computed, ref } from 'vue';

/**
 * Menu lateral recolhido (só os ícones), no app e no Superadmin. Vale só no computador (a partir de lg); no celular o
 * menu abre em tela cheia abaixo do cabeçalho (useMobileNav). A escolha fica neste navegador (localStorage, a mesma para os dois painéis)
 * e sobrevive à navegação (os layouts são remontados a cada página).
 */
const KEY = 'odsign.menu-recolhido';

function read(): boolean {
    try {
        return window.localStorage.getItem(KEY) === '1';
    } catch {
        return false;
    }
}

const collapsed = ref(typeof window === 'undefined' ? false : read());
const desktop = ref(typeof window === 'undefined' ? true : window.matchMedia('(min-width: 1024px)').matches);
let listening = false;

export function useSidebar() {
    if (!listening && typeof window !== 'undefined') {
        listening = true;
        window.matchMedia('(min-width: 1024px)').addEventListener('change', (e) => (desktop.value = e.matches));
    }
    /** Recolhido de fato: escolhido e no computador (no celular, o menu sempre mostra os nomes). */
    const mini = computed(() => collapsed.value && desktop.value);
    function toggle() {
        collapsed.value = !collapsed.value;
        try {
            window.localStorage.setItem(KEY, collapsed.value ? '1' : '0');
        } catch {
            // sem armazenamento (janela anônima ou bloqueado): vale só nesta página
        }
    }
    return { desktop, mini, toggle };
}
