import type { PageTab } from '@/Components/ui/UiPageTabs.vue';

/**
 * Abas de Superadmin › Configurações (cada uma com rota própria): as gerais, a VPS e os Apps do celular (a versão mínima)
 * com o módulo Sistema, e a Equipe Superadmin com o módulo Equipe. Atividades fica no botão da barra superior, sem módulo, e
 * a antiga aba Sistema é o Painel.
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
