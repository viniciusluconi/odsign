import { ref } from 'vue';
import { router } from '@inertiajs/vue3';

type Payload = Parameters<typeof router.post>[1];

/**
 * Ação de um clique que vai ao servidor e abre outra página ou recarrega esta (Assinar, Reenviar,
 * Restaurar, Duplicar, Enviar de novo, Usar e Criar modelo). `run(chave, url)` faz o POST e deixa a chave em `busy` até a
 * resposta: o botão mostra o carregamento com `:loading="busy === chave"`, e outro clique nesse meio-tempo é ignorado (um
 * clique duplo criava dois rascunhos ou mandava o convite duas vezes). A chave diz qual botão espera: o id da linha, numa
 * lista, ou o nome da ação. "Enviar documento" (cria o envelope) também passa por aqui, mas sem `:loading` (02/12/2026).
 */
export function useBusyAction() {
    const busy = ref<string | null>(null);
    function run(key: string, url: string, data: Payload = {}, options: { preserveScroll?: boolean } = {}) {
        if (busy.value) return;
        router.post(url, data, {
            preserveScroll: options.preserveScroll ?? false,
            onStart: () => (busy.value = key),
            onFinish: () => (busy.value = null),
        });
    }
    return { busy, run };
}
