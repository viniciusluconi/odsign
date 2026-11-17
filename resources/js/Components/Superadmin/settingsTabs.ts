import { Settings2, SlidersHorizontal, Server } from '@/icons';
import type { PageTab } from './PageTabs.vue';

/** Abas de Superadmin > Configurações (cada uma com rota própria). Sistema: uso da VPS, saúde, versões, jobs e provas. */
export const settingsTabs = (): PageTab[] => [
    { key: 'general', label: 'Configurações gerais', icon: SlidersHorizontal, href: route('superadmin.settings.general') },
    { key: 'vps', label: 'Detalhes da VPS', icon: Server, href: route('superadmin.settings.vps') },
    { key: 'system', label: 'Sistema', icon: Settings2, href: route('superadmin.settings.system') },
];
