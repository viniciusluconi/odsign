<script setup lang="ts">
import { computed, nextTick, onMounted, ref, watch } from 'vue';
import { Link, router, usePage } from '@inertiajs/vue3';
import { ArrowDropDown, ChevronLeft, ChevronRight, History, Menu, Search, Settings, ShieldCheck, Wand, X } from '@/icons';
import AppLogo from '@/Components/AppLogo.vue';
import GlobalSearch from '@/Components/GlobalSearch.vue';
import SuperadminSearch from '@/Components/Superadmin/SuperadminSearch.vue';
import NotificationBell from '@/Components/Notifications/NotificationBell.vue';
import UserMenu from '@/Components/UserMenu.vue';
import WorkspaceAppearance from '@/Components/WorkspaceAppearance.vue';
import UiButton from '@/Components/ui/UiButton.vue';
import UiDropdown from '@/Components/ui/UiDropdown.vue';
import UiSkipLink from '@/Components/ui/UiSkipLink.vue';
import UiToaster from '@/Components/ui/UiToaster.vue';
import { useFeature } from '@/composables/useFeature';
import { useMobileNav } from '@/composables/useMobileNav';
import { useWorkspaceAppearance } from '@/composables/useWorkspaceAppearance';
import { useSidebar } from '@/composables/useSidebar';
import { loadSupportChat, logoutSupportChat, openSupportChat } from '@/lib/supportChat';

const props = defineProps<{ superadmin?: boolean; home: string }>();
const page = usePage();
const user = computed(() => page.props.auth.user);
const { has } = useFeature();
const { desktop, mini, toggle } = useSidebar();
const header = ref<HTMLElement | null>(null);
const rail = ref<HTMLElement | null>(null);
const { open: mobileOpen } = useMobileNav(header, rail);
const searchOpen = ref(false);
watch(mobileOpen, (open) => { if (open) searchOpen.value = false; });
const searchToggle = ref<HTMLButtonElement | null>(null);
watch(searchOpen, async (open) => {
    if (!open) return;
    mobileOpen.value = false;
    await nextTick();
    header.value?.querySelector<HTMLInputElement>('#busca-workspace input')?.focus();
});
function closeSearch() {
    if (desktop.value || !searchOpen.value) return;
    searchOpen.value = false;
    searchToggle.value?.focus();
}
watch(() => page.url, () => { searchOpen.value = false; });

