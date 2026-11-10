import { SlidersHorizontal, Server } from '@lucide/vue';
import type { PageTab } from './PageTabs.vue';

/** Abas de Superadmin > Configurações (cada uma com rota própria). */
export const settingsTabs = (): PageTab[] => [
    { key: 'general', label: 'Configurações gerais', icon: SlidersHorizontal, href: route('superadmin.settings.general') },
    { key: 'vps', label: 'Detalhes da VPS', icon: Server, href: route('superadmin.settings.vps') },
];
