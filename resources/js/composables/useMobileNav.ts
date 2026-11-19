import { nextTick, onBeforeUnmount, onMounted, ref, watch, type Ref } from 'vue';
import { usePage } from '@inertiajs/vue3';
import { PANEL_EVENT } from '@/lib/support';

/**
 * Menu do celular (abaixo de lg) nos layouts do app e do Superadmin. Ocupa a tela abaixo do cabeçalho. O topo é a linha de baixo do cabeçalho,
 * medida ao abrir (o aviso do "acessar como" fica acima dele). Fecha ao navegar, com Esc (o foco volta ao botão do
 * menu), quando outro painel abre (sino, Ajuda: o mesmo PANEL_EVENT) e ao passar para o computador; enquanto está
 * aberto, a página não rola.
 *
 * Teclado e leitor de tela: com `menu` (o <aside> do menu), o foco entra no primeiro item ao abrir. O layout deixa o resto da página `inert`
 * enquanto `open` (o cabeçalho, com o botão de fechar, continua no Tab).
 */
export function useMobileNav(header: Ref<HTMLElement | null>, menu?: Ref<HTMLElement | null>) {
    const open = ref(false);
    /** Linha de baixo do cabeçalho, em px. */
    const top = ref(64);
    const page = usePage();
    watch(
        () => page.url,
        () => (open.value = false),
    );
    const toggleButton = () => header.value?.querySelector<HTMLElement>('[data-mobile-nav-toggle]');
    const onKey = (e: KeyboardEvent) => {
        if (e.key !== 'Escape') return;
        open.value = false;
        toggleButton()?.focus();
    };
    const onPanel = (e: Event) => {
        if ((e as CustomEvent<string>).detail !== 'menu') open.value = false;
    };
    const onDesktop = (e: MediaQueryListEvent) => {
        if (e.matches) open.value = false;
    };
    function measure() {
        if (open.value && header.value) top.value = Math.max(0, Math.round(header.value.getBoundingClientRect().bottom));
    }
    let headerSize: ResizeObserver | undefined;
    let desktop: MediaQueryList | null = null;
    watch(open, (v, was) => {
        if (v) {
            measure();
            window.dispatchEvent(new CustomEvent(PANEL_EVENT, { detail: 'menu' }));
            // O painel fica `invisible` até a classe mudar: o foco entra depois da renderização.
            nextTick(() => menu?.value?.querySelector<HTMLElement>('nav a[href], nav button:not([disabled])')?.focus({ preventScroll: true }));
        } else if (was && menu?.value?.contains(document.activeElement)) {
            // Fechou pelo botão de outro painel ou ao navegar: o foco não fica preso num menu escondido.
            toggleButton()?.focus({ preventScroll: true });
        }
        document.documentElement.classList.toggle('overflow-hidden', v);
        if (v) window.addEventListener('keydown', onKey);
        else window.removeEventListener('keydown', onKey);
    });
    onMounted(() => {
        if (header.value) {
            headerSize = new ResizeObserver(measure);
            headerSize.observe(header.value);
        }
        window.addEventListener(PANEL_EVENT, onPanel);
        desktop = window.matchMedia('(min-width: 1024px)');
        desktop.addEventListener('change', onDesktop);
    });
    onBeforeUnmount(() => {
        document.documentElement.classList.remove('overflow-hidden');
        window.removeEventListener('keydown', onKey);
        headerSize?.disconnect();
        window.removeEventListener(PANEL_EVENT, onPanel);
        desktop?.removeEventListener('change', onDesktop);
    });
    return { open, top };
}
