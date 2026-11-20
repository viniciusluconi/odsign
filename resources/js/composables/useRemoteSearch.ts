import { ref, shallowRef, watch, type Ref } from 'vue';

/** Mantém apenas os resultados da consulta atual, inclusive durante a espera entre teclas. */
export function useRemoteSearch<T>(query: Ref<string>, fetchResults: (term: string) => Promise<T>) {
    const results = shallowRef<T | null>(null);
    const loading = ref(false);
    const failed = ref(false);
    const attempt = ref(0);

    watch([query, attempt], ([value], _, onCleanup) => {
        const term = value.trim();
        results.value = null;
        failed.value = false;
        loading.value = term.length >= 2;
        if (!loading.value) return;

        let current = true;
        const timer = setTimeout(async () => {
            try {
                const data = await fetchResults(term);
                if (current) results.value = data;
            } catch {
                if (current) failed.value = true;
            } finally {
                if (current) loading.value = false;
            }
        }, 250);
        onCleanup(() => {
            current = false;
            clearTimeout(timer);
        });
    });

    return { results, loading, failed, retry: () => { attempt.value++; } };
}