const profile = () => router.visit(route('settings.profile'));
const profileItem = { label: 'Meu perfil', action: profile };
const accountItem = { label: 'Dados da empresa', action: () => router.visit(route('settings.account')) };
const planItem = { label: 'Plano e cobrança', action: () => router.visit(route('settings.plan')) };
const go = (label: string, name: string) => ({ label, action: () => router.visit(route(name)) });
const backItem = { label: 'Voltar ao app', action: () => router.visit(route('home')) };
// Superadmin no menu do perfil: só para o superadmin, fora do "acessar como".
const superadminItem = { label: 'Superadmin', action: () => router.visit(route(has('superadmin.system') ? 'superadmin.system.dashboard' : 'superadmin.dashboard')) };
const isAccountAdmin = computed(() => user.value?.role === 'admin' && !!user.value.account);
const settingsUrl = computed(() => props.superadmin && has('superadmin.system') ? route('superadmin.settings.general') : route('settings.profile'));
const { dark, scale } = useWorkspaceAppearance();
// Ajuda, no menu do avatar: a central de ajuda e, com o atendimento ligado, o chat (Libredesk), com o botão do próprio widget
// no canto; com os dois desligados (22/12/2026), o Fale conosco do site.
const chat = computed(() => page.props.help?.chat ?? null);
onMounted(() => { if (chat.value) loadSupportChat(chat.value); });
watch(chat, (value) => { if (value) loadSupportChat(value); });
const help = computed(() => {
    const url = page.props.help?.url;
    const contact = page.props.help?.contact;
    return [
        ...(url ? [{ label: 'Central de ajuda', action: () => window.open(url, '_blank', 'noopener') }] : []),
        ...(contact && !chat.value ? [{ label: 'Fale conosco', action: () => window.open(contact, '_blank', 'noopener') }] : []),
        ...(chat.value ? [{ label: 'Falar com o atendimento', action: openSupportChat }] : []),
    ];
});
// Indique e ganhe na barra superior (12/12/2026, no lugar do item do menu lateral): só no app, para o administrador da conta
// e com a funcionalidade ligada; no celular, no menu do avatar.
const referral = computed(() => !props.superadmin && isAccountAdmin.value && has('referral'));
const referralItem = { label: 'Indique e ganhe', action: () => router.visit(route('settings.referral')) };
// Verificar autenticidade, a verificação pública (24/12/2026, no lugar do link que ficava no Início): fica em outro endereço e abre em
// outra aba; só no app e, no celular, no menu do avatar.
const verifyItem = { label: 'Verificar autenticidade', action: () => window.open(route('verify.show'), '_blank', 'noopener') };
// Menus da barra superior só com o texto, como o submenu de Configurações (08/12/2026).
// Menu do avatar: Meu perfil, Assinatura, Segurança, Dados da empresa, Notificações e Plano e cobrança, na ordem das
// Configurações; os da empresa só para o administrador da conta e, no Superadmin, o Voltar ao app no fim.
const menu = computed(() => [
    profileItem,
    go('Assinatura', 'settings.signature'),
    go('Segurança', 'settings.security'),
    ...(!props.superadmin && isAccountAdmin.value ? [accountItem] : []),
    go('Notificações', 'settings.notifications'),
    ...(!props.superadmin && isAccountAdmin.value ? [planItem] : []),
    ...(props.superadmin ? [backItem] : []),
    ...(!props.superadmin && user.value?.is_superadmin && !page.props.auth.impersonating ? [superadminItem] : []),
    ...(!desktop.value && referral.value ? [referralItem] : []),
    ...(!desktop.value && !props.superadmin ? [verifyItem] : []),
    // O tema e o tamanho do texto ficam só na gaveta do celular (09/12/2026): quem os mudou neste navegador volta por aqui.
    ...(desktop.value && (dark.value || scale.value) ? [{ label: 'Voltar à aparência padrão', action: () => ((dark.value = false), (scale.value = 0)) }] : []),
    ...(help.value.length ? [{ divider: true, label: '' }, ...help.value] : []),
    { divider: true, label: '' },
    { label: 'Sair', action: () => { logoutSupportChat(); router.post(route('logout')); } },
]);
// Seletor da conta na barra superior (como o seletor do projeto do console do Firebase).
const accountMenu = computed(() => {
    if (props.superadmin) return [
        ...(has('superadmin.system') ? [{ label: 'Configurações', action: () => router.visit(settingsUrl.value) }] : []),
        backItem,
    ];
    if (isAccountAdmin.value) return [accountItem, planItem];
    return [profileItem];
});
const contextTitle = computed(() => props.superadmin ? 'Superadmin' : user.value?.account?.name || user.value?.name || page.props.app.name);
const contextDetail = computed(() => props.superadmin ? 'Administração da plataforma' : user.value && { admin: 'Administrador', viewer: 'Visualizador', sender: 'Remetente' }[user.value.role]);

const collapseLabel = computed(() => mini.value ? 'Expandir o menu' : 'Recolher o menu');
</script>

