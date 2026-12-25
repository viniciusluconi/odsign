import { router } from '@inertiajs/vue3';
import { monthName, type UsageExtra, type UsageLine } from '@/Components/Plans/usage';
import type { MenuItem } from '@/Components/ui/UiDropdown.vue';
import type { ConfirmRequest } from '@/composables/useConfirm';
import { Ban, Building2, CreditCard, ExternalLink } from '@/icons';
import { formatDate, money } from '@/lib/format';

/** Pague pelo uso e excedente no Superadmin, como a UsageOverview entrega. */
export interface UsageAccountRow {
    id: number;
    name: string;
    plan: string | null;
    /** null: já pagou por envelope, mas hoje não usa nenhum dos dois. */
    kind: 'usage' | 'overage' | null;
    envelopes: number;
    /** Links curtos do mês, no Pague pelo uso. */
    extras: UsageExtra[];
    amount: number;
    open: number;
    card: string | null;
    cap: number | null;
    paused: boolean;
}
export interface UsageAccount extends UsageAccountRow {
    balance: { open: number; carried: number; current: number; total: number };
    /** Excluir a conta pede cobrar ou dispensar. */
    must_settle: boolean;
}
export interface UsageInvoiceRow {
    id: number;
    account: string | null;
    account_id: number;
    kind: 'usage' | 'overage';
    month: string;
    envelopes: number;
    free: number;
    lines: UsageLine[];
    extras: UsageExtra[];
    carried: number;
    total: number;
    status: 'open' | 'paid' | 'carried' | 'free' | 'waived';
    status_label: string;
    result_label: string | null;
    attempts: number;
    attempted_at: string | null;
    next_attempt_at: string | null;
    closed_at: string;
    paid_at: string | null;
    due_date: string | null;
    late: boolean;
    invoice_url: string | null;
}
export interface UsageOverview {
    view: 'accounts' | 'open' | 'late' | 'all';
    q: string;
    accounts: UsageAccountRow[];
    invoices: UsageInvoiceRow[];
    meta: { current_page: number; last_page: number; total: number; per_page: number };
    counts: Record<'accounts' | 'open' | 'late' | 'all', number>;
    stats: { accounts: number; envelopes: number; open_value: number; late_value: number; late_count: number; paid_month: number };
}

export const KIND_LABELS = { usage: 'Pague pelo uso', overage: 'Excedente' } as const;
export const INVOICE_TONES = { open: 'warning', paid: 'success', carried: 'neutral', free: 'neutral', waived: 'neutral' } as const;

const about = (i: UsageInvoiceRow) => [
    { label: 'Conta', value: i.account ?? '—' },
    { label: KIND_LABELS[i.kind], value: monthName(i.month) },
    { label: 'Total', value: money(i.total) },
];

function confirmCharge(i: UsageInvoiceRow): ConfirmRequest {
    return {
        title: 'Cobrar esta fatura agora?',
        details: about(i),
        body: ['O valor é cobrado já no cartão guardado da conta. Se o cartão não for aceito, a conta é avisada e pode pagar com Pix.'],
        confirm: 'Cobrar no cartão',
        run: (close) => router.post(route('superadmin.usage-billing.charge', i.id), {}, { preserveScroll: true, onFinish: close }),
    };
}
function confirmWaive(i: UsageInvoiceRow): ConfirmRequest {
    return {
        title: 'Dispensar esta fatura?',
        details: about(i),
        body: ['A conta não paga mais este valor, e a cobrança sai do Asaas. Se os envios estavam parados só por ela, voltam.', 'Não dá para desfazer.'],
        confirm: 'Dispensar fatura',
        danger: true,
        run: (close) => router.post(route('superadmin.usage-billing.waive', i.id), {}, { preserveScroll: true, onFinish: close }),
    };
}
export function invoiceMenu(i: UsageInvoiceRow, ask: (r: ConfirmRequest) => void, opts: { account: boolean }): MenuItem[] {
    const open = i.status === 'open';
    return [
        { label: 'Cobrar no cartão agora', icon: CreditCard, action: () => ask(confirmCharge(i)), hidden: !open },
        { label: 'Abrir link de pagamento', icon: ExternalLink, action: () => window.open(i.invoice_url!, '_blank', 'noopener'), hidden: !i.invoice_url },
        { label: 'Ver conta', icon: Building2, action: () => router.visit(route('superadmin.accounts.show', { account: i.account_id, tab: 'billing' })), hidden: !opts.account },
        { divider: true, label: '', hidden: !open },
        { label: 'Dispensar fatura', icon: Ban, danger: true, action: () => ask(confirmWaive(i)), hidden: !open },
    ];
}
/** Fecha o mês em curso sem esperar o dia 1º e cobra tudo: para a conta que vai sair. */
export function confirmSettle(a: { id: number; name: string }, balance: UsageAccount['balance']): ConfirmRequest {
    return {
        title: `Cobrar já o uso de ${a.name}?`,
        details: [
            { label: 'Neste mês, até agora', value: money(balance.current) },
            ...(balance.carried ? [{ label: 'De meses anteriores', value: money(balance.carried) }] : []),
            ...(balance.open ? [{ label: 'Faturas em aberto', value: money(balance.open) }] : []),
        ],
        body: ['A fatura deste mês fecha agora, sem esperar o dia 1º, e tudo é cobrado no cartão guardado.', 'Use quando a conta vai ser excluída: os envelopes enviados depois disso entram na fatura seguinte.'],
        confirm: 'Fechar e cobrar',
        run: (close) => router.post(route('superadmin.usage-billing.settle', a.id), {}, { preserveScroll: true, onFinish: close }),
    };
}
export const nextTry = (i: UsageInvoiceRow) => (i.next_attempt_at ? `nova tentativa em ${formatDate(i.next_attempt_at, false)}` : 'sem nova tentativa marcada');
