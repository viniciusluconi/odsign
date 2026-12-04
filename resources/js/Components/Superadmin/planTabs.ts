import { BadgePercent, Package, ToggleRight, Users } from '@/icons';
import type { PageTab } from '@/Components/ui/UiPageTabs.vue';

/** Abas de Superadmin > Planos (cada uma com rota própria): os planos, as funcionalidades (03/12/2026, como as Funções do Orvya), os cupons e os parceiros. */
export const planTabs = (): PageTab[] => [
    { key: 'plans', label: 'Planos', icon: Package, href: route('superadmin.plans.index') },
    { key: 'features', label: 'Funcionalidades', icon: ToggleRight, href: route('superadmin.features.index') },
    { key: 'coupons', label: 'Cupons', icon: BadgePercent, href: route('superadmin.coupons.index') },
    { key: 'partners', label: 'Parceiros', icon: Users, href: route('superadmin.partners.index') },
];
