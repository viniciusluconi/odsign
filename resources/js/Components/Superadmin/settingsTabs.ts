import type { PageTab } from '@/Components/ui/UiPageTabs.vue';

/**
 * Abas de Superadmin > Configurações (cada uma com rota própria): as gerais e a VPS com o módulo Sistema e, desde
 * 01/12/2026, a Equipe Superadmin (antes item do menu) com o módulo Equipe e, desde 02/12/2026, o Log de atividades
 * (antes item do menu, sem módulo: vale para toda a equipe; o endereço /superadmin/atividades continua). A antiga aba
 * Sistema virou o Dashboard. Apps do celular (16/12/2026): a versão mínima dos apps, com o módulo Sistema.
 */
export const settingsTabs = (has: (key: string) => boolean): PageTab[] => [
    ...(has('superadmin.system')
        ? [
              { key: 'general', label: 'Configurações gerais', href: route('superadmin.settings.general') },
              { key: 'vps', label: 'Detalhes da VPS', href: route('superadmin.settings.vps') },
              { key: 'apps', label: 'Apps do celular', href: route('superadmin.settings.apps') },
          ]
        : []),
    ...(has('superadmin.team') ? [{ key: 'team', label: 'Equipe Superadmin', href: route('superadmin.team.index') }] : []),
];
