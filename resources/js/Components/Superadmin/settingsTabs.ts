import { SlidersHorizontal, Server } from '@/icons';
import type { PageTab } from '@/Components/ui/UiPageTabs.vue';

/** Abas de Superadmin > Configurações (cada uma com rota própria). A antiga aba Sistema virou o Dashboard, item do menu. */
export const settingsTabs = (): PageTab[] => [
    { key: 'general', label: 'Configurações gerais', icon: SlidersHorizontal, href: route('superadmin.settings.general') },
    { key: 'vps', label: 'Detalhes da VPS', icon: Server, href: route('superadmin.settings.vps') },
];
