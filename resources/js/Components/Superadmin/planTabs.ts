import { BadgePercent, Package } from '@/icons';
import type { PageTab } from './PageTabs.vue';

/** Abas de Superadmin > Planos (cada uma com rota própria e a mesma permissão): os planos e os cupons de desconto. */
export const planTabs = (): PageTab[] => [
    { key: 'plans', label: 'Planos', icon: Package, href: route('superadmin.plans.index') },
    { key: 'coupons', label: 'Cupons', icon: BadgePercent, href: route('superadmin.coupons.index') },
];
