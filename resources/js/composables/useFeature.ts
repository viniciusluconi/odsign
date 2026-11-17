import { usePage } from '@inertiajs/vue3';
import { computed } from 'vue';

/**
 * Funcionalidades resolvidas no backend (usuário > conta > plano > global). `locked(chave)`: o nome do plano mais barato
 * que tem o recurso, quando a conta não tem por causa do plano (o app mostra cadeado "No plano X" em vez de esconder);
 * null quando o recurso está liberado ou foi desligado pelo administrador ou pelo Superadmin.
 */
export function useFeature() {
    const page = usePage();
    const features = computed(() => (page.props.features ?? {}) as Record<string, boolean>);
    const lockedMap = computed(() => (page.props.locked ?? {}) as Record<string, string>);
    return {
        features,
        has: (key: string) => features.value[key] !== false,
        locked: (key: string): string | null => (features.value[key] === false ? (lockedMap.value[key] ?? null) : null),
    };
}
