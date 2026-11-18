/**
 * Catálogo de planos de Configurações › Plano e cobrança (`App\Services\Billing\PlanCatalog::toArray`, o mesmo do site): os
 * cartões mostram só o que muda de um plano para outro; o que vale em todos fica em "Incluído em todos os planos".
 */

/** Limite do cartão: o número em `value` (null quando ilimitado) e o texto ao lado; os ilimitados vão para o destaque. */
export interface PlanQuota {
    key: 'envelopes' | 'users' | 'whatsapp' | 'sms';
    value: string | null;
    text: string;
    unlimited: boolean;
}

/** Item de "Incluído em todos os planos" (`key`: limite, funcionalidade ou "storage"; escolhe o ícone dos destaques). */
export interface PlanIncludedItem {
    key: string | null;
    label: string;
    help: string | null;
    icon?: string | null;
}

export interface PlanIncluded {
    highlights: PlanIncludedItem[];
    groups: Record<string, PlanIncludedItem[]>;
}

/** Linha do comparativo: um valor por plano (true = incluído, false = não incluído, texto = limite). */
export interface PlanComparisonRow {
    label: string;
    help: string | null;
    values: (boolean | string)[];
    limit?: string;
}

export type PlanComparison = Record<string, PlanComparisonRow[]>;

/** O que é ilimitado em todos os planos. */
export interface PlanUnlimited {
    envelopes: boolean;
    users: boolean;
    whatsapp: boolean;
    sms: boolean;
}

/** "Usuários e WhatsApp ilimitados" (mesmo texto de `PlanCatalog::unlimitedPhrase`), ou null. */
export function unlimitedPhrase(u: PlanUnlimited | null | undefined): string | null {
    if (u?.users && u?.whatsapp) return 'Usuários e WhatsApp ilimitados';
    if (u?.users) return 'Usuários ilimitados';
    if (u?.whatsapp) return 'WhatsApp ilimitado';
    return null;
}
