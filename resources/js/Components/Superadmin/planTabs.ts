import { BadgePercent, Package, Users } from '@/icons';
import type { PageTab } from '@/Components/ui/UiPageTabs.vue';

/** Abas de Superadmin > Planos (cada uma com rota própria e a mesma permissão): os planos, os cupons e os parceiros. */
export const planTabs = (): PageTab[] => [
    { key: 'plans', label: 'Planos', icon: Package, href: route('superadmin.plans.index') },
    { key: 'coupons', label: 'Cupons', icon: BadgePercent, href: route('superadmin.coupons.index') },
    { key: 'partners', label: 'Parceiros', icon: Users, href: route('superadmin.partners.index') },
];
