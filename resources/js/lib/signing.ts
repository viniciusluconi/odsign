import { router } from '@inertiajs/vue3';
import { http, HttpError } from '@/lib/http';

/** Recusas que dizem que a página ficou para trás: falta de novo o código, ou o documento não espera mais por esta pessoa. */
const OUTDATED = ['access_code', 'whatsapp', 'sms', 'envelope'];

/**
 * Chamada da página de assinatura. Com a sessão vencida ou o documento em outra situação (assinado em outra aba, recusado,
 * anulado), a página se atualiza: pede o código de novo ou mostra o que houve, em vez de repetir o erro na janela aberta.
 */
export async function signingHttp<T = unknown>(url: string, method = 'GET', body?: unknown): Promise<T> {
    try {
        return await http<T>(url, method, body);
    } catch (e) {
        if (e instanceof HttpError && (e.status === 419 || OUTDATED.some((key) => e.errors[key]))) router.reload();
        throw e;
    }
}
