import { router } from '@inertiajs/vue3';
import type { ConfirmRequest } from '@/composables/useConfirm';
import { money } from '@/lib/format';

/** O que a suspensão faz (sessões encerradas, API parada), igual na lista, no lote e na página da conta. */
const SUSPEND_EFFECT = [
    'As pessoas da conta saem do app na próxima ação e não entram até a reativação. A API e os aplicativos conectados param de responder.',
    'Quem já recebeu um envelope continua podendo assinar. Os links curtos da conta deixam de abrir.',
    'Para voltar, use Reativar: as pessoas entram de novo, mas as sessões encerradas não voltam.',
];

/** Suspender uma conta: o pedido leva a situação escolhida (AccountController::setStatus), nunca "inverter". */
export function confirmSuspend(a: { id: number; name: string; plan?: string | null }, done?: () => void): ConfirmRequest {
    return {
        title: `Suspender ${a.name}?`,
        details: [{ label: 'Conta', value: a.name }, ...(a.plan ? [{ label: 'Plano', value: a.plan }] : [])],
        body: SUSPEND_EFFECT,
        confirm: 'Suspender conta',
        danger: true,
        run: (close) => router.post(route('superadmin.accounts.status', a.id), { status: 'suspended' }, { preserveScroll: true, onFinish: () => (close(), done?.()) }),
    };
}

/** Reativar uma conta: sem confirmação, porque só devolve o acesso. */
export const reactivate = (id: number) => router.post(route('superadmin.accounts.status', id), { status: 'active' }, { preserveScroll: true });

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

/** O que a exclusão leva (AccountController::destroy): tudo, de vez, e a assinatura no Asaas cancelada. */
const IN_PROGRESS = 'Os envelopes em curso são anulados antes, e quem ia assinar recebe o aviso por e-mail.';
const PAID = 'Do que já foi pago, ficam só o valor, a data e o CPF ou CNPJ, por 5 anos.';
const DELETE_EFFECT = ['A conta sai de vez com os usuários, envelopes, documentos, contatos e links curtos. A assinatura no Asaas é cancelada.', IN_PROGRESS, PAID, 'Não dá para desfazer.'];

/** Excluir uma conta (lista de Clientes e página da conta). `owed`: uso ainda não cobrado, que a exclusão dispensa. */
export function confirmDeleteAccount(a: { id: number; name: string; plan?: string | null }, done?: () => void, owed = 0): ConfirmRequest {
    return {
        title: `Excluir ${a.name}?`,
        details: [{ label: 'Conta', value: a.name }, ...(a.plan ? [{ label: 'Plano', value: a.plan }] : []), ...(owed ? [{ label: 'Uso ainda não cobrado', value: money(owed) }] : [])],
        body: [...(owed ? [`Os ${money(owed)} de uso são dispensados. Para receber antes, cancele e use Cobrar já o uso, na aba Cobranças.`] : []), ...DELETE_EFFECT],
        confirm: owed ? 'Dispensar e excluir' : 'Excluir conta',
        danger: true,
        run: (close) => router.delete(route('superadmin.accounts.destroy', a.id), { data: owed ? { forgive_usage: true } : {}, preserveScroll: true, onFinish: () => (close(), done?.()) }),
    };
}

/** Excluir várias de uma vez (lote da lista de Clientes). */
export function confirmBulkDeleteAccounts(ids: number[], done?: () => void): ConfirmRequest {
    const n = ids.length;
    return {
        title: `Excluir ${n === 1 ? '1 conta' : `${n.toLocaleString('pt-BR')} contas`}?`,
        body: n === 1 ? DELETE_EFFECT : ['As contas saem de vez com os usuários, envelopes, documentos e contatos. As assinaturas no Asaas são canceladas.', IN_PROGRESS, PAID, 'Não dá para desfazer.'],
        confirm: n === 1 ? 'Excluir conta' : 'Excluir contas',
        danger: true,
        run: (close) => router.post(route('superadmin.accounts.bulk'), { action: 'delete', ids }, { preserveScroll: true, onSuccess: () => done?.(), onFinish: close }),
    };
}
