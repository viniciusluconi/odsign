import { router } from '@inertiajs/vue3';
import type { ConfirmRequest } from './useConfirm';

/** O que a suspensão faz (sessões encerradas, API parada), igual na lista, no lote e na página da conta. */
const SUSPEND_EFFECT = [
    'As pessoas da conta saem do app na próxima ação e não entram até a reativação. A API e os aplicativos conectados param de responder.',
    'Quem já recebeu um envelope continua podendo assinar.',
    'Para voltar, use Reativar: as pessoas entram de novo, mas as sessões encerradas não voltam.',
];

/** Suspender uma conta (AccountController::toggleStatus). */
export function confirmSuspend(a: { id: number; name: string; plan?: string | null }, done?: () => void): ConfirmRequest {
    return {
        title: `Suspender ${a.name}?`,
        details: [{ label: 'Conta', value: a.name }, ...(a.plan ? [{ label: 'Plano', value: a.plan }] : [])],
        body: SUSPEND_EFFECT,
        confirm: 'Suspender conta',
        danger: true,
        run: (close) => router.post(route('superadmin.accounts.status', a.id), {}, { preserveScroll: true, onFinish: () => (close(), done?.()) }),
    };
}

/** Suspender várias de uma vez (lote da lista de Clientes). */
export function confirmBulkSuspend(ids: number[], done?: () => void): ConfirmRequest {
    const n = ids.length;
    return {
        title: `Suspender ${n === 1 ? '1 conta' : `${n.toLocaleString('pt-BR')} contas`}?`,
        body: SUSPEND_EFFECT,
        confirm: n === 1 ? 'Suspender conta' : 'Suspender contas',
        danger: true,
        run: (close) => router.post(route('superadmin.accounts.bulk'), { action: 'suspend', ids }, { preserveScroll: true, onFinish: () => (close(), done?.()) }),
    };
}
