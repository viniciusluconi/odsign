import { nextTick, onBeforeUnmount, onMounted, ref, watch, type Ref } from 'vue';
import { usePage } from '@inertiajs/vue3';
import { PANEL_EVENT } from '@/lib/panels';
import { lockScroll } from '@/lib/scrollLock';

/**
 * Menu do celular (abaixo de lg) nos layouts do app e do Superadmin. Ocupa a tela abaixo do cabeçalho. O topo é a linha de baixo do cabeçalho,
 * medida ao abrir (o aviso do "acessar como" fica acima dele). Fecha ao navegar, com Esc, quando outro painel abre (o
 * sino: o mesmo PANEL_EVENT) e ao passar para o computador; enquanto está aberto, a página não rola.
 *
 * Teclado e leitor de tela: com `menu` (o <aside> do menu), o foco entra no primeiro item ao abrir e volta ao botão do
 * menu ao fechar. O layout deixa o resto da página `inert` enquanto `open`.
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
        if (e.key === 'Escape') open.value = false;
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
    let unlock: (() => void) | undefined;
    watch(open, (v) => {
        if (v) {
            measure();
            window.dispatchEvent(new CustomEvent(PANEL_EVENT, { detail: 'menu' }));
            // O painel fica `invisible` até a classe mudar: o foco entra depois da renderização.
            nextTick(() => menu?.value?.querySelector<HTMLElement>('nav a[href], nav button:not([disabled])')?.focus({ preventScroll: true }));
            unlock = lockScroll();
            window.addEventListener('keydown', onKey);
        } else {
            // Depois da renderização: até ela, o cabeçalho está inerte e não recebe o foco. Um painel que abriu fica com o dele.
            nextTick(() => {
                if (document.activeElement === document.body || menu?.value?.contains(document.activeElement)) toggleButton()?.focus({ preventScroll: true });
            });
            unlock?.();
            window.removeEventListener('keydown', onKey);
        }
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
        unlock?.();
        window.removeEventListener('keydown', onKey);
        headerSize?.disconnect();
        window.removeEventListener(PANEL_EVENT, onPanel);
        desktop?.removeEventListener('change', onDesktop);
    });
    return { open, top };
}
