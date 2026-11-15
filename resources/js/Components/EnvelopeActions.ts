import { router } from '@inertiajs/vue3';
import type { MenuItem } from '@/Components/ui/UiDropdown.vue';

/** Ações do envelope por estado (espelha o menu "⋯" observado na referência). */
export function envelopeMenu(
    e: { id: string; status: string; deleted?: boolean },
    opts: { canManage: boolean; templates: boolean; onVoid: () => void; onHistory?: () => void },
): MenuItem[] {
    const inProgress = ['sent', 'delivered', 'correct'].includes(e.status);
    const post = (name: string) => () => router.post(route(name, e.id), {}, { preserveScroll: true });
    if (e.deleted) {
        return [{ label: 'Restaurar', action: post('envelopes.restore'), hidden: !opts.canManage }];
    }
    return [
        { label: 'Continuar editando', action: () => router.visit(route('envelopes.prepare', e.id)), hidden: e.status !== 'created' || !opts.canManage },
        { label: 'Continuar correção', action: () => router.visit(route('envelopes.prepare', e.id)), hidden: e.status !== 'correct' || !opts.canManage },
        { label: 'Reenviar', action: post('envelopes.resend'), hidden: !inProgress || e.status === 'correct' || !opts.canManage },
        { label: 'Corrigir', action: post('envelopes.correct'), hidden: !inProgress || e.status === 'correct' || !opts.canManage },
        { label: 'Baixar documento', action: () => (window.location.href = route('envelopes.download', [e.id, e.status === 'completed' ? 'signed' : 'original'])) },
        { label: 'Copiar', action: post('envelopes.duplicate') },
        { label: 'Salvar como modelo', action: post('envelopes.save-template'), hidden: !opts.templates },
        { label: 'Histórico', action: opts.onHistory ?? (() => router.visit(route('envelopes.show', e.id) + '?historico=1')) },
        { divider: true, label: '', hidden: !opts.canManage },
        { label: 'Anular', action: opts.onVoid, danger: true, hidden: !inProgress || !opts.canManage },
        { label: 'Eliminar', action: () => router.delete(route('envelopes.destroy', e.id), { preserveScroll: true }), danger: true, hidden: inProgress || !opts.canManage },
    ];
}
