import { computed, nextTick, ref } from 'vue';

/**
 * Menu lateral recolhido (só os ícones), no app e no Superadmin. Vale só no computador (a partir de lg); no celular o
 * menu abre em tela cheia abaixo do cabeçalho (useMobileNav). A escolha fica neste navegador (localStorage, a mesma para os dois painéis)
 * e sobrevive à navegação (os layouts são remontados a cada página). A largura do menu vai para --sidebar-w no <html>,
 * para o que se posiciona ao lado dele (o Chat do WhatsApp em tela cheia).
 */
const KEY = 'odsign.menu-recolhido';
const WIDE = '16rem';
const NARROW = '4.5rem';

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

function apply() {
    document.documentElement.style.setProperty('--sidebar-w', collapsed.value ? NARROW : WIDE);
}

export function useSidebar() {
    if (!listening && typeof window !== 'undefined') {
        listening = true;
        window.matchMedia('(min-width: 1024px)').addEventListener('change', (e) => (desktop.value = e.matches));
    }
    apply();
    /** Recolhido de fato: escolhido e no computador (no celular, o menu sempre mostra os nomes). */
    const mini = computed(() => collapsed.value && desktop.value);
    function toggle() {
        collapsed.value = !collapsed.value;
        try {
            window.localStorage.setItem(KEY, collapsed.value ? '1' : '0');
        } catch {
            // sem armazenamento (janela anônima ou bloqueado): vale só nesta página
        }
        apply();
    }
    return { collapsed, mini, toggle };
}

/**
 * Botões de recolher e expandir, os dois só com o ícone (dica com o nome): o de recolher no topo do menu aberto e o de
 * expandir, com o menu recolhido, no cabeçalho antes da busca. Pelo teclado (clique com detail 0), o foco segue para o
 * botão que aparece no outro lugar; pelo mouse, não (a dica do outro abriria sozinha).
 */
export function useSidebarToggle() {
    const { mini, toggle } = useSidebar();
    const collapseButton = ref<HTMLButtonElement | null>(null);
    const expandButton = ref<HTMLButtonElement | null>(null);
    function toggleMenu(e: MouseEvent) {
        toggle();
        if (e.detail === 0) nextTick(() => (mini.value ? expandButton : collapseButton).value?.focus());
    }
    return { mini, collapseButton, expandButton, toggleMenu };
}
