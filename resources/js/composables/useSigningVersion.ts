import { onBeforeUnmount, watch } from 'vue';
import { router } from '@inertiajs/vue3';
import { pageRequests } from '@/lib/http';
import { dismiss, toasts } from '@/lib/toast';

/** SigningController::VERSION_HEADER. */
const HEADER = 'X-Signing-Version';

/** A página foi aberta de novo por causa de uma correção: a que abre mostra o aviso. */
let corrected = false;

/**
 * Na página de assinatura, a pessoa só age sobre o que leu: a versão que esta tela mostra vai em todo pedido dela. Se o
 * remetente corrigiu o envelope depois, o servidor recusa (SigningService::assertShown) e a página abre de novo do começo, na
 * versão atual. Devolve true na página que abriu assim.
 */
export function useSigningVersion(current: () => string | null | undefined): boolean {
    const reopened = corrected;
    corrected = false;
    // O aviso da página diz o mesmo que o da ação recusada, sem cobrir o documento.
    if (reopened) [...toasts].forEach((t) => dismiss(t.id));
    let shown = current();
    let opening = false;

    function reopen() {
        if (opening) return;
        opening = corrected = true;
        // Sai dentro da resposta da ação recusada. O mesmo endereço já troca a página no histórico, sem precisar de `replace`.
        router.visit(window.location.href, { onFinish: () => (opening = false) });
    }
    watch(current, (v) => {
        // Uma resposta trouxe outra versão para a tela já aberta. Com código de acesso, a primeira só chega depois dele.
        if (shown && v && v !== shown) reopen();
        else shown ||= v;
    });

    const headers = (): Record<string, string> => (shown ? { [HEADER]: shown } : {});
    pageRequests.headers = headers;
    pageRequests.refused = (e) => {
        if (e.errors.version) reopen();
    };
    const off = router.on('before', (event) => {
        event.detail.visit.headers = { ...event.detail.visit.headers, ...headers() };
    });
    // A página que não chegou a abrir de novo (outro toque ou a conexão que caiu naquela hora) abre na próxima recusa.
    const offError = router.on('error', ({ detail: { errors } }) => void (errors.version && reopen()));
    onBeforeUnmount(() => {
        off();
        offError();
        if (pageRequests.headers === headers) pageRequests.headers = pageRequests.refused = undefined;
    });

    return reopened;
}
