import { Ban, Copy, Download, FilePen, Folder, History, LayoutTemplate, Pencil, Send, Trash2 } from '@/icons';
import { router } from '@inertiajs/vue3';
import type { MenuItem } from '@/Components/ui/UiDropdown.vue';
import type { ConfirmRequest } from '@/composables/useConfirm';

/**
 * Ações do envelope por situação (menu "⋮" da lista e da página do envelope). `onCorrect` abre a confirmação antes de
 * corrigir (a correção pausa as assinaturas); `onMove`, a escolha da pasta (sem depender das ações em lote); `onDelete`, a
 * confirmação de Excluir (definitivo, sem Desfazer: `confirmDeleteEnvelope`).
 */
export function envelopeMenu(
    e: { id: string; status: string },
    opts: {
        canManage: boolean;
        /** Pode criar e enviar envelopes (Duplicar, Corrigir): quem envia, fora do Visualizador. */
        canSend?: boolean;
        templates: boolean;
        onVoid: () => void;
        onCorrect?: () => void;
        onMove?: () => void;
        onHistory?: () => void;
        onDelete: () => void;
    },
): MenuItem[] {
    const inProgress = ['sent', 'delivered', 'correct'].includes(e.status);
    const post = (name: string) => () => router.post(route(name, e.id), {}, { preserveScroll: true });
    const canSend = opts.canSend ?? true;
    return [
        { label: 'Continuar editando', icon: Pencil, action: () => router.visit(route('envelopes.prepare', e.id)), hidden: e.status !== 'created' || !opts.canManage },
        { label: 'Continuar correção', icon: FilePen, action: () => router.visit(route('envelopes.prepare', e.id)), hidden: e.status !== 'correct' || !opts.canManage },
        { label: 'Reenviar', icon: Send, action: post('envelopes.resend'), hidden: !inProgress || e.status === 'correct' || !opts.canManage },
        // Corrigir pausa as assinaturas e só quem envia manda as correções (o servidor exige o mesmo).
        { label: 'Corrigir', icon: FilePen, action: opts.onCorrect ?? post('envelopes.correct'), hidden: !inProgress || e.status === 'correct' || !opts.canManage || !canSend },
        { label: 'Baixar documento', icon: Download, action: () => (window.location.href = route('envelopes.download', [e.id, e.status === 'completed' ? 'signed' : 'original'])) },
        { label: 'Mover para pasta', icon: Folder, action: () => opts.onMove?.(), hidden: !opts.onMove || !opts.canManage },
        { label: 'Duplicar', icon: Copy, action: post('envelopes.duplicate'), hidden: !canSend },
        { label: 'Salvar como modelo', icon: LayoutTemplate, action: post('envelopes.save-template'), hidden: !opts.templates || !canSend },
        { label: 'Histórico', icon: History, action: opts.onHistory ?? (() => router.visit(route('envelopes.show', e.id) + '?historico=1')) },
        { divider: true, label: '', hidden: !opts.canManage },
        { label: 'Anular', icon: Ban, action: opts.onVoid, danger: true, hidden: !inProgress || !opts.canManage },
        { label: 'Excluir', icon: Trash2, action: opts.onDelete, danger: true, hidden: inProgress || !opts.canManage },
    ];
}

/** O que some com o envelope concluído: dito por extenso, com o conselho de baixar antes. */
const SIGNED_GONE = 'O documento assinado, a trilha e as provas (carimbo do tempo e selo) somem para sempre: o ODSign não guarda cópia, só o código do arquivo e a data, para a verificação pública. Baixe o que precisar antes de excluir.';

/**
 * Excluir um envelope (ou um rascunho): sai de vez, sem Desfazer nem Lixeira. Concluído pede o aviso de que o documento
 * assinado e as provas não ficam com o ODSign. Em curso o servidor recusa ("Anule o envelope antes de excluí-lo.").
 */
export function confirmDeleteEnvelope(e: { id: string; status: string; subject?: string | null }, opts: { template?: boolean } = {}): ConfirmRequest {
    const run: ConfirmRequest['run'] = (close) => router.delete(route('envelopes.destroy', e.id), { preserveScroll: true, onFinish: close });
    if (opts.template) {
        return { title: 'Excluir o modelo?', body: 'O modelo sai de vez, com os documentos e os campos. Os envelopes já enviados com ele não mudam. Não dá para desfazer.', confirm: 'Excluir', danger: true, run };
    }
    if (e.status === 'created') {
        return { title: 'Excluir o rascunho?', body: 'O rascunho sai de vez, com os documentos. Não dá para desfazer.', confirm: 'Excluir', danger: true, run };
    }
    return {
        title: 'Excluir o envelope?',
        details: e.subject ? [{ label: 'Envelope', value: e.subject }] : undefined,
        body: e.status === 'completed' ? ['O envelope sai de vez.', SIGNED_GONE, 'Não dá para desfazer.'] : 'O envelope sai de vez, com os documentos, a trilha e as provas. Não dá para desfazer.',
        confirm: 'Excluir',
        danger: true,
        run,
    };
}

/** Excluir os envelopes selecionados (ações em lote), com o aviso dos concluídos quando há algum entre eles. */
export function confirmBulkDeleteEnvelopes(ids: string[], hasCompleted: boolean, done?: () => void): ConfirmRequest {
    const n = ids.length;
    const what = n === 1 ? '1 envelope' : `${n.toLocaleString('pt-BR')} envelopes`;
    return {
        title: `Excluir ${what}?`,
        body: [
            `${n === 1 ? 'O envelope sai' : 'Os envelopes saem'} de vez, com os documentos, a trilha e as provas. Os que estão em curso ficam (anule antes de excluir).`,
            ...(hasCompleted ? [`Há envelopes concluídos na seleção. ${SIGNED_GONE}`] : []),
            'Não dá para desfazer.',
        ],
        confirm: 'Excluir',
        danger: true,
        run: (close) => router.post(route('envelopes.bulk'), { action: 'delete', ids }, { preserveScroll: true, onSuccess: () => done?.(), onFinish: close }),
    };
}
