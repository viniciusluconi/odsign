import { History, SlidersHorizontal, Server, ShieldCheck } from '@/icons';
import type { PageTab } from '@/Components/ui/UiPageTabs.vue';

/**
 * Abas de Superadmin > Configurações (cada uma com rota própria): as gerais e a VPS com o módulo Sistema e, desde
 * 01/12/2026, a Equipe Superadmin (antes item do menu) com o módulo Equipe e, desde 02/12/2026, o Log de atividades
 * (antes item do menu, sem módulo: vale para toda a equipe; o endereço /superadmin/atividades continua). A antiga aba
 * Sistema virou o Dashboard.
 */
export const settingsTabs = (has: (key: string) => boolean): PageTab[] => [
    ...(has('superadmin.system')
        ? [
              { key: 'general', label: 'Configurações gerais', icon: SlidersHorizontal, href: route('superadmin.settings.general') },
              { key: 'vps', label: 'Detalhes da VPS', icon: Server, href: route('superadmin.settings.vps') },
          ]
        : []),
    ...(has('superadmin.team') ? [{ key: 'team', label: 'Equipe Superadmin', icon: ShieldCheck, href: route('superadmin.team.index') }] : []),
    { key: 'activity', label: 'Log de atividades', icon: History, href: route('superadmin.activity') },
];
