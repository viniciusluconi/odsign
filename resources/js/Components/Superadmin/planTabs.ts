import type { PageTab } from '@/Components/ui/UiPageTabs.vue';

/** Abas de Superadmin > Planos (cada uma com rota própria): os planos, as funcionalidades (03/12/2026, como as Funções do Orvya), os preços do Pague pelo uso, os cupons e os parceiros. */
export const planTabs = (): PageTab[] => [
    { key: 'plans', label: 'Planos', href: route('superadmin.plans.index') },
    { key: 'features', label: 'Funcionalidades', href: route('superadmin.features.index') },
    { key: 'usage', label: 'Pague pelo uso', href: route('superadmin.usage-prices.index') },
    { key: 'coupons', label: 'Cupons', href: route('superadmin.coupons.index') },
    { key: 'partners', label: 'Parceiros', href: route('superadmin.partners.index') },
];
