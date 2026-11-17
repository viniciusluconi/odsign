import { router } from '@inertiajs/vue3';
import type { MenuItem } from '@/Components/ui/UiDropdown.vue';
import type { UserRow } from './types';

type Tone = 'neutral' | 'success' | 'danger' | 'warning';

/** Situação exibida do usuário (considera exclusão, bloqueio e conta suspensa). */
export function userStatus(u: Pick<UserRow, 'deleted' | 'status' | 'account_suspended'>): { label: string; tone: Tone } {
    if (u.deleted) return { label: 'Excluído', tone: 'neutral' };
    if (u.status !== 'active') return { label: 'Bloqueado', tone: 'danger' };
    if (u.account_suspended) return { label: 'Conta suspensa', tone: 'warning' };
    return { label: 'Ativo', tone: 'success' };
}

/** Ações de um usuário de cliente, iguais na lista, na conta e no detalhe. `impersonate`: abre a confirmação do "Acessar como". */
export function userMenu(u: UserRow, me: number | undefined, opts: { edit: () => void; detail?: boolean; impersonate?: (u: UserRow) => void }): MenuItem[] {
    const post = (name: string) => () => router.post(route(name, u.id), {}, { preserveScroll: true });
    if (u.deleted) return [{ label: 'Restaurar', action: post('superadmin.users.restore') }];
    return [
        { label: 'Ver perfil', hidden: !opts.detail, action: () => router.visit(route('superadmin.users.show', u.id)) },
        { label: 'Editar', action: opts.edit },
        { label: 'Acessar como', hidden: u.id === me || u.status !== 'active' || u.is_superadmin, action: opts.impersonate ? () => opts.impersonate!(u) : post('superadmin.impersonate') },
        { divider: true, label: '' },
        { label: 'Enviar link de senha', action: post('superadmin.users.reset-link') },
        { label: 'Encerrar sessões', action: post('superadmin.users.sessions') },
        { divider: true, label: '' },
        { label: 'Excluir', danger: true, hidden: u.id === me || u.is_superadmin, action: () => router.delete(route('superadmin.users.destroy', u.id), { preserveScroll: true }) },
    ];
}
