import { onBeforeUnmount, onMounted, ref, watch, type Ref } from 'vue';
import { usePage } from '@inertiajs/vue3';
import { PANEL_EVENT } from '@/lib/support';

/**
 * Menu do celular (abaixo de lg) nos layouts do app e do Superadmin: abre em tela cheia abaixo do cabeçalho, descendo de
 * trás dele com fade, e fecha subindo (o layout desenha; aqui fica o estado). O topo é a linha de baixo do cabeçalho,
 * medida ao abrir (o aviso do "acessar como" fica acima dele). Fecha ao navegar, com Esc (o foco volta ao botão do
 * menu), quando outro painel abre (sino, Ajuda: o mesmo PANEL_EVENT) e ao passar para o computador; enquanto está
 * aberto, a página não rola.
 */
export function useMobileNav(header: Ref<HTMLElement | null>) {
    const open = ref(false);
    /** Linha de baixo do cabeçalho, em px. */
    const top = ref(64);
    const page = usePage();
    watch(
        () => page.url,
        () => (open.value = false),
    );
    const onKey = (e: KeyboardEvent) => {
        if (e.key !== 'Escape') return;
        open.value = false;
        header.value?.querySelector<HTMLElement>('[data-mobile-nav-toggle]')?.focus();
    };
    const onPanel = (e: Event) => {
        if ((e as CustomEvent<string>).detail !== 'menu') open.value = false;
    };
    const onDesktop = (e: MediaQueryListEvent) => {
        if (e.matches) open.value = false;
    };
    let desktop: MediaQueryList | null = null;
    watch(open, (v) => {
        if (v) {
            const bottom = header.value?.getBoundingClientRect().bottom;
            if (bottom !== undefined) top.value = Math.max(0, Math.round(bottom));
            window.dispatchEvent(new CustomEvent(PANEL_EVENT, { detail: 'menu' }));
        }
        document.documentElement.classList.toggle('overflow-hidden', v);
        if (v) window.addEventListener('keydown', onKey);
        else window.removeEventListener('keydown', onKey);
    });
    onMounted(() => {
        window.addEventListener(PANEL_EVENT, onPanel);
        desktop = window.matchMedia('(min-width: 1024px)');
        desktop.addEventListener('change', onDesktop);
    });
    onBeforeUnmount(() => {
        document.documentElement.classList.remove('overflow-hidden');
        window.removeEventListener('keydown', onKey);
        window.removeEventListener(PANEL_EVENT, onPanel);
        desktop?.removeEventListener('change', onDesktop);
    });
    return { open, top };
}
