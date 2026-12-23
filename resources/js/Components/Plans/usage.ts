import { formatDate, money } from '@/lib/format';

/** Pague pelo uso e excedente, como o servidor entrega (App\Services\Billing\UsageScreens). */
export interface UsageTier {
    up_to: number | null;
    price: string;
}
export interface UsageLine {
    from: number;
    to: number;
    quantity: number;
    price: number;
    amount: number;
}
export interface UsageEstimate {
    envelopes: number;
    free: number;
    lines: UsageLine[];
    amount: number;
}
export interface UsageInvoice extends UsageEstimate {
    id: number;
    kind: 'usage' | 'overage';
    month: string;
    carried: number;
    total: number;
    status: 'open' | 'overdue' | 'paid' | 'carried' | 'free' | 'waived';
    status_label: string;
    due_date: string | null;
    paid_at: string | null;
    result: 'sent' | 'review' | 'declined' | 'no_card' | null;
    next_attempt_at: string | null;
    /** O cartão falhou: dá para tentar agora ou pagar com Pix. */
    payable: boolean;
}
export interface UsageBilling {
    on: boolean;
    offered: boolean;
    blocker: string | null;
    open: boolean;
    starts_on: string | null;
    would_start: string | null;
    price: { id: number; free_envelopes: number; tiers: UsageTier[]; overage: number; minimum: number };
    free_until: string | null;
    next_price: { starts_on: string; free_envelopes: number; tiers: UsageTier[]; overage: number } | null;
    cap: number | null;
    closes_on: string;
    current: UsageEstimate | null;
    balance: { open: number; carried: number; current: number; total: number };
    overage: { on: boolean; blocker: string | null; cap: number | null; current: UsageEstimate } | null;
    card: { label: string; needed: string | null } | null;
    needs_document: boolean;
    fallback: string | null;
    cheaper: { plan_id: number; plan: string; price: number; cost: number; envelopes: number } | null;
    invoices: UsageInvoice[];
}
/** A faixa do Início: cartão recusado, fatura pronta, fatura perto de fechar ou plano mensal mais barato. */
export type UsageBanner =
    | ({ kind: 'declined' | 'ready'; card: string | null } & Omit<UsageInvoice, 'kind'>)
    | { kind: 'closing'; days: number; month: string; closes_on: string; card: string | null; minimum: number; carried: number; usage: { kind: string; envelopes: number; amount: number } }
    | ({ kind: 'cheaper' } & NonNullable<UsageBilling['cheaper']>);

export const envelopes = (n: number) => `${n.toLocaleString('pt-BR')} ${n === 1 ? 'envelope' : 'envelopes'}`;

/** "dezembro de 2026" a partir do primeiro dia do mês (aaaa-mm-01). */
export const monthName = (iso: string) => new Intl.DateTimeFormat('pt-BR', { month: 'long', year: 'numeric', timeZone: 'UTC' }).format(new Date(`${iso.slice(0, 10)}T12:00:00Z`));

/** As faixas em texto: "1º ao 10º", "51º em diante". */
export const tierRows = (tiers: UsageTier[]) =>
    tiers.map((t, i) => {
        const from = i ? (tiers[i - 1].up_to ?? 0) + 1 : 1;
        return { key: from, label: t.up_to === null ? `${from}º em diante` : from === t.up_to ? `${from}º` : `${from}º ao ${t.up_to}º`, price: money(t.price) };
    });

/** O que acontece com a fatura, numa frase. */
export function invoiceNote(i: Pick<UsageInvoice, 'status' | 'result' | 'next_attempt_at' | 'paid_at' | 'due_date'>, card: string | null): string {
    const next = i.next_attempt_at ? formatDate(i.next_attempt_at, false) : null;
    if (i.status === 'paid') return i.paid_at ? `Paga em ${formatDate(i.paid_at, false)}.` : 'Paga.';
    if (i.status === 'carried') return 'Abaixo do valor mínimo: passou para a fatura seguinte.';
    if (i.status === 'free') return 'Só envelopes grátis: nada a pagar.';
    if (i.status === 'waived') return 'Não precisa ser paga.';
    if (i.result === 'sent' || i.result === 'review') return 'O pagamento está sendo confirmado com a operadora do cartão.';
    if (i.result === 'declined') return `O banco não aprovou o cartão.${next ? ` Vamos tentar de novo em ${next}.` : ''}`;
    if (i.result === 'no_card') return `Não há um cartão cadastrado para esta fatura.${next ? ` Vamos tentar de novo em ${next}.` : ''}`;
    return card ? `Será cobrada no cartão ${card}${next ? ` em ${next}` : ''}.` : 'Cadastre um cartão para pagar.';
}
