import { onBeforeMount, onBeforeUnmount, ref, watch } from 'vue';

/** Os menus em Teleport e o preparador do envelope acompanham as preferências do painel. */
export function useWorkspaceAppearance() {
    const dark = ref(false);
    const scale = ref(0);
    function applyAppearance() {
        document.documentElement.dataset.odsWorkspace = dark.value ? 'dark' : 'light';
        document.documentElement.dataset.odsScale = String(scale.value);
    }
    onBeforeMount(() => {
        try {
            dark.value = localStorage.getItem('odsign.aparencia') === 'dark';
            const saved = Number(localStorage.getItem('odsign.escala'));
            if ([-1, 0, 1, 2].includes(saved)) scale.value = saved;
        } catch { /* Sem armazenamento, a escolha vale nesta página. */ }
        applyAppearance();
    });
    watch([dark, scale], () => {
        applyAppearance();
        try {
            localStorage.setItem('odsign.aparencia', dark.value ? 'dark' : 'light');
            localStorage.setItem('odsign.escala', String(scale.value));
        } catch { /* O tema também funciona em navegação privada. */ }
    });
    onBeforeUnmount(() => {
        delete document.documentElement.dataset.odsWorkspace;
        delete document.documentElement.dataset.odsScale;
    });
    return { dark, scale };
}
