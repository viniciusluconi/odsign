import { Ban, Building2, CircleCheck, ExternalLink, Send } from '@/icons';
import { router } from '@inertiajs/vue3';
import type { MenuItem } from '@/Components/ui/UiDropdown.vue';
import { formatDate, money } from '@/lib/format';
import type { ConfirmRequest } from './useConfirm';

/** Cobrança como as listas do Superadmin mostram (Cobranças › Faturas e a aba Cobranças da conta). */
export interface PaymentRow {
    id: number;
    account: string | null;
    account_id: number;
    value: number;
    due_date: string | null;
    status: string;
    status_label: string;
    billing_type: string | null;
    description: string | null;
    invoice_url: string | null;
    /** Espelhada no Asaas (a baixa e o cancelamento também acontecem lá). */
    asaas: boolean;
    /** 1ª cobrança de um pedido da contratação online (aguardando pagamento): o plano do pedido. */
    order_plan?: string | null;
    /** A conta está suspensa pela suspensão automática por inadimplência. */
    suspended_by_billing?: boolean;
}

/** Formas de pagamento do Asaas, na ordem dos seletores (assinatura, cobrança avulsa) e o rótulo da coluna Forma. */
export const BILLING_TYPES = [
    { value: 'UNDEFINED', label: 'Cliente escolhe' },
    { value: 'PIX', label: 'Pix' },
    { value: 'BOLETO', label: 'Boleto' },
    { value: 'CREDIT_CARD', label: 'Cartão' },
];

/** Cor da pílula da situação de uma cobrança ou assinatura (paga e ativa em verde, vencida em vermelho, pendente em
 * amarelo, teste e cortesia em azul, as demais neutras). */
export function billingTone(status: string): 'success' | 'danger' | 'warning' | 'info' | 'neutral' {
    if (status === 'received' || status === 'active') return 'success';
    if (status === 'overdue') return 'danger';
    if (status === 'pending') return 'warning';
    return status === 'courtesy' || status === 'trial' ? 'info' : 'neutral';
}

/** Só pendentes e vencidas podem ser pagas ou canceladas (o servidor recusa as demais). */
export const settled = (p: Pick<PaymentRow, 'status'>) => !['pending', 'overdue'].includes(p.status);

const details = (p: PaymentRow) => [
    { label: 'Conta', value: p.account ?? '—' },
    { label: 'Valor', value: money(p.value) },
    { label: 'Vencimento', value: formatDate(p.due_date, false) },
    ...(p.description ? [{ label: 'Descrição', value: p.description }] : []),
];

/** Quitar uma vencida: a assinatura volta a ativa e, na suspensão automática, a conta volta a funcionar. */
const settles = (p: PaymentRow) =>
    p.status === 'overdue' ? [`Se não restar outra cobrança vencida, a assinatura volta a ativa${p.suspended_by_billing ? ' e a conta, suspensa por inadimplência, é reativada' : ''}.`] : [];

/** Marcar como paga: o que o BillingService::markPaid faz, escrito para quem confirma. */
export function confirmPaid(p: PaymentRow, done?: () => void): ConfirmRequest {
    return {
        title: 'Marcar a cobrança como paga?',
        details: details(p),
        body: [
            p.asaas ? 'A cobrança passa a paga hoje e o Asaas registra o recebimento em dinheiro: o link de pagamento deixa de cobrar.' : 'A cobrança passa a paga hoje (ela não está no Asaas: nada é cobrado nem baixado lá).',
            p.order_plan
                ? `É o 1º pagamento da contratação do plano ${p.order_plan}: o plano passa a valer na hora, a assinatura anterior é cancelada (aqui e no Asaas) e o cupom do pedido, se houver, conta como usado.`
                : 'Os administradores da conta recebem o aviso de pagamento confirmado.',
            ...settles(p),
            'Não dá para desfazer por aqui.',
        ],
        confirm: 'Marcar como paga',
        run: (close) => router.post(route('superadmin.billing.paid', p.id), {}, { preserveScroll: true, onFinish: () => (close(), done?.()) }),
    };
}

/** Cancelar: o que o BillingService::cancelPayment faz. */
export function confirmCancel(p: PaymentRow, done?: () => void): ConfirmRequest {
    return {
        title: 'Cancelar a cobrança?',
        details: details(p),
        body: [
            p.asaas ? 'A cobrança é cancelada e excluída no Asaas: o link de pagamento deixa de funcionar.' : 'A cobrança é cancelada (ela não está no Asaas: nada muda lá).',
            p.order_plan ? `O pedido da contratação do plano ${p.order_plan} fica sem cobrança: a conta continua no plano atual.` : 'A assinatura da conta continua: as próximas cobranças seguem saindo.',
            ...settles(p),
            'Não dá para desfazer: para cobrar de novo, crie outra cobrança.',
        ],
        confirm: 'Cancelar cobrança',
        danger: true,
        run: (close) => router.post(route('superadmin.billing.cancel', p.id), {}, { preserveScroll: true, onFinish: () => (close(), done?.()) }),
    };
}

/** Menu ⋮ de uma cobrança. `account`: mostra "Ver conta" (fora da própria página da conta). */
export function paymentMenu(p: PaymentRow, ask: (r: ConfirmRequest) => void, opts: { account?: boolean } = {}): MenuItem[] {
    return [
        { label: 'Abrir link de pagamento', icon: ExternalLink, action: () => window.open(p.invoice_url!, '_blank', 'noopener'), hidden: !p.invoice_url },
        { label: 'Reenviar link', icon: Send, action: () => router.post(route('superadmin.billing.resend', p.id), {}, { preserveScroll: true }), hidden: !p.invoice_url },
        { label: 'Marcar como paga', icon: CircleCheck, action: () => ask(confirmPaid(p)), hidden: settled(p) },
        { label: 'Ver conta', icon: Building2, hidden: !opts.account, action: () => router.visit(route('superadmin.accounts.show', { account: p.account_id, tab: 'billing' })) },
        { divider: true, label: '', hidden: settled(p) },
        { label: 'Cancelar cobrança', icon: Ban, danger: true, action: () => ask(confirmCancel(p)), hidden: settled(p) },
    ];
}
