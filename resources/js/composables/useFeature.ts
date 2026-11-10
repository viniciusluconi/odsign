import { usePage } from '@inertiajs/vue3';
import { computed } from 'vue';

/** Funcionalidades resolvidas no backend (usuário > conta > plano > global). */
export function useFeature() {
    const page = usePage();
    const features = computed(() => (page.props.features ?? {}) as Record<string, boolean>);
    return {
        features,
        has: (key: string) => features.value[key] !== false,
    };
}
