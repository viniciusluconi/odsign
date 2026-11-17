import { router } from '@inertiajs/vue3';
import type { MenuItem } from '@/Components/ui/UiDropdown.vue';

/**
 * Ações do envelope por situação (menu "⋮" da lista e da página do envelope). `onCorrect` abre a confirmação antes de
 * corrigir (a correção pausa as assinaturas); `onMove`, a escolha da pasta (sem depender das ações em lote).
 */
export function envelopeMenu(
    e: { id: string; status: string; deleted?: boolean },
    opts: {
        canManage: boolean;
        /** Pode criar envelopes (Duplicar): quem envia, fora do Visualizador. */
        canSend?: boolean;
        templates: boolean;
        onVoid: () => void;
        onCorrect?: () => void;
        onMove?: () => void;
        onHistory?: () => void;
    },
): MenuItem[] {
    const inProgress = ['sent', 'delivered', 'correct'].includes(e.status);
    const post = (name: string) => () => router.post(route(name, e.id), {}, { preserveScroll: true });
    if (e.deleted) {
        return [{ label: 'Restaurar', action: post('envelopes.restore'), hidden: !opts.canManage }];
    }
    const canSend = opts.canSend ?? true;
    return [
        { label: 'Continuar editando', action: () => router.visit(route('envelopes.prepare', e.id)), hidden: e.status !== 'created' || !opts.canManage },
        { label: 'Continuar correção', action: () => router.visit(route('envelopes.prepare', e.id)), hidden: e.status !== 'correct' || !opts.canManage },
        { label: 'Reenviar', action: post('envelopes.resend'), hidden: !inProgress || e.status === 'correct' || !opts.canManage },
        { label: 'Corrigir', action: opts.onCorrect ?? post('envelopes.correct'), hidden: !inProgress || e.status === 'correct' || !opts.canManage },
        { label: 'Baixar documento', action: () => (window.location.href = route('envelopes.download', [e.id, e.status === 'completed' ? 'signed' : 'original'])) },
        { label: 'Mover para pasta', action: () => opts.onMove?.(), hidden: !opts.onMove || !opts.canManage },
        { label: 'Duplicar', action: post('envelopes.duplicate'), hidden: !canSend },
        { label: 'Salvar como modelo', action: post('envelopes.save-template'), hidden: !opts.templates || !canSend },
        { label: 'Histórico', action: opts.onHistory ?? (() => router.visit(route('envelopes.show', e.id) + '?historico=1')) },
        { divider: true, label: '', hidden: !opts.canManage },
        { label: 'Anular', action: opts.onVoid, danger: true, hidden: !inProgress || !opts.canManage },
        { label: 'Excluir', action: () => router.delete(route('envelopes.destroy', e.id), { preserveScroll: true }), danger: true, hidden: inProgress || !opts.canManage },
    ];
}
