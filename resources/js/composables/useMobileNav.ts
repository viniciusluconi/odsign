import { onBeforeUnmount, ref, watch } from 'vue';
import { usePage } from '@inertiajs/vue3';

/**
 * Menu lateral recolhível no celular (abaixo de lg), usado pelos layouts do app e do Superadmin: fecha ao navegar e com
 * Esc, e trava a rolagem da página enquanto está aberto.
 */
export function useMobileNav() {
    const open = ref(false);
    const page = usePage();
    watch(
        () => page.url,
        () => (open.value = false),
    );
    const onKey = (e: KeyboardEvent) => e.key === 'Escape' && (open.value = false);
    watch(open, (v) => {
        document.documentElement.classList.toggle('overflow-hidden', v);
        if (v) window.addEventListener('keydown', onKey);
        else window.removeEventListener('keydown', onKey);
    });
    onBeforeUnmount(() => {
        document.documentElement.classList.remove('overflow-hidden');
        window.removeEventListener('keydown', onKey);
    });
    return open;
}
