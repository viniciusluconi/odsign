import { ref, type Component } from 'vue';

/**
 * Título da página aberta, para o caminho da barra de endereço e a aba da janela (Windows 11, WorkspaceLayout). O
 * UiPageHeader registra o título dele; as páginas sem ele ficam com o item do menu.
 */
export const pageTitle = ref<string | null>(null);

/** Um trecho do caminho da barra de endereço (o primeiro leva o ícone). */
export interface Crumb {
    label: string;
    href?: string;
    icon?: Component;
}