<template>
    <!-- Layout do console do Firebase (Material 3, 04/12/2026): menu lateral fixo à esquerda (superfície), com o recolher
         no pé, e o conteúdo no canvas com a barra superior (seletor da conta, busca e, à direita, as ferramentas: no
         computador, Atividades no Superadmin, Indique e ganhe no app, Configurações, Verificar autenticidade no app, as notificações e o perfil). A folha das
         notificações (NotificationBell) entra na #area-conteudo, à direita do conteúdo. Abaixo de 1024 px, barra superior
         com o botão Menu, a busca pelo ícone, o sino e o perfil, e o menu como gaveta modal com a aparência no pé. -->
    <div class="ods-workspace" :class="{ 'ods-workspace--mini': mini, 'ods-workspace--superadmin': superadmin }">
        <UiSkipLink v-if="!mobileOpen" />
        <slot name="notice" />
        <div class="ods-shell">
            <div v-if="mobileOpen" class="ods-nav-scrim" aria-hidden="true" @click="mobileOpen = false" />
            <aside id="menu-principal" ref="rail" class="ods-nav" :data-open="mobileOpen" :aria-label="superadmin ? 'Menu do Superadmin' : 'Menu'">
                <div class="ods-nav-brand">
                    <Link :href="home" class="ods-nav-logo" :aria-label="superadmin ? 'Início do Superadmin' : 'Início'">
                        <AppLogo :superadmin="superadmin" :dark="dark" :name="mini ? '' : page.props.app.name" :size="superadmin ? 'md' : 'xl'" />
                    </Link>
                    <button v-if="!desktop" type="button" class="ods-icon-button" aria-label="Fechar menu" @click="mobileOpen = false"><X :size="24" /></button>
                </div>
                <!-- Topo do menu lateral: a ação principal da área (no app, "Enviar documento"). -->
                <slot name="rail-top" :mini="mini" />
                <slot name="navigation" :mini="mini" />
                <slot name="rail-footer" :mini="mini" />
                <div v-if="!desktop" class="ods-nav-appearance">
                    <WorkspaceAppearance v-model:dark="dark" v-model:scale="scale" />
                </div>
                <div v-if="desktop" class="ods-nav-collapse">
                    <button type="button" class="ods-icon-button" :aria-label="collapseLabel" aria-controls="menu-principal" v-tooltip.right="collapseLabel" @click="toggle">
                        <component :is="mini ? ChevronRight : ChevronLeft" :size="24" aria-hidden="true" />
                    </button>
                </div>
            </aside>
            <div class="ods-main" :inert="mobileOpen">
                <header ref="header" class="ods-topbar">
                    <button v-if="!desktop" type="button" class="ods-icon-button" aria-label="Abrir menu" :aria-expanded="mobileOpen" aria-controls="menu-principal" data-mobile-nav-toggle @click="mobileOpen = true">
                        <Menu :size="24" aria-hidden="true" />
                    </button>
                    <Link v-if="!desktop" :href="home" class="ods-topbar-logo" :aria-label="superadmin ? 'Início do Superadmin' : 'Início'">
                        <AppLogo :superadmin="superadmin" :dark="dark" name="" :size="superadmin ? 'md' : 'lg'" />
                    </Link>
                    <UiDropdown v-if="user" align="left" :label="superadmin ? 'Área administrativa' : 'Minha conta'" :items="accountMenu" class="ods-context">
                        <template #default="{ open }">
                            <button type="button" class="ods-context-trigger" :aria-expanded="open" :aria-label="`${contextTitle}${contextDetail ? ', ' + contextDetail : ''}`">
                                <span class="truncate">{{ contextTitle }}</span>
                                <ArrowDropDown :size="24" aria-hidden="true" />
                            </button>
                        </template>
                    </UiDropdown>
                    <div v-if="user" id="busca-workspace" class="ods-topbar-search" :data-open="searchOpen" @keydown.esc="closeSearch">
                        <component :is="superadmin ? SuperadminSearch : GlobalSearch" @shortcut="searchOpen = true" />
                    </div>
                    <div v-if="user" class="ods-topbar-actions" role="group" aria-label="Ferramentas">
                        <template v-if="desktop">
                            <Link v-if="superadmin" :href="route('superadmin.activity')" class="ods-icon-button" aria-label="Atividades" v-tooltip.bottom="'Atividades'"><History :size="24" /></Link>
                            <UiButton v-if="referral" variant="tonal" :href="route('settings.referral')" v-tooltip.bottom.truncated="'Indique e ganhe'"><Wand :size="18" aria-hidden="true" />Indique e ganhe</UiButton>
                            <Link :href="settingsUrl" class="ods-icon-button" aria-label="Configurações" v-tooltip.bottom="'Configurações'"><Settings :size="24" /></Link>
                            <a v-if="!superadmin" :href="route('verify.show')" target="_blank" rel="noopener" class="ods-icon-button" aria-label="Verificar autenticidade (abre em outra aba)" v-tooltip.bottom="'Verificar autenticidade'"><ShieldCheck :size="24" /></a>
                        </template>
                        <button v-else ref="searchToggle" type="button" class="ods-icon-button" :aria-label="searchOpen ? 'Fechar a pesquisa' : 'Pesquisar'" aria-controls="busca-workspace" :aria-expanded="searchOpen" @click="searchOpen = !searchOpen">
                            <component :is="searchOpen ? X : Search" :size="24" />
                        </button>
                        <NotificationBell />
                        <UserMenu :user="user" :items="menu" />
                    </div>
                </header>
                <div id="area-conteudo" class="ods-content">
                    <div class="ods-workspace-body">
                        <main id="conteudo" tabindex="-1" class="min-w-0 flex-1"><slot /></main>
                    </div>
                </div>
            </div>
        </div>
        <!-- Com o menu do celular aberto, o que flutua fica atrás dele: fora do Tab e do leitor de tela. -->
        <div :inert="mobileOpen">
            <slot name="overlays" />
        </div>
        <UiToaster />
    </div>
</template>
