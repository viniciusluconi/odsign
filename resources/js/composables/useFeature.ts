import { usePage, router } from '@inertiajs/vue3';
import { computed } from 'vue';
import { toast } from '@/lib/toast';

/**
 * Funcionalidades resolvidas no backend (usuário > conta > plano > global). `locked(chave)`: o nome do plano mais barato
 * que tem o recurso, quando a conta não tem por causa do plano (o app mostra cadeado "No plano X" em vez de esconder);
 * null quando o recurso está liberado ou foi desligado pelo administrador ou pelo Superadmin.
 * `openLocked(chave, nome)`: o clique num atalho com cadeado (menu lateral, Usar modelo do Início): o administrador vai a
 * Plano e cobrança; os outros recebem o aviso de que o recurso faz parte do plano X e de quem pode contratar.
 */
export function useFeature() {
    const page = usePage();
    const features = computed(() => (page.props.features ?? {}) as Record<string, boolean>);
    const lockedMap = computed(() => (page.props.locked ?? {}) as Record<string, string>);
    const locked = (key: string): string | null => (features.value[key] === false ? (lockedMap.value[key] ?? null) : null);
    function openLocked(key: string, label: string) {
        if (page.props.auth.user?.role === 'admin') router.visit(route('settings.plan'));
        else toast(`${label} fazem parte do plano ${locked(key) ?? ''}. Fale com o administrador da conta.`, 'info');
    }
    return {
        features,
        has: (key: string) => features.value[key] !== false,
        locked,
        openLocked,
    };
}
