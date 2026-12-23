import { router } from '@inertiajs/vue3';
import type { MenuItem } from '@/Components/ui/UiDropdown.vue';
import type { ConfirmRequest } from '@/composables/useConfirm';
import type { UserRow } from './types';

type Tone = 'neutral' | 'success' | 'danger' | 'warning';

/** Situação exibida do usuário (considera bloqueio e conta suspensa). */
export function userStatus(u: Pick<UserRow, 'status' | 'account_suspended'>): { label: string; tone: Tone } {
    if (u.status !== 'active') return { label: 'Bloqueado', tone: 'danger' };
    if (u.account_suspended) return { label: 'Conta suspensa', tone: 'warning' };
    return { label: 'Ativo', tone: 'success' };
}

/** O que muda para quem passa a outra conta (Erasure::moveUser), na janela Mover de conta e na edição. */
export const MOVE_EFFECT = [
    'Só o acesso muda de conta. Os envelopes, modelos e pastas ficam na conta de origem, com o administrador dela.',
    'Os tokens da API que a pessoa criou e os aplicativos que ela conectou deixam de funcionar, e ela entra de novo, já na conta nova.',
];

const people = (n: number) => (n === 1 ? '1 usuário' : `${n.toLocaleString('pt-BR')} usuários`);
const bulkPost = (action: string, ids: number[], done?: () => void) => (close: () => void) => router.post(route('superadmin.users.bulk'), { action, ids }, { preserveScroll: true, onSuccess: () => done?.(), onFinish: close });

/** Encerrar as sessões de uma pessoa (UserSessions::end): os navegadores e os apps do celular. */
export function confirmEndSessions(u: Pick<UserRow, 'id' | 'name' | 'email'>): ConfirmRequest {
    return {
        title: `Encerrar as sessões de ${u.name}?`,
        details: [{ label: 'Usuário', value: u.name }, { label: 'E-mail', value: u.email }],
        body: ['A pessoa sai na hora de todos os navegadores e dos apps do celular, e o que não salvou se perde.', 'Ela entra de novo com a senha de sempre.'],
        confirm: 'Encerrar sessões',
        danger: true,
        run: (close) => router.post(route('superadmin.users.sessions', u.id), {}, { preserveScroll: true, onFinish: close }),
    };
}

/** Encerrar as sessões de várias pessoas (lote da lista de Usuários). */
export function confirmBulkEndSessions(ids: number[], done?: () => void): ConfirmRequest {
    return {
        title: `Encerrar as sessões de ${people(ids.length)}?`,
        body: ['Todos saem na hora dos navegadores e dos apps do celular, e o que não salvaram se perde.', 'Cada pessoa entra de novo com a senha de sempre.'],
        confirm: 'Encerrar sessões',
        danger: true,
        run: bulkPost('logout', ids, done),
    };
}

/** Bloquear vários usuários (lote da lista de Usuários). */
export function confirmBulkBlock(ids: number[], done?: () => void): ConfirmRequest {
    const one = ids.length === 1;
    return {
        title: `Bloquear ${people(ids.length)}?`,
        body: [
            `${one ? 'A pessoa sai' : 'As pessoas saem'} do site na hora e não ${one ? 'entra' : 'entram'} até o desbloqueio. O app do celular avisa que o acesso está suspenso, e os tokens da API param de responder.`,
            'Quem já recebeu um envelope continua podendo assinar.',
        ],
        confirm: 'Bloquear',
        danger: true,
        run: bulkPost('block', ids, done),
    };
}

/** Excluir um usuário de cliente: sai de vez, sem Lixeira nem Desfazer. */
export function confirmDeleteUser(u: Pick<UserRow, 'id' | 'name' | 'email'> & { account?: string | null }): ConfirmRequest {
    return {
        title: `Excluir ${u.name}?`,
        details: [{ label: 'Usuário', value: u.name }, { label: 'E-mail', value: u.email }, ...(u.account ? [{ label: 'Conta', value: u.account }] : [])],
        body: [`${u.name} sai de vez e não entra mais. Os envelopes, modelos e pastas de ${u.name} passam para o administrador da conta.`, 'Não dá para desfazer.'],
        confirm: 'Excluir',
        danger: true,
        run: (close) => router.delete(route('superadmin.users.destroy', u.id), { preserveScroll: true, onFinish: close }),
    };
}

/** Excluir vários usuários de uma vez (lote da lista de Usuários). */
export function confirmBulkDeleteUsers(ids: number[], done?: () => void): ConfirmRequest {
    const n = ids.length;
    return {
        title: `Excluir ${people(n)}?`,
        body: [`${n === 1 ? 'O usuário sai' : 'Os usuários saem'} de vez e não ${n === 1 ? 'entra' : 'entram'} mais. Os envelopes, modelos e pastas passam para o administrador da conta.`, 'Não dá para desfazer.'],
        confirm: 'Excluir',
        danger: true,
        run: bulkPost('delete', ids, done),
    };
}

/**
 * Ações de um usuário de cliente, iguais na lista, na conta e no detalhe. `impersonate`: abre a confirmação do "Acessar
 * como"; `ask`: abre a confirmação de Encerrar sessões e de Excluir (ConfirmDialog da página).
 */
export function userMenu(u: UserRow, me: number | undefined, opts: { edit: () => void; detail?: boolean; impersonate?: (u: UserRow) => void; ask: (r: ConfirmRequest) => void }): MenuItem[] {
    const post = (name: string) => () => router.post(route(name, u.id), {}, { preserveScroll: true });
    return [
        { label: 'Ver perfil', hidden: !opts.detail, action: () => router.visit(route('superadmin.users.show', u.id)) },
        { label: 'Editar', action: opts.edit },
        { label: u.impersonate_refusal ? 'Acessar como (conta suspensa)' : 'Acessar como', disabled: !!u.impersonate_refusal, hidden: u.id === me || u.status !== 'active' || u.is_superadmin, action: opts.impersonate ? () => opts.impersonate!(u) : post('superadmin.impersonate') },
        { divider: true, label: '' },
        { label: 'Enviar link de senha', action: post('superadmin.users.reset-link') },
        { label: 'Encerrar sessões', action: () => opts.ask(confirmEndSessions(u)) },
        { divider: true, label: '' },
        { label: 'Excluir', danger: true, hidden: u.id === me || u.is_superadmin, action: () => opts.ask(confirmDeleteUser(u)) },
    ];
}
